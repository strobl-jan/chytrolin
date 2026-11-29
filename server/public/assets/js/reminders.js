// Připomínky: velké okno přes celou obrazovku + zvuk + přečtení nahlas.
// Zavírá se jen tlačítkem „Rozumím“. Server se ptáme každých 30 s.

import { api } from './api.js';
import { h, button, icon, setChildren } from './ui.js';
import { chime } from './sound.js';
import { speak } from './speech.js';

const POLL_MS = 30000;
const REPEAT_CHIME_MS = 2 * 60 * 1000;
const MAX_REPEATS = 10;

const root = document.body.appendChild(document.createElement('div')); // vlastní vrstva nad vším
const queue = [];          // čekající připomínky
const acknowledged = new Set(); // potvrzené lokálně (kdyby server zrovna nebyl dostupný)
const pendingAcks = [];
let current = null;
let repeatTimer = null;
let hooks = {};

const keyOf = (r) => `${r.event_id}|${r.occurrence_date}`;

export function isActive() { return current !== null; }

/** @param {{assistantName: string, onShow: () => void}} options */
export function initReminders(options) {
  hooks = options;
  poll();
  setInterval(poll, POLL_MS);
}

async function poll() {
  await flushAcks();
  let data;
  try { data = await api.get('reminders'); } catch (e) { return; }
  for (const r of data.reminders || []) {
    const key = keyOf(r);
    if (acknowledged.has(key)) continue;
    if (current && keyOf(current) === key) continue;
    if (queue.some((q) => keyOf(q) === key)) continue;
    queue.push(r);
  }
  if (!current) showNext();
}

function showNext() {
  current = queue.shift() || null;
  clearInterval(repeatTimer);
  if (!current) { root.replaceChildren(); return; }
  hooks.onShow?.();

  const r = current;
  const dialog = h('div', { class: 'dialog reminder', role: 'alertdialog', 'aria-labelledby': 'reminder-title' },
    h('div', { class: 'badge-icon' }, icon('bell', { size: 52 })),
    h('div', { class: 'kicker', text: 'Připomínka' }),
    h('div', { class: 'title', id: 'reminder-title', text: r.title }),
    h('div', { class: 'when', text: capitalizeFirst(r.when_text) }),
    r.note ? h('div', { class: 'note', text: r.note }) : null,
    h('div', { class: 'actions' },
      button('Přečíst', () => readOut(r), { icon: 'speaker' }),
      button('Rozumím', () => acknowledge(r), { cls: 'primary', icon: 'check' }),
    ),
  );
  setChildren(root, h('div', { class: 'overlay reminder-overlay' }, dialog));

  chime();
  setTimeout(() => readOut(r), 2600); // po doznění gongu
  let repeats = 0;
  repeatTimer = setInterval(() => {
    if (++repeats > MAX_REPEATS) { clearInterval(repeatTimer); return; }
    chime();
  }, REPEAT_CHIME_MS);
}

function readOut(r) {
  speak(`Připomínka. ${r.title}. ${capitalizeFirst(r.when_text)}.${r.note ? ' ' + r.note : ''}`);
}

async function acknowledge(r) {
  const key = keyOf(r);
  acknowledged.add(key);
  pendingAcks.push({ event_id: r.event_id, occurrence_date: r.occurrence_date });
  showNext();
  await flushAcks();
}

async function flushAcks() {
  while (pendingAcks.length) {
    try {
      await api.post('reminders', pendingAcks[0]);
      pendingAcks.shift();
    } catch (e) {
      if (e.status === 404) { pendingAcks.shift(); continue; } // událost mezitím smazána
      return; // zkusíme při dalším dotazu
    }
  }
}

function capitalizeFirst(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : s; }
