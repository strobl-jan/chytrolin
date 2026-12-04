// Zprávy od rodiny (z rodinné appky v mobilu): okno přes celou obrazovku, zvuk, „Přehrát“.
// Jméno se neskloňuje („Jan ti posílá zprávu“), ať funguje s jakýmkoli jménem z adminu.
// Zpráva se označí jako slyšená po přehrání nebo „Rozumím“ – odesílatel to uvidí v appce.
// Když zrovna zvoní budík nebo je otevřená připomínka, zpráva počká.

import { api } from './api.js';
import { h, button, setChildren } from './ui.js';
import { chime } from './sound.js';
import { speak, stopSpeaking } from './speech.js';

const POLL_MS = 20000;
const REPEAT_CHIME_MS = 3 * 60 * 1000;
const MAX_REPEATS = 5;

const root = document.body.appendChild(document.createElement('div'));
const queue = [];
const done = new Set();      // přehrané / potvrzené (i když server zrovna nebyl dostupný)
const outbox = [];
let current = null;
let audio = null;
let repeatTimer = null;
let hooks = {};

export function isActive() { return current !== null; }

/** @param {{onShow: () => void, isBusy: () => boolean}} options */
export function initMessages(options) {
  hooks = options;
  poll();
  setInterval(poll, POLL_MS);
}

async function poll() {
  await flush();
  let data;
  try { data = await api.get('messages'); } catch (e) { return; }
  for (const m of data.pending || []) {
    if (done.has(m.id) || current?.id === m.id || queue.some((q) => q.id === m.id)) continue;
    queue.push(m);
  }
  if (!current) showNext();
}

function showNext() {
  if (current) return;
  if (queue.length && hooks.isBusy?.()) { setTimeout(showNext, 5000); return; }
  current = queue.shift() || null;
  clearInterval(repeatTimer);
  stopAudio();
  if (!current) { root.replaceChildren(); return; }
  hooks.onShow?.();
  const m = current;
  mark(m.id, 'shown');

  const playBtn = m.audio ? button('Přehrát zprávu', () => play(m, playBtn), { cls: 'primary', icon: 'play' }) : null;
  setChildren(root, h('div', { class: 'overlay' },
    h('div', { class: 'dialog message-dialog', role: 'alertdialog', 'aria-labelledby': 'message-title' },
      h('div', { class: 'kicker', text: m.audio ? 'Hlasová zpráva' : 'Vzkaz' }),
      h('div', { class: 'title', id: 'message-title', text: `${m.from} ti posílá ${m.audio ? 'zprávu' : 'vzkaz'}` }),
      h('div', { class: 'when', text: capitalizeFirst(m.when) }),
      m.text ? h('div', { class: 'note message-text', text: m.text }) : null,
      h('div', { class: 'actions' },
        !m.audio && m.text ? button('Přečíst', () => speak(m.text), { icon: 'speaker', cls: 'quiet' }) : null,
        playBtn,
        button(queue.length ? 'Další zpráva' : 'Rozumím', () => finish(m), { cls: m.audio ? '' : 'primary', icon: 'check' })))));

  chime();
  setTimeout(() => { if (current === m && !audio) speak(`${m.from} ti posílá ${m.audio ? 'hlasovou zprávu' : 'vzkaz'}.`); }, 2600);
  let repeats = 0;
  repeatTimer = setInterval(() => { if (++repeats > MAX_REPEATS) clearInterval(repeatTimer); else chime(); }, REPEAT_CHIME_MS);
}

function play(m, btn) {
  clearInterval(repeatTimer);
  stopSpeaking();
  stopAudio();
  window.dispatchEvent(new CustomEvent('chytrolin:duck', { detail: true }));
  audio = new Audio(m.audio);
  const label = btn.querySelector('span');
  if (label) label.textContent = 'Hraje…';
  audio.addEventListener('ended', () => {
    markHeard(m);
    if (label) label.textContent = 'Přehrát znovu';
    stopAudio();
  });
  audio.addEventListener('error', () => { if (label) label.textContent = 'Nejde přehrát – zkusit znovu'; stopAudio(); });
  audio.play().catch(() => { if (label) label.textContent = 'Přehrát zprávu'; });
}

function stopAudio() {
  if (!audio) return;
  audio.pause();
  audio = null;
  window.dispatchEvent(new CustomEvent('chytrolin:duck', { detail: false }));
}

function markHeard(m) {
  if (done.has(m.id)) return;
  done.add(m.id);
  mark(m.id, 'heard');
}

function finish(m) {
  markHeard(m);
  stopAudio();
  stopSpeaking();
  current = null;
  showNext();
}

function mark(id, what) {
  outbox.push({ id, what });
  flush();
}

async function flush() {
  while (outbox.length) {
    try { await api.post('messages', outbox[0]); outbox.shift(); } catch (e) { return; }
  }
}

function capitalizeFirst(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : s; }
