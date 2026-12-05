// Ranní pozdrav: při prvním dotyku dne (od 5:00) Chytrolín mámu přivítá a přečte, co ji dnes čeká –
// svátek, počasí, kalendář, narozeniny, nové fotky, nákup a zajímavost dne. Jednou za den (hlídá i server).
// Když zrovna zvoní budík, je otevřená zpráva nebo běží rozhovor, pozdrav počká na další dotyk.

import { api } from './api.js';
import { h, button, setChildren, go, weatherIcon, temp } from './ui.js';
import { speak, stopSpeaking } from './speech.js';
import { avatarBus } from './avatar.js';

const FROM_HOUR = 5;
const AUTO_CLOSE_MS = 3 * 60 * 1000;
const RETRY_MS = 10 * 60 * 1000;

const root = document.body.appendChild(document.createElement('div'));
let hooks = {};
let doneDate = null;      // den, kdy už pozdrav proběhl
let lastTry = 0;
let open = false;
let closeTimer = null;

export function isActive() { return open; }

/** @param {{isBusy: () => boolean, onShow?: () => void}} options */
export function initMorning(options) {
  hooks = options;
  try { doneDate = localStorage.getItem('chytrolin.morning') || null; } catch (e) { /* nic */ }
  document.addEventListener('pointerdown', () => setTimeout(maybeGreet, 400), { capture: true, passive: true });
}

const todayKey = () => {
  const d = new Date();
  return `${d.getFullYear()}-${d.getMonth() + 1}-${d.getDate()}`;
};

async function maybeGreet() {
  const day = todayKey();
  if (open || doneDate === day || new Date().getHours() < FROM_HOUR) return;
  if (Date.now() - lastTry < RETRY_MS && lastTry) return;
  if (hooks.isBusy?.()) return;
  lastTry = Date.now();
  let data;
  try { data = await api.get('morning'); } catch (e) { return; }
  if (data.done) { remember(day); return; }
  if (hooks.isBusy?.() || open) return;
  remember(day);
  api.post('morning', {}).catch(() => {});
  show(data);
}

function remember(day) {
  doneDate = day;
  try { localStorage.setItem('chytrolin.morning', day); } catch (e) { /* nic */ }
}

function show(data) {
  open = true;
  hooks.onShow?.();
  const s = data.sections || {};
  const rows = [];
  if (s.weather) {
    rows.push(h('div', { class: 'mg-row mg-weather' },
      s.weather.icon ? weatherIcon(s.weather.icon, s.weather.text, 64) : null,
      h('div', {}, h('div', { class: 'mg-big', text: temp(s.weather.temp) }),
        h('div', { text: [s.weather.text, s.weather.max !== null ? `přes den ${temp(s.weather.max)}` : null].filter(Boolean).join(' · ') }))));
  }
  const cal = [];
  for (const e of s.events || []) cal.push(h('li', {}, e.time ? h('b', { text: e.time }) : null, e.title));
  for (const u of s.upcoming || []) cal.push(h('li', {}, h('b', { text: capitalize(u.when) }), u.title));
  rows.push(h('div', { class: 'mg-row' }, h('div', { class: 'mg-label', text: 'Dnes a v dalších dnech' }),
    cal.length ? h('ul', { class: 'mg-list' }, cal) : h('div', { class: 'muted', text: 'V kalendáři dnes nic nemáš.' })));
  const extras = [];
  if (s.photos) extras.push(button(`${s.photos} ${s.photos === 1 ? 'nová fotka' : s.photos < 5 ? 'nové fotky' : 'nových fotek'}`, () => { close(); go('family/fotky'); }, { icon: 'photos' }));
  if (s.shopping) extras.push(button(`Nákup: ${s.shopping}`, () => { close(); go('shopping'); }, { icon: 'list' }));
  if (s.fact) {
    rows.push(h('div', { class: 'mg-row mg-fact' },
      h('div', { class: 'mg-label', text: `Zajímavost dne · ${s.fact.category_label}` }),
      h('div', { class: 'mg-fact-text', text: s.fact.text })));
  }

  const again = button('Přečíst znovu', () => read(data), { icon: 'speaker' });
  setChildren(root, h('div', { class: 'overlay' },
    h('div', { class: 'dialog morning-dialog', role: 'dialog', 'aria-labelledby': 'mg-title' },
      h('div', { class: 'title', id: 'mg-title', text: `${data.title}!` }),
      s.day ? h('div', { class: 'when', text: `Dnes je ${s.day.weekday} ${s.day.label}${s.day.names ? ` · svátek má ${s.day.names}` : ''}${s.day.holiday ? ` · ${s.day.holiday}` : ''}` }) : null,
      h('div', { class: 'mg-body' }, rows),
      h('div', { class: 'actions' }, ...extras, again, button('Díky', close, { cls: 'primary', icon: 'check' })))));
  avatarBus.set('speaking');
  read(data);
  clearTimeout(closeTimer);
  closeTimer = setTimeout(close, AUTO_CLOSE_MS);
}

function read(data) {
  window.dispatchEvent(new CustomEvent('chytrolin:duck', { detail: true }));
  speak(data.speech).finally(() => {
    if (!open) return;
    avatarBus.set('idle');
    window.dispatchEvent(new CustomEvent('chytrolin:duck', { detail: false }));
  });
}

function close() {
  if (!open) return;
  open = false;
  clearTimeout(closeTimer);
  stopSpeaking();
  avatarBus.set('idle');
  window.dispatchEvent(new CustomEvent('chytrolin:duck', { detail: false }));
  root.replaceChildren();
}

function capitalize(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : s; }
