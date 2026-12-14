/**
 * Relógio de espera — temporizador visual para transições e esperas.
 *
 * Transforma o tempo em algo concreto: um disco colorido (estilo Time Timer)
 * que encolhe no sentido anti-horário até sumir. As cores seguem um
 * semáforo suave: verde enquanto há bastante tempo, amarelo nos últimos 25%
 * e vermelho quando o tempo acaba.
 *
 * Cuidados sensoriais: sem tique-taque, sem piscar; alerta final com um som
 * suave (ou só visual, com vibração opcional) e, por padrão, sem números na
 * tela da criança. O adulto pode espiar o tempo restante no botão "Ver tempo".
 */
import { el } from '../engine/TherapeuticEngine.js';

const STORE_KEY = 'prumo:timer';
const PRESETS = [1, 2, 3, 5, 10, 15, 20, 30];
const SUGGESTIONS = ['Passear', 'Lanche', 'Brincar', 'Banho', 'Hora de dormir', 'O bolo ficar pronto'];
const COLORS = { green: '#8fc59f', yellow: '#f0cf74', red: '#e8a091' };
const WARN_AT = 0.25; // amarelo nos últimos 25%
const BLEND = 0.04;   // transição suave de cor (sem trocas bruscas)

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const SVG_NS = 'http://www.w3.org/2000/svg';
const svg = (tag, attrs = {}) => {
  const node = document.createElementNS(SVG_NS, tag);
  for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, String(v));
  return node;
};

/** Mistura duas cores hexadecimais (t de 0 a 1). */
function mix(a, b, t) {
  const pa = [1, 3, 5].map((i) => parseInt(a.slice(i, i + 2), 16));
  const pb = [1, 3, 5].map((i) => parseInt(b.slice(i, i + 2), 16));
  return '#' + pa.map((v, i) => Math.round(v + (pb[i] - v) * t).toString(16).padStart(2, '0')).join('');
}

/** Cor do disco conforme a fração de tempo que ainda resta. */
export function colorFor(fraction) {
  if (fraction <= 0) return COLORS.red;
  if (fraction >= WARN_AT + BLEND) return COLORS.green;
  if (fraction <= WARN_AT) return COLORS.yellow;
  return mix(COLORS.yellow, COLORS.green, (fraction - WARN_AT) / BLEND);
}

/** Setor do disco: começa às 12 h e vai no sentido horário; encolhe no anti-horário. */
export function sectorPath(fraction, c, r) {
  if (fraction <= 0) return '';
  if (fraction >= 0.9999) return `M ${c} ${c - r} A ${r} ${r} 0 1 1 ${c - 0.001} ${c - r} Z`;
  const a = fraction * 2 * Math.PI;
  const x = c + r * Math.sin(a);
  const y = c - r * Math.cos(a);
  return `M ${c} ${c} L ${c} ${c - r} A ${r} ${r} 0 ${fraction > 0.5 ? 1 : 0} 1 ${x.toFixed(2)} ${y.toFixed(2)} Z`;
}

function formatClock(ms) {
  const total = Math.max(0, Math.ceil(ms / 1000));
  const m = Math.floor(total / 60);
  const s = total % 60;
  return `${m}:${String(s).padStart(2, '0')}`;
}

function formatSpoken(ms) {
  const total = Math.max(0, Math.ceil(ms / 1000));
  const m = Math.floor(total / 60);
  const s = total % 60;
  if (m === 0) return `${s} s`;
  return s ? `${m} min ${s} s` : `${m} min`;
}

/* -------------------------------------------------------------------------- */
/* Alerta suave: três notas baixas e lentas (senoides), sem estridência.      */
/* -------------------------------------------------------------------------- */
class SoftChime {
  constructor() { this.ctx = null; }

  /** Precisa ser chamado num gesto do usuário (política de autoplay). */
  unlock() {
    if (!this.ctx) {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      this.ctx = new Ctx();
    }
    if (this.ctx.state === 'suspended') this.ctx.resume();
  }

  play() {
    this.unlock();
    const ctx = this.ctx;
    if (!ctx) return;
    [659.25, 523.25, 392].forEach((freq, i) => {
      const t0 = ctx.currentTime + i * 0.55;
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.value = freq;
      gain.gain.setValueAtTime(0.0001, t0);
      gain.gain.exponentialRampToValueAtTime(0.05, t0 + 0.08);
      gain.gain.exponentialRampToValueAtTime(0.0001, t0 + 1.4);
      osc.connect(gain).connect(ctx.destination);
      osc.start(t0);
      osc.stop(t0 + 1.5);
    });
  }
}

