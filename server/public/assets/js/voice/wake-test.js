// Ladicí stránka pro oslovení: živý přepis, skóre, počítadlo aktivací.
import { api } from '../api.js';
import { WakeEngine } from './wake.js';

const $ = (id) => document.getElementById(id);
const STATES = { off: 'Vypnuto', loading: 'Načítám model…', listening: 'Poslouchám', paused: 'Pozastaveno', error: 'Chyba' };

let config = { wakePhrases: ['hej chytrolíne'], wakeThreshold: 0.75 };
try { config = await api.get('config'); } catch (e) { /* nespárovaný prohlížeč – výchozí hodnoty */ }
const params = new URLSearchParams(location.search);
let threshold = Number(params.get('threshold')) || config.wakeThreshold;

$('phrases').textContent = config.wakePhrases.join(', ');
const setThr = (v) => {
  threshold = v;
  $('threshold').value = v;
  $('thrVal').textContent = v.toFixed(2);
  $('thrMark').style.left = `${v * 100}%`;
  if (engine) engine.threshold = v;
};

let engine = null;
let count = 0;
setThr(threshold);
$('threshold').addEventListener('input', (e) => setThr(Number(e.target.value)));

async function start() {
  const grammar = params.get('grammar') ? JSON.parse(params.get('grammar')) : (config.wakeGrammar || []);
  const num = (k, d) => (params.has(k) ? Number(params.get(k)) : d);
  engine = new WakeEngine({
    phrases: config.wakePhrases, threshold, grammar,
    minConf: num('minconf', config.wakeMinConf ?? 0.6),
    gain: num('gain', config.wakeGain ?? 1),
    noiseSuppression: params.has('ns') ? params.get('ns') === '1' : (config.wakeNoiseSuppression ?? false),
    partial: params.has('partial') ? params.get('partial') === '1' : (config.wakePartial ?? false),
  });
  if (params.has('nofuzzy')) engine.fuzzyEnabled = false;
  window.__wakeEngine = engine; // pro automatické testy
  engine.addEventListener('state', (e) => {
    $('state').textContent = STATES[e.detail.state] + (e.detail.error ? `: ${e.detail.error}` : '');
  });
  engine.addEventListener('transcript', (e) => {
    const { text, score, match } = e.detail;
    $('transcript').textContent = text;
    $('score').textContent = score.toFixed(2);
    $('match').textContent = match ? `„${match}“` : '';
    $('bar').style.width = `${Math.round(score * 100)}%`;
    $('bar').classList.toggle('hit', score >= threshold);
  });
  // Co rozpoznávač slyšel, když oslovení nebylo přijato – z dálky se často ztratí slabika
  engine.addEventListener('grammar', (e) => {
    const { text, conf, phrase, accepted } = e.detail;
    if (accepted || !/chytr|lín/.test(text)) return;
    const li = document.createElement('li');
    li.className = 'miss';
    li.textContent = `${new Date().toLocaleTimeString('cs-CZ')} – neprošlo: „${text}“${phrase ? ` (jistota ${conf.toFixed(2)})` : ''}`;
    $('log').prepend(li);
  });
  engine.addEventListener('wake', (e) => {
    count++;
    $('count').textContent = String(count);
    const li = document.createElement('li');
    li.textContent = `${new Date().toLocaleTimeString('cs-CZ')} – „${e.detail.text}“ (${e.detail.score.toFixed(2)})`;
    $('log').prepend(li);
  });
  await engine.start();
}

$('start').addEventListener('click', () => { $('start').disabled = true; start(); });
if (params.has('autostart')) start();
