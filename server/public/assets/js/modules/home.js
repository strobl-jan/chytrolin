// Domovská obrazovka: hodiny, datum, svátek, počasí teď + 3 dny, události dnes a zítra, navigace.

import { api } from '../api.js';
import { h, go, icon, czDayLong, hhmm, weatherIcon, capitalize, setChildren, plural, temp } from '../ui.js';
import { activate as askAssistant, onStatus as assistantStatus } from '../assistant.js';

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
    const clockCard = h('section', { class: 'card home-clock' }, timeEl, dateEl, holidayEl, nextEl, namedayEl);
    let todayEvents = [];

    const weatherCard = h('section', { class: 'card home-weather', role: 'button', 'aria-label': 'Počasí', onclick: () => go('weather') },
      h('div', { class: 'eyebrow', text: 'Počasí' }), h('div', { class: 'empty', text: 'Načítám…' }));
    const eventsCard = h('section', { class: 'card home-events', role: 'button', 'aria-label': 'Kalendář', onclick: () => go('calendar') },
      h('div', { class: 'empty', text: 'Načítám kalendář…' }));

    const tiles = [
      navTile({ label: 'Kalendář', sub: 'Události', iconName: 'calendar', tone: 'blue', onClick: () => go('calendar') }),
      navTile({ label: 'Recepty', sub: 'Krok za krokem', iconName: 'recipes', tone: 'green', onClick: () => go('recipes') }),
      navTile({ label: 'Přidat', sub: 'Novou událost', iconName: 'plus', tone: 'amber', onClick: () => go('event-new') }),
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
  const rel = mins < 60 ? `za ${mins} min` : `za ${Math.floor(mins / 60)} h${mins % 60 ? ` ${mins % 60} min` : ''}`;
  el.hidden = false;
  setChildren(el,
    h('div', { class: 'when', text: `Další v ${next.time_text.split('–')[0]} · ${rel}` }),
    h('div', { class: 'what', text: next.title }),
  );
}
