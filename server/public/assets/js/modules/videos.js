// Videa („mini televize“):
//  - Naše videa: vlastní videa z Janova OneDrivu – přehrávají se přímo odtud (server dá jen dočasný odkaz),
//    pamatuje si, kde máma skončila,
//  - YouTube: hledání přes náš server (SearXNG, bez klíče) a přehrávání v iframe youtube-nocookie.com.
//    Oblíbená videa nastavuje Jan v adminu.

import { api } from '../api.js';
import { h, topbar, button, icon, message, setChildren } from '../ui.js';
import { setKeepAwake } from '../idle.js';
import * as player from '../player.js';

const QUICK = ['Česká muzika', 'Dechovka', 'Pohádky', 'Vaření', 'Příroda', 'Večerníček'];
const SAVE_EVERY_MS = 15000;

/** 2710 s → „45 min“, 4000 s → „1 h 7 min“ */
function minutes(sec) {
  const m = Math.round(sec / 60);
  return m >= 60 ? `${Math.floor(m / 60)} h ${m % 60} min` : `${Math.max(1, m)} min`;
}
/** 754 → „12:34“, 4000 → „1:06:40“ */
function clock(sec) {
  sec = Math.floor(sec);
  const hh = Math.floor(sec / 3600), mm = Math.floor((sec % 3600) / 60), ss = String(sec % 60).padStart(2, '0');
  return hh ? `${hh}:${String(mm).padStart(2, '0')}:${ss}` : `${mm}:${ss}`;
}

