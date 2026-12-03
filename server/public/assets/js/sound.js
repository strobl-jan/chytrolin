// Jemný zvukový signál (Web Audio, bez zvukových souborů).
// Prohlížeč povolí zvuk až po prvním dotyku – v Android obalu se to vypne (fáze 2).

let ctx = null;

function context() {
  if (!ctx) {
    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return null;
    ctx = new AC();
  }
  if (ctx.state === 'suspended') ctx.resume().catch(() => {});
  return ctx;
}

// Odemknout zvuk při prvním dotyku
window.addEventListener('pointerdown', () => context(), { once: true, capture: true });

function tone(ac, freq, start, duration, volume = 0.25) {
  const osc = ac.createOscillator();
  const gain = ac.createGain();
  osc.type = 'sine';
  osc.frequency.value = freq;
  gain.gain.setValueAtTime(0, start);
  gain.gain.linearRampToValueAtTime(volume, start + 0.03);
  gain.gain.exponentialRampToValueAtTime(0.001, start + duration);
  osc.connect(gain).connect(ac.destination);
  osc.start(start);
  osc.stop(start + duration + 0.05);
}

/** Tříhlasý „gong“ pro připomínku. */
export function chime() {
  const ac = context();
  if (!ac) return;
  const t = ac.currentTime + 0.05;
  tone(ac, 659.25, t, 0.9);        // E5
  tone(ac, 523.25, t + 0.45, 0.9); // C5
  tone(ac, 783.99, t + 0.9, 1.4);  // G5
}

/** Krátké pípnutí (např. „Poslouchám“ ve fázi 3). */
export function beep() {
  const ac = context();
  if (!ac) return;
  tone(ac, 880, ac.currentTime + 0.02, 0.25, 0.2);
}

/**
 * Budík: opakované trojité pípnutí, dokud se nezastaví. Hlasitost během první půlminuty
 * pomalu stoupá; po 10 minutách zvoní už jen jednou za 15 s (pořád, dokud se neodklikne).
 * @returns {{stop: () => void, hold: (ms: number) => void}}  hold = na chvíli ztichnout (např. při čtení nahlas)
 */
export function alarm() {
  const ac = context();
  const started = Date.now();
  let holdUntil = 0;
  let timer = null;
  const ring = () => {
    const elapsed = Date.now() - started;
    if (ac && Date.now() >= holdUntil) {
      const vol = Math.min(0.55, 0.22 + elapsed / 30000 * 0.33);
      const t = ac.currentTime + 0.02;
      for (let i = 0; i < 3; i++) tone(ac, i === 2 ? 1174.66 : 987.77, t + i * 0.22, 0.16, vol);
    }
    timer = setTimeout(ring, elapsed < 10 * 60 * 1000 ? 1600 : 15000);
  };
  ring();
  return {
    stop() { clearTimeout(timer); },
    hold(ms) { holdUntil = Date.now() + ms; },
  };
}
