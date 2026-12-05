// Chytrolín – hlasový asistent ve stylu „Jarvise“.
// Oslovení (offline, Vosk) → nahrávka → server (Gemini) → odpověď přirozeným hlasem.
// Rozhovor běží v malém skleněném panelu vedle menu; obsah obrazovky zůstává vidět.
// Po odpovědi, která čeká na reakci, mikrofon chvíli poslouchá dál bez oslovení (navazující dotaz).
// Zvuk odchází ze zařízení jen po oslovení, po stisku „Mluvit“ nebo v navazujícím poslechu hned po odpovědi.

import { api } from './api.js';
import { h, button, go, setChildren } from './ui.js';
import { speak, stopSpeaking, setNaturalVoice } from './speech.js';
import { beep } from './sound.js';
import { WakeEngine } from './voice/wake.js';
import { recordUtterance, levelsText } from './voice/recorder.js';
import { avatarBus } from './avatar.js';
import * as player from './player.js';

const AUTO_CLOSE_MS = 9000;
const MAX_FOLLOW_UPS = 4;
const MAX_BUBBLES = 8;
const YES_NO = { yes: ['ano', 'jo', 'jasně', 'určitě', 'potvrzuji', 'můžeš'], no: ['ne', 'nechci', 'zrušit', 'zruš', 'nemusíš'] };
const COOKING = { next: ['další', 'dál', 'dále'], prev: ['zpátky', 'zpět', 'předchozí'], read: ['přečti', 'přečíst', 'čti'] };
// Během zvonění budíku jde vypnout i hlasem, bez oslovení
const ALARM = { alarm_off: ['vypni', 'vypnout', 'stop', 'dost', 'ticho', 'rozumím', 'dobře'] };

let engine = null;
let cfg = null;
let busy = false;
let open = false;
let cookingCommands = false;
let alarmDismiss = null;
let pendingConfirm = null;
let closeTimer = null;
let currentRecording = null;
let followUps = 0;
let lastWakeText = '';
let getScreen = () => 'home';
const statusListeners = new Set();

export function isActive() { return open; }

// ------------------------------------------------------------------ stav pro menu (dock)
let dockState = 'idle';
export function onStatus(fn) { statusListeners.add(fn); fn(statusText()); return () => statusListeners.delete(fn); }
function notifyStatus() { const t = statusText(); statusListeners.forEach((fn) => fn(t)); }
function statusText() {
  if (dockState === 'listening') return 'Poslouchám…';
  if (dockState === 'thinking') return 'Přemýšlím…';
  if (dockState === 'speaking') return 'Mluvím…';
  if (engine?.state === 'loading') return 'Připravuji se…';
  if (engine?.state === 'listening') return `Řekni „${cfg.wakePhrases[0] || cfg.assistantName}“`;
  return 'Ťukni a mluv';
}

export async function initAssistant(config, { screen }) {
  cfg = config;
  getScreen = screen;
  setNaturalVoice(config.naturalVoice);
  if (!navigator.mediaDevices?.getUserMedia || !window.AudioWorkletNode) return;
  engine = new WakeEngine({
    phrases: config.wakePhrases, threshold: config.wakeThreshold, grammar: config.wakeGrammar || [],
    noiseSuppression: Boolean(config.wakeNoiseSuppression), minConf: config.wakeMinConf ?? 0.6,
    gain: config.wakeGain ?? 1, partial: Boolean(config.wakePartial),
  });
  engine.addEventListener('state', notifyStatus);
  engine.addEventListener('wake', (e) => { lastWakeText = e.detail?.text || ''; activate('wake'); });
  engine.addEventListener('command', (e) => onCommand(e.detail.command));
  setTimeout(() => engine.start(), 1500);
}

