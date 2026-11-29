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
