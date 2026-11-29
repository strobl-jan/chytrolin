// Společné UI pomůcky. Prvky tvoříme přes h() – žádné innerHTML s daty (ochrana proti XSS).

import { icon as svgIcon } from './icons.js';

export { svgIcon as icon };

/**
 * h('div', {class: 'x', onclick: fn}, 'text', childEl, [další…])
 * Atributy: class, text, on<událost>, dataset (objekt), ostatní jako atributy; false/null se vynechá.
 */
export function h(tag, attrs = {}, ...children) {
  const el = document.createElement(tag);
  for (const [key, value] of Object.entries(attrs || {})) {
    if (value === null || value === undefined || value === false) continue;
    if (key === 'class') el.className = value;
    else if (key === 'text') el.textContent = value;
    else if (key === 'dataset') Object.assign(el.dataset, value);
    else if (key === 'style' && typeof value === 'object') Object.assign(el.style, value);
    else if (key.startsWith('on') && typeof value === 'function') el.addEventListener(key.slice(2), value);
    else if (value === true) el.setAttribute(key, '');
    else el.setAttribute(key, String(value));
  }
  appendChildren(el, children);
  return el;
}

/** Nahradí obsah prvku; null/false/undefined vynechá (na rozdíl od replaceChildren). */
export function setChildren(el, ...children) {
  el.replaceChildren();
  appendChildren(el, children);
  return el;
}

function appendChildren(el, children) {
  for (const child of children) {
    if (child === null || child === undefined || child === false) continue;
    if (Array.isArray(child)) appendChildren(el, child);
    else el.append(child instanceof Node ? child : document.createTextNode(String(child)));
  }
}

/** Velké tlačítko. icon = název ikony z icons.js. Bez popisku → čtvercové tlačítko jen s ikonou. */
export function button(label, onClick, { cls = '', icon = null, disabled = false, ariaLabel = null, iconSize = 30 } = {}) {
  const onlyIcon = !label && icon;
  return h('button', {
    type: 'button',
    class: `btn ${onlyIcon ? 'icon-only ' : ''}${cls}`.trim(),
    disabled,
    'aria-label': ariaLabel,
    onclick: (ev) => { ev.preventDefault(); if (!disabled) onClick(ev); },
  }, icon ? svgIcon(icon, { size: iconSize }) : null, label ? h('span', { class: 'label', text: label }) : null);
}

// --------------------------------------------------------------- navigace
export function go(path) {
  const target = '#/' + path;
  if (location.hash === target) window.dispatchEvent(new HashChangeEvent('hashchange'));
  else location.hash = target;
}

export function goHome() { go('home'); }

/** Horní lišta: vždy tlačítko Domů, volitelně Zpět a další tlačítka. */
export function topbar(title, { back = null, extra = [] } = {}) {
  return h('header', { class: 'topbar' },
    button('Domů', goHome, { cls: 'btn-home', icon: 'home' }),
    back ? button(back.label, () => go(back.to), { icon: 'arrow-left' }) : null,
    h('h1', { text: title }),
    ...extra,
  );
}

/** Obal se svislým posouváním a tlačítky ▲ ▼ (aby nebylo nutné táhnout prstem). */
export function scrollable(content, { step = 0.8 } = {}) {
  const area = h('div', { class: 'scroll-area' }, content);
  const up = button('', () => area.scrollBy({ top: -area.clientHeight * step, behavior: 'smooth' }), { icon: 'chevron-up', ariaLabel: 'Posunout nahoru' });
  const down = button('', () => area.scrollBy({ top: area.clientHeight * step, behavior: 'smooth' }), { icon: 'chevron-down', ariaLabel: 'Posunout dolů' });
  const buttons = h('div', { class: 'scroll-buttons' }, up, down);
  const wrap = h('div', { class: 'scroll-wrap' }, area, buttons);
  const update = () => {
    const scrollableNow = area.scrollHeight > area.clientHeight + 4;
    buttons.hidden = !scrollableNow;
    up.disabled = area.scrollTop <= 2;
    down.disabled = area.scrollTop + area.clientHeight >= area.scrollHeight - 2;
  };
  area.addEventListener('scroll', update, { passive: true });
  new ResizeObserver(update).observe(area);
  requestAnimationFrame(update);
  return wrap;
}

