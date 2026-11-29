// Vařicí režim: jeden krok na obrazovku, obří písmo, displej nezhasíná.
// Hlasové „další / zpátky / přečti“ se napojí ve fázi 3 přes window.chytrolinCooking.

import { h, button, go, topbar, message, scrollable, setChildren } from '../ui.js';
import { speak, stopSpeaking } from '../speech.js';
import { loadRecipe } from './recipe.js';

export default {
  keepAwake: true, // žádný návrat domů ani spořič při nečinnosti

  async render(root, params) {
    const id = Number(params[0]);
    let r;
    try {
      r = await loadRecipe(id);
    } catch (e) {
      root.append(topbar('Vaření'), message(e.message, { error: true }));
      return;
    }

    let index = 0;
    let wakeLock = null;
    const overlay = document.getElementById('overlay-root');

    const progress = h('div', { class: 'progress' });
    const stepText = h('div', { class: 'step-text' });
    const prevBtn = button('Zpátky', () => show(index - 1), { icon: '◀' });
    const readBtn = button('Přečíst', () => read(), { cls: 'secondary', icon: '🔊' });
    const nextBtn = button('Další', () => next(), { cls: 'primary', icon: '▶' });

    root.append(
      topbar(r.title, {
        back: { label: 'Recept', to: `recipe/${r.id}` },
        extra: [button('Suroviny', showIngredients, { cls: 'secondary', icon: '📝' })],
      }),
      h('section', { class: 'card cooking' }, progress, stepText, h('div', { class: 'cooking-actions' }, prevBtn, readBtn, nextBtn)),
    );

    function show(i) {
      index = Math.max(0, Math.min(r.steps.length - 1, i));
      const text = r.steps[index] || '';
      progress.textContent = `Krok ${index + 1} z ${r.steps.length}`;
      stepText.textContent = text;
      stepText.classList.toggle('long', text.length > 220);
      prevBtn.disabled = index === 0;
      const last = index === r.steps.length - 1;
      nextBtn.lastChild.textContent = last ? 'Hotovo' : 'Další';
      nextBtn.querySelector('.icon').textContent = last ? '✓' : '▶';
      stopSpeaking();
    }

    function next() {
      if (index < r.steps.length - 1) show(index + 1);
      else { stopSpeaking(); go(`recipe/${r.id}`); }
    }

    function read() {
      speak(`Krok ${index + 1}. ${r.steps[index]}`);
    }

    function showIngredients() {
      const close = () => overlay.replaceChildren();
      setChildren(overlay, h('div', { class: 'overlay' },
        h('div', { class: 'dialog ingredients-dialog' },
          h('h2', { text: 'Suroviny' }),
          scrollable(h('ul', { class: 'ingredients' }, r.ingredients.map((i) => h('li', { text: i })))),
          h('div', { class: 'actions' }, button('Zavřít', close, { cls: 'primary' })),
        )));
    }

    // Displej nezhasíná (v Android obalu navíc FLAG_KEEP_SCREEN_ON)
    async function lockScreen() {
      try { wakeLock = await navigator.wakeLock?.request('screen'); } catch (e) { wakeLock = null; }
    }
    const onVisibility = () => { if (document.visibilityState === 'visible') lockScreen(); };
    document.addEventListener('visibilitychange', onVisibility);
    lockScreen();

    // Rozhraní pro hlasové ovládání (fáze 3)
    window.chytrolinCooking = { next, prev: () => show(index - 1), read };

    show(0);

    return () => {
      stopSpeaking();
      overlay.replaceChildren();
      document.removeEventListener('visibilitychange', onVisibility);
      wakeLock?.release?.().catch(() => {});
      delete window.chytrolinCooking;
    };
  },
};
