// Jiskra – animovaný avatar Chytrolína (Canvas 2D, bez knihoven).
//
// Tvar: měkký oranžový „kámen“ z 12 bodů, jejichž poloměr jemně vlní součet dvou sinusů.
// Body se spojují kvadratickými křivkami přes středy hran → hladký obrys bez hran.
// Charakter dávají oči: dvě svislé štěrbiny, které mrkají, rozhlížejí se a otočí se za dotykem.
//
// Stavy: idle · listening (reaguje na hlasitost) · thinking · speaking · sleeping · reminder · error
// Všechny instance (domovská obrazovka, okno asistenta) sdílejí stav přes avatarBus.
// Šetří výkon: 30 fps v klidu, 60 fps při poslechu/mluvení, 10 fps ve spánku, stop při skryté stránce.

const TAU = Math.PI * 2;
const N = 12;
const REDUCED = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

// ---------------------------------------------------------------- sdílený stav
class AvatarBus extends EventTarget {
  constructor() { super(); this.state = 'idle'; this.level = 0; }
  set(state) {
    if (state === this.state) return;
    this.state = state;
    this.dispatchEvent(new CustomEvent('state', { detail: state }));
  }
  /** Hlasitost 0–1 (mikrofon při poslechu, obálka řeči při mluvení). */
  setLevel(v) { this.level = Math.max(0, Math.min(1, v)); }
}
export const avatarBus = new AvatarBus();

// Cílové parametry pro jednotlivé stavy (mezi nimi se plynule přechází ~400 ms)
const STATES = {
  idle:      { amp: 0.035, speed: 1.0, eyeH: 1.0, eyeW: 1.0, ring: 0, dim: 0, scale: 1.00, fps: 30 },
  listening: { amp: 0.05,  speed: 1.6, eyeH: 1.05, eyeW: 1.25, ring: 1, dim: 0, scale: 1.06, fps: 60 },
  thinking:  { amp: 0.06,  speed: 2.2, eyeH: 0.55, eyeW: 1.0, ring: 0, dim: 0, scale: 1.00, fps: 45 },
  speaking:  { amp: 0.045, speed: 1.4, eyeH: 0.95, eyeW: 1.05, ring: 0, dim: 0, scale: 1.02, fps: 60 },
  sleeping:  { amp: 0.02,  speed: 0.5, eyeH: 0.0, eyeW: 1.0, ring: 0, dim: 1, scale: 0.94, fps: 10 },
  reminder:  { amp: 0.04,  speed: 1.2, eyeH: 1.15, eyeW: 1.2, ring: 0, dim: 0, scale: 1.08, fps: 45 },
  error:     { amp: 0.02,  speed: 0.6, eyeH: 0.8, eyeW: 1.0, ring: 0, dim: 0.7, scale: 0.98, fps: 20 },
};

const lerp = (a, b, t) => a + (b - a) * t;

export class Avatar {
  /**
   * @param {HTMLCanvasElement} canvas  velikost určuje CSS (čtverec)
   */
  constructor(canvas) {
    this.canvas = canvas;
    this.ctx = canvas.getContext('2d');
    this.t = Math.random() * 100;
    this.p = { ...STATES[avatarBus.state] };
    this.level = 0;
    this.gaze = { x: 0, y: 0, tx: 0, ty: 0, next: 0 };
    this.blink = { at: performance.now() + 4000 + Math.random() * 3000, phase: 0 };
    this.pop = 0;
    this.last = 0;
    this.running = false;
    this.raf = null;
    this.timer = null;

    this.onState = () => { if (avatarBus.state === 'reminder') this.pop = 1; this.wake(); };
    this.onVisibility = () => (document.hidden ? this.stop() : this.start());
    this.onPointer = (ev) => this.lookAt(ev.clientX, ev.clientY);
    avatarBus.addEventListener('state', this.onState);
    document.addEventListener('visibilitychange', this.onVisibility);
    window.addEventListener('pointerdown', this.onPointer, { passive: true });
    this.resizeObserver = new ResizeObserver(() => this.resize());
    this.resizeObserver.observe(canvas);
    this.resize();
    this.start();
  }

  resize() {
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const size = this.canvas.clientWidth || 280;
    this.canvas.width = Math.round(size * dpr);
    this.canvas.height = Math.round(size * dpr);
    this.scale = dpr;
    this.size = size;
    this.draw(performance.now());
  }

  /** Otočí oči za dotykem na obrazovce. */
  lookAt(x, y) {
    const r = this.canvas.getBoundingClientRect();
    if (!r.width) return;
    const dx = x - (r.left + r.width / 2);
    const dy = y - (r.top + r.height / 2);
    const d = Math.hypot(dx, dy) || 1;
    this.gaze.tx = (dx / d) * Math.min(1, d / 400);
    this.gaze.ty = (dy / d) * Math.min(1, d / 400) * 0.7;
    this.gaze.next = performance.now() + 2500;
  }

