// Spořič obrazovky: rodinné fotky s prolínáním + hodiny. Bez fotek jen velké hodiny.
// Noční režim: černé pozadí, ztlumené hodiny, žádné fotky. Dotyk spořič zavře.

import { api } from '../api.js';
import { h, czDayLong, hhmm, setChildren } from '../ui.js';
import { markActivity } from '../idle.js';
import { bridge } from '../bridge.js';
import { avatarBus } from '../avatar.js';

const PHOTO_SECONDS = 12;
const PHOTOS_REFRESH_MS = 15 * 60 * 1000;

const el = document.getElementById('screensaver');
const layers = [h('div', { class: 'ss-photo' }), h('div', { class: 'ss-photo' })];
const timeEl = h('div', { class: 'ss-time' });
const dateEl = h('div', { class: 'ss-date' });
const captionEl = h('div', { class: 'ss-caption' });
el.append(...layers, h('div', { class: 'ss-info' }, h('div', { class: 'ss-left' }, timeEl, dateEl), captionEl));

let clockTimer = null;
let photoTimer = null;
let currentMode = null;
let nameText = '';
let photos = [];
let photosLoadedAt = 0;
let photoIndex = 0;
let activeLayer = 0;

function tick() {
  const now = new Date();
  timeEl.textContent = hhmm(now);
  dateEl.textContent = czDayLong(now);
}

async function loadExtras() {
  try {
    const d = await api.get('namedays');
    nameText = d.holiday ? d.holiday : (d.names ? `Svátek má ${d.names}` : (d.note || ''));
  } catch (e) { /* bez internetu – necháme poslední */ }
  if (Date.now() - photosLoadedAt > PHOTOS_REFRESH_MS) {
    try {
      const res = await api.get('photos');
      photos = res.photos || [];
      photosLoadedAt = Date.now();
    } catch (e) { /* fotky nejsou – jen hodiny */ }
  }
}

function showPhoto() {
  if (!photos.length || currentMode !== 'day') {
    el.classList.add('no-photo');
    setChildren(captionEl, nameText ? h('div', { text: nameText }) : null);
    return;
  }
  el.classList.remove('no-photo');
  const p = photos[photoIndex % photos.length];
  photoIndex++;
  const next = layers[1 - activeLayer];
  const img = new Image();
  img.onload = () => {
    next.style.backgroundImage = `url("${p.url}")`;
    next.classList.add('visible');
    layers[activeLayer].classList.remove('visible');
    activeLayer = 1 - activeLayer;
    setChildren(captionEl,
      p.is_new ? h('div', { class: 'new', text: p.uploader ? `Nová fotka · ${p.uploader}` : 'Nová fotka' }) : null,
      !p.is_new && p.uploader ? h('div', { text: `Fotka: ${p.uploader}` }) : null,
      nameText ? h('div', { text: nameText }) : null,
    );
  };
  img.src = p.url;
}

// Zavírat až na „click“ – kdyby se zavřelo už při dotyku, klik by propadl na tlačítko pod spořičem
el.addEventListener('click', (ev) => {
  ev.preventDefault();
  ev.stopPropagation();
  hide();
  markActivity();
});

export async function show(mode = 'day') {
  currentMode = mode;
  el.classList.toggle('night', mode === 'night');
  el.hidden = false;
  bridge.setBrightness(mode === 'night' ? 0.03 : -1); // v noci ztlumit displej
  if (mode === 'night') avatarBus.set('sleeping');
  tick();
  clearInterval(clockTimer);
  clockTimer = setInterval(tick, 10000);
  await loadExtras();
  if (currentMode !== mode) return;
  photoIndex = Math.floor(Math.random() * Math.max(1, photos.length));
  showPhoto();
  clearInterval(photoTimer);
  photoTimer = setInterval(showPhoto, PHOTO_SECONDS * 1000);
}

export function hide() {
  if (currentMode === 'night') { bridge.setBrightness(-1); avatarBus.set('idle'); }
  currentMode = null;
  el.hidden = true;
  clearInterval(clockTimer);
  clearInterval(photoTimer);
  layers.forEach((l) => l.classList.remove('visible'));
}

export function isVisible() { return !el.hidden; }
export function mode() { return currentMode; }
