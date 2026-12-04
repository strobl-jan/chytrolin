// Rodinná appka do mobilu: zprávy pro mámu (hlas i text), její kalendář a fotky do galerie na tabletu.
// Čisté ES moduly, prvky přes h() – data se nikdy nevkládají jako HTML.

import { h, setChildren, icon } from '/assets/js/ui.js';

const app = document.getElementById('app');
let me = null;
let tab = 'messages';

// ------------------------------------------------------------------ API

class ApiError extends Error {
  constructor(message, status) { super(message); this.status = status; }
}

async function call(method, path, { params = null, json = null, form = null } = {}) {
  const url = new URL(`/api/${path}.php`, location.origin);
  for (const [k, v] of Object.entries(params || {})) url.searchParams.set(k, v);
  const headers = { 'X-Chytrolin': '1', Accept: 'application/json' };
  if (json) headers['Content-Type'] = 'application/json';
  let res;
  try {
    res = await fetch(url, { method, headers, credentials: 'same-origin', body: json ? JSON.stringify(json) : form });
  } catch (e) {
    throw new ApiError('Nejsi připojený k internetu. Zkus to prosím za chvíli.', 0);
  }
  let data = null;
  try { data = await res.json(); } catch (e) { /* prázdná odpověď */ }
  if (res.status === 401 && path !== 'family_auth') { me = null; render(); }
  if (!res.ok) throw new ApiError(data?.error || 'Něco se pokazilo, zkus to znovu.', res.status);
  return data;
}

/** Nahrání souboru s průběhem (fetch průběh nahrávání neumí). */
function upload(path, form, onProgress) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', `/api/${path}.php`);
    xhr.setRequestHeader('X-Chytrolin', '1');
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.upload.onprogress = (e) => { if (e.lengthComputable) onProgress?.(e.loaded / e.total); };
    xhr.onload = () => {
      let data = null;
      try { data = JSON.parse(xhr.responseText); } catch (e) { /* nic */ }
      if (xhr.status >= 200 && xhr.status < 300) resolve(data);
      else reject(new ApiError(data?.error || (xhr.status === 413 ? 'Soubor je na server moc velký.' : 'Nahrání se nepovedlo.'), xhr.status));
    };
    xhr.onerror = () => reject(new ApiError('Nejsi připojený k internetu.', 0));
    xhr.send(form);
  });
}

// ------------------------------------------------------------------ drobnosti UI

function btn(label, onClick, { cls = '', ic = null, type = 'button', disabled = false } = {}) {
  return h('button', { type, class: `btn ${cls}`.trim(), onclick: onClick, disabled },
    ic ? icon(ic, { size: 22 }) : null, label ? h('span', { text: label }) : null);
}
function note(text, error = false) { return h('p', { class: error ? 'note error' : 'note', text }); }

let toastTimer = null;
function toast(text) {
  let el = document.querySelector('.toast');
  if (!el) el = document.body.appendChild(h('div', { class: 'toast', role: 'status' }));
  el.textContent = text;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 3000);
}

const pad = (n) => String(n).padStart(2, '0');
const WEEKDAYS = ['neděle', 'pondělí', 'úterý', 'středa', 'čtvrtek', 'pátek', 'sobota'];
function ymd(d) { return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; }
function dayTitle(dateStr) {
  const d = new Date(`${dateStr}T00:00`);
  const today = new Date(); today.setHours(0, 0, 0, 0);
  const diff = Math.round((d - today) / 86400000);
  const base = `${WEEKDAYS[d.getDay()]} ${d.getDate()}. ${d.getMonth() + 1}.`;
  return diff === 0 ? `Dnes · ${base}` : diff === 1 ? `Zítra · ${base}` : base.charAt(0).toUpperCase() + base.slice(1);
}
function secs(s) { return `${Math.floor(s / 60)}:${pad(Math.floor(s % 60))}`; }

// ------------------------------------------------------------------ kostra

async function start() {
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/rodina/sw.js', { scope: '/rodina/' }).catch(() => {});
  try {
    me = (await call('GET', 'family_auth')).user;
  } catch (e) {
    me = null;
    if (e.status !== 401) { setChildren(app, note(e.message, true), btn('Zkusit znovu', start, { cls: 'primary' })); return; }
  }
  if (me && !me.can[tabKey(tab)]) tab = ['messages', 'calendar', 'photos'].find((t) => me.can[tabKey(t)]) || 'messages';
  render();
}
const tabKey = (t) => ({ messages: 'messages', calendar: 'calendar', photos: 'photos' }[t]);

