// Seznam receptů: hledání (bez nutnosti háčků), kategorie, 6 receptů na stránku.

import { api } from '../api.js';
import { h, button, go, topbar, message, plural } from '../ui.js';

// Stav seznamu si pamatujeme, ať se máma po návratu z receptu vrátí tam, kde byla
const state = { q: '', category: null, page: 1 };

export default {
  async render(root) {
    const search = h('input', {
      type: 'search',
      class: 'text-input',
      placeholder: 'Hledat recept nebo surovinu…',
      value: state.q,
      enterkeyhint: 'search',
      autocomplete: 'off',
      onkeydown: (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); doSearch(); } },
    });
    const clearBtn = button('Zrušit', () => { search.value = ''; doSearch(); }, { cls: 'secondary' });
    const categories = h('div', { class: 'categories' });
    const grid = h('div', { class: 'recipe-grid' });
    const pager = h('div', { class: 'pager' });

    root.append(
      topbar('Recepty'),
      h('div', { class: 'recipes-tools' }, search, button('Hledat', () => doSearch(), { cls: 'primary', icon: '🔍' }), clearBtn),
      categories,
      grid,
      pager,
    );

    function doSearch() {
      search.blur();
      state.q = search.value.trim();
      state.page = 1;
      load();
    }

    async function load() {
      clearBtn.hidden = !state.q;
      let data;
      try {
        data = await api.get('recipes', { q: state.q, category: state.category, page: state.page });
      } catch (e) {
        grid.replaceChildren(message(e.message, { error: true }));
        return;
      }
      state.page = data.page;

      categories.replaceChildren(
        button('Vše', () => { state.category = null; state.page = 1; load(); }, { cls: state.category ? '' : 'selected' }),
        ...data.categories.map((c) => button(c.name, () => { state.category = c.id; state.page = 1; load(); },
          { cls: state.category === c.id ? 'selected' : '' })),
      );

      if (data.items.length === 0) {
        grid.replaceChildren(message(state.q ? `Nic jsem nenašel pro „${state.q}“.` : 'Zatím tu nejsou žádné recepty.'));
      } else {
        grid.replaceChildren(...data.items.map(card));
      }

      pager.hidden = data.pages <= 1;
      pager.replaceChildren(
        button('Předchozí', () => { state.page--; load(); }, { icon: '◀', disabled: data.page <= 1 }),
        h('div', { class: 'info', text: `Strana ${data.page} z ${data.pages}` }),
        button('Další', () => { state.page++; load(); }, { icon: '▶', disabled: data.page >= data.pages }),
      );
      if (data.pages <= 1 && data.total > 0) {
        pager.hidden = false;
        pager.replaceChildren(h('div', { class: 'info muted', text: `${data.total} ${plural(data.total, 'recept', 'recepty', 'receptů')}` }));
      }
    }

    await load();
  },
};

function card(r) {
  const photo = h('div', { class: 'photo', 'aria-hidden': 'true' });
  if (r.photo) photo.style.backgroundImage = `url("${r.photo}")`;
  else photo.textContent = '🍲';
  const meta = [r.category, r.minutes ? `${r.minutes} min` : null].filter(Boolean).join(' · ');
  return h('button', { type: 'button', class: 'recipe-card', onclick: () => go(`recipe/${r.id}`) },
    photo,
    h('div', { class: 'title', text: r.title }),
    meta ? h('div', { class: 'meta', text: meta }) : null,
  );
}