function onCommand(cmd) {
  if (cmd === 'alarm_off' && alarmDismiss) { alarmDismiss(); return; }
  if (pendingConfirm && (cmd === 'yes' || cmd === 'no')) { answerConfirm(cmd === 'yes'); return; }
  if (cookingCommands && !busy && window.chytrolinCooking) {
    if (cmd === 'next') window.chytrolinCooking.next();
    if (cmd === 'prev') window.chytrolinCooking.prev();
    if (cmd === 'read') window.chytrolinCooking.read();
  }
}

/** Vařicí režim zapíná krátké povely bez oslovení (zpracují se jen lokálně). */
export function setCookingCommands(on) {
  cookingCommands = on;
  applyCommands();
}
/** Budík zvoní → povel „vypni“ / „stop“ (fn), nebo null po vypnutí. */
export function setAlarmDismiss(fn) {
  alarmDismiss = fn;
  applyCommands();
}
function applyCommands() {
  const cmds = { ...(cookingCommands ? COOKING : {}), ...(pendingConfirm ? YES_NO : {}), ...(alarmDismiss ? ALARM : {}) };
  engine?.setCommands(Object.keys(cmds).length ? cmds : null);
}

/**
 * Mikrofon pro nahrání odpovědi rodině (jen po ťuknutí mámy). Oslovení mezitím neposlouchá.
 * @returns {Promise<{stream: MediaStream, release: () => void}>}
 */
export async function borrowMic() {
  engine?.pause();
  try {
    const own = !engine?.stream;
    const stream = await micStream();
    return { stream, release: () => { if (own) stream.getTracks().forEach((t) => t.stop()); engine?.resume(); } };
  } catch (e) {
    engine?.resume();
    throw e;
  }
}

async function micStream() {
  if (engine?.stream) return engine.stream;
  return navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, channelCount: 1 } });
}

// ------------------------------------------------------------------ panel konverzace
const stateEl = h('div', { class: 'ap-state' }, h('i', { class: 'dot' }), h('span'));
const logEl = h('div', { class: 'ap-log', 'aria-live': 'polite' });
const levelBar = h('i');
const levelEl = h('div', { class: 'ap-level', hidden: true }, levelBar);
const extraEl = h('div');
const actionsEl = h('div', { class: 'ap-actions' });
const panel = h('section', { class: 'assistant-panel glass', role: 'dialog', 'aria-label': 'Rozhovor s Chytrolínem' },
  h('div', { class: 'ap-head' }, stateEl,
    button('', () => close(), { icon: 'x', iconSize: 22, cls: 'quiet', ariaLabel: 'Zavřít' })),
  logEl, levelEl, extraEl, actionsEl);

const STATE_LABEL = { listening: 'Poslouchám', thinking: 'Přemýšlím', speaking: 'Mluvím', confirm: 'Čekám na potvrzení', idle: '', error: 'Něco se pokazilo' };
const AVATAR_STATE = { listening: 'listening', thinking: 'thinking', speaking: 'speaking', confirm: 'speaking', error: 'error', idle: 'idle' };

function setState(state) {
  if (!open) {
    open = true;
    document.body.append(panel);
    player.duck(true);
  }
  clearTimeout(closeTimer);
  panel.dataset.state = state;
  stateEl.lastChild.textContent = STATE_LABEL[state] ?? '';
  stateEl.hidden = !STATE_LABEL[state];
  levelEl.hidden = state !== 'listening';
  avatarBus.set(AVATAR_STATE[state] || 'idle');
  dockState = state;
  notifyStatus();
}

function bubble(text, who) {
  const el = h('div', { class: `bubble ${who}`, text });
  logEl.append(el);
  while (logEl.children.length > MAX_BUBBLES) logEl.firstChild.remove();
  logEl.scrollTop = logEl.scrollHeight;
  return el;
}

function typing() {
  const el = h('div', { class: 'bubble bot typing' }, h('i'), h('i'), h('i'));
  logEl.append(el);
  logEl.scrollTop = logEl.scrollHeight;
  return el;
}

function setActions(...btns) { setChildren(actionsEl, ...btns); actionsEl.hidden = !btns.filter(Boolean).length; }

