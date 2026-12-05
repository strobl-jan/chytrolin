// Domovská obrazovka v3 – skleněné karty na pozadí:
//   nahoře čas + svátek | počasí | dnes a zítra v kalendáři
//   dole nápad, co uvařit | velký rámeček s rodinnými fotkami
// Chytrolín a navigace jsou v levém menu.

import { api } from '../api.js';
import { h, go, icon, czDayLong, hhmm, weatherIcon, capitalize, setChildren, plural, temp, button } from '../ui.js';
import { speak } from '../speech.js';
import * as saver from './screensaver.js';
import { openTimerDialog } from '../alerts.js';

const REFRESH_MS = 5 * 60 * 1000;
const PHOTO_MS = 20000;
const IDEA_CHIPS = [['kuřecí', 'Kuřecí'], ['bez masa', 'Bez masa'], ['rychlé', 'Rychlovka'], ['polévka', 'Polévka']];

export default {
  async render(root, _params, { config }) {
    const timeEl = h('div', { class: 'clock-time' });
    const dateEl = h('div', { class: 'clock-date' });
    const namesEl = h('div', { class: 'clock-names' });
    const holidayEl = h('div', { class: 'holiday-chip', hidden: true });
    const clock = h('section', { class: 'card clock-card' }, timeEl, dateEl, holidayEl, namesEl,
      button('Minutka', () => openTimerDialog(), { cls: 'timer-btn', icon: 'timer', iconSize: 20 }));

    const weatherCard = h('section', { class: 'card home-weather', role: 'button', 'aria-label': 'Počasí na týden', onclick: () => go('weather') },
      h('div', { class: 'eyebrow', text: config.cityName || 'Počasí' }), h('div', { class: 'empty', text: 'Načítám…' }));

    const eventsCard = h('section', { class: 'card home-events', role: 'button', 'aria-label': 'Kalendář', onclick: () => go('calendar') },
      h('div', { class: 'empty', text: 'Načítám kalendář…' }));

    const ideaTitle = h('div', { class: 'idea-title', text: '…' });
    const ideaNote = h('div', { class: 'idea-note' });
    const ideaCard = h('section', { class: 'card home-idea' },
      h('div', { class: 'card-head' },
        h('div', { class: 'eyebrow', text: 'Co dnes uvařit?' }),
        h('button', { type: 'button', class: 'card-link btn quiet', style: { minHeight: '36px', padding: '0 4px' }, onclick: () => nextIdea() },
          icon('shuffle', { size: 18 }), 'Jiný')),
      ideaTitle, ideaNote,
      h('div', { class: 'idea-chips' },
        IDEA_CHIPS.map(([tag, label]) => button(label, () => go(`ideas/${tag}`))),
        button('Všechny nápady', () => go('ideas'), { cls: 'quiet' })),
    );

    const photoFrame = h('div', { class: 'photo-frame', role: 'button', 'aria-label': 'Rodinné fotky přes celou obrazovku', onclick: () => saver.show('day') });

    // Zajímavost dne přes horní okraj fotek – ťuknutí ji přečte nahlas
    const factText = h('div', { class: 'fact-text' });
    const factLabel = h('div', { class: 'fact-label' });
    const factBox = h('div', { class: 'fact-strip', hidden: true, role: 'button', 'aria-label': 'Přečíst zajímavost dne',
      onclick: (e) => { e.stopPropagation(); if (factText.textContent) speak(factText.textContent); } },
      icon('sparkle', { size: 24 }), h('div', { class: 'fact-body' }, factLabel, factText), icon('speaker', { size: 24 }));
    photoFrame.append(factBox);

    root.append(h('div', { class: 'home' }, clock, weatherCard, eventsCard, ideaCard, photoFrame));

    const slides = startPhotoFrame(photoFrame);

    let ideas = [];
    const nextIdea = async () => {
      if (!ideas.length) {
        try { ideas = (await api.get('ideas', { limit: 12 })).ideas || []; } catch (e) { ideas = []; }
      }
      const i = ideas.shift();
      ideaTitle.textContent = i ? i.title : 'Nápady se teď nenačetly.';
      ideaNote.textContent = i ? (i.note || '') : '';
    };
    nextIdea();

    let lastDate = null;
    let todayEvents = [];
    let tomorrowEvents = [];
    const tick = () => {
      const now = new Date();
      timeEl.textContent = hhmm(now);
      dateEl.textContent = czDayLong(now);
      const day = now.toDateString();
      if (lastDate && lastDate !== day) load(); // po půlnoci nový den
      lastDate = day;
      if (now.getSeconds() === 0) renderEvents(todayEvents, tomorrowEvents, eventsCard);
    };

    const load = async () => {
      try {
        const data = await api.get('home');
        renderDay(data, namesEl, holidayEl);
        renderWeather(data.weather, weatherCard);
        factBox.hidden = !data.fact;
        if (data.fact) { factLabel.textContent = `Zajímavost dne · ${data.fact.category_label}`; factText.textContent = data.fact.text; }
        todayEvents = data.events.today;
        tomorrowEvents = data.events.tomorrow;
        renderEvents(todayEvents, tomorrowEvents, eventsCard);
      } catch (e) {
        if (!eventsCard.querySelector('.agenda')) setChildren(eventsCard, h('div', { class: 'empty', text: e.message }));
      }
    };

    tick();
    load();
    const clockTimer = setInterval(tick, 1000);
    const refreshTimer = setInterval(load, REFRESH_MS);
    window.addEventListener('chytrolin:data-changed', load);
    return () => {
      clearInterval(clockTimer);
      clearInterval(refreshTimer);
      window.removeEventListener('chytrolin:data-changed', load);
      slides.stop();
    };
  },
};