let cleanup = null;
function render() {
  cleanup?.();
  cleanup = null;
  if (!me) { renderLogin(); return; }
  const tabs = [
    ['messages', 'Zprávy', 'message'],
    ['calendar', 'Kalendář', 'calendar'],
    ['photos', 'Fotky', 'photos'],
  ].filter(([t]) => me.can[tabKey(t)]);
  const main = h('main', { class: 'main' });
  setChildren(app,
    h('header', { class: 'top' },
      h('div', { class: 'who' }, h('img', { src: '/rodina/icon-192.png', alt: '', class: 'logo' }),
        h('div', {}, h('strong', { text: 'Pro mámu' }), h('small', { text: `Přihlášen: ${me.name}` }))),
      h('button', { class: 'icon-btn', type: 'button', 'aria-label': 'Odhlásit', onclick: logout }, icon('logout', { size: 22 }))),
    main,
    tabs.length > 1 ? h('nav', { class: 'tabs' }, tabs.map(([t, label, ic]) =>
      h('button', { type: 'button', class: t === tab ? 'active' : '', onclick: () => { tab = t; render(); } },
        icon(ic, { size: 24 }), h('span', { text: label })))) : null);
  if (!tabs.length) { main.append(note('Zatím nemáš žádné oprávnění – řekni Janovi.')); return; }
  cleanup = ({ messages: viewMessages, calendar: viewCalendar, photos: viewPhotos })[tab](main) || null;
}

function renderLogin() {
  const user = h('input', { type: 'text', autocomplete: 'username', autocapitalize: 'none', autocorrect: 'off', required: true });
  const pass = h('input', { type: 'password', autocomplete: 'current-password', required: true });
  const err = h('p', { class: 'note error', hidden: true });
  const submit = btn('Přihlásit se', null, { cls: 'primary wide', type: 'submit' });
  const form = h('form', { class: 'card login', onsubmit: async (e) => {
    e.preventDefault();
    submit.disabled = true;
    err.hidden = true;
    try {
      me = (await call('POST', 'family_auth', { json: { action: 'login', username: user.value, password: pass.value } })).user;
      render();
    } catch (ex) {
      err.textContent = ex.message;
      err.hidden = false;
    } finally { submit.disabled = false; }
  } },
  h('img', { src: '/rodina/icon-192.png', alt: '', class: 'login-logo' }),
  h('h1', { text: 'Tablet pro mámu' }),
  h('p', { class: 'muted', text: 'Přihlas se účtem, který ti založil Jan.' }),
  h('label', {}, h('span', { text: 'Jméno' }), user),
  h('label', {}, h('span', { text: 'Heslo' }), pass),
  err, submit);
  setChildren(app, h('main', { class: 'main center' }, form));
}

async function logout() {
  if (!confirm('Odhlásit se z appky?')) return;
  try { await call('POST', 'family_auth', { json: { action: 'logout' } }); } catch (e) { /* stejně odhlásit */ }
  me = null;
  render();
}

// ------------------------------------------------------------------ Zprávy

const REC_MAX_S = 180;
const REC_TYPES = ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus'];

function viewMessages(main) {
  const list = h('div', { class: 'list' });
  const recorder = recorderCard(() => load());
  const text = h('textarea', { rows: 2, maxlength: 1000, placeholder: 'Nebo napiš krátký vzkaz…' });
  const sendText = btn('Poslat vzkaz', async () => {
    if (!text.value.trim()) { text.focus(); return; }
    sendText.disabled = true;
    try {
      await call('POST', 'family_messages', { json: { text: text.value } });
      text.value = '';
      toast('Vzkaz je na tabletu.');
      load();
    } catch (e) { toast(e.message); } finally { sendText.disabled = false; }
  }, { ic: 'send' });
  main.append(
    h('h1', { text: 'Zpráva pro mámu' }),
    recorder.el,
    h('div', { class: 'card' }, text, h('div', { class: 'row end' }, sendText)),
    h('h2', { text: 'Poslané' }), list);

  async function load() {
    try {
      const { messages } = await call('GET', 'family_messages');
      setChildren(list, messages.length ? messages.map(messageItem) : note('Zatím jsi nic neposlal.'));
    } catch (e) { setChildren(list, note(e.message, true)); }
  }
  load();
  const timer = setInterval(load, 30000); // ať je vidět, kdy máma zprávu slyšela
  return () => { clearInterval(timer); recorder.destroy(); };
}

