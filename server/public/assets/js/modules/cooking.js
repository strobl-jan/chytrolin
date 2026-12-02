// Vařicí režim: jeden krok na obrazovku, obří písmo, displej nezhasíná.
// Hlasem „další“ / „zpátky“ / „přečti“ (bez oslovení, rozpoznává se offline v tabletu).

import { h, button, go, icon, topbar, message, scrollable, setChildren } from '../ui.js';
import { speak, stopSpeaking } from '../speech.js';
import { loadRecipe } from './recipe.js';
import { setCookingCommands } from '../assistant.js';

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

    const barFill = h('i');
    const progressLabel = h('div', { class: 'progress-label' });
    const progress = h('div', { class: 'progress' }, progressLabel, h('div', { class: 'progress-bar' }, barFill));
    const stepText = h('div', { class: 'step-text' });
    const prevBtn = button('Zpátky', () => show(index - 1), { icon: 'chevron-left' });
    const readBtn = button('Přečíst', () => read(), { icon: 'speaker' });
    const nextBtn = button('Další krok', () => next(), { cls: 'primary', icon: 'chevron-right' });

    root.append(
      topbar(r.title, {
        back: { label: 'Recept', to: `recipe/${r.id}` },
        extra: [button('Suroviny', showIngredients, { icon: 'ingredients' })],
      }),
      h('section', { class: 'card cooking' }, progress, stepText, h('div', { class: 'cooking-actions' }, prevBtn, readBtn, nextBtn)),
    );

    function show(i) {
      index = Math.max(0, Math.min(r.steps.length - 1, i));
      const text = r.steps[index] || '';
      progressLabel.textContent = `Krok ${index + 1} z ${r.steps.length}`;
      barFill.style.width = `${((index + 1) / r.steps.length) * 100}%`;
      stepText.textContent = text;
      stepText.classList.toggle('long', text.length > 220);
      prevBtn.disabled = index === 0;
      const last = index === r.steps.length - 1;
      setChildren(nextBtn, icon(last ? 'check' : 'chevron-right', { size: 24 }), h('span', { class: 'label', text: last ? 'Hotovo' : 'Další krok' }));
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
      setChildren(overlay, h('div', { class: 'overlay', onclick: (ev) => { if (ev.target === ev.currentTarget) close(); } },
        h('div', { class: 'dialog sheet' },
          h('h2', { class: 'section-title', text: 'Suroviny' }),
          scrollable(h('ul', { class: 'ingredients' }, r.ingredients.map((i) => h('li', { text: i })))),
          h('div', { class: 'actions' }, button('Zavřít', close, { cls: 'primary', icon: 'x' })),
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
    setCookingCommands(true); // „další“, „zpátky“, „přečti“ – rozpoznává se jen v tabletu

    show(0);

    return () => {
      stopSpeaking();
      overlay.replaceChildren();
      document.removeEventListener('visibilitychange', onVisibility);
      wakeLock?.release?.().catch(() => {});
      delete window.chytrolinCooking;
      setCookingCommands(false);
    };
  },
};
