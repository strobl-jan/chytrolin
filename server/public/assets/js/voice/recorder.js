// Nahrání dotazu po oslovení: MediaRecorder (WebM/Opus) + jednoduchá detekce ticha podle hlasitosti.
//
// Nahrává se hned od startu (nic se neztratí, ani když mluvíš rovnou po oslovení). Prvních ~350 ms
// se jen měří šum pozadí – bere se nejtišší hodnota, takže pípnutí ani začátek řeči práh nezvednou.
// Údaje o průběhu (proč skončilo, kdy začala řeč, úrovně) jsou v `info` – posílají se do logu kvůli ladění.

const CALIBRATE_MS = 350;
const MIN_THRESHOLD = 0.012;
const MAX_FLOOR = 0.03;

/**
 * @param {MediaStream} stream
 * @param {object} o
 * @param {number} o.maxMs       max. délka (dotaz 20 s, diktování 3 min)
 * @param {number} o.silenceMs   ticho po řeči, které ukončí nahrávání
 * @param {number} o.noSpeechMs  když za tuto dobu nikdo nepromluví, nahrávání se zruší
 * @param {(level:number)=>void} [o.onLevel]  hlasitost 0–1 pro animaci
 * @returns {{promise: Promise<Blob|null>, stop: () => void, cancel: () => void, info: object}}
 */
export function recordUtterance(stream, { maxMs = 20000, silenceMs = 1500, noSpeechMs = 6000, onLevel = null } = {}) {
  const mime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus'].find((m) => MediaRecorder.isTypeSupported(m)) || '';
  const rec = new MediaRecorder(stream, mime ? { mimeType: mime, audioBitsPerSecond: 32000 } : undefined);
  const chunks = [];
  const ctx = new AudioContext();
  if (ctx.state === 'suspended') ctx.resume().catch(() => {});
  const analyser = ctx.createAnalyser();
  analyser.fftSize = 1024;
  ctx.createMediaStreamSource(stream).connect(analyser);
  const buf = new Float32Array(analyser.fftSize);

  const started = Date.now();
  let speechAt = 0;
  let lastLoud = 0;
  let floor = Infinity;
  let peak = 0;
  let timer = null;
  let cancelled = false;
  const info = { endReason: null, recMs: 0, speechMs: null, floor: 0, threshold: 0, peak: 0 };

  const promise = new Promise((resolve) => {
    rec.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data); };
    rec.onstop = () => {
      clearInterval(timer);
      ctx.close().catch(() => {});
      info.recMs = Date.now() - started;
      info.speechMs = speechAt ? speechAt - started : null;
      info.peak = peak;
      resolve(cancelled || !speechAt ? null : new Blob(chunks, { type: rec.mimeType || 'audio/webm' }));
    };
  });

  const stop = (reason, cancel = false) => {
    cancelled = cancelled || cancel;
    info.endReason ||= reason;
    if (rec.state !== 'inactive') rec.stop();
  };

  rec.start(250);
  timer = setInterval(() => {
    analyser.getFloatTimeDomainData(buf);
    let sum = 0;
    for (const v of buf) sum += v * v;
    const rms = Math.sqrt(sum / buf.length);
    const now = Date.now();
    if (now - started < CALIBRATE_MS) { floor = Math.min(floor, rms); return; } // šum pozadí (nejtišší místo)
    if (!Number.isFinite(floor)) floor = 0.004;
    const threshold = Math.max(MIN_THRESHOLD, Math.min(floor, MAX_FLOOR) * 2.5);
    info.floor = floor;
    info.threshold = threshold;
    peak = Math.max(peak, rms);
    onLevel?.(Math.min(1, rms / (threshold * 3)));
    if (rms > threshold) {
      if (!speechAt) speechAt = now;
      lastLoud = now;
    }
    if (!speechAt && now - started > noSpeechMs) stop('nospeech', true);
    else if (speechAt && now - lastLoud > silenceMs) stop('silence');
    else if (now - started > maxMs) stop('max');
  }, 50);

  return { promise, stop: () => stop('manual'), cancel: () => stop('cancel', true), mimeType: rec.mimeType, info };
}

/** Úrovně pro log: „šum/práh/špička“ (RMS × 1000, zaokrouhleno). */
export function levelsText(info) {
  const f = (v) => String(Math.round((v || 0) * 1000));
  return `${f(info.floor)}/${f(info.threshold)}/${f(info.peak)}`;
}
