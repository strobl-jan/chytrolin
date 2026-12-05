// Detail receptu: suroviny vlevo, postup vpravo, tlačítko „Začít vařit“.

import { api } from '../api.js';
import { h, button, go, icon, topbar, scrollable, message, toast, setChildren } from '../ui.js';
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
        button('Přečíst', () => speak(`Suroviny: ${r.ingredients.join(', ')}.`), { icon: 'speaker' }),
        r.ingredients.length ? button('Na nákup', () => pickToShopping(root, r.ingredients), { icon: 'list' }) : null),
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

/** Výběr surovin na nákupní seznam (předvybrané všechny, co doma nemáš, odškrtneš). */
function pickToShopping(root, ingredients) {
  const chosen = new Set(ingredients.map((_, i) => i));
  const list = h('div', { class: 'pick-list' });
  const draw = () => setChildren(list, ingredients.map((text, i) => h('button', {
    type: 'button', class: `shop-item${chosen.has(i) ? '' : ' off'}`,
    onclick: () => { if (chosen.has(i)) chosen.delete(i); else chosen.add(i); draw(); },
  }, h('span', { class: 'shop-check' }, chosen.has(i) ? icon('check', { size: 26 }) : null), h('span', { class: 'shop-text', text }))));
  draw();
  const close = () => overlay.remove();
  const overlay = h('div', { class: 'overlay' },
    h('div', { class: 'dialog pick-dialog', role: 'dialog' },
      h('div', { class: 'title', text: 'Co přidat na nákup?' }),
      h('div', { class: 'muted', text: 'Odškrtni, co doma máš.' }),
      scrollable(list),
      h('div', { class: 'actions' },
        button('Zrušit', close, { icon: 'x' }),
        button('Přidat na nákup', async () => {
          const items = ingredients.filter((_, i) => chosen.has(i));
          close();
          if (!items.length) return;
          try {
            await api.post('shopping', { add: items });
            toast('Přidáno na nákupní seznam');
          } catch (e) { toast(e.message); }
        }, { cls: 'primary', icon: 'plus' }))));
  root.append(overlay);
}
