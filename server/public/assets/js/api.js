// Volání JSON API serveru. Sleduje, jestli jsme online (pro banner „Bez internetu“).

export class ApiError extends Error {
  constructor(message, status = 0, offline = false) {
    super(message);
    this.status = status;
    this.offline = offline;
  }
}

let offline = false;
const listeners = new Set();

export function onOfflineChange(fn) { listeners.add(fn); fn(offline); }
export function isOffline() { return offline; }

function setOffline(value) {
  if (value === offline) return;
  offline = value;
  listeners.forEach((fn) => fn(offline));
}

window.addEventListener('offline', () => setOffline(true));

async function request(method, path, { params = null, body = null } = {}) {
  const url = new URL(`/api/${path}.php`, location.origin);
  if (params) {
    for (const [k, v] of Object.entries(params)) {
      if (v !== null && v !== undefined && v !== '') url.searchParams.set(k, v);
    }
  }
  const headers = { 'X-Chytrolin': '1', Accept: 'application/json' };
  if (body) headers['Content-Type'] = 'application/json';

  let res;
  try {
    res = await fetch(url, {
      method,
      headers,
      credentials: 'same-origin',
      body: body ? JSON.stringify(body) : undefined,
    });
  } catch (e) {
    setOffline(true);
    throw new ApiError('Teď nejsem připojený k internetu. Zkuste to prosím za chvíli.', 0, true);
  }

  const fromCache = res.headers.get('X-Chytrolin-Offline') === '1';
  setOffline(fromCache);

  let data = null;
  try { data = await res.json(); } catch (e) { /* prázdná nebo neplatná odpověď */ }

  if (res.status === 401) {
    // Zařízení bylo odpárováno → index ukáže párovací obrazovku
    if (!sessionStorageGet('reloaded401')) {
      sessionStorageSet('reloaded401', '1');
      location.reload();
    }
  }
  if (!res.ok) {
    throw new ApiError(data?.error || 'Něco se nepovedlo. Zkuste to prosím znovu.', res.status, fromCache);
  }
  sessionStorageSet('reloaded401', '');
  return data;
}

function sessionStorageGet(k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }
function sessionStorageSet(k, v) { try { sessionStorage.setItem(k, v); } catch (e) { /* nevadí */ } }

export const api = {
  get: (path, params) => request('GET', path, { params }),
  post: (path, body) => request('POST', path, { body }),
  /** Odeslání souboru (nahrávka pro asistenta) jako multipart/form-data. */
  async upload(path, fields) {
    const form = new FormData();
    for (const [k, v] of Object.entries(fields)) form.append(k, v);
    let res;
    try {
      res = await fetch(`/api/${path}.php`, { method: 'POST', body: form, credentials: 'same-origin', headers: { 'X-Chytrolin': '1' } });
    } catch (e) {
      setOffline(true);
      throw new ApiError('Teď nejsem připojený k internetu. Zkuste to prosím za chvíli.', 0, true);
    }
    setOffline(false);
    let data = null;
    try { data = await res.json(); } catch (e) { /* nic */ }
    if (!res.ok) throw new ApiError(data?.error || 'Něco se nepovedlo. Zkuste to prosím znovu.', res.status);
    return data;
  },
};
