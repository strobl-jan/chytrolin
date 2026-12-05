// Chytrolín – vstupní bod aplikace pro tablet.

import { api, onOfflineChange } from './api.js';
import { go } from './ui.js';
import { initIdle, idleSeconds, setKeepAwake } from './idle.js';
import { initReminders, isActive as reminderActive } from './reminders.js';
import * as saver from './modules/screensaver.js';
import { bridge } from './bridge.js';
import { initKioskExit } from './kiosk.js';
import { initAssistant, isActive as assistantActive, setAlarmDismiss } from './assistant.js';
import { initAlerts, isRinging } from './alerts.js';
import { initMessages, isActive as messageActive } from './messages.js';
import { initMorning, isActive as morningActive } from './morning.js';
import { isReplying } from './reply.js';
import home from './modules/home.js';
import weather from './modules/weather.js';
import calendar from './modules/calendar.js';
import eventForm from './modules/event-form.js';
import recipes from './modules/recipes.js';
import recipe from './modules/recipe.js';
import cooking from './modules/cooking.js';
import news from './modules/news.js';
import ideas from './modules/ideas.js';
import radar from './modules/radar.js';
import radio from './modules/radio.js';
import videos from './modules/videos.js';
import family from './modules/family.js';
import shopping from './modules/shopping.js';
import { initSidebar } from './sidebar.js';

const config = JSON.parse(document.getElementById('app-config').textContent);
const screen = document.getElementById('screen');
const sidebar = initSidebar(document.getElementById('sidebar'), config);

// Pozadí: vlastní fotka z adminu (když je), jinak výchozí zelená scéna z CSS
(() => {
  if (!config.background) return;
  const img = new Image();
  img.onload = () => {
    const bg = document.getElementById('bg');
    bg.style.setProperty('--bg-url', `url("${img.src}")`);
    bg.classList.add('photo');
  };
  img.src = `/api/background.php?v=${encodeURIComponent(config.background)}`;
})();

const routes = {
  home,
  weather,
  calendar,
  'event-new': eventForm,
  recipes,
  recipe,
  cook: cooking,
  news,
  ideas,
  radar,
  radio,
  videos,
  family,
  shopping,
};

let currentName = null;
let cleanup = null;
let renderToken = 0;

function parseHash() {
  const parts = location.hash.replace(/^#\/?/, '').split('/').filter(Boolean).map(decodeURIComponent);
  const name = routes[parts[0]] ? parts[0] : 'home';
  return { name, params: routes[parts[0]] ? parts.slice(1) : [] };
}

async function render() {
  const { name, params } = parseHash();
  const token = ++renderToken;
  if (typeof cleanup === 'function') {
    try { cleanup(); } catch (e) { console.error(e); }
  }
  cleanup = null;
  currentName = name;
  sidebar.setActive(name);
  const mod = routes[name];
  setKeepAwake(Boolean(mod.keepAwake));
  screen.replaceChildren();
  screen.scrollTop = 0;
  try {
    const result = await mod.render(screen, params, { config });
    if (token === renderToken) cleanup = result;
    else if (typeof result === 'function') result();
  } catch (e) {
    console.error(e);
  }
}

window.addEventListener('hashchange', render);

// --------------------------------------------------------------- světlé / tmavé téma
// Ve dne světlé (čitelnost v osvětlené kuchyni), večer a v noci tmavé.
const DARK_FROM = 20 * 60;      // 20:00
const DARK_TO = 6 * 60 + 30;    // 6:30
function applyTheme() {
  const d = new Date();
  const m = d.getHours() * 60 + d.getMinutes();
  const dark = m >= DARK_FROM || m < DARK_TO;
  const forced = new URLSearchParams(location.search).get('theme'); // pro test: ?theme=dark
  document.documentElement.dataset.theme = forced || (dark ? 'dark' : 'light');
}
applyTheme();
setInterval(applyTheme, 60000);

// --------------------------------------------------------------- offline banner
const banner = document.getElementById('offline-banner');
onOfflineChange((off) => { banner.hidden = !off; });

// --------------------------------------------------------------- nečinnost, spořič, připomínky
initIdle({
  config,
  isHome: () => currentName === 'home',
  goHome: () => go('home'),
  isBlocked: () => reminderActive() || assistantActive() || isRinging() || messageActive() || morningActive() || isReplying(),
  saver,
});

initReminders({
  assistantName: config.assistantName,
  onShow: () => saver.hide(),
});

initAlerts({
  onRing: () => saver.hide(),
  setVoiceDismiss: (fn) => setAlarmDismiss(fn), // „vypni“ / „stop“ bez oslovení, jen během zvonění
});

initMessages({
  onShow: () => saver.hide(),
  isBusy: () => reminderActive() || isRinging() || assistantActive() || morningActive(),
});

initMorning({
  onShow: () => saver.hide(),
  isBusy: () => reminderActive() || isRinging() || assistantActive() || messageActive(),
});

// --------------------------------------------------------------- hlášení stavu a aktualizace
// Každých 5 min tablet nahlásí baterii a verze. Server vrátí verzi webu a příkaz z adminu.
// Novou verzi webu načteme, až je tablet v klidu.
const HEARTBEAT_MS = 5 * 60 * 1000;
let pendingVersion = null;

async function heartbeat() {
  const st = bridge.status() || {};
  try {
    const data = await api.post('heartbeat', {
      battery: st.battery ?? null,
      charging: st.charging ?? null,
      apk_version_code: st.apkVersionCode ?? null,
      apk_version_name: st.apkVersionName ?? null,
      web_version: config.version,
    });
    if (data.action === 'reload') return reloadApp(data.version);
    if (data.action === 'update_apk') bridge.checkForUpdate();
    if (data.version && data.version !== config.version) pendingVersion = data.version;
  } catch (e) { /* offline – zkusíme příště */ }
  maybeApplyUpdate();
}

function maybeApplyUpdate() {
  if (!pendingVersion || reminderActive() || assistantActive() || isRinging() || messageActive() || morningActive() || isReplying()) return;
  const calm = saver.isVisible() || (currentName === 'home' && idleSeconds() > 60);
  if (calm) reloadApp(pendingVersion);
}

/** Před reloadem nainstalujeme nový service worker, ať se nenačtou staré soubory z cache. */
async function reloadApp(version) {
  if ('serviceWorker' in navigator && window.isSecureContext && version) {
    try {
      const reg = await navigator.serviceWorker.register(`/sw.js?v=${encodeURIComponent(version)}`);
      const deadline = Date.now() + 30000;
      while (Date.now() < deadline && !reg.active?.scriptURL.includes(encodeURIComponent(version))) {
        await new Promise((r) => setTimeout(r, 500));
      }
    } catch (e) { /* reload i tak */ }
  }
  location.reload();
}

setTimeout(heartbeat, 3000);
setInterval(heartbeat, HEARTBEAT_MS);
setInterval(maybeApplyUpdate, 30000);
initKioskExit();
initAssistant(config, { screen: () => currentName });

// --------------------------------------------------------------- service worker (offline)
if ('serviceWorker' in navigator && window.isSecureContext) {
  navigator.serviceWorker.register(`/sw.js?v=${encodeURIComponent(config.version)}`).catch((e) => console.warn('SW', e));
}

render();
