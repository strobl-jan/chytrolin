// Počasí: teď, 24 hodin (po 2 h) a 7 dní.

import { api } from '../api.js';
import { h, topbar, weatherIcon, message, capitalize, setChildren } from '../ui.js';

/** '2026-12-01' → '1. 12.' */
const shortDate = (s) => { const [, m, d] = s.split('-').map(Number); return `${d}. ${m}.`; };

export default {
  async render(root) {
    root.append(topbar('Počasí'));
    const body = h('div', { class: 'weather-screen' });
    root.append(body);
    body.append(message('Načítám počasí…'));

    let w;
    try {
      w = await api.get('weather');
    } catch (e) {
      setChildren(body, message(e.message, { error: true }));
      return;
    }
    const c = w.current;
    const fetched = new Date(w.fetched_at);

    const current = h('section', { class: 'card weather-current' },
      h('h2', { text: `Teď – ${w.city}` }),
      weatherIcon(c.icon, c.text),
      h('div', { class: 'temp', text: `${c.temp}°` }),
      h('div', { class: 'weather-text', text: c.text }),
      h('div', { class: 'detail', text: `Pocitově ${c.feels}°` }),
      h('div', { class: 'detail', text: `Vítr ${c.wind} km/h` }),
      w.daily[0]?.sunrise ? h('div', { class: 'detail', text: `Východ ${w.daily[0].sunrise}, západ ${w.daily[0].sunset}` }) : null,
      h('div', { class: 'weather-source' },
        w.stale ? 'Starší údaje z ' : 'Aktualizováno ',
        `${fetched.getHours()}:${String(fetched.getMinutes()).padStart(2, '0')}`,
        h('br'), 'Zdroj: Open-Meteo.com'),
    );

    // Každá třetí hodina, aby se 24 h vešlo bez posouvání a písmo zůstalo velké
    const hours = w.hourly.filter((_, i) => i % 3 === 0).slice(0, 8);
    const hourly = h('section', { class: 'card' },
      h('h2', { text: 'Dalších 24 hodin' }),
      h('div', { class: 'hourly' }, hours.map((x) => h('div', {},
        h('div', { class: 'h', text: `${x.hour}:00` }),
        weatherIcon(x.icon, x.text),
        h('div', { class: 't', text: `${x.temp}°` }),
        h('div', { class: 'p', text: x.precip_prob ? `💧${x.precip_prob} %` : '' }),
      ))),
    );

    const daily = h('section', { class: 'card' },
      h('h2', { text: 'Týden' }),
      h('div', { class: 'daily' }, w.daily.map((d, i) => h('div', {},
        h('div', { class: 'd', text: i === 0 ? 'dnes' : i === 1 ? 'zítra' : d.weekday }),
        h('div', { class: 'date', text: shortDate(d.date) }),
        weatherIcon(d.icon, d.text),
        h('div', { class: 'max', text: `${d.max}°` }),
        h('div', { class: 'min', text: `${d.min}°` }),
        h('div', { class: 'txt', text: capitalize(d.text) }),
        h('div', { class: 'p', text: d.precip_prob ? `💧${d.precip_prob} %` : '' }),
      ))),
    );

    setChildren(body, current, hourly, daily);
  },
};
