// Hlasový výstup (čtení nahlas, česky).
// Pořadí: 1) most z Android aplikace (nativní TextToSpeech – fáze 2),
//         2) Web Speech API speechSynthesis (prohlížeč), 3) nic (aplikace jede dál).

let czVoice = null;

function pickVoice() {
  if (!('speechSynthesis' in window)) return;
  const voices = window.speechSynthesis.getVoices();
  czVoice = voices.find((v) => v.lang?.toLowerCase().startsWith('cs')) || null;
}

if ('speechSynthesis' in window) {
  pickVoice();
  window.speechSynthesis.addEventListener?.('voiceschanged', pickVoice);
}

export function canSpeak() {
  try { if (window.ChytrolinBridge?.isTtsReady?.()) return true; } catch (e) { /* nic */ }
  return 'speechSynthesis' in window && Boolean(czVoice);
}

/** Mluví zrovna asistent? (během mluvení se pozastaví detekce oslovení) */
export function isSpeaking() {
  try { if (window.ChytrolinBridge?.isSpeaking?.()) return true; } catch (e) { /* nic */ }
  return 'speechSynthesis' in window && window.speechSynthesis.speaking;
}

/** Přečte text nahlas. Vrací Promise, která se splní po dočtení (nebo hned, když to nejde). */
export function speak(text) {
  if (!text) return Promise.resolve();
  const bridge = window.ChytrolinBridge;
  if (bridge?.speak) {
    let started = false;
    try { started = bridge.speak(String(text)); } catch (e) { /* most nedostupný */ }
    if (started) {
      // Nativní hlas (Android TextToSpeech) dá vědět voláním window.chytrolinTtsDone()
      return new Promise((resolve) => {
        const done = () => { clearTimeout(guard); window.chytrolinTtsDone = null; resolve(); };
        const guard = setTimeout(done, 60000);
        window.chytrolinTtsDone = done;
      });
    }
    // Čeština v Android TTS chybí → zkusíme hlas prohlížeče
  }
  if (!('speechSynthesis' in window)) return Promise.resolve();
  return new Promise((resolve) => {
    const synth = window.speechSynthesis;
    synth.cancel();
    const u = new SpeechSynthesisUtterance(String(text));
    u.lang = 'cs-CZ';
    if (czVoice) u.voice = czVoice;
    u.rate = 0.95;
    u.onend = resolve;
    u.onerror = resolve;
    synth.speak(u);
    setTimeout(resolve, 60000); // pojistka
  });
}

export function stopSpeaking() {
  try { window.ChytrolinBridge?.stopSpeaking?.(); } catch (e) { /* nic */ }
  if ('speechSynthesis' in window) window.speechSynthesis.cancel();
}
