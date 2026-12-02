// Globální přehrávač „mini televize“: rádio (audio stream) a video (YouTube v iframe v modulu Videa).
// Stav sleduje menu (mini přehrávač) i asistent – při rozhovoru rádio ztlumí, pak vrátí hlasitost.

import { api } from './api.js';

const audio = new Audio();
audio.preload = 'none';
const listeners = new Set();
const LAST_KEY = 'chytrolin.lastStation';

// now = null | {kind: 'radio', station} | {kind: 'video', video}
let now = null;
let loading = false;
let ducked = false;
let error = null;
let stations = null;

function emit() { listeners.forEach((fn) => fn(state())); }

export function state() { return { now, loading, error, paused: now?.kind === 'radio' && audio.paused && !loading }; }
export function onChange(fn) { listeners.add(fn); fn(state()); return () => listeners.delete(fn); }

export async function getStations() {
  if (!stations) stations = (await api.get('radio')).stations || [];
  return stations;
}

function remember(station) { try { localStorage.setItem(LAST_KEY, JSON.stringify(station)); } catch (e) { /* nevadí */ } }
function lastStation() { try { return JSON.parse(localStorage.getItem(LAST_KEY) || 'null'); } catch (e) { return null; } }

/** Pustí stanici. Bez parametru poslední hranou (nebo první v seznamu). */
export async function playRadio(station = null) {
  if (!station) station = lastStation() || (await getStations().catch(() => []))[0];
  if (!station) return;
  stopVideo();
  now = { kind: 'radio', station };
  error = null;
  loading = true;
  remember(station);
  emit();
  audio.src = station.url;
  audio.volume = ducked ? 0.15 : 1;
  try {
    await audio.play();
  } catch (e) {
    if (now?.station === station) { error = 'Stanice teď nehraje.'; now = null; }
  }
  loading = false;
  emit();
}

audio.addEventListener('playing', () => { loading = false; emit(); });
audio.addEventListener('pause', emit);
audio.addEventListener('error', () => {
  if (now?.kind !== 'radio') return;
  error = 'Stanice teď nehraje. Zkus jinou.';
  now = null;
  loading = false;
  emit();
});

export function toggleRadio() {
  if (now?.kind !== 'radio') return playRadio();
  if (audio.paused) {
    // stream po pauze navázat živě, ne z bufferu
    audio.src = now.station.url;
    audio.play().catch(() => {});
  } else {
    audio.pause();
  }
  emit();
}

/** Video si přehrává modul Videa; tady jen evidence, ať mini přehrávač a asistent ví, co hraje. */
export function setVideo(video) {
  if (video) {
    audio.pause();
    audio.removeAttribute('src');
    now = { kind: 'video', video };
  } else if (now?.kind === 'video') {
    now = null;
  }
  emit();
}

function stopVideo() {
  if (now?.kind === 'video') {
    window.dispatchEvent(new CustomEvent('chytrolin:stop-video'));
    now = null;
  }
}

export function stop() {
  stopVideo();
  audio.pause();
  audio.removeAttribute('src');
  audio.load();
  now = null;
  loading = false;
  error = null;
  emit();
}

/** Ztlumit během rozhovoru s Chytrolínem (video se pozastaví přes událost). */
export function duck(on) {
  if (ducked === on) return;
  ducked = on;
  audio.volume = on ? 0.15 : 1;
  window.dispatchEvent(new CustomEvent('chytrolin:duck', { detail: on }));
}

// Video vyžádané hlasem: asistent ho sem uloží a otevře Videa, modul si ho vyzvedne.
let pendingVideo = null;
export function requestVideo(video) { pendingVideo = video; }
export function takePendingVideo() { const v = pendingVideo; pendingVideo = null; return v; }

export function isPlaying() { return Boolean(now) && !(now.kind === 'radio' && audio.paused); }
