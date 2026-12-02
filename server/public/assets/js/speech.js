// Hlasový výstup Chytrolína.
// Pořadí: 1) přirozený hlas ze serveru (Gemini TTS → WAV, cache na serveru),
//         2) most z Android aplikace (nativní TextToSpeech), 3) Web Speech API, 4) nic (aplikace jede dál).
// Během přehrávání posílá hlasitost do avatarBus, aby Jiskra „mluvila“ v rytmu řeči.

import { avatarBus } from './avatar.js';

const TTS_TIMEOUT_MS = 9000;
let naturalVoice = false;
let czVoice = null;
let current = null;  // {audio, url, stop}
let speakingNative = false;

export function setNaturalVoice(on) { naturalVoice = Boolean(on); }

function pickVoice() {
  if (!('speechSynthesis' in window)) return;
  czVoice = window.speechSynthesis.getVoices().find((v) => v.lang?.toLowerCase().startsWith('cs')) || null;
}
if ('speechSynthesis' in window) {
  pickVoice();
  window.speechSynthesis.addEventListener?.('voiceschanged', pickVoice);
}

export function canSpeak() {
  if (naturalVoice) return true;
  try { if (window.ChytrolinBridge?.isTtsReady?.()) return true; } catch (e) { /* nic */ }
  return 'speechSynthesis' in window && Boolean(czVoice);
}

export function isSpeaking() {
  if (current || speakingNative) return true;
  try { if (window.ChytrolinBridge?.isSpeaking?.()) return true; } catch (e) { /* nic */ }
  return 'speechSynthesis' in window && window.speechSynthesis.speaking;
}

/** Stáhne hlas ze serveru. Vrací Blob, nebo null (pak se použije hlas zařízení). */
async function fetchVoice(text) {
  const ctrl = new AbortController();
  const timer = setTimeout(() => ctrl.abort(), TTS_TIMEOUT_MS);
  try {
    const res = await fetch('/api/tts.php', {
      method: 'POST',
      headers: { 'X-Chytrolin': '1', 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ text }),
      signal: ctrl.signal,
    });
    if (!res.ok || !(res.headers.get('Content-Type') || '').startsWith('audio/')) return null;
    return await res.blob();
  } catch (e) {
    return null;
  } finally {
    clearTimeout(timer);
  }
}

let audioCtx = null;
function playBlob(blob) {
  return new Promise((resolve) => {
    const url = URL.createObjectURL(blob);
    const audio = new Audio(url);
    let raf = null;
    let analyser = null;
    try {
      audioCtx ||= new (window.AudioContext || window.webkitAudioContext)();
      if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => {});
      const src = audioCtx.createMediaElementSource(audio);
      analyser = audioCtx.createAnalyser();
      analyser.fftSize = 512;
      src.connect(analyser);
      analyser.connect(audioCtx.destination);
    } catch (e) { analyser = null; }
    const buf = analyser ? new Float32Array(analyser.fftSize) : null;
    const meter = () => {
      if (!analyser) return;
      analyser.getFloatTimeDomainData(buf);
      let sum = 0;
      for (let i = 0; i < buf.length; i++) sum += buf[i] * buf[i];
      avatarBus.setLevel(Math.min(1, Math.sqrt(sum / buf.length) * 5));
      raf = requestAnimationFrame(meter);
    };
    const finish = () => {
      cancelAnimationFrame(raf);
      avatarBus.setLevel(0);
      URL.revokeObjectURL(url);
      if (current?.audio === audio) current = null;
      resolve();
    };
    current = { audio, stop: () => { audio.pause(); finish(); } };
    audio.onended = finish;
    audio.onerror = finish;
    audio.play().then(meter).catch(finish);
  });
}

/** Přečte text nahlas. Promise se splní po dočtení (nebo hned, když to nejde). */
export async function speak(text) {
  if (!text) return;
  stopSpeaking();
  if (naturalVoice) {
    const blob = await fetchVoice(String(text));
    if (blob) return playBlob(blob);
  }
  return speakDevice(String(text));
}

function speakDevice(text) {
  const bridge = window.ChytrolinBridge;
  if (bridge?.speak) {
    let started = false;
    try { started = bridge.speak(text); } catch (e) { /* most nedostupný */ }
    if (started) {
      speakingNative = true;
      return new Promise((resolve) => {
        const done = () => { clearTimeout(guard); speakingNative = false; window.chytrolinTtsDone = null; resolve(); };
        const guard = setTimeout(done, 60000);
        window.chytrolinTtsDone = done;
      });
    }
  }
  if (!('speechSynthesis' in window)) return Promise.resolve();
  return new Promise((resolve) => {
    const synth = window.speechSynthesis;
    synth.cancel();
    const u = new SpeechSynthesisUtterance(text);
    u.lang = 'cs-CZ';
    if (czVoice) u.voice = czVoice;
    u.rate = 1.0;
    u.onend = resolve;
    u.onerror = resolve;
    synth.speak(u);
    setTimeout(resolve, 60000);
  });
}

export function stopSpeaking() {
  current?.stop();
  current = null;
  try { window.ChytrolinBridge?.stopSpeaking?.(); } catch (e) { /* nic */ }
  if (speakingNative) { speakingNative = false; window.chytrolinTtsDone?.(); }
  if ('speechSynthesis' in window) window.speechSynthesis.cancel();
}