function close() {
  clearTimeout(closeTimer);
  currentRecording?.cancel?.();
  stopSpeaking();
  if (pendingConfirm) cancelConfirm();
  panel.remove();
  logEl.replaceChildren();
  setChildren(extraEl);
  open = false;
  busy = false;
  followUps = 0;
  dockState = 'idle';
  avatarBus.set('idle');
  player.duck(false);
  notifyStatus();
  engine?.resume();
}

function scheduleClose(ms = AUTO_CLOSE_MS) {
  clearTimeout(closeTimer);
  closeTimer = setTimeout(() => { if (!busy && !pendingConfirm) close(); }, ms);
}

// ------------------------------------------------------------------ dotaz
/** Spustí poslech. source: wake | button | follow ; mode: query | dictation */
export async function activate(source = 'button', mode = 'query') {
  if (busy) return;
  if (open && source === 'button' && dockState === 'speaking') { stopSpeaking(); return; }
  busy = true;
  if (source !== 'follow') followUps = 0;
  if (pendingConfirm) cancelConfirm();
  engine?.pause();
  stopSpeaking();
  const dictation = mode === 'dictation';
  setState('listening');
  setChildren(extraEl, dictation ? h('div', { class: 'ap-confirm', text: 'Začni názvem receptu, pak suroviny a postup. Až skončíš, ťukni na Hotovo.' }) : null);
  setActions(dictation ? button('Hotovo', () => currentRecording?.stop(), { cls: 'primary', icon: 'check' }) : null);
  if (source !== 'follow') beep();

  let blob = null;
  let rec = null;
  const wakeText = source === 'wake' ? lastWakeText : '';
  try {
    const stream = await micStream();
    // Nahrává se hned – kdo mluví rovnou po oslovení, nepřijde o začátek věty
    rec = currentRecording = recordUtterance(stream, dictation
      ? { maxMs: 180000, silenceMs: 4500, noSpeechMs: 10000, onLevel: setLevel }
      : { maxMs: 20000, silenceMs: cfg.voiceSilenceMs || 1500, noSpeechMs: source === 'follow' ? 5000 : 7000, onLevel: setLevel });
    blob = await rec.promise;
  } catch (e) {
    busy = false;
    setState('error');
    bubble('Nemůžu použít mikrofon. Zkontroluj prosím jeho povolení.', 'bot');
    scheduleClose(6000);
    return;
  } finally {
    currentRecording = null;
    setLevel(0);
  }
  if (!open) { busy = false; return; }
  const meta = {
    source, wake_text: wakeText, end_reason: rec?.info.endReason || '', rec_ms: rec?.info.recMs ?? '',
    speech_ms: rec?.info.speechMs ?? '', levels: rec ? levelsText(rec.info) : '',
  };
  if (!blob) {
    busy = false;
    // Do logu (bez zvuku), ať je v adminu vidět i „nic neslyšel“ – hlavně po oslovení
    if (rec?.info.endReason === 'nospeech' && source !== 'follow') api.post('voice_event', meta).catch(() => {});
    if (source === 'follow') { close(); return; } // na navazující otázku už nikdo nereagoval
    setState('idle');
    bubble('Nic jsem neslyšel.', 'bot');
    setActions(retryBtn(mode));
    scheduleClose(5000);
    return;
  }

  setState('thinking');
  setActions();
  const meBubble = bubble('…', 'me');
  const dots = typing();
  let res;
  try {
    res = await api.upload('assistant', { audio: blob, mime: blob.type || 'audio/webm', mode, screen: getScreen(), ...meta });
  } catch (e) {
    dots.remove();
    meBubble.remove();
    busy = false;
    setState('error');
    bubble(e.message, 'bot');
    setActions(retryBtn(mode));
    scheduleClose();
    return;
  }
  dots.remove();
  if (res.heard) meBubble.textContent = res.heard; else meBubble.remove();
  await showResult(res, mode);
}

