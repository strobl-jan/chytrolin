// Hlasový asistent na tabletu: oslovení (offline) → nahrání dotazu → server (Gemini) → odpověď nahlas.
// Zvuk odchází ze zařízení jen po oslovení nebo po stisku „Mluvit“.

import { api } from './api.js';
import { h, button, icon, go, setChildren, capitalize } from './ui.js';
import { speak, stopSpeaking } from './speech.js';
import { beep } from './sound.js';
import { WakeEngine } from './voice/wake.js';
import { recordUtterance } from './voice/recorder.js';
import { Avatar, avatarBus } from './avatar.js';

const AUTO_CLOSE_MS = 12000;
const YES_NO = { yes: ['ano', 'jo', 'jasně', 'určitě', 'potvrzuji', 'můžeš'], no: ['ne', 'nechci', 'zrušit', 'zruš', 'nemusíš'] };
const COOKING = { next: ['další', 'dál', 'dále'], prev: ['zpátky', 'zpět', 'předchozí'], read: ['přečti', 'přečíst', 'čti'] };

let engine = null;
let cfg = null;
let busy = false;
let active = false;
let cookingCommands = false;
let pendingConfirm = null;
let closeTimer = null;
let currentRecording = null;
let getScreen = () => 'home';
const statusListeners = new Set();

const root = document.body.appendChild(h('div', { class: 'assistant-root' }));

export function isActive() { return active; }

// Při přechodu na jinou obrazovku (Domů, ťuknutí do lišty…) scénu zavřít, pokud zrovna neposlouchá
window.addEventListener('hashchange', () => { if (active && !busy && !pendingConfirm) close(); });

export function onStatus(fn) { statusListeners.add(fn); fn(statusText()); return () => statusListeners.delete(fn); }
function notifyStatus() { const t = statusText(); statusListeners.forEach((fn) => fn(t)); }

function statusText() {
  if (!engine) return 'Stiskněte Mluvit a řekněte, co potřebujete';
  switch (engine.state) {
    case 'listening': return `Řekněte „${(cfg.wakePhrases[0] || '').split(' ').map(capitalize).join(' ')}“ nebo stiskněte Mluvit`;
    case 'loading': return 'Připravuji se…';
    default: return 'Stiskněte Mluvit a řekněte, co potřebujete';
  }
}

export async function initAssistant(config, { screen }) {
  cfg = config;
  getScreen = screen;
  if (!navigator.mediaDevices?.getUserMedia || !window.AudioWorkletNode) return;
  engine = new WakeEngine({ phrases: config.wakePhrases, threshold: config.wakeThreshold, grammar: config.wakeGrammar || [] });
  engine.addEventListener('state', notifyStatus);
  engine.addEventListener('wake', () => activate('wake'));
  engine.addEventListener('command', (e) => onCommand(e.detail.command));
  // Start až chvíli po načtení, ať se nejdřív vykreslí obrazovka
  setTimeout(() => engine.start(), 1500);
}

function onCommand(cmd) {
  if (pendingConfirm && (cmd === 'yes' || cmd === 'no')) { answerConfirm(cmd === 'yes'); return; }
  if (cookingCommands && !active && window.chytrolinCooking) {
    if (cmd === 'next') window.chytrolinCooking.next();
    if (cmd === 'prev') window.chytrolinCooking.prev();
    if (cmd === 'read') window.chytrolinCooking.read();
  }
}

/** Vařicí režim zapíná krátké povely bez oslovení (zpracují se jen lokálně). */
export function setCookingCommands(on) {
  cookingCommands = on;
  engine?.setCommands(on ? { ...COOKING, ...(pendingConfirm ? YES_NO : {}) } : (pendingConfirm ? YES_NO : null));
}

async function micStream() {
  if (engine?.stream) return engine.stream;
  return navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, channelCount: 1 } });
}