function renderDay(data, namesEl, holidayEl) {
  holidayEl.textContent = data.today.holiday || '';
  holidayEl.hidden = !data.today.holiday;
  const today = data.today.names || data.today.note || '';
  const tomorrow = data.tomorrow.names || data.tomorrow.note || '';
  setChildren(namesEl,
    today ? [data.today.names ? 'Svátek ' : '', h('b', { text: today })] : null,
    tomorrow ? [today ? ' · zítra ' : 'Zítra ', tomorrow] : null,
  );
}

function renderWeather(w, card) {
  if (!w || !w.current) {
    setChildren(card, h('div', { class: 'eyebrow', text: 'Počasí' }), h('div', { class: 'empty', text: 'Počasí se teď nepodařilo načíst.' }));
    return;
  }
  const c = w.current;
  const dayLabel = (d, i) => (i === 0 ? 'Dnes' : i === 1 ? 'Zítra' : capitalize(d.weekday));
  setChildren(card,
    h('div', { class: 'card-head' },
      h('div', { class: 'eyebrow', text: w.city }),
      h('span', { class: 'card-link' }, 'Týden', icon('chevron-right', { size: 18 }))),
    h('div', { class: 'wx-now' }, weatherIcon(c.icon, c.text, 56), h('div', { class: 'temp', text: temp(c.temp) })),
    h('div', { class: 'wx-cond' }, c.text, h('span', { class: 'wx-feels', text: ` · pocitově ${temp(c.feels)}` })),
    h('div', { class: 'wx-days' }, w.daily.map((d, i) => h('div', { class: 'wx-day' },
      h('span', { class: 'd', text: dayLabel(d, i) }),
      weatherIcon(d.icon, d.text, 26),
      h('span', { class: 'mm' }, h('b', { text: temp(d.max) }), `  ${temp(d.min)}`),
    ))),
  );
}

/** Události dnes a zítra; nejbližší budoucí dnešní událost je zvýrazněná (barva Chytrolína). */
function renderEvents(today, tomorrow, card) {
  const now = new Date();
  const next = today.find((e) => !e.all_day && new Date(e.start) > now);
  const block = (title, list, max) => {
    const shown = list.slice(0, max);
    return h('div', { class: 'agenda' },
      h('div', { class: 'agenda-head' },
        h('div', { class: 'section-title', text: title }),
        h('div', { class: 'count', text: list.length ? `${list.length} ${plural(list.length, 'událost', 'události', 'událostí')}` : '' })),
      list.length === 0
        ? h('div', { class: 'empty', text: 'Nic naplánováno' })
        : h('ul', { class: 'event-list' }, shown.map((ev) => h('li', { class: `event-item${ev === next ? ' next' : ''}` },
          ev.all_day ? h('span', { class: 'time allday', text: 'celý den' }) : h('span', { class: 'time', text: ev.time_text.split('–')[0] }),
          h('span', { class: 'title', text: ev.title })))),
    );
  };
  // Místo je na 4 řádky: dnešku dáme přednost, zítřek dostane zbytek (min. 1)
  const todayMax = Math.min(3, Math.max(1, today.length));
  setChildren(card, block('Dnes', today, todayMax), block('Zítra', tomorrow, Math.max(1, 3 - todayMax)));
}

/** Velký rámeček s rodinnými fotkami (prolínání). Nové fotky (24 h) jdou první. */
function startPhotoFrame(frame) {
  const layers = [h('div', { class: 'pf-layer' }), h('div', { class: 'pf-layer' })];
  const caption = h('div', { class: 'photo-caption', hidden: true });
  const empty = h('div', { class: 'photo-empty' }, icon('photos', { size: 40 }),
    h('div', { text: 'Tady se objeví rodinné fotky ze sdílené složky.' }));
  frame.append(...layers, caption, empty);
  let photos = [];
  let i = 0;
  let active = 0;
  let timer = null;
  let stopped = false;

  const step = () => {
    if (!photos.length || stopped) return;
    const p = photos[i++ % photos.length];
    const img = new Image();
    img.onload = () => {
      if (stopped) return;
      const next = layers[1 - active];
      // Fotky na šířku vyplní rámeček, na výšku se ukážou celé
      next.classList.toggle('cover', img.naturalWidth >= img.naturalHeight);
      next.style.backgroundImage = `url("${p.url}")`;
      next.classList.add('visible');
      layers[active].classList.remove('visible');
      active = 1 - active;
      caption.textContent = p.is_new ? (p.uploader ? `Nová fotka · ${p.uploader}` : 'Nová fotka') : '';
      caption.hidden = !p.is_new;
    };
    img.src = p.url;
  };

  api.get('photos').then((res) => {
    photos = (res.photos || []).sort((a, b) => Number(b.is_new) - Number(a.is_new));
    if (stopped || !photos.length) return;
    empty.hidden = true;
    step();
    timer = setInterval(step, PHOTO_MS);
  }).catch(() => {});

  return { stop() { stopped = true; clearInterval(timer); } };
}
