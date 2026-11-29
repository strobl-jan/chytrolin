// Připomínky: velké okno přes celou obrazovku + zvuk + přečtení nahlas.
// Zavírá se jen tlačítkem „Rozumím“. Server se ptáme každých 30 s.

import { api } from './api.js';
import { h, button, setChildren } from './ui.js';
import { Avatar, avatarBus } from './avatar.js';
import { chime } from './sound.js';
import { speak } from './speech.js';

const POLL_MS = 30000;
const REPEAT_CHIME_MS = 2 * 60 * 1000;
const MAX_REPEATS = 10;
const SNOOZE_MS = 10 * 60 * 1000;
const snoozed = new Map(); // klíč → do kdy odloženo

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
    if ((snoozed.get(key) || 0) > Date.now()) continue;
    if (current && keyOf(current) === key) continue;
    if (queue.some((q) => keyOf(q) === key)) continue;
    queue.push(r);
  }
  if (!current) showNext();
}

let avatar = null;

function showNext() {
  current = queue.shift() || null;
  clearInterval(repeatTimer);
  if (!current) {
    avatar?.destroy();
    avatar = null;
    root.replaceChildren();
    if (avatarBus.state === 'reminder') avatarBus.set('idle');
    return;
  }
  hooks.onShow?.();

  const r = current;
  const canvas = h('canvas', { class: 'avatar-canvas', 'aria-hidden': 'true' });
  const stage = h('div', { class: 'stage reminder-stage', role: 'alertdialog', 'aria-labelledby': 'reminder-title' },
    canvas,
    h('div', { class: 'stage-body' },
      h('div', { class: 'stage-kicker', text: 'Připomínka' }),
      h('div', { class: 'stage-title', id: 'reminder-title', text: r.title }),
      h('div', { class: 'stage-when', text: capitalizeFirst(r.when_text) }),
      r.note ? h('div', { class: 'stage-note', text: r.note }) : null,
      h('div', { class: 'actions' },
        button('Rozumím', () => acknowledge(r), { cls: 'primary wide', icon: 'check' }),
        button('Za 10 minut', () => snooze(r), { icon: 'clock' }),
        button('Přečíst', () => readOut(r), { icon: 'speaker' }),
      ),
    ),
  );
  setChildren(root, stage);
  avatar?.destroy();
  avatar = new Avatar(canvas);
  avatarBus.set('reminder');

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

/** „Za 10 minut“ – připomínka se vrátí později (na serveru zůstává nepotvrzená). */
function snooze(r) {
  snoozed.set(keyOf(r), Date.now() + SNOOZE_MS);
  showNext();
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
