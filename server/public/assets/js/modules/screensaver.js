// Spořič obrazovky: velké hodiny + datum + svátek. Fotky přibudou ve fázi 4.
// Noční režim: tmavé pozadí, ztlumené hodiny. Dotyk spořič zavře.

import { api } from '../api.js';
import { h, czDayLong, hhmm, setChildren } from '../ui.js';
import { markActivity } from '../idle.js';

const el = document.getElementById('screensaver');
let timer = null;
let currentMode = null;
let nameText = '';

function tick() {
  const now = new Date();
  setChildren(el, 
    h('div', { class: 'ss-time', text: hhmm(now) }),
    h('div', { class: 'ss-date', text: czDayLong(now) }),
    nameText ? h('div', { class: 'ss-extra', text: nameText }) : null,
  );
}

async function loadNameday() {
  try {
    const d = await api.get('namedays');
    nameText = d.holiday ? d.holiday : (d.names ? `Svátek má ${d.names}` : (d.note || ''));
  } catch (e) { /* bez internetu – necháme poslední */ }
  if (currentMode) tick();
}

// Zavírat až na „click“ – kdyby se zavřelo už při dotyku, klik by propadl na tlačítko pod spořičem
el.addEventListener('click', (ev) => {
  ev.preventDefault();
  ev.stopPropagation();
  hide();
  markActivity();
});

export function show(mode = 'day') {
  currentMode = mode;
  el.classList.toggle('night', mode === 'night');
  el.hidden = false;
  tick();
  loadNameday();
  clearInterval(timer);
  timer = setInterval(tick, 10000);
}

export function hide() {
  currentMode = null;
  el.hidden = true;
  clearInterval(timer);
  timer = null;
}

export function isVisible() { return !el.hidden; }
export function mode() { return currentMode; }
