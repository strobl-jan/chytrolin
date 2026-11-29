// Bezpečný přístup k mostu z Android aplikace (window.ChytrolinBridge).
// V běžném prohlížeči most neexistuje – funkce pak nic nedělají a aplikace jede dál.

const native = () => window.ChytrolinBridge || null;

function call(name, ...args) {
  const b = native();
  if (!b || typeof b[name] !== 'function') return undefined;
  try { return b[name](...args); } catch (e) { console.warn('bridge', name, e); return undefined; }
}

export const bridge = {
  available: () => Boolean(native()),
  /** {apkVersionCode, apkVersionName, battery, charging, deviceOwner, ttsReady} nebo null */
  status() {
    const raw = call('getStatus');
    if (!raw) return null;
    try { return JSON.parse(raw); } catch (e) { return null; }
  },
  checkForUpdate: () => call('checkForUpdate'),
  exitKiosk: () => call('exitKiosk'),
  /** Jas displeje 0–1, nebo -1 = podle systému */
  setBrightness: (v) => call('setBrightness', Number(v)),
};