export default {
  async render(root) {
    const input = h('input', { class: 'text-input', type: 'search', placeholder: 'Co chceš pustit?', enterkeyhint: 'search', autocomplete: 'off' });
    const form = h('form', { class: 'video-tools', onsubmit: (e) => { e.preventDefault(); input.blur(); search(input.value); } },
      h('label', { class: 'search-box' }, icon('search', { size: 22 }), input),
      h('button', { type: 'submit', class: 'btn primary' }, icon('search', { size: 22 }), h('span', { text: 'Hledat' })));
    const ownBtn = button('Naše videa', () => showHome(), { cls: 'primary', icon: 'tv', iconSize: 20 });
    ownBtn.hidden = true;
    const quick = h('div', { class: 'quick-row' }, ownBtn, QUICK.map((q) => button(q, () => { input.value = q; search(q); })));
    const body = h('div', { class: 'video-grid' });
    const head = topbar('Videa');
    root.append(head, form, quick, body);

    let library = [];
    let favorites = [];
    let searchEnabled = true;

    const ytCards = (list) => list.map((v) => h('button', { type: 'button', class: 'card video-card', onclick: () => play(v) },
      h('div', { class: 'thumb', style: { backgroundImage: `url("https://i.ytimg.com/vi/${v.id}/mqdefault.jpg")` } }),
      h('div', { class: 'vt', text: v.title }),
      v.channel || v.length ? h('div', { class: 'vc', text: [v.channel, v.length].filter(Boolean).join(' · ') }) : null));

    const ownCards = (list) => list.map((v) => {
      const pct = v.duration && v.position ? Math.min(100, (v.position / v.duration) * 100) : 0;
      return h('button', { type: 'button', class: 'card video-card', onclick: () => play({ local: v.id, title: v.title }) },
        h('div', { class: 'thumb', style: { backgroundImage: `url("/api/library_file.php?id=${v.id}&thumb=1")` } },
          v.duration ? h('span', { class: 'len', text: minutes(v.duration) }) : null,
          pct ? h('i', { class: 'progress', style: { width: `${pct}%` } }) : null),
        h('div', { class: 'vt', text: v.title }),
        h('div', { class: 'vc', text: pct ? `Pokračovat od ${clock(v.position)}` : v.watched ? 'Už viděno' : 'Nové' }));
    });

    const sectionTitle = (text) => h('h2', { class: 'section-title grid-title', text });

    function showHome() {
      input.value = '';
      const parts = [];
      if (library.length) {
        parts.push(sectionTitle('Naše videa'), ...ownCards(library));
        if (favorites.length) parts.push(sectionTitle('Oblíbené z YouTube'));
      }
      parts.push(...ytCards(favorites));
      if (!parts.length) parts.push(message(searchEnabled ? 'Napiš, co chceš pustit, nebo ťukni na téma.' : 'Videa zatím nejsou nastavená.'));
      setChildren(body, ...parts);
      ownBtn.hidden = true;
    }

    const search = async (q) => {
      q = (q || '').trim();
      if (!q) return;
      ownBtn.hidden = !library.length;
      setChildren(body, message('Hledám…'));
      try {
        const res = await api.get('videos', { q });
        setChildren(body, res.results.length ? ytCards(res.results) : message('Nic jsem nenašel.'));
      } catch (e) {
        setChildren(body, message(e.message, { error: true }));
      }
    };

    // Přehrávač nahradí mřížku; Zpět vrátí výběr.
    let playerEl = null;
    let cleanupPlayer = null;
    const closePlayer = () => {
      if (!playerEl) return;
      cleanupPlayer?.();
      cleanupPlayer = null;
      playerEl.remove();
      playerEl = null;
      head.hidden = false; form.hidden = !searchEnabled; quick.hidden = !searchEnabled && ownBtn.hidden; body.hidden = false;
      setKeepAwake(false);
      player.setVideo(null);
    };

    const youtubeFrame = (v) => h('iframe', {
      src: `https://www.youtube-nocookie.com/embed/${encodeURIComponent(v.id)}?autoplay=1&rel=0&modestbranding=1&playsinline=1&enablejsapi=1&origin=${encodeURIComponent(location.origin)}`,
      allow: 'autoplay; encrypted-media; picture-in-picture; fullscreen',
      allowfullscreen: true,
      referrerpolicy: 'strict-origin-when-cross-origin',
      title: v.title,
    });

    // Vlastní video: nativní přehrávač, pokračování od posledního místa, „velký obraz“ přes celý displej
    // (WebView v aplikaci neumí systémový fullscreen, proto vlastní režim).
    const localVideo = (v, controlsRow) => {
      const known = library.find((x) => x.id === v.local);
      let resumeAt = known?.position || 0;
      const video = h('video', {
        src: `/api/library_file.php?id=${v.local}`,
        controls: true, autoplay: true, playsinline: true, preload: 'auto',
        controlsList: 'nofullscreen nodownload noplaybackrate', disablePictureInPicture: true,
      });
      const note = h('div', { class: 'resume-note', hidden: true });
      let lastSaved = 0;
      const save = (ended = false) => {
        if (!video.duration && !ended) return;
        const position = ended ? 0 : Math.floor(video.currentTime);
        if (!ended && Math.abs(position - lastSaved) < 5) return;
        lastSaved = position;
        if (known) { known.position = position; known.watched = true; }
        api.post('library', { id: v.local, position, ended }).catch(() => {});
      };
      video.addEventListener('loadedmetadata', () => {
        if (resumeAt > 10 && resumeAt < video.duration - 30) {
          video.currentTime = Math.max(0, resumeAt - 3);
          setChildren(note, `Pokračuji od ${clock(resumeAt)}`,
            button('Od začátku', () => { video.currentTime = 0; note.hidden = true; }, { iconSize: 18 }));
          note.hidden = false;
          setTimeout(() => { note.hidden = true; }, 8000);
        }
        resumeAt = 0;
      }, { once: true });
      video.addEventListener('pause', () => save());
      video.addEventListener('ended', () => { save(true); toggleBig(false); });
      // Odkaz na OneDrive platí jen omezenou dobu – po chybě si vzít nový a pokračovat od stejného místa
      let retries = 0;
      video.addEventListener('playing', () => { retries = 0; });
      video.addEventListener('error', () => {
        if (retries < 3 && navigator.onLine !== false) {
          retries++;
          const at = video.currentTime;
          const wasPlaying = !video.paused || video.autoplay;
          video.src = `/api/library_file.php?id=${v.local}&r=${Date.now()}`;
          video.addEventListener('loadedmetadata', () => {
            if (at > 0) video.currentTime = at;
            if (wasPlaying) video.play().catch(() => {});
          }, { once: true });
          return;
        }
        setChildren(note, 'Video se nepodařilo načíst. Zkus to prosím za chvíli.');
        note.hidden = false;
      });
      const timer = setInterval(() => { if (!video.paused) save(); }, SAVE_EVERY_MS);

      const bigBtn = button('Velký obraz', () => toggleBig(), { icon: 'expand', iconSize: 20 });
      const shrink = button('Zmenšit', () => toggleBig(false), { cls: 'theater-exit', icon: 'x', iconSize: 22 });
      const toggleBig = (on = !playerEl.classList.contains('theater')) => {
        playerEl.classList.toggle('theater', on);
        document.body.classList.toggle('theater-on', on);
      };
      controlsRow.append(bigBtn);

      // Při rozhovoru s Chytrolínem pozastavit, potom pustit dál
      let resumeAfterDuck = false;
      const onDuck = (e) => {
        if (e.detail) { resumeAfterDuck = !video.paused; video.pause(); } else if (resumeAfterDuck) { resumeAfterDuck = false; video.play().catch(() => {}); }
      };
      window.addEventListener('chytrolin:duck', onDuck);
      cleanupPlayer = () => {
        save();
        clearInterval(timer);
        window.removeEventListener('chytrolin:duck', onDuck);
        document.body.classList.remove('theater-on');
        video.pause();
        video.removeAttribute('src');
        video.load();
      };
      return [video, note, shrink];
    };

    const play = (v) => {
      closePlayer();
      const controlsRow = h('div', { class: 'quick-row' },
        button('Zpět na výběr', closePlayer, { icon: 'arrow-left' }));
      const frame = h('div', { class: 'player-frame' });
      if (v.local) frame.append(...localVideo(v, controlsRow)); else frame.append(youtubeFrame(v));
      controlsRow.append(h('div', { class: 'eyebrow', style: { alignSelf: 'center', color: 'var(--ink)' }, text: v.title }));
      playerEl = h('div', { class: 'player' }, frame, controlsRow);
      head.hidden = Boolean(v.local); form.hidden = true; quick.hidden = true; body.hidden = true;
      root.append(playerEl);
      setKeepAwake(true); // během videa žádný spořič ani návrat domů
      player.setVideo(v);
    };

    const onStop = () => closePlayer();
    window.addEventListener('chytrolin:stop-video', onStop);
    // YouTube: pozastavení při rozhovoru přes IFrame API (postMessage)
    const onDuck = (e) => {
      const frame = playerEl?.querySelector('iframe');
      frame?.contentWindow?.postMessage(JSON.stringify({ event: 'command', func: e.detail ? 'pauseVideo' : 'playVideo', args: [] }), 'https://www.youtube-nocookie.com');
    };
    window.addEventListener('chytrolin:duck', onDuck);

    const pending = player.takePendingVideo();
    const [lib, fav] = await Promise.allSettled([api.get('library'), api.get('videos')]);
    if (lib.status === 'fulfilled') library = lib.value.items;
    if (fav.status === 'fulfilled') {
      searchEnabled = fav.value.search_enabled;
      favorites = fav.value.favorites.map((f) => ({ id: f.youtube, title: f.title }));
    }
    if (!searchEnabled) { form.hidden = true; quick.hidden = true; }
    if (lib.status === 'rejected' && fav.status === 'rejected') setChildren(body, message(fav.reason.message, { error: true }));
    else showHome();
    if (pending) play(pending);

    return () => {
      window.removeEventListener('chytrolin:stop-video', onStop);
      window.removeEventListener('chytrolin:duck', onDuck);
      closePlayer();
    };
  },
};