class VisualTimer {
  constructor(root, config) {
    this.root = root;
    this.config = config;
    this.chime = new SoftChime();
    this.prefs = this.loadPrefs();
    this.state = 'idle'; // idle | running | paused | done
    this.wakeLock = null;

    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible' && this.state === 'running') this.keepAwake();
    });
    this.showSetup();
  }

  /* ----------------------------- Preferências ---------------------------- */

  loadPrefs() {
    const defaults = { minutes: 5, label: '', alert: 'sound', vibrate: false, showNumbers: false };
    try {
      const saved = JSON.parse(localStorage.getItem(STORE_KEY) || '{}');
      return { ...defaults, ...saved };
    } catch {
      return defaults;
    }
  }

  savePrefs() {
    try { localStorage.setItem(STORE_KEY, JSON.stringify(this.prefs)); } catch { /* modo privado */ }
  }

  /* ------------------------------ Configuração --------------------------- */

  showSetup() {
    this.stopLoop();
    this.releaseWake();
    this.state = 'idle';
    const p = this.prefs;

    const minutesInput = el('input', {
      type: 'number', id: 'vt-minutes', class: 'vt-number', min: '1', max: '120', step: '1', value: String(p.minutes), inputmode: 'numeric',
    });
    const presetButtons = PRESETS.map((m) => el('button', {
      type: 'button', class: 'vt-chip', 'aria-pressed': String(m === Number(p.minutes)),
      onclick: () => { minutesInput.value = String(m); syncPresets(); },
    }, `${m} min`));
    const syncPresets = () => {
      presetButtons.forEach((b, i) => b.setAttribute('aria-pressed', String(PRESETS[i] === Number(minutesInput.value))));
    };
    minutesInput.addEventListener('input', syncPresets);

    const labelInput = el('input', {
      type: 'text', id: 'vt-label', class: 'vt-text', maxlength: '40', value: p.label, placeholder: 'Ex.: sair para passear', autocomplete: 'off',
    });
    const suggestions = SUGGESTIONS.map((s) => el('button', {
      type: 'button', class: 'vt-chip vt-chip--soft', onclick: () => { labelInput.value = s; },
    }, s));

    const radio = (value, text, hint) => el('label', { class: 'vt-option' },
      el('input', { type: 'radio', name: 'vt-alert', value, checked: p.alert === value }),
      el('span', {}, el('strong', {}, text), el('span', { class: 'vt-hint' }, hint)));

    const vibrate = el('input', { type: 'checkbox', id: 'vt-vibrate', checked: !!p.vibrate });
    const numbers = el('input', { type: 'checkbox', id: 'vt-numbers', checked: !!p.showNumbers });
    const canVibrate = typeof navigator.vibrate === 'function';

    const form = el('form', { class: 'vt-setup', novalidate: true },
      el('header', { class: 'vt-setup__head' },
        el('h1', { class: 'sm-title' }, 'Relógio de espera'),
        el('p', { class: 'sm-subtitle' }, 'O disco colorido vai diminuindo até sumir. Verde: ainda tem tempo. Amarelo: está quase. Vermelho: acabou.')),

      el('fieldset', { class: 'vt-field' },
        el('legend', {}, 'Quanto tempo?'),
        el('div', { class: 'vt-chips' }, presetButtons),
        el('label', { class: 'vt-inline', for: 'vt-minutes' }, 'Outro valor:', minutesInput, 'minutos')),

      el('fieldset', { class: 'vt-field' },
        el('legend', {}, 'O que vem depois? ', el('span', { class: 'vt-hint' }, '(opcional)')),
        labelInput,
        el('div', { class: 'vt-chips' }, suggestions),
        el('p', { class: 'vt-hint' }, 'Use também para esperar coisas boas, para o relógio não virar só “fim da brincadeira”.')),

      el('fieldset', { class: 'vt-field' },
        el('legend', {}, 'Aviso no final'),
        radio('sound', 'Som suave', 'Três notas baixas e lentas, sem alarme.'),
        radio('visual', 'Só visual', 'O disco fica vermelho, sem nenhum som.'),
        canVibrate ? el('label', { class: 'vt-check' }, vibrate, 'Vibrar o aparelho também') : null),

      el('fieldset', { class: 'vt-field' },
        el('legend', {}, 'Na tela da criança'),
        el('label', { class: 'vt-check' }, numbers, 'Mostrar os minutos que faltam'),
        el('p', { class: 'vt-hint' }, 'Desligado, a criança vê só o disco. Você pode espiar o tempo no botão “Ver tempo”.')),

      el('div', { class: 'sm-actions' },
        el('a', { class: 'te-btn te-btn--large', href: this.config.exitUrl }, 'Voltar ao painel'),
        el('button', { type: 'submit', class: 'te-btn te-btn--primary te-btn--large' }, 'Começar')));

    form.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const minutes = Math.min(120, Math.max(1, Math.round(Number(minutesInput.value) || 5)));
      this.prefs = {
        minutes,
        label: labelInput.value.trim().slice(0, 40),
        alert: form.querySelector('input[name="vt-alert"]:checked')?.value === 'visual' ? 'visual' : 'sound',
        vibrate: canVibrate && vibrate.checked,
        showNumbers: numbers.checked,
      };
      this.savePrefs();
      this.chime.unlock();
      this.start(minutes * 60_000);
    });

    this.root.replaceChildren(el('main', { class: 'vt-stage' }, form));
  }

  /* ------------------------------- Relógio ------------------------------- */

  start(durationMs) {
    this.total = durationMs;
    this.endAt = Date.now() + durationMs;
    this.remaining = durationMs;
    this.state = 'running';
    this.buildClock();
    this.keepAwake();
    this.loop();
  }

  buildClock() {
    const size = 400;
    const c = size / 2;
    const face = svg('svg', { viewBox: `0 0 ${size} ${size}`, class: 'vt-disk', role: 'img', 'aria-label': 'Tempo que ainda falta' });
    face.append(svg('circle', { cx: c, cy: c, r: c - 6, class: 'vt-disk__face' }));
    // Marcas discretas, sem números (12 posições, como num relógio).
    for (let i = 0; i < 12; i += 1) {
      const a = (i / 12) * 2 * Math.PI;
      const r1 = c - 18;
      const r2 = c - (i % 3 === 0 ? 34 : 28);
      face.append(svg('line', {
        x1: c + r1 * Math.sin(a), y1: c - r1 * Math.cos(a), x2: c + r2 * Math.sin(a), y2: c - r2 * Math.cos(a), class: 'vt-disk__tick',
      }));
    }
    this.sector = svg('path', { class: 'vt-disk__sector' });
    this.sectorGeom = { c, r: c - 40 };
    face.append(this.sector, svg('circle', { cx: c, cy: c, r: 14, class: 'vt-disk__knob' }));
    this.disk = face;

    this.peekText = el('span', { class: 'vt-peek__text', 'aria-live': 'polite' });
    this.peekBtn = el('button', { type: 'button', class: 'te-btn te-btn--ghost', onclick: () => this.peek() }, 'Ver tempo');
    this.pauseBtn = el('button', { type: 'button', class: 'te-btn te-btn--ghost', onclick: () => this.togglePause() }, 'Pausar');
    this.moreBtn = el('button', { type: 'button', class: 'te-btn te-btn--ghost', onclick: () => this.addMinute() }, '+1 minuto');
    const fullBtn = el('button', { type: 'button', class: 'te-btn te-btn--ghost', onclick: () => this.toggleFullscreen() }, 'Tela cheia');
    if (!document.fullscreenEnabled) fullBtn.hidden = true;

    this.status = el('p', { class: 'vt-status', 'aria-live': 'polite' });
    this.numbers = el('p', { class: 'vt-numbers' });
    this.numbers.hidden = !this.prefs.showNumbers;
    this.next = this.prefs.label
      ? el('p', { class: 'vt-next' }, el('span', { class: 'vt-next__label' }, 'Depois:'), ' ', el('strong', {}, this.prefs.label))
      : null;
    this.after = el('div', { class: 'vt-after', hidden: true },
      el('button', { type: 'button', class: 'te-btn te-btn--large', onclick: () => { this.chime.unlock(); this.start(60_000); } }, 'Mais 1 minuto'),
      el('button', { type: 'button', class: 'te-btn te-btn--large', onclick: () => { this.chime.unlock(); this.start(this.prefs.minutes * 60_000); } }, 'Repetir'),
      el('button', { type: 'button', class: 'te-btn te-btn--primary te-btn--large', onclick: () => this.showSetup() }, 'Novo relógio'));

    this.screen = el('section', { class: 'vt-clock' },
      el('div', { class: 'vt-disk-wrap' }, face),
      this.numbers, this.status, this.next, this.after);

    const header = el('header', { class: 'te-header vt-header' },
      el('div', { class: 'vt-peek' }, this.peekBtn, this.peekText),
      el('div', { class: 'te-controls' }, this.pauseBtn, this.moreBtn, fullBtn, this.holdToExit()));

    this.root.replaceChildren(header, el('main', { class: 'vt-stage' }, this.screen));
  }

  /** "Segure para sair": evita que um toque da criança encerre o relógio. */
  holdToExit() {
    const btn = el('button', { type: 'button', class: 'te-btn te-btn--ghost te-hold', 'aria-label': 'Encerrar o relógio (segure o botão)' },
      el('span', { class: 'te-hold__fill', 'aria-hidden': 'true' }),
      el('span', { class: 'te-hold__label' }, 'Segure para encerrar'));
    let timer = 0;
    const cancel = () => { clearTimeout(timer); btn.classList.remove('is-holding'); };
    btn.addEventListener('pointerdown', () => {
      btn.classList.add('is-holding');
      timer = setTimeout(() => this.showSetup(), 1200);
    });
    ['pointerup', 'pointerleave', 'pointercancel'].forEach((ev) => btn.addEventListener(ev, cancel));
    btn.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.showSetup(); } });
    return btn;
  }

  loop() {
    this.stopLoop();
    const frame = () => {
      this.update();
      if (this.state === 'running') this.raf = requestAnimationFrame(frame);
    };
    frame();
    // O rAF para quando a aba fica oculta; este intervalo garante o aviso final.
    this.tickTimer = setInterval(() => this.update(), 500);
  }

  stopLoop() {
    cancelAnimationFrame(this.raf);
    clearInterval(this.tickTimer);
    clearTimeout(this.peekTimer);
  }

  update() {
    if (this.state === 'running') this.remaining = Math.max(0, this.endAt - Date.now());
    const fraction = this.total > 0 ? Math.min(1, this.remaining / this.total) : 0;
    this.draw(fraction);
    this.numbers.textContent = formatClock(this.remaining);
    if (this.peekText.textContent) this.peekText.textContent = `Faltam ${formatSpoken(this.remaining)}`;
    if (this.state === 'running' && this.remaining <= 0) this.finish();
  }

  draw(fraction) {
    const { c, r } = this.sectorGeom;
    this.sector.setAttribute('d', sectorPath(fraction, c, r));
    this.sector.setAttribute('fill', colorFor(fraction));
  }

  peek() {
    clearTimeout(this.peekTimer);
    this.peekText.textContent = `Faltam ${formatSpoken(this.remaining)}`;
    this.peekTimer = setTimeout(() => { this.peekText.textContent = ''; }, 5000);
  }

  togglePause() {
    if (this.state === 'running') {
      this.remaining = Math.max(0, this.endAt - Date.now());
      this.state = 'paused';
      this.stopLoop();
      this.update();
      this.pauseBtn.textContent = 'Continuar';
      this.status.textContent = 'Pausado';
      this.releaseWake();
    } else if (this.state === 'paused') {
      this.endAt = Date.now() + this.remaining;
      this.state = 'running';
      this.pauseBtn.textContent = 'Pausar';
      this.status.textContent = '';
      this.keepAwake();
      this.loop();
    }
  }

  addMinute() {
    if (this.state === 'running') this.endAt += 60_000;
    this.remaining += 60_000;
    // O disco cresce, mas nunca passa do círculo inteiro.
    this.total = Math.max(this.total, this.remaining);
    this.update();
  }

  finish() {
    this.state = 'done';
    this.stopLoop();
    this.releaseWake();
    this.remaining = 0;
    this.draw(0);
    this.numbers.hidden = true;
    this.peekText.textContent = '';
    this.disk.classList.add('is-done');
    if (!reducedMotion()) this.disk.classList.add('is-glowing');
    this.status.textContent = 'Acabou o tempo!';
    this.status.classList.add('vt-status--done');
    if (this.next) this.next.firstChild.textContent = 'Agora:';
    this.after.hidden = false;
    this.pauseBtn.hidden = true;
    this.moreBtn.hidden = true;
    this.peekBtn.hidden = true;

    if (this.prefs.alert === 'sound') this.chime.play();
    if (this.prefs.vibrate && typeof navigator.vibrate === 'function') navigator.vibrate([250, 150, 250]);
  }

  /* --------------------------- Tela sempre acesa ------------------------- */

  async keepAwake() {
    try {
      if ('wakeLock' in navigator && !this.wakeLock) {
        this.wakeLock = await navigator.wakeLock.request('screen');
        this.wakeLock.addEventListener('release', () => { this.wakeLock = null; });
      }
    } catch { /* sem suporte ou sem permissão: segue normalmente */ }
  }

  releaseWake() {
    this.wakeLock?.release().catch(() => {});
    this.wakeLock = null;
  }

  toggleFullscreen() {
    if (document.fullscreenElement) document.exitFullscreen?.();
    else document.documentElement.requestFullscreen?.().catch(() => {});
  }
}

const root = document.getElementById('timer-root');
if (root) new VisualTimer(root, JSON.parse(document.getElementById(root.dataset.configId).textContent));