function messageItem(m) {
  const status = m.heard ? `✓ Slyšela ${m.heard_when}` : m.shown ? 'Ukázáno na tabletu' : 'Čeká na tablet';
  return h('div', { class: 'card item' },
    h('div', { class: 'item-head' },
      h('strong', { text: m.kind === 'voice' ? `Hlasová zpráva${m.duration ? ` · ${secs(m.duration)}` : ''}` : 'Vzkaz' }),
      h('small', { text: m.when })),
    m.text ? h('p', { text: m.text }) : null,
    m.audio ? h('audio', { controls: true, preload: 'none', src: m.audio }) : null,
    h('small', { class: m.heard ? 'status ok' : 'status', text: status }));
}

function recorderCard(onSent) {
  const supported = !!(navigator.mediaDevices?.getUserMedia && window.MediaRecorder);
  const el = h('div', { class: 'card recorder' });
  let stream = null, rec = null, chunks = [], blob = null, startedAt = 0, tick = null, url = null;

  const stopStream = () => { stream?.getTracks().forEach((t) => t.stop()); stream = null; };
  const reset = () => {
    clearInterval(tick);
    stopStream();
    if (url) URL.revokeObjectURL(url);
    rec = null; chunks = []; blob = null; url = null;
    idle();
  };

  function idle(msg = null) {
    setChildren(el,
      h('button', { type: 'button', class: 'rec-btn', onclick: begin, disabled: !supported, 'aria-label': 'Nahrát hlasovou zprávu' }, icon('mic', { size: 44 })),
      h('p', { class: 'rec-hint', text: supported ? 'Ťukni a namluv zprávu (nejvýš 3 minuty)' : 'Tenhle prohlížeč neumí nahrávat zvuk.' }),
      msg ? note(msg, true) : null);
  }

  async function begin() {
    try {
      stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } });
    } catch (e) {
      idle('Bez povolení mikrofonu to nejde. Povol ho v nastavení prohlížeče (u iPhonu Nastavení → Safari → Mikrofon).');
      return;
    }
    const mimeType = REC_TYPES.find((t) => MediaRecorder.isTypeSupported(t));
    rec = new MediaRecorder(stream, mimeType ? { mimeType } : undefined);
    chunks = [];
    rec.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data); };
    rec.onstop = () => {
      clearInterval(tick);
      stopStream();
      blob = new Blob(chunks, { type: rec.mimeType || mimeType || 'audio/mp4' });
      review(Math.round((Date.now() - startedAt) / 1000));
    };
    rec.start(1000);
    startedAt = Date.now();
    const time = h('div', { class: 'rec-time', text: '0:00' });
    setChildren(el,
      h('button', { type: 'button', class: 'rec-btn recording', onclick: () => rec?.state === 'recording' && rec.stop(), 'aria-label': 'Zastavit' }, icon('square-stop', { size: 44 })),
      time, h('p', { class: 'rec-hint', text: 'Nahrávám… ťukni pro konec' }));
    tick = setInterval(() => {
      const s = (Date.now() - startedAt) / 1000;
      time.textContent = secs(s);
      if (s >= REC_MAX_S && rec?.state === 'recording') rec.stop();
    }, 250);
  }

  function review(duration) {
    if (!blob || blob.size < 500 || duration < 1) { reset(); idle('Nahrávka je moc krátká, zkus to znovu.'); return; }
    url = URL.createObjectURL(blob);
    const send = btn('Poslat mámě', async () => {
      send.disabled = true;
      const ext = blob.type.includes('webm') ? 'webm' : blob.type.includes('ogg') ? 'ogg' : 'm4a';
      const form = new FormData();
      form.append('audio', blob, `zprava.${ext}`);
      form.append('duration', String(duration));
      try {
        await upload('family_messages', form, (p) => { send.querySelector('span').textContent = `Posílám ${Math.round(p * 100)} %`; });
        toast('Zpráva je na tabletu.');
        reset();
        onSent();
      } catch (e) { toast(e.message); send.disabled = false; send.querySelector('span').textContent = 'Poslat mámě'; }
    }, { cls: 'primary', ic: 'send' });
    setChildren(el,
      h('p', { class: 'rec-hint', text: `Nahráno ${secs(duration)} – poslechni si ji, než ji pošleš` }),
      h('audio', { controls: true, src: url }),
      h('div', { class: 'row' }, btn('Zahodit', reset, { ic: 'trash' }), send));
  }

  idle();
  return { el, destroy: () => { if (rec?.state === 'recording') rec.onstop = null; try { rec?.stop(); } catch (e) { /* nic */ } reset(); } };
}

