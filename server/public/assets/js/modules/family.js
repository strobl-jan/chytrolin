// Rodina: fotky od rodiny (galerie na prohlížení) a zprávy od rodiny (přehrát znovu).
// Fotky jdou přímo z OneDrivu (přes /api/photo.php), zprávy ze serveru.

import { api } from '../api.js';
import { h, topbar, button, icon, message, setChildren, scrollable } from '../ui.js';
import { playMessage, stopMessage } from '../messages.js';
import { openReply } from '../reply.js';

export default {
  async render(root, params) {
    let tab = params[0] === 'zpravy' ? 'zpravy' : 'fotky';
    const photosBtn = button('Fotky', () => show('fotky'), { icon: 'photos' });
    const msgsBtn = button('Zprávy od rodiny', () => show('zpravy'), { icon: 'message' });
    const body = h('div', { class: 'family-body' });
    root.append(topbar('Rodina', { extra: [photosBtn, msgsBtn] }), body);

    let viewer = null;
    function show(t) {
      tab = t;
      stopMessage();
      photosBtn.classList.toggle('primary', t === 'fotky');
      msgsBtn.classList.toggle('primary', t === 'zpravy');
      history.replaceState(null, '', `#family/${t}`);
      return t === 'fotky' ? showPhotos() : showMessages();
    }

    async function showPhotos() {
      setChildren(body, message('Načítám fotky…'));
      let photos;
      try { photos = (await api.get('photos')).photos || []; } catch (e) {
        if (tab === 'fotky') setChildren(body, message(e.message, { error: true }));
        return;
      }
      if (tab !== 'fotky') return;
      if (!photos.length) { setChildren(body, message('Zatím tu nejsou žádné fotky.')); return; }
      const grid = h('div', { class: 'gallery-grid' }, photos.map((p, i) =>
        h('button', { type: 'button', class: 'gallery-item', onclick: () => openViewer(photos, i), 'aria-label': `Fotka ${i + 1}` },
          h('img', { src: p.thumb, alt: '', loading: 'lazy', decoding: 'async' }),
          p.is_new ? h('span', { class: 'badge', text: 'Nová' }) : null,
          p.liked ? h('span', { class: 'gallery-heart', text: '❤' }) : null,
          p.uploader ? h('span', { class: 'gallery-who', text: p.uploader }) : null)));
      setChildren(body, scrollable(grid));
    }

    function openViewer(photos, start) {
      let i = start;
      const img = h('img', { alt: '' });
      const caption = h('div', { class: 'viewer-caption' });
      const like = button('Líbí se mi', () => toggleLike(), { icon: 'heart', iconSize: 28 });
      const toggleLike = async () => {
        const p = photos[i];
        p.liked = !p.liked;
        draw();
        try { await api.post('photos', { id: p.id, like: p.liked }); } catch (e) { p.liked = !p.liked; draw(); }
      };
      const draw = () => {
        const p = photos[i];
        img.src = p.url;
        caption.textContent = [p.uploader, `${i + 1} z ${photos.length}`].filter(Boolean).join(' · ');
        like.classList.toggle('liked', Boolean(p.liked));
        like.querySelector('span').textContent = p.liked ? 'Líbí se mi ❤' : 'Líbí se mi';
        prev.disabled = i === 0;
        next.disabled = i === photos.length - 1;
        // další fotku načíst dopředu, ať listování nečeká
        if (photos[i + 1]) new Image().src = photos[i + 1].url;
      };
      const step = (d) => { const n = i + d; if (n >= 0 && n < photos.length) { i = n; draw(); } };
      const prev = button('Předchozí', () => step(-1), { icon: 'chevron-left', iconSize: 28 });
      const next = button('Další', () => step(1), { icon: 'chevron-right', iconSize: 28 });
      const close = () => { viewer?.remove(); viewer = null; if (tab === 'fotky') showPhotos(); };
      let x0 = null;
      viewer = h('div', { class: 'photo-viewer' },
        h('div', { class: 'viewer-img',
          ontouchstart: (e) => { x0 = e.touches[0].clientX; },
          ontouchend: (e) => {
            if (x0 === null) return;
            const dx = e.changedTouches[0].clientX - x0;
            x0 = null;
            if (Math.abs(dx) > 60) step(dx < 0 ? 1 : -1);
          } }, img),
        h('div', { class: 'viewer-bar' },
          prev, caption, like, next,
          button('Zavřít', close, { cls: 'primary', icon: 'x', iconSize: 28 })));
      root.append(viewer);
      draw();
    }

    async function showMessages() {
      setChildren(body, message('Načítám zprávy…'));
      let list;
      try { list = (await api.get('messages', { recent: 1 })).recent || []; } catch (e) {
        if (tab === 'zpravy') setChildren(body, message(e.message, { error: true }));
        return;
      }
      if (tab !== 'zpravy') return;
      if (!list.length) { setChildren(body, message('Zatím ti nikdo nic neposlal.')); return; }
      const cards = list.map((m) => {
        const btn = button(m.audio ? 'Přehrát' : 'Přečíst', () => playMessage(m.from_mom ? { ...m, from: 'Tvoje odpověď' } : m, btn),
          { cls: m.from_mom ? '' : 'primary', icon: m.audio ? 'play' : 'speaker' });
        const head = m.from_mom
          ? `Tvoje odpověď pro ${m.to || 'rodinu'}`
          : m.audio ? `Hlasová zpráva · ${m.from}` : `Vzkaz · ${m.from}`;
        return h('article', { class: `card family-msg${m.from_mom ? ' mine' : ''}` },
          h('div', { class: 'fm-head' }, icon(m.from_mom ? 'send' : m.audio ? 'mic' : 'message', { size: 28 }),
            h('div', {}, h('div', { class: 'fm-from', text: head }),
              h('div', { class: 'fm-when', text: capitalizeFirst(m.when) }))),
          m.text ? h('p', { class: 'fm-text', text: m.text }) : null,
          h('div', { class: 'fm-actions' }, btn,
            m.from_mom ? null : button('Odpovědět', () => openReply(m, () => showMessages()), { icon: 'send' })));
      });
      setChildren(body, scrollable(h('div', { class: 'family-msgs' }, cards)));
    }

    show(tab);
    return () => { stopMessage(); viewer?.remove(); };
  },
};

function capitalizeFirst(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : s; }
