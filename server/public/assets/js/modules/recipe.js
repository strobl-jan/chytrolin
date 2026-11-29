// Detail receptu: suroviny vlevo, postup vpravo, tlačítko „Začít vařit“.

import { api } from '../api.js';
import { h, button, go, topbar, scrollable, message } from '../ui.js';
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

    const meta = [r.category, r.minutes ? `${r.minutes} min` : null, r.servings ? `porce: ${r.servings}` : null]
      .filter(Boolean).join(' · ');

    const side = h('section', { class: 'card recipe-side' },
      r.photo ? h('img', { src: r.photo, alt: '' }) : null,
      meta ? h('div', { class: 'recipe-meta', text: meta }) : null,
      h('h2', { text: 'Suroviny' }),
      scrollable(r.ingredients.length
        ? h('ul', { class: 'ingredients' }, r.ingredients.map((i) => h('li', { text: i })))
        : h('div', { class: 'muted', text: 'Bez seznamu surovin.' })),
      button('Přečíst suroviny', () => speak(`Suroviny: ${r.ingredients.join(', ')}.`), { cls: 'secondary', icon: '🔊' }),
    );

    const main = h('section', { class: 'card recipe-side' },
      h('h2', { text: 'Postup' }),
      scrollable(h('ol', { class: 'steps' }, r.steps.map((s) => h('li', { text: s })))),
      r.note ? h('div', { class: 'recipe-meta', text: r.note }) : null,
      button('Začít vařit', () => go(`cook/${r.id}`), { cls: 'primary', icon: '👩‍🍳' }),
    );

    root.append(h('div', { class: 'recipe-detail' }, side, main));
    return () => stopSpeaking();
  },
};
