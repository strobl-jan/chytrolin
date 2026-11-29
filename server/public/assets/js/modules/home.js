// Domovská obrazovka: hodiny, datum, svátek, počasí teď + 3 dny, události dnes a zítra, navigace.

import { api } from '../api.js';
import { h, go, icon, czDayLong, hhmm, weatherIcon, capitalize, setChildren, plural, temp } from '../ui.js';
import { activate as askAssistant, onStatus as assistantStatus } from '../assistant.js';
import * as saver from './screensaver.js';

const showPhotos = () => saver.show('day');
const PHOTO_MS = 9000;

const REFRESH_MS = 5 * 60 * 1000;
const MAX_EVENTS_PER_DAY = 3;

/** Dlaždice navigace. Další moduly (zprávy, asistent) přidávají své položky přes extraTiles. */
export const extraTiles = [];

function navTile({ label, sub, iconName, tone, onClick, primary = false }) {
  return h('button', { type: 'button', class: `nav-tile tone-${tone}${primary ? ' primary' : ''}`, onclick: onClick },
    h('span', { class: 'bubble' }, icon(iconName, { size: 34 })),
    h('span', {}, h('div', { class: 'label', text: label }), h('div', { class: 'sub', text: sub || '' })),
  );
}

export default {
  async render(root) {
    const timeEl = h('div', { class: 'clock-time' });
    const dateEl = h('div', { class: 'clock-date' });
    const holidayEl = h('div', { class: 'holiday-chip', hidden: true });
    const namedayEl = h('div', { class: 'nameday' });
    const nextEl = h('div', { class: 'next-up', hidden: true });
    const photoFrame = h('div', { class: 'photo-frame', hidden: true, role: 'button', 'aria-label': 'Fotky', onclick: () => showPhotos() });
    const photoCaption = h('div', { class: 'photo-caption' });
    const clockCard = h('section', { class: 'card home-clock' }, timeEl, dateEl, holidayEl, nextEl, photoFrame, namedayEl);
    let todayEvents = [];

    const weatherCard = h('section', { class: 'card home-weather', role: 'button', 'aria-label': 'Počasí', onclick: () => go('weather') },
      h('div', { class: 'eyebrow', text: 'Počasí' }), h('div', { class: 'empty', text: 'Načítám…' }));
    const eventsCard = h('section', { class: 'card home-events', role: 'button', 'aria-label': 'Kalendář', onclick: () => go('calendar') },
      h('div', { class: 'empty', text: 'Načítám kalendář…' }));

    const tiles = [
      navTile({ label: 'Kalendář', sub: 'Události', iconName: 'calendar', tone: 'blue', onClick: () => go('calendar') }),
      navTile({ label: 'Recepty', sub: 'Krok za krokem', iconName: 'recipes', tone: 'green', onClick: () => go('recipes') }),
      navTile({ label: 'Zprávy', sub: 'ČT24, iROZHLAS', iconName: 'news', tone: 'red', onClick: () => go('news') }),
      ...extraTiles.map((t) => navTile(t)),
    ];
    const talk = navTile({ label: 'Mluvit', sub: '', iconName: 'mic', tone: 'green', primary: true, onClick: () => askAssistant('button') });
    tiles.push(talk);
    const unStatus = assistantStatus((text) => { talk.querySelector('.sub').textContent = text; });
    const nav = h('nav', { class: 'home-nav' }, tiles);
    nav.style.setProperty('--nav-cols', String(tiles.length));

    root.append(h('div', { class: 'home' }, clockCard, weatherCard, eventsCard, nav));

    let lastDate = null;
    const tick = () => {
      const now = new Date();
      timeEl.textContent = hhmm(now);
      dateEl.textContent = czDayLong(now);
      const today = now.toDateString();
      if (lastDate && lastDate !== today) load(); // po půlnoci načíst nový den
      lastDate = today;
      if (now.getSeconds() === 0) renderNext(todayEvents, nextEl);
    };

    const load = async () => {
      try {
        const data = await api.get('home');
        renderDay(data, holidayEl, namedayEl);
        renderWeather(data.weather, weatherCard);
        renderEvents(data.events, eventsCard);
        todayEvents = data.events.today;
        renderNext(todayEvents, nextEl);
      } catch (e) {
        if (!eventsCard.querySelector('.event-list, .agenda-head')) {
          setChildren(eventsCard, h('div', { class: 'empty', text: e.message }));
        }
      }
    };

    const slides = startPhotoFrame(photoFrame, photoCaption, nextEl);
    tick();
    load();
    const clockTimer = setInterval(tick, 1000);
    const refreshTimer = setInterval(load, REFRESH_MS);
    window.addEventListener('chytrolin:data-changed', load);
    return () => {
      clearInterval(clockTimer);
      clearInterval(refreshTimer);
      window.removeEventListener('chytrolin:data-changed', load);
      unStatus();
      slides.stop();
    };
  },
};

