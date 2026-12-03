// Upozornění (odpočty a budíky): „upozorni mě za 10 minut“, „za 4 hodiny“, „ve 20:00 léky“.
// Nastavuje je Chytrolín (server) nebo tlačítko Minutka. V levém menu běží odpočet, v čas zazvoní
// budík přes celou obrazovku a zvoní, dokud se neodklikne. Server se ptáme každých 30 s
// a hned po akci asistenta; odpočet i zvonění běží v tabletu (i když na chvíli vypadne internet).

import { api } from './api.js';
import { h, button, icon, setChildren } from './ui.js';
import { alarm } from './sound.js';
import { speak } from './speech.js';
import * as player from './player.js';

const POLL_MS = 30000;
const PRESETS = [[5, '5 min'], [10, '10 min'], [15, '15 min'], [20, '20 min'], [30, '30 min'], [45, '45 min'], [60, '1 hodina'], [120, '2 hodiny']];
const SAY_AGAIN_MS = 2 * 60 * 1000;

let alerts = [];          // {id, label, due (ms, čas serveru), time, when}
let offset = 0;           // čas serveru − čas tabletu
const handled = new Set(); // id odkliknutá / odložená lokálně (čeká na server)
const outbox = [];        // akce, které se nepodařilo odeslat
let ringing = null;       // {alert, sound, sayTimer}
let hooks = {};
const listeners = new Set();

export function isRinging() { return ringing !== null; }
/** Změny seznamu (pro odpočet v menu). */
export function onChange(fn) { listeners.add(fn); fn(list()); return () => listeners.delete(fn); }
export function list() { return alerts.filter((a) => !handled.has(a.id)); }
export const serverNow = () => Date.now() + offset;

/** @param {{onRing?: () => void, setVoiceDismiss?: (fn: (() => void)|null) => void}} options */
export function initAlerts(options = {}) {
  hooks = options;
  refresh();
  setInterval(refresh, POLL_MS);
  setInterval(tick, 500);
  window.addEventListener('chytrolin:alerts', () => refresh());
}

export async function refresh() {
  await flush();
  try {
    const t0 = Date.now();
    const data = await api.get('alerts');
    offset = data.now - Math.round((t0 + Date.now()) / 2);
    alerts = data.alerts;
    for (const id of [...handled]) if (!alerts.some((a) => a.id === id) && !outbox.some((o) => o.id === id)) handled.delete(id);
  } catch (e) { /* offline – jedeme na posledním seznamu */ }
  emit();
}

function emit() { for (const fn of listeners) fn(list()); }

async function send(body) {
  outbox.push(body);
  await flush();
}
async function flush() {
  while (outbox.length) {
    try { await api.post('alerts', outbox[0]); outbox.shift(); } catch (e) {
      if (e.status && e.status < 500) { outbox.shift(); continue; } // neplatné / už neexistuje
      return;
    }
  }
}

/** Nové upozornění z tabletu (Minutka). */
export async function add(minutes, label = '') {
  const res = await api.post('alerts', { action: 'add', in_minutes: minutes, label });
  await refresh();
  return res.alert;
}

export function cancel(id) {
  handled.add(id);
  emit();
  send({ action: 'cancel', id }).then(refresh);
}

function tick() {
  emit(); // odpočty
  if (ringing) return;
  const now = serverNow();
  const due = list().find((a) => a.due <= now);
  if (due) ring(due);
}

// ------------------------------------------------------------------ zvonění
const root = document.body.appendChild(document.createElement('div'));

function ring(a) {
  hooks.onRing?.();
  player.duck(true);
  const sound = alarm();
  const text = a.label ? `Upozornění: ${a.label}.` : 'Čas vypršel.';
  const say = () => { sound.hold(4500); setTimeout(() => speak(text), 300); };
  const timeEl = h('div', { class: 'alarm-time', text: a.time });
  setChildren(root, h('div', { class: 'overlay alarm-overlay' },
    h('div', { class: 'dialog alarm-dialog', role: 'alertdialog', 'aria-labelledby': 'alarm-title' },
      h('div', { class: 'alarm-bell' }, icon('bell', { size: 56 })),
      h('div', { class: 'kicker', text: 'Upozornění' }),
      h('div', { class: 'title', id: 'alarm-title', text: a.label || 'Čas vypršel' }),
      timeEl,
      h('div', { class: 'actions' },
        button('Za 5 minut', () => finish('snooze'), { icon: 'clock' }),
        button('Vypnout', () => finish('dismiss'), { cls: 'primary', icon: 'check' })),
    )));
  ringing = { alert: a, sound, sayTimer: setTimeout(say, 1800), again: setInterval(say, SAY_AGAIN_MS) };
  hooks.setVoiceDismiss?.(() => finish('dismiss'));
}