// ------------------------------------------------------------------ Kalendář

const REMIND = [['', 'Nepřipomínat'], ['0', 'V čas začátku'], ['15', '15 minut předem'], ['30', '30 minut předem'],
  ['60', '1 hodinu předem'], ['120', '2 hodiny předem'], ['1440', 'Den předem']];

function viewCalendar(main) {
  const list = h('div', { class: 'list' });
  main.append(
    h('div', { class: 'row between' }, h('h1', { text: 'Mámin kalendář' }), btn('Přidat', () => eventForm(main, null, load), { cls: 'primary', ic: 'plus' })),
    list);
  async function load() {
    setChildren(list, note('Načítám…'));
    try {
      const { occurrences } = await call('GET', 'family_events');
      if (!occurrences.length) { setChildren(list, note('Na příštích 60 dní nic naplánovaného.')); return; }
      const byDay = new Map();
      for (const o of occurrences) {
        const d = o.start.slice(0, 10);
        if (!byDay.has(d)) byDay.set(d, []);
        byDay.get(d).push(o);
      }
      setChildren(list, [...byDay].map(([d, items]) => h('section', { class: 'day' },
        h('h3', { text: dayTitle(d) }),
        items.map((o) => h('button', { type: 'button', class: 'card event', onclick: () => eventForm(main, o.event_id, load) },
          h('span', { class: 'ev-time', text: o.all_day ? 'celý den' : o.start.slice(11, 16) }),
          h('span', { class: 'ev-body' }, h('strong', { text: o.title }),
            h('small', { text: [o.recurrence === 'yearly' ? 'každý rok' : null, o.remind_minutes !== null ? 'připomene se' : null,
              o.created_by ? `přidal(a) ${o.created_by}` : null].filter(Boolean).join(' · ') })))))));
    } catch (e) { setChildren(list, note(e.message, true)); }
  }
  load();
}

async function eventForm(main, id, onDone) {
  let ev = { title: '', start_date: ymd(new Date()), all_day: false, start_time: '', end_time: '', recurrence: 'none', remind_minutes: 60, note: '' };
  if (id) {
    try { ev = (await call('GET', 'family_events', { params: { id } })).event; } catch (e) { toast(e.message); return; }
  }
  const f = {
    title: h('input', { type: 'text', maxlength: 150, required: true, value: ev.title, placeholder: 'Např. Zubař, Návštěva Honzy' }),
    date: h('input', { type: 'date', required: true, value: ev.start_date }),
    allDay: h('input', { type: 'checkbox', checked: ev.all_day }),
    time: h('input', { type: 'time', value: ev.start_time }),
    endTime: h('input', { type: 'time', value: ev.end_time }),
    remind: h('select', {}, REMIND.map(([v, l]) => h('option', { value: v, text: l, selected: String(ev.remind_minutes ?? '') === v }))),
    yearly: h('input', { type: 'checkbox', checked: ev.recurrence === 'yearly' }),
    note: h('textarea', { rows: 3, maxlength: 2000, placeholder: 'Poznámka (nepovinné)' }),
  };
  f.note.value = ev.note || '';
  const timeRow = h('div', { class: 'grid2' },
    h('label', {}, h('span', { text: 'Od' }), f.time), h('label', {}, h('span', { text: 'Do (nepovinné)' }), f.endTime));
  const syncAllDay = () => { timeRow.hidden = f.allDay.checked; f.time.required = !f.allDay.checked; };
  f.allDay.addEventListener('change', syncAllDay);
  syncAllDay();
  const err = h('p', { class: 'note error', hidden: true });
  const save = btn(id ? 'Uložit' : 'Přidat do kalendáře', null, { cls: 'primary wide', type: 'submit' });

  const sheet = h('div', { class: 'sheet' });
  const close = () => sheet.remove();
  const form = h('form', { class: 'sheet-body', onsubmit: async (e) => {
    e.preventDefault();
    save.disabled = true;
    err.hidden = true;
    try {
      await call('POST', 'family_events', { json: {
        action: id ? 'update' : 'create', id, title: f.title.value, start_date: f.date.value, all_day: f.allDay.checked,
        start_time: f.time.value, end_time: f.allDay.checked ? '' : f.endTime.value, recurrence: f.yearly.checked ? 'yearly' : 'none',
        remind_minutes: f.remind.value, note: f.note.value,
      } });
      toast(id ? 'Uloženo, tablet to uvidí do minuty.' : 'Přidáno, tablet to uvidí do minuty.');
      close();
      onDone();
    } catch (ex) { err.textContent = ex.message; err.hidden = false; } finally { save.disabled = false; }
  } },
  h('div', { class: 'row between' }, h('h2', { text: id ? 'Upravit událost' : 'Nová událost' }),
    h('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Zavřít', onclick: close }, icon('x', { size: 24 }))),
  h('label', {}, h('span', { text: 'Co' }), f.title),
  h('label', {}, h('span', { text: 'Den' }), f.date),
  h('label', { class: 'check' }, f.allDay, h('span', { text: 'Celý den' })),
  timeRow,
  h('label', {}, h('span', { text: 'Připomenout mámě' }), f.remind),
  h('label', { class: 'check' }, f.yearly, h('span', { text: 'Opakovat každý rok (narozeniny, výročí)' })),
  h('label', {}, h('span', { text: 'Poznámka' }), f.note),
  ev.created_by ? h('small', { class: 'muted', text: `Přidal(a) ${ev.created_by}` }) : null,
  err, save,
  id ? btn('Smazat událost', async () => {
    if (!confirm(`Smazat „${ev.title}“ z máminy kalendáře?`)) return;
    try { await call('POST', 'family_events', { json: { action: 'delete', id } }); toast('Smazáno.'); close(); onDone(); } catch (e) { toast(e.message); }
  }, { cls: 'danger wide', ic: 'trash' }) : null);
  sheet.append(h('div', { class: 'sheet-bg', onclick: close }), form);
  document.body.append(sheet);
  if (!id) f.title.focus();
}

