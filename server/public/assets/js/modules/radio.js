// Rádio – dlaždice stanic. Hraje dál i po odchodu z obrazovky (mini přehrávač v menu).

import { h, topbar, button, icon, message, setChildren } from '../ui.js';
import * as player from '../player.js';

export default {
  async render(root) {
    const grid = h('div', { class: 'radio-grid' });
    const stopBtn = button('Vypnout', () => player.stop(), { icon: 'stop' });
    root.append(topbar('Rádio', { extra: [stopBtn] }), grid);
    let stations;
    try {
      stations = await player.getStations();
    } catch (e) {
      grid.append(message(e.message, { error: true }));
      return;
    }
    if (!stations.length) {
      grid.append(message('Zatím tu nejsou žádné stanice.'));
      return;
    }
    const tiles = stations.map((s) => {
      const ic = h('span', { class: 'ic' });
      const el = h('button', { type: 'button', class: 'card station', onclick: () => {
        const st = player.state();
        if (st.now?.kind === 'radio' && st.now.station.id === s.id) player.toggleRadio();
        else player.playRadio(s);
      } }, ic, h('span', {}, h('div', { class: 'name', text: s.name }), s.note ? h('div', { class: 'note', text: s.note }) : null));
      return { s, el, ic };
    });
    setChildren(grid, tiles.map((t) => t.el));
    const off = player.onChange((st) => {
      stopBtn.disabled = !st.now;
      for (const t of tiles) {
        const on = st.now?.kind === 'radio' && st.now.station.id === t.s.id;
        t.el.classList.toggle('playing', on);
        const name = !on ? 'play' : st.loading ? 'radio' : st.paused ? 'play' : 'pause';
        t.ic.replaceChildren(icon(name, { size: 26 }));
      }
    });
    return off;
  },
};
