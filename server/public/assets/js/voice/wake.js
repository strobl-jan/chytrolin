// Detekce oslovení přímo v tabletu (offline): mikrofon → AudioWorklet → Vosk (WASM) → fuzzy shoda.
// Zvuk nikam neodchází. Teprve po oslovení se začne nahrávat dotaz (recorder.js).

import { scoreWake, matchCommand } from './matcher.js';
import { DISTRACTORS } from './distractors.js';

const SAMPLE_RATE = 16000;
const COOLDOWN_MS = 2500;
const PARTIAL_MIN_CONF = 0.7;

let loadPromise = null;

function loadVoskScript() {
  if (window.Vosk) return Promise.resolve(window.Vosk);
  return new Promise((resolve, reject) => {
    const s = document.createElement('script');
    s.src = '/assets/vosk/vosk.js';
    s.onload = () => (window.Vosk ? resolve(window.Vosk) : reject(new Error('Vosk se nenačetl')));
    s.onerror = () => reject(new Error('Chybí /assets/vosk/vosk.js (spusťte server/bin/fetch-vosk.sh)'));
    document.head.append(s);
  });
}

export class WakeEngine extends EventTarget {
  /**
   * @param {object} o
   * @param {string[]} o.phrases   oslovení z configu (pro fuzzy shodu a zobrazení)
   * @param {number}   o.threshold práh fuzzy shody 0–1
   * @param {string[]} o.grammar   oslovení složené ze slov, která model zná (např. „hej chytrý lín“) – hlavní detekce
   * @param {number}   o.minConf   minimální jistota rozpoznávače pro oslovení (nižší = citlivější)
   * @param {number}   o.gain      softwarové zesílení mikrofonu (1 = beze změny)
   * @param {boolean}  o.noiseSuppression  potlačení šumu prohlížečem (z dálky může „spolknout“ i hlas)
   * @param {boolean}  o.partial   stačí část oslovení („ahoj chytrý…“, „chytrý lín“) – z dálky se poslední slabika ztrácí
   */
  constructor({ phrases, threshold, grammar = [], minConf = 0.6, gain = 1, noiseSuppression = false, partial = false }) {
    super();
    this.partial = partial;
    this.gain = gain;
    this.noiseSuppression = noiseSuppression;
    this.phrases = phrases;
    this.threshold = threshold;
    this.grammar = grammar;
    this.grammarRecognizer = null;
    this.state = 'off';          // off | loading | listening | paused | error
    this.stream = null;
    this.ctx = null;
    this.model = null;
    this.recognizer = null;
    this.lastWake = 0;
    this.commands = null;        // {jméno: [varianty]} – krátké povely bez oslovení
    this.grammarMinConf = minConf;
    // Záložní fuzzy shoda z volného přepisu. Ve výchozím stavu vypnutá: v testu dávala
    // falešné aktivace („chytrý a líný“). Zapne se, když není k dispozici gramatika.
    this.fuzzyEnabled = !grammar.length;
  }

  emit(type, detail) { this.dispatchEvent(new CustomEvent(type, { detail })); }

  setState(state, error = null) {
    this.state = state;
    this.emit('state', { state, error });
  }

  async start() {
    if (this.state !== 'off' && this.state !== 'error') return;
    this.setState('loading');
    try {
      this.stream = await navigator.mediaDevices.getUserMedia({
        audio: { echoCancellation: true, noiseSuppression: this.noiseSuppression, autoGainControl: true, channelCount: 1 },
        video: false,
      });
      this.ctx = new AudioContext({ sampleRate: SAMPLE_RATE });
      await this.ctx.audioWorklet.addModule('/assets/js/voice/mic-worklet.js');
      const source = this.ctx.createMediaStreamSource(this.stream);
      const tap = new AudioWorkletNode(this.ctx, 'mic-tap');
      // Zesílení s měkkým omezením (hlasitý zvuk zblízka se nepřebudí do zkreslení)
      const amp = this.ctx.createGain();
      amp.gain.value = this.gain;
      const limiter = this.ctx.createDynamicsCompressor();
      limiter.threshold.value = -6;
      limiter.knee.value = 6;
      limiter.ratio.value = 12;
      limiter.attack.value = 0.003;
      limiter.release.value = 0.1;
      source.connect(amp).connect(limiter).connect(tap);
      // Worklet musí být připojený k výstupu, aby běžel; výstup je tichý (nulové zesílení)
      const mute = this.ctx.createGain();
      mute.gain.value = 0;
      tap.connect(mute).connect(this.ctx.destination);

      loadPromise ||= loadVoskScript().then((Vosk) => Vosk.createModel(new URL('/assets/vosk/model-cs.tar.gz', location.origin).href));
      this.model = await loadPromise;
      this.model.setLogLevel?.(-2);
      this.newRecognizer();

      tap.port.onmessage = (ev) => {
        if (this.state !== 'listening' || !this.recognizer) return;
        try {
          this.recognizer.acceptWaveformFloat(ev.data, this.ctx.sampleRate);
          this.grammarRecognizer?.acceptWaveformFloat(ev.data, this.ctx.sampleRate);
        } catch (e) { /* občasná chyba workeru */ }
      };
      // Prohlížeč může AudioContext uspat, dokud se uživatel nedotkne obrazovky
      if (this.ctx.state === 'suspended') {
        const resume = () => this.ctx.resume();
        window.addEventListener('pointerdown', resume, { once: true, capture: true });
      }
      this.setState('listening');
    } catch (e) {
      console.warn('WakeEngine', e);
      this.setState('error', e.message || String(e));
    }
  }

