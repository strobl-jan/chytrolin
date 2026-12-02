// Seznam receptů: hledání (bez nutnosti háčků), kategorie, 6 receptů na stránku.

import { api } from '../api.js';
import { h, button, go, icon, topbar, message, plural, setChildren } from '../ui.js';
import { startDictation } from '../assistant.js';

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
    const clearBtn = button('Zrušit hledání', () => { search.value = ''; doSearch(); }, { icon: 'x' });
    const categories = h('div', { class: 'categories' });
    const grid = h('div', { class: 'recipe-grid' });
    const pager = h('div', { class: 'pager' });

    root.append(
      topbar('Recepty', { extra: [button('Nadiktovat recept', startDictation, { icon: 'mic' })] }),
      h('div', { class: 'recipes-tools' },
        h('div', { class: 'search-box' }, icon('search', { size: 22 }), search),
        button('Hledat', () => doSearch(), { cls: 'primary', icon: 'search' }),
        clearBtn),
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
        setChildren(grid, message(e.message, { error: true }));
        return;
      }
      state.page = data.page;

      setChildren(categories, 
        button('Vše', () => { state.category = null; state.page = 1; load(); }, { cls: state.category ? '' : 'selected' }),
        ...data.categories.map((c) => button(c.name, () => { state.category = c.id; state.page = 1; load(); },
          { cls: state.category === c.id ? 'selected' : '' })),
      );

      if (data.items.length === 0) {
        setChildren(grid, message(state.q ? `Nic jsem nenašel pro „${state.q}“.` : 'Zatím tu nejsou žádné recepty.'));
      } else {
        setChildren(grid, ...data.items.map(card));
      }

      pager.hidden = data.pages <= 1;
      setChildren(pager, 
        button('Předchozí', () => { state.page--; load(); }, { icon: 'chevron-left', disabled: data.page <= 1 }),
        h('div', { class: 'info', text: `Strana ${data.page} z ${data.pages}` }),
        button('Další', () => { state.page++; load(); }, { icon: 'chevron-right', disabled: data.page >= data.pages }),
      );
      if (data.pages <= 1 && data.total > 0) {
        pager.hidden = false;
        setChildren(pager, h('div', { class: 'info muted', text: `${data.total} ${plural(data.total, 'recept', 'recepty', 'receptů')}` }));
      }
    }

    await load();
  },
};

function card(r) {
  const photo = h('div', { class: 'photo', 'aria-hidden': 'true' });
  if (r.photo) photo.style.backgroundImage = `url("${r.photo}")`;
  else photo.append(icon('recipes', { size: 36 }));
  return h('button', { type: 'button', class: 'card recipe-card', onclick: () => go(`recipe/${r.id}`) },
    photo,
    h('div', { class: 'body' },
      h('div', { class: 'title', text: r.title }),
      h('div', { class: 'meta' },
        r.category ? h('span', { text: r.category }) : null,
        r.minutes ? h('span', { class: 'meta-item' }, icon('timer', { size: 22 }), `${r.minutes} min`) : null,
      ),
    ),
  );
}
