// Kalendář: měsíc vlevo, vybraný den vpravo. Parametr: calendar/YYYY-MM-DD (vybraný den).

import { api } from '../api.js';
import {
  h, button, go, icon, topbar, scrollable, message, parseDate, ymd, addDays,
  MONTHS, WEEKDAYS_SHORT, czDayLong, capitalize, setChildren,
} from '../ui.js';

export default {
  async render(root, params) {
    let selected = params[0] && /^\d{4}-\d{2}-\d{2}$/.test(params[0]) ? parseDate(params[0]) : today();
    let month = new Date(selected.getFullYear(), selected.getMonth(), 1);
    let data = { byDate: {}, holidays: {} };
    const nameCache = {};

    root.append(topbar('Kalendář', {
      extra: [button('Přidat událost', () => go(`event-new/${ymd(selected)}`), { cls: 'primary', icon: 'plus' })],
    }));

    const monthTitle = h('h2');
    const todayBtn = button('Dnes', () => { selected = today(); changeMonth(0, true); });
    const grid = h('div', { class: 'month-grid' });
    const monthBox = h('section', { class: 'card month' },
      h('div', { class: 'month-nav' },
        monthTitle,
        todayBtn,
        button('', () => changeMonth(-1), { icon: 'chevron-left', ariaLabel: 'Předchozí měsíc' }),
        button('', () => changeMonth(1), { icon: 'chevron-right', ariaLabel: 'Další měsíc' }),
      ),
      grid,
    );
    const detail = h('section', { class: 'card day-detail' });
    root.append(h('div', { class: 'calendar-screen' }, monthBox, detail));

    async function changeMonth(delta, toSelected = false) {
      month = toSelected
        ? new Date(selected.getFullYear(), selected.getMonth(), 1)
        : new Date(month.getFullYear(), month.getMonth() + delta, 1);
      if (!toSelected) {
        const t = today();
        selected = t.getMonth() === month.getMonth() && t.getFullYear() === month.getFullYear() ? t : new Date(month);
      }
      await load();
    }

    function gridStart() {
      const offset = (month.getDay() + 6) % 7; // pondělí = 0
      return addDays(month, -offset);
    }

    async function load() {
      monthTitle.textContent = `${capitalize(MONTHS[month.getMonth()])} ${month.getFullYear()}`;
      const t = today();
      todayBtn.disabled = t.getMonth() === month.getMonth() && t.getFullYear() === month.getFullYear() && ymd(selected) === ymd(t);
      drawGrid();
      drawDetail();
      const from = gridStart();
      const to = addDays(from, 41);
      try {
        const res = await api.get('events', { from: ymd(from), to: ymd(to) });
        const byDate = {};
        for (const occ of res.occurrences) {
          // Vícedenní události zobrazit v každém dni, kterým procházejí
          const start = parseDate(occ.start.slice(0, 10));
          const end = occ.end ? parseDate(occ.end.slice(0, 10)) : start;
          for (let d = start; d <= end; d = addDays(d, 1)) {
            (byDate[ymd(d)] ||= []).push(occ);
          }
        }
        data = { byDate, holidays: res.holidays || {} };
      } catch (e) {
        setChildren(detail, message(e.message, { error: true }));
        return;
      }
      drawGrid();
      drawDetail();
    }

    function drawGrid() {
      const cells = WEEKDAYS_SHORT.map((d) => h('div', { class: 'wd', text: d }));
      const start = gridStart();
      const t = ymd(today());
      for (let i = 0; i < 42; i++) {
        const d = addDays(start, i);
        const key = ymd(d);
        const count = (data.byDate[key] || []).length;
        const cls = ['day-cell'];
        if (d.getMonth() !== month.getMonth()) cls.push('other');
        if (key === t) cls.push('today');
        if (key === ymd(selected)) cls.push('selected');
        if (data.holidays[key] || d.getDay() === 0) cls.push('holiday-day');
        cells.push(h('button', {
          type: 'button',
          class: cls.join(' '),
          'aria-label': `${czDayLong(d)}${count ? `, ${count} událostí` : ''}`,
          onclick: () => {
            selected = d;
            if (d.getMonth() !== month.getMonth()) { changeMonth(0, true); return; }
            todayBtn.disabled = ymd(selected) === ymd(today());
            drawGrid();
            drawDetail();
          },
        }, String(d.getDate()), h('span', { class: 'dots' }, Array.from({ length: Math.min(count, 3) }, () => h('i')))));
      }
      setChildren(grid, ...cells);
    }

    async function drawDetail() {
      const key = ymd(selected);
      const events = data.byDate[key] || [];
      const nameLine = h('span');
      const holiday = data.holidays[key];
      setChildren(detail,
        h('h2', { class: 'cap', text: czDayLong(selected) }),
        h('div', { class: 'day-meta' },
          holiday ? h('span', { class: 'holiday-chip', text: holiday }) : null,
          nameLine,
        ),
        events.length === 0
          ? h('div', { class: 'empty', text: 'Na tento den není nic naplánováno.' })
          : scrollable(h('ul', { class: 'day-events' }, events.map((ev) => h('li', {},
            h('div', { class: 'time' },
              ev.recurrence === 'yearly' ? icon('cake', { size: 22 }) : icon('clock', { size: 22 }),
              ev.time_text + (ev.recurrence === 'yearly' ? ' · každý rok' : '')),
            h('div', { class: 'title', text: ev.title }),
            ev.note ? h('div', { class: 'note', text: ev.note }) : null,
          )))),
        h('div', { style: { marginTop: 'auto' } },
          button('Přidat na tento den', () => go(`event-new/${key}`), { icon: 'plus' })),
      );
      try {
        nameCache[key] ||= await api.get('namedays', { date: key });
        const n = nameCache[key];
        if (ymd(selected) === key) nameLine.textContent = n.names ? `Svátek: ${n.names}` : (n.note || '');
      } catch (e) { /* nevadí */ }
    }

    const onChange = () => load();
    window.addEventListener('chytrolin:data-changed', onChange);
    await load();
    return () => window.removeEventListener('chytrolin:data-changed', onChange);
  },
};

function today() {
  const d = new Date();
  d.setHours(0, 0, 0, 0);
  return d;
}
