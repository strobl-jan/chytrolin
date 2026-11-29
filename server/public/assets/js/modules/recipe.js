// Detail receptu: suroviny vlevo, postup vpravo, tlačítko „Začít vařit“.

import { api } from '../api.js';
import { h, button, go, icon, topbar, scrollable, message } from '../ui.js';
import { speak, stopSpeaking } from '../speech.js';

const cache = new Map(); // sdílené s vařicím režimem

export async function loadRecipe(id, fresh = false) {
  if (fresh || !cache.has(id)) cache.set(id, await api.get('recipes', { id }));
  return cache.get(id);
}

export default {
  async render(root, params) {
    const id = Number(params[0]);
    root.append(topbar('Recept', { back: { label: 'Recepty', to: 'recipes' } }));
    let r;
    try {
      r = await loadRecipe(id, true);
    } catch (e) {
      root.append(message(e.message, { error: true }));
      return;
    }
    root.querySelector('.topbar h1').textContent = r.title;

    const meta = h('div', { class: 'recipe-meta' },
      r.category ? h('span', { text: r.category }) : null,
      r.minutes ? h('span', { class: 'meta-item' }, icon('timer', { size: 22 }), `${r.minutes} min`) : null,
      r.servings ? h('span', { class: 'meta-item' }, icon('users', { size: 22 }), r.servings) : null,
    );

    const side = h('section', { class: 'card recipe-col' },
      r.photo ? h('img', { class: 'hero', src: r.photo, alt: '' }) : null,
      meta,
      h('div', { class: 'section-title', text: 'Suroviny' }),
      scrollable(r.ingredients.length
        ? h('ul', { class: 'ingredients' }, r.ingredients.map((i) => h('li', { text: i })))
        : h('div', { class: 'empty', text: 'Bez seznamu surovin.' })),
      h('div', { class: 'col-actions' },
        button('Přečíst suroviny', () => speak(`Suroviny: ${r.ingredients.join(', ')}.`), { icon: 'speaker' })),
    );

    const main = h('section', { class: 'card recipe-col' },
      h('div', { class: 'section-title', text: 'Postup' }),
      scrollable(h('ol', { class: 'steps' }, r.steps.map((s) => h('li', {}, h('span', { text: s }))))),
      r.note ? h('div', { class: 'recipe-meta', text: r.note }) : null,
      h('div', { class: 'col-actions' },
        button('Začít vařit', () => go(`cook/${r.id}`), { cls: 'primary', icon: 'play' })),
    );

    root.append(h('div', { class: 'recipe-detail' }, side, main));
    return () => stopSpeaking();
  },
};