export function message(text, { error = false } = {}) {
  return h('div', { class: `message${error ? ' error' : ''}`, text });
}

let toastTimer = null;
export function toast(text, ms = 3000) {
  const el = document.getElementById('toast');
  if (!el) return;
  el.replaceChildren(svgIcon('check', { size: 28 }), h('span', { text }));
  el.hidden = false;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => { el.hidden = true; }, ms);
}

/** Ikona počasí (čárová, barva podle textu). name = sun | moon | partly-day | … podle serveru. */
export function weatherIcon(name, alt = '', size = 64) {
  const el = svgIcon(`w-${name}`, { size, cls: 'wx' });
  el.setAttribute('role', 'img');
  el.removeAttribute('aria-hidden');
  if (alt) el.setAttribute('aria-label', alt);
  el.setAttribute('stroke-width', '1.6');
  return el;
}

// --------------------------------------------------------------- datum a čas
export const WEEKDAYS = ['neděle', 'pondělí', 'úterý', 'středa', 'čtvrtek', 'pátek', 'sobota'];
export const WEEKDAYS_SHORT = ['Po', 'Út', 'St', 'Čt', 'Pá', 'So', 'Ne'];
export const MONTHS = ['leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'];
export const MONTHS_GEN = ['ledna', 'února', 'března', 'dubna', 'května', 'června', 'července', 'srpna', 'září', 'října', 'listopadu', 'prosince'];

/** 'YYYY-MM-DD' → Date (místní půlnoc). */
export function parseDate(s) {
  const [y, m, d] = s.split('-').map(Number);
  return new Date(y, m - 1, d);
}

export function ymd(date) {
  const p = (n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${p(date.getMonth() + 1)}-${p(date.getDate())}`;
}

export function addDays(date, n) {
  const d = new Date(date);
  d.setDate(d.getDate() + n);
  return d;
}

/** „29. listopadu“ */
export function czDate(date) {
  return `${date.getDate()}. ${MONTHS_GEN[date.getMonth()]}`;
}

/** „neděle 29. listopadu“ */
export function czDayLong(date) {
  return `${WEEKDAYS[date.getDay()]} ${czDate(date)}`;
}

/** Relativní popis dne: dnes / zítra / včera / jinak den v týdnu + datum. */
export function czRelativeDay(date) {
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const diff = Math.round((parseDate(ymd(date)) - today) / 86400000);
  if (diff === 0) return 'dnes';
  if (diff === 1) return 'zítra';
  if (diff === -1) return 'včera';
  if (diff === 2) return 'pozítří';
  return czDayLong(date);
}

/** Teplota s typografickým minusem: -3 → „−3°“. */
export function temp(t) {
  if (t === null || t === undefined) return '–';
  return `${t < 0 ? '−' : ''}${Math.abs(t)}°`;
}

export function hhmm(date) {
  return `${date.getHours()}:${String(date.getMinutes()).padStart(2, '0')}`;
}

export function capitalize(s) {
  return s ? s.charAt(0).toUpperCase() + s.slice(1) : s;
}

/** Je teď noční režim? Okno může přecházet přes půlnoc (22:00–06:00). */
export function isNight(now, start, end) {
  const toMin = (t) => { const [hh, mm] = t.split(':').map(Number); return hh * 60 + mm; };
  const cur = now.getHours() * 60 + now.getMinutes();
  const s = toMin(start); const e = toMin(end);
  if (s === e) return false;
  return s < e ? cur >= s && cur < e : cur >= s || cur < e;
}

/** České skloňování: plural(3, 'recept', 'recepty', 'receptů') */
export function plural(n, one, few, many) {
  if (n === 1) return one;
  if (n >= 2 && n <= 4) return few;
  return many;
}