  start() {
    if (this.running || document.hidden) return;
    this.running = true;
    this.last = performance.now();
    this.loop();
  }

  stop() {
    this.running = false;
    cancelAnimationFrame(this.raf);
    clearTimeout(this.timer);
  }

  wake() { if (!this.running) this.start(); }

  destroy() {
    this.stop();
    this.resizeObserver.disconnect();
    avatarBus.removeEventListener('state', this.onState);
    document.removeEventListener('visibilitychange', this.onVisibility);
    window.removeEventListener('pointerdown', this.onPointer);
  }

  loop() {
    if (!this.running) return;
    const now = performance.now();
    const dt = Math.min(0.1, (now - this.last) / 1000);
    this.last = now;
    this.update(dt, now);
    this.draw(now);
    const fps = REDUCED ? 10 : this.p.fps;
    if (fps >= 45) this.raf = requestAnimationFrame(() => this.loop());
    else this.timer = setTimeout(() => { this.raf = requestAnimationFrame(() => this.loop()); }, 1000 / fps);
  }

  update(dt, now) {
    const target = STATES[avatarBus.state] || STATES.idle;
    const k = 1 - Math.exp(-dt / 0.14); // přechod ~400 ms
    for (const key of Object.keys(target)) {
      this.p[key] = key === 'fps' ? target.fps : lerp(this.p[key], target[key], k);
    }
    this.t += dt * this.p.speed;
    this.level = lerp(this.level, avatarBus.level, 1 - Math.exp(-dt / 0.08));

    // Pohled: občas se rozhlédne
    if (now > this.gaze.next) {
      const look = Math.random() < 0.55;
      this.gaze.tx = look ? (Math.random() * 2 - 1) * 0.8 : 0;
      this.gaze.ty = look ? (Math.random() * 2 - 1) * 0.4 : 0;
      this.gaze.next = now + 3500 + Math.random() * 5000;
    }
    if (avatarBus.state === 'thinking') {
      this.gaze.tx = Math.sin(now / 900) * 0.7;
      this.gaze.ty = -0.35;
    }
    this.gaze.x = lerp(this.gaze.x, this.gaze.tx, 1 - Math.exp(-dt / 0.18));
    this.gaze.y = lerp(this.gaze.y, this.gaze.ty, 1 - Math.exp(-dt / 0.18));

    // Mrkání každé 3–7 s (120 ms)
    if (now > this.blink.at) {
      this.blink.phase = Math.min(1, (now - this.blink.at) / 120);
      if (now - this.blink.at > 240) {
        this.blink.at = now + 3000 + Math.random() * 4000;
        this.blink.phase = 0;
      }
    }
    // Připomínka: pružný „poskok“ každé 2 s
    if (avatarBus.state === 'reminder' && (now % 2000) < dt * 1000 + 16) this.pop = 1;
    this.pop = Math.max(0, this.pop - dt * 1.6);
  }