  newRecognizer() {
    try { this.recognizer?.remove(); } catch (e) { /* nic */ }
    this.recognizer = new this.model.KaldiRecognizer(SAMPLE_RATE);
    this.recognizer.on('partialresult', (m) => this.onText(m.result.partial, false));
    this.recognizer.on('result', (m) => this.onText(m.result.text, true));

    // Hlavní detekce: recognizer omezený gramatikou na pár frází + [unk] (vše ostatní).
    // Běžná řeč z televize skončí jako [unk], oslovení jako jedna z frází.
    try { this.grammarRecognizer?.remove(); } catch (e) { /* nic */ }
    this.grammarRecognizer = null;
    if (this.grammar.length) {
      const vocab = [...new Set([...this.grammar, ...DISTRACTORS])];
      this.grammarRecognizer = new this.model.KaldiRecognizer(SAMPLE_RATE, JSON.stringify([...vocab, '[unk]']));
      this.grammarRecognizer.setWords(true);
      this.grammarRecognizer.on('result', (m) => this.onGrammar(m.result));
    }
  }

  onGrammar(result) {
    const words = (result.result || []).filter((w) => w.word !== '[unk]');
    const text = words.map((w) => w.word).join(' ');
    if (!text) return;
    // Oslovení = celá fráze jako souvislá posloupnost slov (např. „hej chytrý lín“).
    // Částečná shoda (všechna slova kromě prvního nebo posledního, tj. „ahoj chytrý“ / „chytrý lín“)
    // platí jen s vyšší jistotou – z dálky rozpoznávač poslední slabiku „-líne“ často ztratí.
    const find = (gw) => {
      for (let i = 0; i + gw.length <= words.length; i++) {
        if (gw.every((w, k) => words[i + k].word === w)) {
          return gw.reduce((a, _, k) => a + words[i + k].conf, 0) / gw.length;
        }
      }
      return null;
    };
    let phrase = null;
    let conf = 0;
    let partial = false;
    for (const g of this.grammar) {
      const c = find(g.split(' '));
      if (c !== null) { phrase = g; conf = c; break; }
    }
    if (!phrase && this.partial) {
      for (const g of this.grammar) {
        const gw = g.split(' ');
        if (gw.length < 3) continue;
        for (const part of [gw.slice(0, -1), gw.slice(1)]) {
          const c = find(part);
          if (c !== null && c > conf) { phrase = part.join(' '); conf = c; partial = true; }
        }
      }
    }
    const minConf = partial ? Math.max(this.grammarMinConf, PARTIAL_MIN_CONF) : this.grammarMinConf;
    this.emit('grammar', { text, conf, phrase, partial, accepted: Boolean(phrase) && conf >= minConf });
    if (!phrase || conf < minConf) return;
    const now = Date.now();
    if (now - this.lastWake <= COOLDOWN_MS) return;
    this.lastWake = now;
    this.newRecognizer();
    this.emit('wake', { score: conf, text, match: phrase, via: 'grammar' });
  }

  onText(text, final) {
    if (!text) return;
    const s = scoreWake(text, this.phrases);
    this.emit('transcript', { text, final, score: s.score, match: s.window });
    const now = Date.now();
    if (this.fuzzyEnabled && s.score >= this.threshold && now - this.lastWake > COOLDOWN_MS) {
      this.lastWake = now;
      this.newRecognizer(); // zahodit rozpracovaný text, ať se oslovení nespustí dvakrát
      this.emit('wake', { score: s.score, text, match: s.window });
      return;
    }
    if (final && this.commands) {
      const cmd = matchCommand(text, this.commands);
      if (cmd) this.emit('command', { command: cmd, text });
    }
  }

  /** Během nahrávání dotazu a mluvení asistenta Vosk nic nezpracovává. */
  pause() { if (this.state === 'listening') this.setState('paused'); }

  resume() {
    if (this.state !== 'paused') return;
    if (this.model) this.newRecognizer();
    this.setState('listening');
  }

  setCommands(commands) { this.commands = commands; }
}
