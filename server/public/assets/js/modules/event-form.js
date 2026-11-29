// Přidání události z tabletu. Velké prvky, žádný malý výběr data – jen tlačítka.
// Parametr: event-new/YYYY-MM-DD (předvybraný den).

import { api } from '../api.js';
import { h, button, go, topbar, toast, parseDate, ymd, addDays, czRelativeDay, czDayLong, capitalize } from '../ui.js';

const TIMED_REMINDERS = [
  { label: 'Nepřipomínat', value: null },
  { label: 'Při začátku', value: 0 },
  { label: '30 min předem', value: 30 },
  { label: '1 hodinu předem', value: 60 },
  { label: 'Den předem', value: 1440 },
];
const ALL_DAY_REMINDERS = [
  { label: 'Nepřipomínat', value: null },
  { label: 'Ráno v 8:00', value: 0 },
  { label: 'Den předem v 8:00', value: 1440 },
];

export default {
  render(root, params) {
    const now = new Date();
    const state = {
      date: params[0] && /^\d{4}-\d{2}-\d{2}$/.test(params[0]) ? parseDate(params[0]) : todayDate(),
      allDay: false,
      hour: Math.min(now.getHours() + 1, 23),
      minute: 0,
      remind: 60,
      saving: false,
    };

    const title = h('input', {
      type: 'text',
      class: 'text-input',
      maxlength: 150,
      placeholder: 'Např. Doktor, kadeřnice, návštěva…',
      autocomplete: 'off',
      enterkeyhint: 'done',
      onkeydown: (ev) => { if (ev.key === 'Enter') title.blur(); },
    });

    const dateValue = h('div', { class: 'value' });
    const timeValue = h('div', { class: 'value small' });
    const timeRow = h('div', { class: 'form-row' });
    const allDayChips = h('div', { class: 'chips' });
    const remindChips = h('div', { class: 'chips' });
    const error = h('div', { class: 'form-error', role: 'alert' });

    const shiftDay = (n) => { state.date = addDays(state.date, n); draw(); };
    const shiftHour = (n) => { state.hour = (state.hour + n + 24) % 24; draw(); };
    const shiftMinute = (n) => {
      let m = state.minute + n;
      if (m >= 60) { m -= 60; state.hour = (state.hour + 1) % 24; }
      if (m < 0) { m += 60; state.hour = (state.hour + 23) % 24; }
      state.minute = m;
      draw();
    };

    function draw() {
      const rel = czRelativeDay(state.date);
      dateValue.textContent = ['dnes', 'zítra', 'pozítří'].includes(rel)
        ? `${capitalize(rel)} (${czDayLong(state.date)})` : capitalize(czDayLong(state.date));
      timeValue.textContent = `${state.hour}:${String(state.minute).padStart(2, '0')}`;

      allDayChips.replaceChildren(
        button('V určitý čas', () => { state.allDay = false; state.remind = 60; draw(); }, { cls: state.allDay ? '' : 'selected' }),
        button('Celý den', () => { state.allDay = true; state.remind = 0; draw(); }, { cls: state.allDay ? 'selected' : '' }),
      );

      timeRow.hidden = state.allDay;

      const options = state.allDay ? ALL_DAY_REMINDERS : TIMED_REMINDERS;
      remindChips.replaceChildren(...options.map((o) => button(o.label, () => { state.remind = o.value; draw(); },
        { cls: state.remind === o.value ? 'selected' : '' })));
    }

    timeRow.append(
      h('div', { class: 'label', text: 'V kolik' }),
      h('div', { class: 'stepper' },
        button('−', () => shiftHour(-1), { ariaLabel: 'O hodinu dřív' }),
        timeValue,
        button('+', () => shiftHour(1), { ariaLabel: 'O hodinu později' }),
      ),
      h('div', { class: 'stepper' },
        button('−15', () => shiftMinute(-15), { ariaLabel: 'O čtvrt hodiny dřív' }),
        button('+15', () => shiftMinute(15), { ariaLabel: 'O čtvrt hodiny později' }),
      ),
    );

    async function save() {
      if (state.saving) return;
      error.textContent = '';
      const text = title.value.trim();
      if (!text) {
        error.textContent = 'Napište prosím, co se bude dít.';
        title.focus();
        return;
      }
      state.saving = true;
      saveBtn.disabled = true;
      try {
        await api.post('events', {
          title: text,
          start_date: ymd(state.date),
          all_day: state.allDay ? 1 : 0,
          start_time: state.allDay ? '' : `${state.hour}:${String(state.minute).padStart(2, '0')}`,
          remind_minutes: state.remind === null ? '' : state.remind,
        });
        toast('Uloženo do kalendáře ✓');
        go(`calendar/${ymd(state.date)}`);
      } catch (e) {
        error.textContent = e.message;
        state.saving = false;
        saveBtn.disabled = false;
      }
    }

    const saveBtn = button('Uložit', save, { cls: 'primary', icon: '✓' });

    root.append(
      topbar('Nová událost', { back: { label: 'Kalendář', to: `calendar/${ymd(state.date)}` } }),
      h('section', { class: 'card form' },
        h('div', { class: 'form-row' }, h('div', { class: 'label', text: 'Co' }), title),
        h('div', { class: 'form-row' },
          h('div', { class: 'label', text: 'Kdy' }),
          h('div', { class: 'stepper' },
            button('◀', () => shiftDay(-1), { ariaLabel: 'O den dřív' }),
            dateValue,
            button('▶', () => shiftDay(1), { ariaLabel: 'O den později' }),
          ),
          button('Dnes', () => { state.date = todayDate(); draw(); }, { cls: 'secondary' }),
          button('Zítra', () => { state.date = addDays(todayDate(), 1); draw(); }, { cls: 'secondary' }),
        ),
        h('div', { class: 'form-row' }, h('div', { class: 'label', text: 'Čas' }), allDayChips),
        timeRow,
        h('div', { class: 'form-row' }, h('div', { class: 'label', text: 'Připomenout' }), remindChips),
        error,
        h('div', { class: 'form-actions' },
          button('Zrušit', () => go(`calendar/${ymd(state.date)}`), { cls: 'secondary' }),
          saveBtn,
        ),
      ),
    );
    draw();
  },
};

function todayDate() {
  const d = new Date();
  d.setHours(0, 0, 0, 0);
  return d;
}
