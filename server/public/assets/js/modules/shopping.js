// Nákupní seznam: společný s rodinou (appka v mobilu). Ťuknutí na položku = koupeno (přeškrtne se).
// Přidat jde napsáním, hlasem přes Chytrolína („přidej na nákup mléko“) nebo z receptu.

import { api } from '../api.js';
import { h, topbar, button, icon, message, setChildren, scrollable, toast } from '../ui.js';
import { speak, stopSpeaking } from '../speech.js';
import { activate as askAssistant } from '../assistant.js';

const POLL_MS = 30000;

export default {
  async render(root) {
    const input = h('input', { class: 'text-input', type: 'text', placeholder: 'Co koupit? (např. mléko)', enterkeyhint: 'done', autocomplete: 'off', maxlength: 120 });
    const form = h('form', { class: 'shop-add', onsubmit: (e) => { e.preventDefault(); add(); } },
      input, h('button', { type: 'submit', class: 'btn primary' }, icon('plus', { size: 22 }), h('span', { text: 'Přidat' })));
    const readBtn = button('Přečíst', () => read(), { icon: 'speaker' });
    const voiceBtn = button('Říct', () => askAssistant('button'), { icon: 'mic' });
    const list = h('div', { class: 'shop-list' });
    const clearBtn = button('Smazat koupené', () => send({ clear_done: true }), { icon: 'trash' });
    const foot = h('div', { class: 'shop-foot' }, h('div', { class: 'muted', text: 'Seznam vidí i rodina v mobilu. Ťukni na věc, až ji koupíš.' }), clearBtn);
    root.append(topbar('Nákupní seznam', { extra: [voiceBtn, readBtn] }), form, list, foot);
    setChildren(list, message('Načítám…'));

    let items = [];
    const draw = () => {
      const open = items.filter((i) => !i.done);
      const done = items.filter((i) => i.done);
      clearBtn.hidden = !done.length;
      readBtn.disabled = !open.length;
      if (!items.length) { setChildren(list, message('Seznam je prázdný.')); return; }
      const row = (i) => h('button', { type: 'button', class: `shop-item${i.done ? ' done' : ''}`, onclick: () => send({ id: i.id, done: !i.done }) },
        h('span', { class: 'shop-check' }, i.done ? icon('check', { size: 26 }) : null),
        h('span', { class: 'shop-text', text: i.text }),
        i.added_by ? h('span', { class: 'shop-who', text: i.added_by }) : null);
      setChildren(list, scrollable(h('div', { class: 'shop-rows' },
        open.map(row),
        done.length ? h('div', { class: 'shop-sep', text: 'Koupeno' }) : null,
        done.map(row))));
    };

    async function load() {
      try { items = (await api.get('shopping')).items; draw(); } catch (e) { if (!items.length) setChildren(list, message(e.message, { error: true })); }
    }
    async function send(body) {
      try { items = (await api.post('shopping', body)).items; draw(); } catch (e) { toast(e.message); }
    }
    function add() {
      const text = input.value.trim();
      if (!text) { input.focus(); return; }
      input.value = '';
      input.blur();
      send({ add: [text] });
    }
    function read() {
      const open = items.filter((i) => !i.done).map((i) => i.text);
      speak(open.length ? `Na nákupu máš: ${open.join(', ')}.` : 'Nákupní seznam je prázdný.');
    }

    await load();
    const timer = setInterval(load, POLL_MS);
    const onChange = () => load();
    window.addEventListener('chytrolin:shopping', onChange);
    return () => { clearInterval(timer); window.removeEventListener('chytrolin:shopping', onChange); stopSpeaking(); };
  },
};