function renderDay(data, holidayEl, namedayEl) {
  holidayEl.textContent = data.today.holiday || '';
  holidayEl.hidden = !data.today.holiday;
  const today = data.today.names || data.today.note || '—';
  const tomorrow = data.tomorrow.names || data.tomorrow.note || '';
  setChildren(namedayEl,
    h('div', { class: 'eyebrow', text: data.today.names ? 'Svátek má' : 'Dnes je' }),
    h('div', { class: 'names', text: today }),
    tomorrow ? h('div', { class: 'tomorrow' }, 'Zítra ', h('b', { text: tomorrow })) : null,
  );
}

function renderWeather(w, card) {
  if (!w || !w.current) {
    setChildren(card, h('div', { class: 'eyebrow', text: 'Počasí' }), h('div', { class: 'empty', text: 'Předpověď teď není k dispozici.' }));
    return;
  }
  const c = w.current;
  const dayLabel = (d, i) => (i === 0 ? 'Dnes' : i === 1 ? 'Zítra' : capitalize(d.weekday));
  setChildren(card,
    h('div', { class: 'card-head' },
      h('div', { class: 'eyebrow', text: w.city }),
      h('span', { class: 'card-link' }, 'Týden', icon('chevron-right', { size: 24 })),
    ),
    h('div', { class: 'weather-now' },
      weatherIcon(c.icon, c.text),
      h('div', { class: 'temp', text: temp(c.temp) }),
    ),
    h('div', { class: 'weather-cond', text: c.text }),
    h('div', { class: 'weather-feels', text: `Pocitově ${temp(c.feels)}` }),
    h('div', { class: 'weather-days' },
      w.daily.map((d, i) => h('div', { class: 'weather-day' },
        h('div', { class: 'day', text: dayLabel(d, i) }),
        weatherIcon(d.icon, d.text),
        h('div', { class: 'minmax' }, h('b', { text: temp(d.max) }), `  ${temp(d.min)}`),
      )),
    ),
  );
}

function renderEvents(events, card) {
  const block = (title, list) => {
    const shown = list.slice(0, MAX_EVENTS_PER_DAY);
    return [
      h('div', { class: 'agenda-head' },
        h('div', { class: 'section-title', text: title }),
        list.length ? h('div', { class: 'count', text: `${list.length} ${plural(list.length, 'událost', 'události', 'událostí')}` }) : null,
      ),
      list.length === 0
        ? h('div', { class: 'empty', text: 'Nic naplánováno' })
        : h('ul', { class: 'event-list' }, shown.map((ev) => h('li', { class: 'event-item' },
          ev.all_day
            ? h('span', { class: 'time allday', text: 'celý den' })
            : h('span', { class: 'time', text: ev.time_text.split('–')[0] }),
          h('span', { class: 'title', text: ev.title }),
        ))),
      list.length > shown.length ? h('div', { class: 'event-more', text: `a další ${list.length - shown.length} v kalendáři` }) : null,
    ];
  };
  setChildren(card, ...block('Dnes', events.today), ...block('Zítra', events.tomorrow));
}

/** Nejbližší dnešní událost s časem a odpočtem („za 2 h 15 min“). */
function renderNext(events, el) {
  const now = new Date();
  const next = events
    .filter((e) => !e.all_day)
    .map((e) => ({ ...e, at: new Date(e.start) }))
    .find((e) => e.at > now);
  if (!next) { el.hidden = true; return; }
  const mins = Math.round((next.at - now) / 60000);
  const rel = mins < 60 ? ` · za ${mins} min` : mins < 180 ? ` · za ${Math.floor(mins / 60)} h${mins % 60 ? ` ${mins % 60} min` : ''}` : '';
  el.hidden = false;
  setChildren(el,
    h('div', { class: 'when', text: `Další v ${next.time_text.split('–')[0]}${rel}` }),
    h('div', { class: 'what', text: next.title }),
  );
}

/** Dlaždice s rodinnými fotkami (prolínání). Bez fotek zůstane skrytá a místo ní je „Další událost“. */
function startPhotoFrame(frame, caption, nextEl) {
  const layers = [h('div', { class: 'pf-layer' }), h('div', { class: 'pf-layer' })];
  frame.append(...layers, caption);
  let photos = [];
  let i = 0;
  let active = 0;
  let timer = null;
  let stopped = false;

  const step = () => {
    if (!photos.length) return;
    const p = photos[i++ % photos.length];
    const img = new Image();
    img.onload = () => {
      if (stopped) return;
      const next = layers[1 - active];
      next.style.backgroundImage = `url("${p.thumb}")`;
      next.classList.add('visible');
      layers[active].classList.remove('visible');
      active = 1 - active;
      caption.textContent = p.is_new ? `Nová fotka od ${p.uploader || 'rodiny'}` : '';
      caption.hidden = !p.is_new;
    };
    img.src = p.thumb;
  };

  api.get('photos').then((res) => {
    photos = res.photos || [];
    if (stopped || !photos.length) return;
    // Nové fotky (24 h) první
    photos.sort((a, b) => Number(b.is_new) - Number(a.is_new));
    frame.hidden = false;
    nextEl.classList.add('compact');
    step();
    timer = setInterval(step, PHOTO_MS);
  }).catch(() => {});

  return { stop() { stopped = true; clearInterval(timer); } };
}
