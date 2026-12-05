// Zprávy od rodiny (z rodinné appky v mobilu): okno přes celou obrazovku, zvuk, „Přehrát“.
// Jméno se neskloňuje („Jan ti posílá zprávu“), ať funguje s jakýmkoli jménem z adminu.
// Po zazvonění Chytrolín ohlásí, od koho zpráva je, a hned ji sám přehraje (vzkaz přečte).
// Okno zůstane otevřené – „Přehrát znovu“ / „Rozumím“. Jako slyšená se zpráva označí
// po „Přehrát znovu“ nebo „Rozumím“ (samotné automatické přehrání nestačí – máma nemusela být u tabletu).
// Když zrovna zvoní budík nebo je otevřená připomínka, zpráva počká.

import { api } from './api.js';
import { h, button, setChildren } from './ui.js';
import { chime } from './sound.js';
import { speak, stopSpeaking } from './speech.js';
import { openReply, setQuickReplies } from './reply.js';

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
  setQuickReplies(data.quick_replies);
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

  const playBtn = button(m.audio ? 'Přehrát znovu' : 'Přečíst znovu', () => replay(m, playBtn), { cls: 'primary', icon: m.audio ? 'play' : 'speaker' });
  playBtn.disabled = true; // dokud běží ohlášení a první přehrání
  setChildren(root, h('div', { class: 'overlay' },
    h('div', { class: 'dialog message-dialog', role: 'alertdialog', 'aria-labelledby': 'message-title' },
      h('div', { class: 'kicker', text: m.audio ? 'Hlasová zpráva' : 'Vzkaz' }),
      h('div', { class: 'title', id: 'message-title', text: `${m.from} ti posílá ${m.audio ? 'zprávu' : 'vzkaz'}` }),
      h('div', { class: 'when', text: capitalizeFirst(m.when) }),
      m.text ? h('div', { class: 'note message-text', text: m.text }) : null,
      h('div', { class: 'actions' },
        playBtn,
        button('Odpovědět', () => { clearInterval(repeatTimer); stopAudio(); stopSpeaking(); openReply(m, () => finish(m)); }, { icon: 'send' }),
        button(queue.length ? 'Další zpráva' : 'Rozumím', () => finish(m), { icon: 'check' })))));

  // Ohlášení a hned potom samotná zpráva (hlasovka nebo přečtený vzkaz).
  chime();
  setTimeout(async () => {
    if (current !== m) return;
    await speak(`${m.from} ti posílá ${m.audio ? 'hlasovou zprávu' : 'vzkaz'}.`);
    if (current !== m) return;
    await playMessage(m, playBtn);
  }, 2600);
  let repeats = 0;
  repeatTimer = setInterval(() => {
    if (audio || ++repeats > MAX_REPEATS) { if (repeats > MAX_REPEATS) clearInterval(repeatTimer); return; }
    chime();
  }, REPEAT_CHIME_MS);
}

function replay(m, btn) {
  clearInterval(repeatTimer);
  markHeard(m);
  playMessage(m, btn);
}

/**
 * Přehraje hlasovou zprávu, nebo přečte vzkaz. Splní se po doznění.
 * Použije to i obrazovka Rodina (přehrát starší zprávu znovu).
 * @param {{audio: ?string, text: ?string, from: string}} m
 * @param {?HTMLElement} btn tlačítko, které se během přehrávání zakáže
 */
export function playMessage(m, btn = null) {
  stopSpeaking();
  stopAudio();
  if (btn) btn.disabled = true;
  const enable = () => { if (btn) btn.disabled = false; };
  if (!m.audio) return speak(`${m.from} píše: ${m.text || ''}`).then(enable);
  window.dispatchEvent(new CustomEvent('chytrolin:duck', { detail: true }));
  const a = new Audio(m.audio);
  audio = a;
  return new Promise((resolve) => {
    const end = () => { if (audio === a) stopAudio(); enable(); resolve(); };
    a.addEventListener('ended', end);
    a.addEventListener('error', end);
    a.addEventListener('pause', end);
    a.play().catch(end);
  });
}

export function stopMessage() { stopSpeaking(); stopAudio(); }

function stopAudio() {
  if (!audio) return;
  const a = audio;
  audio = null;
  a.pause();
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
