// Domovská obrazovka: hodiny, datum, svátek, počasí teď + 3 dny, události dnes a zítra, dlaždice.

import { api } from '../api.js';
import { h, button, go, czDayLong, hhmm, weatherIcon, capitalize } from '../ui.js';

const REFRESH_MS = 5 * 60 * 1000;
const MAX_EVENTS_PER_DAY = 3;

export default {
  async render(root) {
    const timeEl = h('div', { class: 'clock-time' });
    const dateEl = h('div', { class: 'clock-date' });
    const holidayEl = h('div', { class: 'holiday' });
    const namedayEl = h('div', { class: 'nameday' });
    const clockCard = h('section', { class: 'card home-clock' }, timeEl, dateEl, holidayEl, namedayEl);

    const weatherCard = h('section', { class: 'card home-weather', role: 'button', onclick: () => go('weather') },
      h('div', { class: 'muted', text: 'Načítám počasí…' }));
    const eventsCard = h('section', { class: 'card home-events', role: 'button', onclick: () => go('calendar') },
      h('div', { class: 'muted', text: 'Načítám kalendář…' }));

    const tiles = h('nav', { class: 'home-tiles' },
      button('Počasí', () => go('weather'), { cls: 'tile', icon: '☀️' }),
      button('Kalendář', () => go('calendar'), { cls: 'tile', icon: '📅' }),
      button('Recepty', () => go('recipes'), { cls: 'tile', icon: '🍲' }),
      button('Přidat událost', () => go('event-new'), { cls: 'tile', icon: '➕' }),
    );

    root.append(h('div', { class: 'home' }, clockCard, weatherCard, eventsCard, tiles));

    let lastDate = null;
    const tick = () => {
      const now = new Date();
      timeEl.textContent = hhmm(now);
      dateEl.textContent = czDayLong(now);
      const today = now.toDateString();
      if (lastDate && lastDate !== today) load(); // po půlnoci načíst nový den
      lastDate = today;
    };

    const load = async () => {
      try {
        const data = await api.get('home');
        renderDay(data, holidayEl, namedayEl);
        renderWeather(data.weather, weatherCard);
        renderEvents(data.events, eventsCard);
      } catch (e) {
        if (!eventsCard.querySelector('.event-list')) {
          eventsCard.replaceChildren(h('div', { class: 'muted', text: e.message }));
        }
      }
    };

    tick();
    load();
    const clockTimer = setInterval(tick, 1000);
    const refreshTimer = setInterval(load, REFRESH_MS);
    return () => { clearInterval(clockTimer); clearInterval(refreshTimer); };
  },
};

function renderDay(data, holidayEl, namedayEl) {
  holidayEl.textContent = data.today.holiday || '';
  holidayEl.hidden = !data.today.holiday;
  const todayText = data.today.names || data.today.note || '';
  const tomorrowText = data.tomorrow.names || data.tomorrow.note || '';
  namedayEl.replaceChildren(
    h('div', { class: 'label', text: 'Dnes má svátek' }),
    h('div', { class: 'names', text: todayText || '—' }),
    tomorrowText ? h('div', { class: 'tomorrow' }, h('span', { class: 'muted', text: 'Zítra: ' }), tomorrowText) : null,
  );
}

function renderWeather(w, card) {
  if (!w || !w.current) {
    card.replaceChildren(h('h2', { text: 'Počasí' }), h('div', { class: 'muted', text: 'Počasí teď není k dispozici.' }));
    return;
  }
  const c = w.current;
  const dayLabel = (d, i) => (i === 0 ? 'Dnes' : i === 1 ? 'Zítra' : capitalize(d.weekday));
  card.replaceChildren(
    h('div', { class: 'weather-now' },
      weatherIcon(c.icon, c.text),
      h('div', { class: 'temp', text: `${c.temp}°` }),
    ),
    h('div', { class: 'weather-text', text: c.text }),
    h('div', { class: 'muted', text: `Pocitově ${c.feels}°, ${w.city}` }),
    h('div', { class: 'weather-days' },
      w.daily.map((d, i) => h('div', { class: 'weather-day' },
        h('div', { class: 'day', text: dayLabel(d, i) }),
        weatherIcon(d.icon, d.text),
        h('div', { class: 'minmax' }, h('b', { text: `${d.max}°` }), ` / ${d.min}°`),
      )),
    ),
  );
}

function renderEvents(events, card) {
  const block = (title, list) => {
    const shown = list.slice(0, MAX_EVENTS_PER_DAY);
    return [
      h('h2', { text: title }),
      list.length === 0
        ? h('div', { class: 'event-empty', text: 'Nic naplánováno' })
        : h('ul', { class: 'event-list' }, shown.map((ev) => h('li', { class: 'event-item' },
          h('span', { class: 'time', text: ev.all_day ? 'celý den' : ev.time_text.split('–')[0] }),
          h('span', { class: 'title', text: ev.title }),
        ))),
      list.length > shown.length ? h('div', { class: 'event-more', text: `a další ${list.length - shown.length} v kalendáři` }) : null,
    ];
  };
  card.replaceChildren(...block('Dnes', events.today), ...block('Zítra', events.tomorrow));
}
