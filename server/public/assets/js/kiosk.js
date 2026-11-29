// Skrytý odchod z kiosku pro Jana: 5× rychle ťuknout do levého horního rohu → PIN.
// PIN ověří server, teprve pak Android aplikace ukončí režim kiosku.

import { api } from './api.js';
import { h, button, icon, setChildren } from './ui.js';
import { bridge } from './bridge.js';

const CORNER = 110;      // px
const TAPS = 5;
const WINDOW_MS = 3000;

let taps = [];
const root = document.getElementById('overlay-root');

export function initKioskExit() {
  window.addEventListener('pointerdown', (ev) => {
    if (ev.clientX > CORNER || ev.clientY > CORNER) { taps = []; return; }
    const now = Date.now();
    taps = taps.filter((t) => now - t < WINDOW_MS);
    taps.push(now);
    if (taps.length >= TAPS) { taps = []; showPinPad(); }
  }, { capture: true, passive: true });
}

function showPinPad() {
  let pin = '';
  const dots = h('div', { class: 'pin-dots' });
  const msg = h('div', { class: 'form-error' });
  const draw = () => setChildren(dots, ...Array.from({ length: Math.max(4, pin.length) }, (_, i) => h('i', { class: i < pin.length ? 'on' : '' })));
  const close = () => root.replaceChildren();
  const submit = async () => {
    try {
      await api.post('kiosk_exit', { pin });
      close();
      if (bridge.available()) bridge.exitKiosk();
      else msg.textContent = 'PIN je správný, ale aplikace neběží v kiosku.';
    } catch (e) {
      pin = ''; draw();
      msg.textContent = e.message;
    }
  };
  const key = (d) => button(d, () => { if (pin.length < 8) { pin += d; draw(); msg.textContent = ''; } }, { cls: 'pin-key' });
  const pad = h('div', { class: 'pin-pad' },
    ...'123456789'.split('').map(key),
    button('', () => { pin = pin.slice(0, -1); draw(); }, { icon: 'arrow-left', cls: 'pin-key', ariaLabel: 'Smazat' }),
    key('0'),
    button('', submit, { icon: 'check', cls: 'pin-key primary', ariaLabel: 'Potvrdit' }),
  );
  root.replaceChildren(h('div', { class: 'overlay' },
    h('div', { class: 'dialog pin-dialog' },
      h('div', { class: 'section-title', text: 'Servisní odchod z aplikace' }),
      dots, pad, msg,
      button('Zrušit', close, { cls: 'quiet', icon: 'x' }),
    )));
  draw();
}
