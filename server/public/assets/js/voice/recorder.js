// Nahrání dotazu po oslovení: MediaRecorder (WebM/Opus) + jednoduchá detekce ticha podle hlasitosti.

/**
 * @param {MediaStream} stream
 * @param {object} o
 * @param {number} o.maxMs       max. délka (dotaz 20 s, diktování 3 min)
 * @param {number} o.silenceMs   ticho po řeči, které ukončí nahrávání
 * @param {number} o.noSpeechMs  když za tuto dobu nikdo nepromluví, nahrávání se zruší
 * @param {(level:number)=>void} [o.onLevel]  hlasitost 0–1 pro animaci
 * @returns {{promise: Promise<Blob|null>, stop: () => void}}
 */
export function recordUtterance(stream, { maxMs = 20000, silenceMs = 1400, noSpeechMs = 6000, onLevel = null } = {}) {
  const mime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus'].find((m) => MediaRecorder.isTypeSupported(m)) || '';
  const rec = new MediaRecorder(stream, mime ? { mimeType: mime, audioBitsPerSecond: 32000 } : undefined);
  const chunks = [];
  const ctx = new AudioContext();
  const analyser = ctx.createAnalyser();
  analyser.fftSize = 1024;
  ctx.createMediaStreamSource(stream).connect(analyser);
  const buf = new Float32Array(analyser.fftSize);

  let started = Date.now();
  let speechAt = 0;
  let lastLoud = 0;
  let floor = 0.004;
  let calibrated = 0;
  let timer = null;
  let cancelled = false;
  let finish;

  const promise = new Promise((resolve) => {
    finish = resolve;
    rec.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data); };
    rec.onstop = () => {
      clearInterval(timer);
      ctx.close().catch(() => {});
      resolve(cancelled || !speechAt ? null : new Blob(chunks, { type: rec.mimeType || 'audio/webm' }));
    };
  });

  const stop = (cancel = false) => {
    cancelled = cancelled || cancel;
    if (rec.state !== 'inactive') rec.stop();
  };

  rec.start(250);
  timer = setInterval(() => {
    analyser.getFloatTimeDomainData(buf);
    let sum = 0;
    for (const v of buf) sum += v * v;
    const rms = Math.sqrt(sum / buf.length);
    const now = Date.now();
    if (now - started < 300) { floor = Math.max(floor, rms); calibrated++; return; } // šum pozadí
    const threshold = Math.max(0.012, floor * 2.5);
    onLevel?.(Math.min(1, rms / (threshold * 3)));
    if (rms > threshold) {
      if (!speechAt) speechAt = now;
      lastLoud = now;
    }
    if (!speechAt && now - started > noSpeechMs) stop(true);
    else if (speechAt && now - lastLoud > silenceMs) stop();
    else if (now - started > maxMs) stop();
  }, 50);

  return { promise, stop: () => stop(false), cancel: () => stop(true), mimeType: rec.mimeType };
}
