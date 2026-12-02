// Meteoradar ČHMÚ: podkladová mapa + animace snímků (poslední hodina + předpověď na hodinu).
// Obrázky radaru i mapy jsou ve stejné projekci a výřezu, takže se jen překryjí.

import { api } from '../api.js';
import { h, topbar, button, icon, message, setChildren } from '../ui.js';

const FRAME_MS = 650;
const HOLD_LAST_MS = 1800;
const MAP_W = 1730;  // rozměr složené podkladové mapy (poměr stran výřezu)
const MAP_H = 1170;

const mercY = (lat) => { const s = Math.sin(lat * Math.PI / 180); return 0.5 - Math.log((1 + s) / (1 - s)) / (4 * Math.PI); };

export default {
  async render(root, _params, { config }) {
    const wrap = h('div', { class: 'radar-wrap' });
    root.append(topbar('Radar'), wrap);
    let data;
    try {
      data = await api.get('radar');
    } catch (e) {
      wrap.append(message(e.message, { error: true }));
      return;
    }
    if (!data.frames?.length) {
      wrap.append(message('Radar teď není dostupný. Zkus to prosím za chvíli.'));
      return;
    }

    const dark = document.documentElement.dataset.theme === 'dark';
    const map = h('div', { class: 'radar-map' });
    const base = h('img', { src: data.basemap[dark ? 'dark' : 'light'], alt: '' });
    const frameImgs = data.frames.map((f) => h('img', { class: 'frame', src: f.url, alt: '', style: { visibility: 'hidden' } }));
    map.append(base, ...frameImgs);

    // Domov na mapě (Web Mercator, stejně jako snímky)
    const b = data.bounds;
    if (config.cityLat && config.cityLon) {
      const x = (config.cityLon - b.west) / (b.east - b.west);
      const y = (mercY(config.cityLat) - mercY(b.north)) / (mercY(b.south) - mercY(b.north));
      if (x > 0 && x < 1 && y > 0 && y < 1) {
        map.append(h('div', { class: 'radar-pin', style: { left: `${x * 100}%`, top: `${y * 100}%` } }, h('span', { text: config.cityName })));
      }
    }

    const timeEl = h('div', { class: 'radar-time' });
    const ticks = h('div', { class: 'radar-ticks' }, data.frames.map((f) => h('i', { class: f.forecast ? 'fc' : '' })));
    const playBtn = button('', () => toggle(), { icon: 'pause', iconSize: 22, ariaLabel: 'Pozastavit' });
    const bar = h('div', { class: 'radar-bar glass' },
      playBtn,
      button('', () => step(-1), { icon: 'chevron-left', iconSize: 22, ariaLabel: 'Předchozí' }),
      button('', () => step(1), { icon: 'chevron-right', iconSize: 22, ariaLabel: 'Další' }),
      timeEl, ticks);
    wrap.append(map, bar,
      h('div', { class: 'radar-legend glass' }, 'slabý', h('span', { class: 'scale' }), 'silný déšť'),
      h('div', { class: 'radar-attr', text: data.attribution }));

    // Mapa se vejde celá a zachová poměr stran
    const fit = () => {
      const W = wrap.clientWidth; const H = wrap.clientHeight;
      const k = Math.min(W / MAP_W, H / MAP_H);
      map.style.width = `${MAP_W * k}px`;
      map.style.height = `${MAP_H * k}px`;
    };
    const ro = new ResizeObserver(fit);
    ro.observe(wrap);

    // Začít na posledním skutečném snímku
    let i = data.frames.findLastIndex((f) => !f.forecast);
    if (i < 0) i = 0;
    let playing = true;
    let timer = null;
    const show = () => {
      frameImgs.forEach((img, k) => { img.style.visibility = k === i ? 'visible' : 'hidden'; });
      [...ticks.children].forEach((t, k) => t.classList.toggle('on', k === i));
      const f = data.frames[i];
      const nowIdx = data.frames.findLastIndex((x) => !x.forecast);
      setChildren(timeEl, f.time, h('small', { text: f.forecast ? 'předpověď' : i === nowIdx ? 'poslední měření' : 'měření' }));
    };
    const loop = () => {
      i = (i + 1) % data.frames.length;
      show();
      timer = setTimeout(loop, i === data.frames.length - 1 ? HOLD_LAST_MS : FRAME_MS);
    };
    const toggle = () => {
      playing = !playing;
      clearTimeout(timer);
      playBtn.replaceChildren(icon(playing ? 'pause' : 'play', { size: 22 }));
      if (playing) timer = setTimeout(loop, FRAME_MS);
    };
    const step = (d) => {
      if (playing) toggle();
      i = (i + d + data.frames.length) % data.frames.length;
      show();
    };
    show();
    timer = setTimeout(loop, HOLD_LAST_MS);
    return () => { clearTimeout(timer); ro.disconnect(); };
  },
};
