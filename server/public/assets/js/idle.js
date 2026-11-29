// Nečinnost: po 2 min návrat domů, po 5 min spořič, v noci po 1 min noční hodiny.
// Obrazovky s keepAwake (vařicí režim) nečinnost ignorují.

import { isNight } from './ui.js';

const NIGHT_IDLE_SECONDS = 60;

let lastActivity = Date.now();
let keepAwake = false;

export function idleSeconds() { return (Date.now() - lastActivity) / 1000; }
export function markActivity() { lastActivity = Date.now(); }
export function setKeepAwake(value) { keepAwake = Boolean(value); markActivity(); }
export function isKeepAwake() { return keepAwake; }

/**
 * @param {object} o
 * @param {object} o.config        konfigurace z serveru
 * @param {() => boolean} o.isHome
 * @param {() => void} o.goHome
 * @param {() => boolean} o.isBlocked  např. otevřená připomínka
 * @param {object} o.saver           {show(mode), hide(), isVisible(), mode()}
 */
export function initIdle({ config, isHome, goHome, isBlocked, saver }) {
  for (const type of ['pointerdown', 'keydown', 'touchstart']) {
    window.addEventListener(type, markActivity, { capture: true, passive: true });
  }

  setInterval(() => {
    if (isBlocked()) { markActivity(); return; }
    if (keepAwake) return;
    const idle = idleSeconds();
    const night = isNight(new Date(), config.nightStart, config.nightEnd);

    if (idle >= config.idleHomeSeconds && !isHome()) goHome();

    if (night && idle >= NIGHT_IDLE_SECONDS) {
      if (!saver.isVisible() || saver.mode() !== 'night') saver.show('night');
    } else if (idle >= config.screensaverSeconds) {
      if (!saver.isVisible() || (saver.mode() === 'night' && !night)) saver.show('day');
    }
  }, 5000);
}