// ------------------------------------------------------------------ Fotky

function viewPhotos(main) {
  const input = h('input', { type: 'file', accept: 'image/*', multiple: true, hidden: true });
  const progress = h('div', { class: 'list' });
  const grid = h('div', { class: 'photo-grid' });
  main.append(
    h('h1', { text: 'Fotky na tablet' }),
    h('div', { class: 'card' },
      h('p', { class: 'muted', text: 'Fotky se uloží do rodinné galerie na OneDrivu a máma je hned uvidí na tabletu s popiskem „Nová fotka“.' }),
      btn('Vybrat fotky', () => input.click(), { cls: 'primary wide', ic: 'upload' }), input),
    progress,
    h('h2', { text: 'V galerii' }), grid);

  input.addEventListener('change', async () => {
    const files = [...input.files];
    input.value = '';
    let ok = 0;
    for (const file of files) {
      const bar = h('i');
      const row = h('div', { class: 'card upload' }, h('span', { text: file.name || 'fotka' }), h('div', { class: 'bar' }, bar));
      progress.append(row);
      const form = new FormData();
      form.append('photo', file, file.name || 'fotka.jpg');
      try {
        await upload('family_photos', form, (p) => { bar.style.width = `${Math.round(p * 95)}%`; });
        bar.style.width = '100%';
        row.classList.add('done');
        ok++;
        setTimeout(() => row.remove(), 2500);
      } catch (e) {
        row.classList.add('failed');
        row.append(h('small', { class: 'note error', text: e.message }));
      }
    }
    if (ok) toast(ok === 1 ? 'Fotka je na tabletu.' : `${ok} fotek je na tabletu.`);
    load();
  });

  async function load() {
    try {
      const { photos } = await call('GET', 'family_photos');
      setChildren(grid, photos.length ? photos.map((p) => h('figure', { class: p.hidden ? 'hidden-photo' : '' },
        h('img', { src: p.thumb, alt: '', loading: 'lazy' }),
        h('figcaption', {}, h('span', { text: [p.from, p.when].filter(Boolean).join(' · ') }),
          p.mine ? h('button', { type: 'button', class: 'icon-btn small', 'aria-label': 'Smazat fotku', onclick: async () => {
            if (!confirm('Smazat fotku z tabletu i z OneDrivu?')) return;
            try { await call('POST', 'family_photos', { json: { action: 'delete', id: p.id } }); load(); } catch (e) { toast(e.message); }
          } }, icon('trash', { size: 18 })) : null))) : note('Galerie je zatím prázdná.'));
    } catch (e) { setChildren(grid, note(e.message, true)); }
  }
  load();
}

start();