// ------------------------------------------------------------------ scéna asistenta
// Velký Jiskra vlevo, text a tlačítka vpravo. Stav se přenáší na všechny avatary (avatarBus).
const stageCanvas = h('canvas', { class: 'avatar-canvas', 'aria-hidden': 'true' });
const titleEl = h('div', { class: 'stage-title' });
const heardEl = h('div', { class: 'stage-heard' });
const replyEl = h('div', { class: 'stage-reply' });
const extraEl = h('div', { class: 'stage-extra' });
const actionsEl = h('div', { class: 'actions' });
const panel = h('div', { class: 'stage assistant-stage', role: 'dialog', 'aria-live': 'polite' },
  stageCanvas,
  h('div', { class: 'stage-body' }, titleEl, heardEl, replyEl, extraEl, actionsEl));
let stageAvatar = null;
const AVATAR_STATE = { listening: 'listening', thinking: 'thinking', confirm: 'speaking', answer: 'speaking', error: 'error', idle: 'idle' };

function open(state) {
  active = true;
  clearTimeout(closeTimer);
  if (!panel.isConnected) {
    root.append(panel);
    stageAvatar ||= new Avatar(stageCanvas);
    stageAvatar.start();
  }
  panel.dataset.state = state;
  avatarBus.set(AVATAR_STATE[state] || 'idle');
}

function setView({ state, title, heard = '', reply = '', extra = null, actions = [] }) {
  open(state);
  titleEl.textContent = title || '';
  heardEl.textContent = heard ? `Slyšel jsem: „${heard}“` : '';
  heardEl.hidden = !heard;
  replyEl.textContent = reply;
  replyEl.hidden = !reply;
  setChildren(extraEl, extra);
  setChildren(actionsEl, ...actions);
}

function close() {
  clearTimeout(closeTimer);
  currentRecording?.cancel?.();
  stopSpeaking();
  stageAvatar?.stop();
  panel.remove();
  avatarBus.set('idle');
  active = false;
  busy = false;
  if (pendingConfirm) cancelConfirm();
  engine?.resume();
}

function scheduleClose(ms = AUTO_CLOSE_MS) {
  clearTimeout(closeTimer);
  closeTimer = setTimeout(() => { if (!busy && !pendingConfirm) close(); }, ms);
}

// ------------------------------------------------------------------ dotaz
/** Spustí poslech dotazu. source: wake | button */
export async function activate(source = 'button', mode = 'query') {
  if (busy) return;
  busy = true;
  pendingConfirm = null;
  engine?.pause();
  stopSpeaking();
  const dictation = mode === 'dictation';
  setView({
    state: 'listening',
    title: dictation ? 'Diktujte recept…' : 'Poslouchám…',
    reply: dictation ? 'Začněte názvem, pak suroviny a postup. Až skončíte, stiskněte Hotovo.' : '',
    actions: [
      dictation ? button('Hotovo', () => currentRecording?.stop(), { cls: 'primary', icon: 'check' }) : null,
      button('Zrušit', () => close(), { icon: 'x' }),
    ].filter(Boolean),
  });
  beep();

  let blob = null;
  try {
    const stream = await micStream();
    await new Promise((r) => setTimeout(r, 250)); // ať se do nahrávky nedostane pípnutí
    currentRecording = recordUtterance(stream, dictation
      ? { maxMs: 180000, silenceMs: 4500, noSpeechMs: 10000, onLevel: setLevel }
      : { maxMs: 20000, silenceMs: 1400, noSpeechMs: 6000, onLevel: setLevel });
    blob = await currentRecording.promise;
  } catch (e) {
    busy = false;
    setView({ state: 'error', title: 'Mikrofon nejde použít', reply: 'Zkontrolujte prosím povolení mikrofonu.', actions: [closeBtn()] });
    scheduleClose(6000);
    return;
  } finally {
    currentRecording = null;
    setLevel(0);
  }
  if (!active) { busy = false; return; } // zavřeno během nahrávání
  if (!blob) {
    busy = false;
    setView({ state: 'idle', title: 'Nic jsem neslyšel', reply: 'Zkuste to prosím znovu.', actions: [retryBtn(mode), closeBtn()] });
    scheduleClose(5000);
    return;
  }

  setView({ state: 'thinking', title: dictation ? 'Zpracovávám recept…' : 'Přemýšlím…', actions: [closeBtn()] });
  let res;
  try {
    res = await api.upload('assistant', { audio: blob, mime: blob.type || 'audio/webm', mode, screen: getScreen() });
  } catch (e) {
    busy = false;
    setView({ state: 'error', title: 'Teď mi to nejde', reply: e.message, actions: [retryBtn(mode), closeBtn()] });
    await speak(e.message);
    scheduleClose();
    return;
  }
  await showResult(res, mode);
}

