// Zprávy: titulky s perexem, 4 na stránku, čtení nahlas. Bez odkazů ven.

import { api } from '../api.js';
import { h, button, topbar, message, setChildren } from '../ui.js';
import { speak, stopSpeaking } from '../speech.js';

const PER_PAGE = 3;

export default {
  async render(root) {
    const list = h('div', { class: 'news-list' });
    const pager = h('div', { class: 'pager' });
    const readAll = button('Přečíst titulky', () => readHeadlines(), { icon: 'speaker' });
    root.append(topbar('Zprávy', { extra: [readAll] }), list, pager);
    list.append(message('Načítám zprávy…'));

    let data;
    try {
      data = await api.get('news');
    } catch (e) {
      setChildren(list, message(e.message, { error: true }));
      return;
    }
    const items = data.items;
    let page = 0;
    const pages = Math.max(1, Math.ceil(items.length / PER_PAGE));

    function draw() {
      const slice = items.slice(page * PER_PAGE, page * PER_PAGE + PER_PAGE);
      setChildren(list, ...(slice.length ? slice.map((it) => h('article', { class: 'news-item card' },
        h('div', { class: 'news-text' },
          h('div', { class: 'news-meta' }, h('span', { class: 'news-source', text: it.source }), it.category ? ` · ${it.category}` : '', ` · ${it.time_text}`),
          h('h2', { class: 'news-title', text: it.title }),
          it.perex ? h('p', { class: 'news-perex', text: it.perex }) : null),
        button('Přečíst', () => speak(`${it.title}. ${it.perex || ''}`), { icon: 'speaker' }),
      )) : [message('Zprávy teď nejsou k dispozici.')]));
      setChildren(pager,
        button('Předchozí', () => { page--; draw(); }, { icon: 'chevron-left', disabled: page === 0 }),
        h('div', { class: 'info', text: `Strana ${page + 1} z ${pages}` }),
        button('Další', () => { page++; draw(); }, { icon: 'chevron-right', disabled: page >= pages - 1 }),
      );
    }

    function readHeadlines() {
      const titles = items.slice(page * PER_PAGE, page * PER_PAGE + PER_PAGE).map((i) => i.title);
      speak(`Zprávy. ${titles.join('. ')}.`);
    }

    draw();
    return () => stopSpeaking();
  },
};
