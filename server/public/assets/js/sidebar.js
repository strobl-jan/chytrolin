// Levé menu: všechny části aplikace + odpočty upozornění + mini přehrávač rádia/videa + Chytrolín (avatar, Mluvit).

import { h, icon, go, hhmm, button, setChildren } from './ui.js';
import { Avatar } from './avatar.js';
import { activate as askAssistant, onStatus } from './assistant.js';
import * as player from './player.js';
import { alertsWidget } from './alerts.js';

export const NAV = [
  { route: 'home', label: 'Domů', icon: 'home' },
  { route: 'calendar', label: 'Kalendář', icon: 'calendar', also: ['event-new'] },
  { route: 'family', label: 'Rodina', icon: 'users' },
  { route: 'shopping', label: 'Nákup', icon: 'list' },
  { route: 'weather', label: 'Počasí', icon: 'weather' },
  { route: 'radar', label: 'Radar', icon: 'radar' },
  { route: 'ideas', label: 'Co uvařit', icon: 'ideas' },
  { route: 'recipes', label: 'Recepty', icon: 'recipes', also: ['recipe', 'cook'] },
  { route: 'news', label: 'Zprávy', icon: 'news' },
  { route: 'radio', label: 'Rádio', icon: 'radio' },
  { route: 'videos', label: 'Videa', icon: 'tv' },
];

export function initSidebar(el, config) {
  const timeEl = h('span', { class: 'brand-time' });
  const items = NAV.map((n) => {
    const b = h('button', { type: 'button', class: 'nav-item', onclick: () => go(n.route) },
      icon(n.icon, { size: 24 }), h('span', { text: n.label }));
    return { ...n, el: b };
  });

  const canvas = h('canvas', { class: 'avatar-canvas', 'aria-hidden': 'true', onclick: () => askAssistant('button') });
  const statusEl = h('div', { class: 'dock-status', role: 'status' });
  const dock = h('div', { class: 'dock' },
    canvas,
    h('div', {}, h('div', { class: 'dock-name', text: config.assistantName }), statusEl),
    button('Mluvit', () => askAssistant('button'), { cls: 'primary', icon: 'mic', iconSize: 22 }),
  );

  const npTitle = h('div', { class: 'np' });
  const toggleBtn = button('', () => player.toggleRadio(), { icon: 'pause', iconSize: 20, ariaLabel: 'Pozastavit' });
  const stopBtn = button('', () => player.stop(), { icon: 'x', iconSize: 20, ariaLabel: 'Vypnout' });
  const mini = h('div', { class: 'mini-player', hidden: true }, npTitle, toggleBtn, stopBtn);

  el.append(
    h('div', { class: 'brand' }, h('span', { class: 'brand-name', text: config.assistantName }), timeEl),
    h('nav', { class: 'nav' }, items.map((i) => i.el)),
    alertsWidget(),
    mini,
    dock,
  );

  new Avatar(canvas);
  onStatus((t) => { statusEl.textContent = t; });

  player.onChange((st) => {
    mini.hidden = !st.now && !st.error;
    if (st.error && !st.now) {
      npTitle.replaceChildren(h('span', { text: st.error }));
      toggleBtn.hidden = true;
      return;
    }
    if (!st.now) return;
    toggleBtn.hidden = st.now.kind !== 'radio';
    const playing = st.now.kind === 'radio' && !st.paused && !st.loading;
    toggleBtn.replaceChildren(icon(st.paused ? 'play' : 'pause', { size: 20 }));
    toggleBtn.setAttribute('aria-label', st.paused ? 'Pustit' : 'Pozastavit');
    const title = st.now.kind === 'radio' ? st.now.station.name : st.now.video.title;
    const sub = st.loading ? 'Ladím…' : st.now.kind === 'radio' ? (st.paused ? 'Pozastaveno' : 'Rádio') : 'Video';
    setChildren(npTitle,
      playing ? h('span', { class: 'eq' }, h('i'), h('i'), h('i')) : null,
      title, h('small', { text: sub }));
  });

  const tick = () => { timeEl.textContent = hhmm(new Date()); };
  tick();
  setInterval(tick, 5000);

  return {
    setActive(route) {
      for (const i of items) i.el.classList.toggle('active', i.route === route || (i.also || []).includes(route));
    },
  };
}