async function showResult(res, mode) {
  const confirm = res.actions.find((a) => a.type === 'confirm');
  const openAct = res.actions.find((a) => a.type === 'open');
  if (openAct) go(openAct.route);

  if (confirm) {
    pendingConfirm = confirm;
    setView({
      state: 'confirm',
      title: res.status === 'ok' ? 'Potvrďte prosím' : '',
      heard: res.heard,
      reply: res.reply,
      extra: confirmExtra(confirm),
      actions: [
        button('Ne', () => answerConfirm(false), { icon: 'x', cls: 'wide' }),
        button('Ano', () => answerConfirm(true), { cls: 'primary wide', icon: 'check' }),
      ],
    });
  } else {
    setView({ state: res.status === 'ok' ? 'answer' : 'error', title: '', heard: res.heard, reply: res.reply,
      actions: [mode === 'query' ? retryBtn(mode, 'Zeptat se znovu') : null, stopBtn(), closeBtn()].filter(Boolean) });
  }
  busy = true; // během mluvení neposlouchat
  await speak(res.reply);
  busy = false;
  if (panel.isConnected) avatarBus.set('idle');
  if (pendingConfirm) {
    // Ano/Ne jde říct i hlasem – rozpozná se lokálně, nikam se neposílá
    engine?.setCommands(cookingCommands ? { ...COOKING, ...YES_NO } : YES_NO);
    engine?.resume();
  } else {
    engine?.resume();
    scheduleClose();
  }
}

function confirmExtra(c) {
  if (c.preview) {
    return h('div', { class: 'as-preview' },
      h('div', { class: 'as-preview-title', text: c.preview.title }),
      h('div', { class: 'as-preview-cols' },
        h('ul', {}, c.preview.ingredients.slice(0, 8).map((i) => h('li', { text: i }))),
        h('ol', {}, c.preview.steps.slice(0, 6).map((s) => h('li', { text: s })))));
  }
  return h('div', { class: 'as-summary', text: c.summary });
}

async function answerConfirm(yes) {
  const c = pendingConfirm;
  if (!c) return;
  pendingConfirm = null;
  engine?.setCommands(cookingCommands ? COOKING : null);
  engine?.pause();
  busy = true;
  setView({ state: 'thinking', title: yes ? 'Ukládám…' : 'Ruším…', actions: [] });
  let reply;
  try {
    reply = (await api.post('assistant_confirm', { token: c.token, answer: yes ? 'yes' : 'no' })).reply;
  } catch (e) {
    reply = e.message;
  }
  setView({ state: 'answer', title: '', reply, actions: [closeBtn()] });
  await speak(reply);
  avatarBus.set('idle');
  busy = false;
  engine?.resume();
  scheduleClose(6000);
  window.dispatchEvent(new CustomEvent('chytrolin:data-changed'));
}

function cancelConfirm() {
  const c = pendingConfirm;
  pendingConfirm = null;
  engine?.setCommands(cookingCommands ? COOKING : null);
  if (c) api.post('assistant_confirm', { token: c.token, answer: 'no' }).catch(() => {});
}

function setLevel(v) { avatarBus.setLevel(v); }
const closeBtn = () => button('Hotovo', () => close(), { icon: 'check' });
const retryBtn = (mode, label = 'Zkusit znovu') => button(label, () => { busy = false; activate('button', mode); }, { cls: 'primary', icon: 'mic' });
const stopBtn = () => button('Ztišit', () => stopSpeaking(), { icon: 'square-stop' });

export function startDictation() { activate('button', 'dictation'); }