function finish(action) {
  if (!ringing) return;
  const { alert, sound, sayTimer, again } = ringing;
  sound.stop();
  clearTimeout(sayTimer);
  clearInterval(again);
  ringing = null;
  root.replaceChildren();
  hooks.setVoiceDismiss?.(null);
  if (action === 'snooze') {
    alert.due = serverNow() + 5 * 60 * 1000; // hned lokálně, server potvrdí
    send({ action: 'snooze', id: alert.id, minutes: 5 }).then(refresh);
  } else {
    handled.add(alert.id);
    send({ action: 'dismiss', id: alert.id }).then(refresh);
  }
  emit();
  if (!list().some((x) => x.due <= serverNow())) player.duck(false);
}

// ------------------------------------------------------------------ odpočet a Minutka
/** „9:42“ do hodiny, „2 h 12 min“ do tří hodin, jinak čas zazvonění („20:00“, „zítra 7:00“). */
export function countdown(a) {
  const left = Math.max(0, Math.round((a.due - serverNow()) / 1000));
  if (left < 3600) return `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
  if (left < 3 * 3600) return `${Math.floor(left / 3600)} h ${Math.floor((left % 3600) / 60)} min`;
  const day = (ms) => new Date(ms).toDateString();
  const today = serverNow();
  if (day(a.due) === day(today)) return a.time;
  if (day(a.due) === day(today + 86400000)) return `zítra ${a.time}`;
  return a.when;
}

/** Výběr délky odpočtu (Minutka). */
export function openTimerDialog() {
  const layer = document.body.appendChild(document.createElement('div'));
  const close = () => layer.remove();
  const err = h('div', { class: 'form-error', hidden: true });
  const pick = async (m) => {
    try { await add(m); close(); } catch (e) { err.textContent = e.message; err.hidden = false; }
  };
  layer.append(h('div', { class: 'overlay', onclick: (e) => { if (e.target === e.currentTarget) close(); } },
    h('div', { class: 'dialog timer-dialog', role: 'dialog', 'aria-label': 'Minutka' },
      h('div', { class: 'title', text: 'Minutka – za jak dlouho zazvonit?' }),
      h('div', { class: 'timer-presets' }, PRESETS.map(([m, label]) => button(label, () => pick(m)))),
      h('p', { class: 'muted', text: 'Nebo řekni Chytrolínovi třeba: „Upozorni mě ve 20:00 na léky.“' }),
      err,
      h('div', { class: 'actions' }, button('Zavřít', close)))));
}

/** Odpočty v levém menu. Řádky se překreslí jen při změně seznamu, jinak se mění jen text odpočtu
 *  (jinak by překreslování každou půlsekundu „spolklo“ ťuknutí na tlačítko). */
export function alertsWidget() {
  const rows = h('div', { class: 'alert-rows' });
  const el = h('div', { class: 'alerts-widget', hidden: true }, rows);
  let confirmId = null;
  let confirmTimer = null;
  let key = '';
  let lefts = [];
  const render = (items) => {
    const shown = items.slice(0, 3);
    lefts = [];
    setChildren(rows,
      shown.map((a) => {
        const left = h('span', { class: 'al-left', text: countdown(a) });
        lefts.push([a, left]);
        return h('div', { class: `alert-row${a.due <= serverNow() ? ' due' : ''}` },
          icon('bell', { size: 18 }),
          h('div', { class: 'al-text' }, h('span', { class: 'al-label', text: a.label || 'Budík' }), left),
          confirmId === a.id
            ? button('Zrušit', () => { confirmId = null; cancel(a.id); }, { cls: 'danger al-cancel' })
            : button('', () => {
              confirmId = a.id;
              clearTimeout(confirmTimer);
              confirmTimer = setTimeout(() => { confirmId = null; key = ''; emit(); }, 4000);
              key = '';
              emit();
            }, { icon: 'x', iconSize: 18, ariaLabel: 'Zrušit upozornění' }));
      }),
      items.length > 3 ? h('div', { class: 'al-more', text: `a další ${items.length - 3}` }) : null);
  };
  onChange((items) => {
    el.hidden = !items.length;
    document.body.classList.toggle('has-alerts', items.length > 0);
    const now = serverNow();
    const k = JSON.stringify([confirmId, items.slice(0, 3).map((a) => [a.id, a.label, a.due <= now]), items.length]);
    if (k !== key) { key = k; render(items); return; }
    for (const [a, left] of lefts) left.textContent = countdown(a);
  });
  return el;
}
