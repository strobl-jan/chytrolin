// Odpověď mámy rodině: rychlá odpověď jedním ťuknutím, nebo namluvená zpráva.
// Mikrofon se zapne jen po ťuknutí na „Nahrát“ a nahrávka odejde jen po „Poslat“.

import { api } from './api.js';
import { h, button, setChildren, toast, icon } from './ui.js';
import { borrowMic } from './assistant.js';
import { stopSpeaking } from './speech.js';

const MAX_S = 120;
const DEFAULT_QUICK = ['Děkuju!', 'Mám radost', 'Zavolej mi, prosím', 'Jsem v pořádku', 'Ozvu se později'];
let quickReplies = DEFAULT_QUICK;
export function setQuickReplies(list) { if (Array.isArray(list) && list.length) quickReplies = list; }

let openOverlay = null;
export function isReplying() { return openOverlay !== null; }

/**
 * @param {{id: number, from: string}} m zpráva, na kterou máma odpovídá
 * @param {() => void} [onDone]
 */
export function openReply(m, onDone) {
  stopSpeaking();
  closeReply();
  let mic = null;
  let rec = null;
  let chunks = [];
  let blob = null;
  let started = 0;
  let tick = null;
  let audio = null;

  const status = h('div', { class: 'reply-status' });
  const recArea = h('div', { class: 'reply-rec' });
  const quick = h('div', { class: 'reply-quick' }, quickReplies.map((t) => button(t, () => sendText(t))));

  const overlay = h('div', { class: 'overlay reply-overlay' },
    h('div', { class: 'dialog reply-dialog', role: 'dialog', 'aria-labelledby': 'reply-title' },
      h('div', { class: 'title', id: 'reply-title', text: `Odpověď pro ${m.from}` }),
      h('div', { class: 'reply-label', text: 'Ťukni na rychlou odpověď…' }), quick,
      h('div', { class: 'reply-label', text: '…nebo ji namluv' }), recArea, status,
      h('div', { class: 'actions' }, button('Zavřít', () => close(), { icon: 'x' }))));
  document.body.append(overlay);
  openOverlay = overlay;
  idle();

  function idle() {
    setChildren(recArea, h('button', { type: 'button', class: 'rec-big', onclick: startRec },
      icon('mic', { size: 44 }), h('span', { text: 'Nahrát odpověď' })));
  }

  async function startRec() {
    status.textContent = '';
    try { mic = await borrowMic(); } catch (e) { status.textContent = 'Mikrofon teď nejde použít.'; return; }
    const type = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'].find((t) => MediaRecorder.isTypeSupported?.(t)) || '';
    chunks = [];
    rec = new MediaRecorder(mic.stream, type ? { mimeType: type, audioBitsPerSecond: 48000 } : undefined);
    rec.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data); };
    rec.onstop = () => {
      clearInterval(tick);
      mic?.release(); mic = null;
      blob = chunks.length ? new Blob(chunks, { type: rec.mimeType || type || 'audio/webm' }) : null;
      if (blob) review(); else idle();
    };
    rec.start(250);
    started = Date.now();
    window.dispatchEvent(new CustomEvent('chytrolin:duck', { detail: true }));
    const time = h('div', { class: 'rec-time', text: '0:00' });
    setChildren(recArea, h('button', { type: 'button', class: 'rec-big recording', onclick: () => rec.stop() },
      icon('stop', { size: 44 }), h('span', { text: 'Hotovo' })), time);
    tick = setInterval(() => {
      const s = Math.floor((Date.now() - started) / 1000);
      time.textContent = `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
      if (s >= MAX_S) rec.stop();
    }, 250);
  }

  function review() {
    window.dispatchEvent(new CustomEvent('chytrolin:duck', { detail: false }));
    const secs = Math.max(1, Math.round((Date.now() - started) / 1000));
    setChildren(recArea,
      button('Poslechnout', () => { audio?.pause(); audio = new Audio(URL.createObjectURL(blob)); audio.play().catch(() => {}); }, { icon: 'play' }),
      button('Nahrát znovu', () => { audio?.pause(); blob = null; idle(); }, { icon: 'refresh' }),
      button('Poslat', () => sendVoice(secs), { cls: 'primary', icon: 'send' }));
  }

  async function sendVoice(secs) {
    status.textContent = 'Posílám…';
    audio?.pause();
    try {
      await api.upload('messages', { audio: new File([blob], `odpoved.${blob.type.includes('mp4') ? 'm4a' : 'webm'}`, { type: blob.type }), reply_to: String(m.id), duration: String(secs) });
      done();
    } catch (e) { status.textContent = e.message; }
  }

  async function sendText(text) {
    status.textContent = 'Posílám…';
    try { await api.post('messages', { reply_to: m.id, text }); done(); } catch (e) { status.textContent = e.message; }
  }

  function done() {
    close();
    toast(`Odesláno – ${m.from} to uvidí v mobilu`, 4000);
    onDone?.();
  }

  function close() {
    clearInterval(tick);
    if (rec && rec.state !== 'inactive') { rec.onstop = null; rec.stop(); }
    mic?.release(); mic = null;
    audio?.pause();
    window.dispatchEvent(new CustomEvent('chytrolin:duck', { detail: false }));
    overlay.remove();
    if (openOverlay === overlay) openOverlay = null;
  }
  overlay.closeReply = close;
}

export function closeReply() { openOverlay?.closeReply?.(); }