async function showResult(res, mode) {
  const confirm = res.actions.find((a) => a.type === 'confirm');
  runActions(res.actions);

  const botBubble = bubble(res.reply, 'bot');
  if (confirm) {
    pendingConfirm = confirm;
    setChildren(extraEl, confirmExtra(confirm));
    setActions(
      button('Ano', () => answerConfirm(true), { cls: 'primary', icon: 'check' }),
      button('Ne', () => answerConfirm(false), { icon: 'x' }),
    );
  } else {
    setChildren(extraEl);
    setActions();
  }
  setState(res.status === 'ok' ? 'speaking' : 'error');
  if (confirm) panel.dataset.state = 'confirm';
  busy = true; // během mluvení neposlouchat
  await speak(res.reply);
  busy = false;
  if (!open || !botBubble.isConnected) return;

  if (pendingConfirm) {
    setState('confirm');
    applyCommands();   // Ano/Ne jde říct i hlasem – rozpozná se lokálně
    engine?.resume();
    return;
  }
  if (res.status === 'ok' && res.follow_up && mode === 'query' && followUps < MAX_FOLLOW_UPS) {
    followUps++;
    activate('follow');  // navazující poslech bez oslovení
    return;
  }
  setState('idle');
  engine?.resume();
  scheduleClose();
}

/** Akce z odpovědi: otevřít obrazovku, pustit rádio/video, vypnout. */
function runActions(actions) {
  for (const a of actions) {
    if (a.type === 'open') go(a.route);
    else if (a.type === 'radio') player.playRadio(a.station || null);
    else if (a.type === 'stop_media') player.stop();
    else if (a.type === 'video') { player.requestVideo(a.video); go('videos'); }
    else if (a.type === 'alerts') window.dispatchEvent(new CustomEvent('chytrolin:alerts')); // odpočet se hned ukáže v menu
    else if (a.type === 'shopping') window.dispatchEvent(new CustomEvent('chytrolin:shopping'));
  }
}

function confirmExtra(c) {
  if (c.preview) {
    return h('div', { class: 'ap-confirm' },
      h('div', { text: c.preview.title }),
      h('div', { class: 'ap-preview' },
        h('ul', {}, c.preview.ingredients.slice(0, 8).map((i) => h('li', { text: i }))),
        h('ol', {}, c.preview.steps.slice(0, 6).map((s) => h('li', { text: s })))));
  }
  return h('div', { class: 'ap-confirm' }, c.summary);
}

async function answerConfirm(yes) {
  const c = pendingConfirm;
  if (!c) return;
  pendingConfirm = null;
  applyCommands();
  engine?.pause();
  busy = true;
  setChildren(extraEl);
  setActions();
  bubble(yes ? 'Ano' : 'Ne', 'me');
  setState('thinking');
  let reply;
  try {
    reply = (await api.post('assistant_confirm', { token: c.token, answer: yes ? 'yes' : 'no' })).reply;
  } catch (e) {
    reply = e.message;
  }
  bubble(reply, 'bot');
  setState('speaking');
  await speak(reply);
  busy = false;
  if (!open) return;
  setState('idle');
  engine?.resume();
  scheduleClose(5000);
  window.dispatchEvent(new CustomEvent('chytrolin:data-changed'));
}

function cancelConfirm() {
  const c = pendingConfirm;
  pendingConfirm = null;
  applyCommands();
  setChildren(extraEl);
  if (c) api.post('assistant_confirm', { token: c.token, answer: 'no' }).catch(() => {});
}

function setLevel(v) {
  avatarBus.setLevel(v);
  levelBar.style.width = `${Math.round(Math.min(1, v * 1.4) * 100)}%`;
}
const retryBtn = (mode) => button('Zkusit znovu', () => { busy = false; activate('button', mode); }, { cls: 'primary', icon: 'mic' });

export function startDictation() { activate('button', 'dictation'); }
