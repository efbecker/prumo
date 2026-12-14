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
import { BUDDIES, STYLES, THEMES, reducedMotion } from './ClockFace.js';
import { KINDS, LOOK_DEFAULTS, LOOK_KEY as STORE_KEY, createFace } from './faces.js';

const PRESETS = [1, 2, 3, 5, 10, 15, 20, 30];
const SUGGESTIONS = ['Passear', 'Lanche', 'Brincar', 'Banho', 'Hora de dormir', 'O bolo ficar pronto'];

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
    const defaults = { minutes: 5, label: '', alert: 'sound', vibrate: false, showNumbers: false, ...LOOK_DEFAULTS };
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

    // Aparência, com prévia ao vivo do relógio.
    const look = { theme: p.theme, shape: p.shape, style: p.style, buddy: p.buddy, dialNumbers: p.dialNumbers, kind: p.kind };
    let preview = createFace(look);
    const previewBox = el('div', { class: 'vt-look__preview' }, preview.svg);
    const rebuildPreview = () => {
      preview = createFace(look);
      previewBox.replaceChildren(preview.svg);
      refreshPreview();
    };
    const refreshPreview = () => {
      preview.setScale(Number(minutesInput.value) || 5);
      preview.setProgress(0.75);
      preview.set((Number(minutesInput.value) || 5) * 60_000 * 0.75);
    };
    refreshPreview();
    minutesInput.addEventListener('input', refreshPreview);
    presetButtons.forEach((b) => b.addEventListener('click', refreshPreview));

    const choice = (key, options, labelOf, extraClass = '') => {
      const buttons = Object.keys(options).map((value) => el('button', {
        type: 'button', class: `vt-chip ${extraClass} ${extraClass ? extraClass + '--' + value : ''}`.trim(), 'aria-pressed': String(look[key] === value),
        onclick: () => {
          look[key] = value;
          buttons.forEach((b, i) => b.setAttribute('aria-pressed', String(Object.keys(options)[i] === value)));
          rebuildPreview();
        },
      }, labelOf(options[value])));
      return el('div', { class: 'vt-chips' }, buttons);
    };
    const dialNumbers = el('input', { type: 'checkbox', id: 'vt-dial', checked: !!look.dialNumbers });
    dialNumbers.addEventListener('change', () => { look.dialNumbers = dialNumbers.checked; rebuildPreview(); });

    const appearance = el('fieldset', { class: 'vt-field vt-look' },
      el('legend', {}, 'Aparência do relógio'),
      previewBox,
      el('div', { class: 'vt-look__options' },
        el('p', { class: 'vt-look__label' }, 'Tipo'),
        choice('kind', KINDS, (t) => t),
        el('p', { class: 'vt-hint' }, 'A ampulheta é ótima para esperas curtas, de 1 a 5 minutos.'),
        el('p', { class: 'vt-look__label' }, 'Cor'),
        choice('theme', THEMES, (t) => t.name, 'vt-swatch'),
        el('p', { class: 'vt-look__label' }, 'Formato'),
        choice('shape', { redondo: 'Redondo', quadrado: 'Quadrado' }, (t) => t),
        el('p', { class: 'vt-look__label' }, 'Disco'),
        choice('style', STYLES, (t) => t),
        el('p', { class: 'vt-look__label' }, 'Amiguinho no botão'),
        choice('buddy', BUDDIES, (t) => t),
        el('label', { class: 'vt-check' }, dialNumbers, 'Números no mostrador (como num relógio de verdade)')));

    const form = el('form', { class: 'vt-setup', novalidate: true },
      el('header', { class: 'vt-setup__head' },
        el('h1', { class: 'sm-title' }, 'Relógio de espera'),
        el('p', { class: 'sm-subtitle' }, 'O disco colorido vai diminuindo até sumir. Quando some, acabou o tempo.')),

      el('fieldset', { class: 'vt-field' },
        el('legend', {}, 'Quanto tempo?'),
        el('div', { class: 'vt-chips' }, presetButtons),
        el('label', { class: 'vt-inline', for: 'vt-minutes' }, 'Outro valor:', minutesInput, 'minutos')),

      appearance,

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
        el('label', { class: 'vt-check' }, numbers, 'Mostrar também os minutos que faltam (ex.: 4:30)'),
        el('p', { class: 'vt-hint' }, 'Desligado, a criança vê só o relógio. Você pode espiar o tempo no botão “Ver tempo”.')),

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
        ...look,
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
    this.winding = true;
    this.face.windUp(durationMs).then(() => { this.winding = false; });
    this.loop();
  }

  buildClock() {
    const p = this.prefs;
    this.face = createFace({ theme: p.theme, shape: p.shape, style: p.style, buddy: p.buddy, dialNumbers: p.dialNumbers, kind: p.kind });
    this.face.setScale(this.total / 60_000);
    this.face.setProgress(1);
    this.face.set(0);
    const face = this.face.svg;
    face.classList.add('vt-disk');
    if (!reducedMotion()) face.classList.add('is-animated');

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
    this.face.setProgress(fraction);
    if (!this.winding || this.state !== 'running') this.face.set(this.remaining);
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
    this.face.setScale(this.total / 60_000);
    this.update();
  }

  finish() {
    this.state = 'done';
    this.stopLoop();
    this.releaseWake();
    this.remaining = 0;
    this.winding = false;
    this.draw(0);
    this.numbers.hidden = true;
    this.peekText.textContent = '';
    this.face.setDone(true);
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
