// Co uvařit – nápady z vlastní databáze (ne recepty). Rychlé filtry + „Jiné nápady“ (náhodný výběr).

import { api } from '../api.js';
import { h, topbar, button, setChildren, message, icon } from '../ui.js';

export default {
  async render(root, params) {
    let tag = params[0] || '';
    const filtersEl = h('div', { class: 'ideas-filters' });
    const grid = h('div', { class: 'ideas-grid' });
    root.append(
      topbar('Co uvařit', { extra: [button('Jiné nápady', () => load(), { cls: 'primary', icon: 'shuffle' })] }),
      filtersEl, grid,
    );

    let filters = [];
    const renderFilters = () => setChildren(filtersEl,
      [{ tag: '', label: 'Cokoliv' }, ...filters].map((f) => button(f.label, () => { tag = f.tag; renderFilters(); load(); },
        { cls: f.tag === tag ? 'selected' : '' })));

    const load = async () => {
      let data;
      try {
        data = await api.get('ideas', { tag, limit: 6 });
      } catch (e) {
        setChildren(grid, message(e.message, { error: true }));
        return;
      }
      if (!filters.length) { filters = data.filters || []; renderFilters(); }
      if (!data.ideas.length) {
        setChildren(grid, message('Na tohle zatím nemám žádný nápad.'));
        return;
      }
      setChildren(grid, data.ideas.map((i) => h('article', { class: 'card idea-card' },
        h('div', { class: 'idea-title', text: i.title }),
        i.note ? h('div', { class: 'idea-note', text: i.note }) : null,
        h('div', { class: 'meta' },
          i.minutes ? h('span', { class: 'chip' }, icon('timer', { size: 15 }), `${i.minutes} min`) : null,
          i.tags.filter((t) => t !== 'rychlé').slice(0, 3).map((t) => h('span', { class: 'chip', text: t }))),
      )));
    };
    renderFilters();
    load();
  },
};