  draw(now) {
    const { ctx, scale } = this;
    const S = this.size;
    if (!S) return;
    ctx.setTransform(scale, 0, 0, scale, 0, 0);
    ctx.clearRect(0, 0, S, S);

    const p = this.p;
    const state = avatarBus.state;
    const t = REDUCED ? 0 : this.t;
    const cx = S / 2;
    const cy = S * 0.5;
    const breath = REDUCED ? 0 : Math.sin(now / (state === 'sleeping' ? 1300 : 650)) * 0.015;
    const popK = this.pop > 0 ? Math.sin(this.pop * Math.PI) * 0.12 : 0;
    const speakEnv = state === 'speaking' && !REDUCED ? (0.5 + 0.5 * Math.sin(now / 95)) * (0.6 + 0.4 * Math.sin(now / 410)) : 0;
    let R = S * 0.29 * (p.scale + breath + popK + (state === 'listening' ? this.level * 0.08 : 0));
    const squashY = 1 - speakEnv * 0.045;
    const squashX = 1 + speakEnv * 0.03;

    // Body obrysu
    const pts = [];
    const amp = REDUCED ? 0 : p.amp + (state === 'listening' ? this.level * 0.1 : 0);
    for (let i = 0; i < N; i++) {
      const a = (i / N) * TAU;
      let n = 0.6 * Math.sin(i * 1.7 + t * 1.3) + 0.4 * Math.sin(i * 2.9 - t * 0.9 + 1.7);
      if (state === 'thinking' && !REDUCED) n += 1.6 * Math.pow(Math.max(0, Math.cos(a - t * 2.0)), 3);
      const r = R * (1 + amp * n);
      pts.push([cx + Math.cos(a) * r * squashX, cy + Math.sin(a) * r * squashY]);
    }

    // Prstenec při poslechu (roste s hlasitostí)
    if (p.ring > 0.02) {
      const maxR = S * 0.49;
      ctx.beginPath();
      ctx.arc(cx, cy, Math.min(maxR, R * (1.18 + this.level * 0.22)), 0, TAU);
      ctx.lineWidth = Math.max(2, S * 0.012);
      ctx.strokeStyle = `rgba(255, 91, 31, ${0.22 + this.level * 0.5 * p.ring})`;
      ctx.stroke();
      ctx.beginPath();
      ctx.arc(cx, cy, Math.min(maxR, R * (1.34 + this.level * 0.3)), 0, TAU);
      ctx.lineWidth = Math.max(1.5, S * 0.006);
      ctx.strokeStyle = `rgba(255, 91, 31, ${0.1 + this.level * 0.25 * p.ring})`;
      ctx.stroke();
    }

    // Stín pod tvarem (radiální gradient, žádný blur filtr)
    const shY = cy + R * 1.12;
    const sh = ctx.createRadialGradient(cx, shY, 0, cx, shY, R * 0.95);
    sh.addColorStop(0, `rgba(20, 23, 26, ${0.16 * (1 - p.dim * 0.6)})`);
    sh.addColorStop(1, 'rgba(20, 23, 26, 0)');
    ctx.fillStyle = sh;
    ctx.beginPath();
    ctx.ellipse(cx, shY, R * 0.95, R * 0.2, 0, 0, TAU);
    ctx.fill();

    // Tělo
    ctx.beginPath();
    const mid = (a, b) => [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
    let m = mid(pts[N - 1], pts[0]);
    ctx.moveTo(m[0], m[1]);
    for (let i = 0; i < N; i++) {
      const nxt = pts[(i + 1) % N];
      m = mid(pts[i], nxt);
      ctx.quadraticCurveTo(pts[i][0], pts[i][1], m[0], m[1]);
    }
    ctx.closePath();
    const g = ctx.createRadialGradient(cx - R * 0.35, cy - R * 0.4, R * 0.1, cx, cy, R * 1.15);
    const grey = state === 'error';
    const c1 = grey ? [176, 182, 189] : mixRgb([255, 140, 87], [120, 62, 40], p.dim);
    const c2 = grey ? [120, 128, 137] : mixRgb([242, 71, 15], [86, 40, 28], p.dim);
    g.addColorStop(0, rgb(c1));
    g.addColorStop(1, rgb(c2));
    ctx.fillStyle = g;
    ctx.fill();

    // Odlesk
    ctx.fillStyle = `rgba(255, 255, 255, ${0.28 * (1 - p.dim)})`;
    ctx.beginPath();
    ctx.ellipse(cx - R * 0.38, cy - R * 0.48, R * 0.22, R * 0.12, -0.6, 0, TAU);
    ctx.fill();

    // Oči
    const eyeColor = '#14171A';
    const gx = this.gaze.x * R * 0.22;
    const gy = this.gaze.y * R * 0.22;
    const ew = R * 0.13 * p.eyeW;
    const blinkK = 1 - Math.sin(this.blink.phase * Math.PI);
    const eh = R * 0.38 * p.eyeH * (state === 'sleeping' ? 0 : blinkK);
    const ex = R * 0.27;
    const ey = cy - R * 0.06 + gy;
    ctx.fillStyle = eyeColor;
    for (const side of [-1, 1]) {
      const x = cx + side * ex + gx;
      if (eh < R * 0.05) {
        // zavřené oko = vodorovná čárka
        ctx.beginPath();
        ctx.lineCap = 'round';
        ctx.lineWidth = Math.max(2, R * 0.06);
        ctx.strokeStyle = eyeColor;
        ctx.moveTo(x - ew * 0.9, ey + R * 0.04);
        ctx.lineTo(x + ew * 0.9, ey + R * 0.04);
        ctx.stroke();
      } else {
        roundRect(ctx, x - ew / 2, ey - eh / 2, ew, eh, ew / 2);
        ctx.fill();
      }
    }

    // Přemýšlí: tři tečky obíhají kolem
    if (state === 'thinking') {
      for (let i = 0; i < 3; i++) {
        const a = now / 520 + i * (TAU / 3);
        const r = R * 1.32;
        ctx.fillStyle = `rgba(255, 91, 31, ${0.85 - i * 0.2})`;
        ctx.beginPath();
        ctx.arc(cx + Math.cos(a) * r, cy + Math.sin(a) * r, Math.max(3, R * 0.07), 0, TAU);
        ctx.fill();
      }
    }
  }
}

function roundRect(ctx, x, y, w, h, r) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}

const mixRgb = (a, b, k) => a.map((v, i) => Math.round(v + (b[i] - v) * k));
const rgb = (c) => `rgb(${c[0]}, ${c[1]}, ${c[2]})`;
