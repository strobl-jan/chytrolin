// Počasí: teď, 24 hodin (po 3 h) a 7 dní.

import { api } from '../api.js';
import { h, topbar, weatherIcon, message, capitalize, setChildren, temp } from '../ui.js';

/** '2026-12-01' → '1. 12.' */
const shortDate = (s) => { const [, m, d] = s.split('-').map(Number); return `${d}. ${m}.`; };
const fact = (label, value) => h('div', { class: 'fact' }, h('span', { text: label }), h('span', { text: value }));
const precip = (p) => h('div', { class: 'precip', text: p ? `${p} %` : '' });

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
    const today = w.daily[0];
    const fetched = new Date(w.fetched_at);
    const fetchedText = `${fetched.getHours()}:${String(fetched.getMinutes()).padStart(2, '0')}`;

    const current = h('section', { class: 'card weather-current' },
      h('div', { class: 'eyebrow', text: `Teď · ${w.city}` }),
      weatherIcon(c.icon, c.text),
      h('div', { class: 'temp', text: temp(c.temp) }),
      h('div', { class: 'weather-cond', text: c.text }),
      h('div', { class: 'facts' },
        fact('Pocitově', temp(c.feels)),
        fact('Vítr', `${c.wind} km/h`),
        today?.sunrise ? fact('Východ slunce', today.sunrise) : null,
        today?.sunset ? fact('Západ slunce', today.sunset) : null,
      ),
      h('div', { class: 'weather-source', text: `${w.stale ? 'Starší údaje z' : 'Aktualizováno v'} ${fetchedText}, zdroj Open‑Meteo` }),
    );

    // Každá třetí hodina, aby se 24 h vešlo bez posouvání a písmo zůstalo velké
    const hours = w.hourly.filter((_, i) => i % 3 === 0).slice(0, 8);
    const hourly = h('section', { class: 'card' },
      h('div', { class: 'section-title', text: 'Dalších 24 hodin' }),
      h('div', { class: 'hourly' }, hours.map((x) => h('div', {},
        h('div', { class: 'h', text: `${x.hour}:00` }),
        weatherIcon(x.icon, x.text),
        h('div', { class: 't', text: temp(x.temp) }),
        precip(x.precip_prob),
      ))),
    );

    const daily = h('section', { class: 'card' },
      h('div', { class: 'section-title', text: 'Týden' }),
      h('div', { class: 'daily' }, w.daily.map((d, i) => h('div', {},
        h('div', { class: 'd', text: i === 0 ? 'dnes' : i === 1 ? 'zítra' : d.weekday }),
        h('div', { class: 'date', text: shortDate(d.date) }),
        weatherIcon(d.icon, d.text),
        h('div', { class: 'max', text: temp(d.max) }),
        h('div', { class: 'min', text: temp(d.min) }),
        h('div', { class: 'txt', text: capitalize(d.text) }),
        precip(d.precip_prob),
      ))),
    );

    setChildren(body, current, hourly, daily);
  },
};
