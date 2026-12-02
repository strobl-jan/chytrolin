// Meteoradar ČHMÚ: podkladová mapa + snímky za poslední hodinu (po 5 min).
// Otevře se na posledním měření; šipkami jde dozadu, Přehrát jednou projede hodinu a zastaví na „teď“.
// Mapa je přiblížená na Česko. Obrázky radaru i mapy mají stejnou projekci a výřez, takže se jen překryjí.

import { api } from '../api.js';
import { h, topbar, button, icon, message, setChildren, go } from '../ui.js';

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
    const playBtn = button('', () => toggle(), { icon: 'play', iconSize: 22, ariaLabel: 'Přehrát poslední hodinu' });
    const prevBtn = button('', () => step(-1), { icon: 'chevron-left', iconSize: 22, ariaLabel: 'O 5 minut dřív' });
    const nextBtn = button('', () => step(1), { icon: 'chevron-right', iconSize: 22, ariaLabel: 'O 5 minut později' });
    const bar = h('div', { class: 'radar-bar glass' }, prevBtn, nextBtn, playBtn, timeEl, ticks);
    const dry = typeof data.rain_cz === 'number' && data.rain_cz < 0.003;
    const note = dry ? h('div', { class: 'radar-note glass', text: 'Teď v Česku nikde neprší ani nesněží.' }) : null;
    wrap.append(map, bar, note,
      h('div', { class: 'radar-legend glass' }, 'slabý', h('span', { class: 'scale' }), 'silný déšť'),
      h('div', { class: 'radar-attr', text: data.attribution }));

    // Přiblížit na Česko: výřez ČR vyplní plochu, okolí přečnívá (je oříznuté)
    const cz = data.cz || b;
    const fx = (lon) => (lon - b.west) / (b.east - b.west);
    const fy = (lat) => (mercY(lat) - mercY(b.north)) / (mercY(b.south) - mercY(b.north));
    const r = { x0: fx(cz.west), x1: fx(cz.east), y0: fy(cz.north), y1: fy(cz.south) };
    const fit = () => {
      const W = wrap.clientWidth; const H = wrap.clientHeight;
      const k = Math.min(W / ((r.x1 - r.x0) * MAP_W), (H - 70) / ((r.y1 - r.y0) * MAP_H));
      const mw = MAP_W * k; const mh = MAP_H * k;
      Object.assign(map.style, {
        width: `${mw}px`, height: `${mh}px`, margin: '0',
        left: `${W / 2 - ((r.x0 + r.x1) / 2) * mw}px`,
        top: `${(H - 70) / 2 - ((r.y0 + r.y1) / 2) * mh}px`,
      });
    };
    const ro = new ResizeObserver(fit);
    ro.observe(wrap);

    // Začít na posledním měření, bez animace
    const last = data.frames.length - 1;
    let i = last;
    let playing = false;
    let timer = null;
    const show = () => {
      frameImgs.forEach((img, k) => { img.style.visibility = k === i ? 'visible' : 'hidden'; });
      [...ticks.children].forEach((t, k) => t.classList.toggle('on', k === i));
      const f = data.frames[i];
      const ago = Math.round((Date.now() / 1000 - f.t) / 60);
      setChildren(timeEl, f.time, h('small', { text: i === last ? `poslední měření (před ${ago} min)` : `před ${ago} min` }));
      prevBtn.disabled = i === 0;
      nextBtn.disabled = i === last;
    };
    const setPlaying = (on) => {
      playing = on;
      clearTimeout(timer);
      playBtn.replaceChildren(icon(on ? 'pause' : 'play', { size: 22 }));
      playBtn.setAttribute('aria-label', on ? 'Zastavit' : 'Přehrát poslední hodinu');
    };
    const loop = () => {
      if (i >= last) { setPlaying(false); return; } // jednou projet a zůstat na „teď“
      i++;
      show();
      timer = setTimeout(loop, i === last ? 0 : FRAME_MS);
    };
    function toggle() {
      if (playing) { setPlaying(false); return; }
      setPlaying(true);
      if (i >= last) i = 0;
      show();
      timer = setTimeout(loop, FRAME_MS);
    }
    function step(d) {
      setPlaying(false);
      i = Math.max(0, Math.min(last, i + d));
      show();
    }
    ticks.addEventListener('click', (e) => {
      const k = [...ticks.children].indexOf(e.target);
      if (k >= 0) { setPlaying(false); i = k; show(); }
    });
    setPlaying(false);
    show();
    // Na otevřené obrazovce každých 5 min načíst čerstvá data
    const refresh = setTimeout(() => { if (wrap.isConnected) go('radar'); }, 5 * 60 * 1000);
    return () => { clearTimeout(timer); clearTimeout(refresh); ro.disconnect(); };
  },
};
