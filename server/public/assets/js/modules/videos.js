// Videa („mini televize“): hledání na YouTube přes náš server (SearXNG, bez klíče)
// a přehrávání v iframe youtube-nocookie.com. Oblíbená videa nastavuje Jan v adminu.

import { api } from '../api.js';
import { h, topbar, button, icon, message, setChildren } from '../ui.js';
import { setKeepAwake } from '../idle.js';
import * as player from '../player.js';

const QUICK = ['Česká muzika', 'Dechovka', 'Pohádky', 'Vaření', 'Příroda', 'Večerníček'];

export default {
  async render(root) {
    const input = h('input', { class: 'text-input', type: 'search', placeholder: 'Co chceš pustit?', enterkeyhint: 'search', autocomplete: 'off' });
    const form = h('form', { class: 'video-tools', onsubmit: (e) => { e.preventDefault(); input.blur(); search(input.value); } },
      h('label', { class: 'search-box' }, icon('search', { size: 22 }), input),
      h('button', { type: 'submit', class: 'btn primary' }, icon('search', { size: 22 }), h('span', { text: 'Hledat' })));
    const quick = h('div', { class: 'quick-row' }, QUICK.map((q) => button(q, () => { input.value = q; search(q); })));
    const body = h('div', { class: 'video-grid' });
    const head = topbar('Videa');
    root.append(head, form, quick, body);

    let lastList = null;

    const cards = (list) => list.map((v) => h('button', { type: 'button', class: 'card video-card', onclick: () => play(v) },
      h('div', { class: 'thumb', style: { backgroundImage: `url("https://i.ytimg.com/vi/${v.id}/mqdefault.jpg")` } }),
      h('div', { class: 'vt', text: v.title }),
      v.channel || v.length ? h('div', { class: 'vc', text: [v.channel, v.length].filter(Boolean).join(' · ') }) : null));

    const search = async (q) => {
      q = (q || '').trim();
      if (!q) return;
      setChildren(body, message('Hledám…'));
      try {
        const res = await api.get('videos', { q });
        lastList = res.results;
        setChildren(body, res.results.length ? cards(res.results) : message('Nic jsem nenašel.'));
      } catch (e) {
        setChildren(body, message(e.message, { error: true }));
      }
    };

    // Přehrávač nahradí mřížku; Zpět vrátí výsledky.
    let playerEl = null;
    const closePlayer = () => {
      if (!playerEl) return;
      playerEl.remove();
      playerEl = null;
      form.hidden = false; quick.hidden = false; body.hidden = false;
      setKeepAwake(false);
      player.setVideo(null);
    };
    const play = (v) => {
      closePlayer();
      const frame = h('iframe', {
        src: `https://www.youtube-nocookie.com/embed/${encodeURIComponent(v.id)}?autoplay=1&rel=0&modestbranding=1&playsinline=1&enablejsapi=1&origin=${encodeURIComponent(location.origin)}`,
        allow: 'autoplay; encrypted-media; picture-in-picture; fullscreen',
        allowfullscreen: true,
        referrerpolicy: 'strict-origin-when-cross-origin',
        title: v.title,
      });
      playerEl = h('div', { class: 'player' },
        h('div', { class: 'player-frame' }, frame),
        h('div', { class: 'quick-row' },
          button('Zpět na výběr', closePlayer, { icon: 'arrow-left' }),
          h('div', { class: 'eyebrow', style: { alignSelf: 'center', color: 'var(--ink)' }, text: v.title })));
      form.hidden = true; quick.hidden = true; body.hidden = true;
      root.append(playerEl);
      setKeepAwake(true); // během videa žádný spořič ani návrat domů
      player.setVideo(v);
    };

    const onStop = () => closePlayer();
    window.addEventListener('chytrolin:stop-video', onStop);
    // Při rozhovoru s Chytrolínem video pozastavit a pak pustit dál (YouTube IFrame API přes postMessage)
    const onDuck = (e) => {
      const frame = playerEl?.querySelector('iframe');
      frame?.contentWindow?.postMessage(JSON.stringify({ event: 'command', func: e.detail ? 'pauseVideo' : 'playVideo', args: [] }), 'https://www.youtube-nocookie.com');
    };
    window.addEventListener('chytrolin:duck', onDuck);

    const pending = player.takePendingVideo();
    if (pending) {
      play(pending);
    } else {
      try {
        const res = await api.get('videos');
        if (!res.search_enabled) { form.hidden = true; quick.hidden = true; }
        lastList = res.favorites.map((f) => ({ id: f.youtube, title: f.title }));
        setChildren(body, lastList.length ? cards(lastList) : message(res.search_enabled ? 'Napiš, co chceš pustit, nebo ťukni na téma.' : 'Videa zatím nejsou nastavená.'));
      } catch (e) {
        setChildren(body, message(e.message, { error: true }));
      }
    }

    return () => {
      window.removeEventListener('chytrolin:stop-video', onStop);
      window.removeEventListener('chytrolin:duck', onDuck);
      closePlayer();
    };
  },
};
