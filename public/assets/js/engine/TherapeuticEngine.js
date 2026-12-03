/**
 * TherapeuticEngine — motor base de todos os jogos da plataforma.
 *
 * Impõe as diretrizes clínicas (ABA) de forma centralizada, para que nenhum
 * módulo precise (ou consiga) reimplementá-las de outro jeito:
 *
 *  1. Interface sensorialmente neutra e previsível: paleta pastel, nada pisca
 *     ou gira; barra de progresso fixa mostrando quantas etapas faltam.
 *  2. Respeito à latência (3 a 12 s, padrão 5 s): nenhuma dica aparece antes
 *     de o tempo configurado no perfil da criança expirar; a demora nunca é
 *     penalizada nem registrada como erro.
 *  3. Repetição estruturada sem punição: erros resultam apenas em um bloqueio
 *     suave do cartão e redirecionamento visual gentil. Sem som estridente,
 *     sem vermelho, sem "Game Over".
 *  4. Esvanecimento gradual de dicas (prompt fading):
 *        Nível 1 — destaque luminoso + seta direcional (canvas)
 *        Nível 2 — contorno suave
 *        Nível 3 — sem dica (independente)
 *     O nível de apoio diminui automaticamente após acertos consecutivos e
 *     volta a aumentar (um nível) após erros consecutivos.
 *  5. Generalização: usa fotos reais e áudios gravados pelos pais quando
 *     existirem para a chave de mídia do estímulo.
 *  6. Registro silencioso de métricas por tentativa e envio ao servidor.
 *
 * Sem dependências: DOM nativo, Canvas 2D, Web Audio API e Web Speech API.
 */

export const SUPPORT = Object.freeze({ FULL: 1, PARTIAL: 2, NONE: 3 });

const SUPPORT_LABEL = { 1: 'destaque com seta', 2: 'contorno suave', 3: 'sem dica' };

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const el = (tag, attrs = {}, ...children) => {
  const node = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) {
    if (v === false || v === null || v === undefined) continue;
    if (k === 'class') node.className = v;
    else if (k === 'text') node.textContent = v;
    else if (k.startsWith('on') && typeof v === 'function') node.addEventListener(k.slice(2), v);
    else node.setAttribute(k, v === true ? '' : v);
  }
  for (const child of children.flat()) {
    if (child !== null && child !== undefined) node.append(child.nodeType ? child : document.createTextNode(String(child)));
  }
  return node;
};

export { el };

/* -------------------------------------------------------------------------- */
/* Sons suaves (Web Audio API): apenas senoides baixas, com envelope macio.   */
/* -------------------------------------------------------------------------- */
class SoftSounds {
  constructor() {
    this.ctx = null;
    this.enabled = localStorage.getItem('prumo:sound') !== 'off';
  }

  #context() {
    if (!this.ctx) {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return null;
      this.ctx = new Ctx();
    }
    if (this.ctx.state === 'suspended') this.ctx.resume();
    return this.ctx;
  }

  /** Deve ser chamado dentro de um gesto do usuário (política de autoplay). */
  unlock() { this.#context(); }

  #tone(freq, delay, duration, peak = 0.05) {
    const ctx = this.#context();
    if (!ctx || !this.enabled) return;
    const t0 = ctx.currentTime + delay;
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = 'sine';
    osc.frequency.value = freq;
    gain.gain.setValueAtTime(0.0001, t0);
    gain.gain.exponentialRampToValueAtTime(peak, t0 + 0.05);
    gain.gain.exponentialRampToValueAtTime(0.0001, t0 + duration);
    osc.connect(gain).connect(ctx.destination);
    osc.start(t0);
    osc.stop(t0 + duration + 0.05);
  }

  /** Acerto: duas notas suaves ascendentes (Dó–Mi). */
  success() { this.#tone(523.25, 0, 0.45); this.#tone(659.25, 0.14, 0.55); }

  /** Sequência concluída: arpejo lento e baixo. */
  sequenceDone() { [523.25, 659.25, 783.99].forEach((f, i) => this.#tone(f, i * 0.2, 0.7, 0.045)); }

  /** Atividade concluída. */
  activityDone() { [392, 523.25, 659.25, 783.99].forEach((f, i) => this.#tone(f, i * 0.24, 0.9, 0.04)); }

  setEnabled(on) {
    this.enabled = on;
    localStorage.setItem('prumo:sound', on ? 'on' : 'off');
  }
}

/* -------------------------------------------------------------------------- */
/* Voz: áudio gravado pelos pais (prioridade) ou síntese de voz pt-BR.        */
/* -------------------------------------------------------------------------- */
class Voice {
  constructor(enabled) {
    this.enabled = enabled;
    this.current = null;
    this.synth = 'speechSynthesis' in window ? window.speechSynthesis : null;
    this.voice = null;
    if (this.synth) {
      const pick = () => {
        const voices = this.synth.getVoices();
        this.voice = voices.find((v) => v.lang === 'pt-BR') || voices.find((v) => v.lang?.startsWith('pt')) || null;
      };
      pick();
      this.synth.addEventListener?.('voiceschanged', pick);
    }
  }

  stop() {
    if (this.current) { this.current.pause(); this.current = null; }
    this.synth?.cancel();
  }

  /** Fala um texto; se houver um áudio personalizado, toca-o no lugar. */
  say(text, audioUrl = null) {
    if (!this.enabled) return Promise.resolve();
    this.stop();
    return new Promise((resolve) => {
      if (audioUrl) {
        const audio = new Audio(audioUrl);
        this.current = audio;
        audio.addEventListener('ended', resolve, { once: true });
        audio.addEventListener('error', resolve, { once: true });
        audio.play().catch(resolve);
        return;
      }
      if (!this.synth || !text) { resolve(); return; }
      const u = new SpeechSynthesisUtterance(text);
      u.lang = 'pt-BR';
      if (this.voice) u.voice = this.voice;
      u.rate = 0.88; // fala calma
      u.pitch = 1;
      u.volume = 0.9;
      u.onend = resolve;
      u.onerror = resolve;
      this.synth.speak(u);
    });
  }
}

/* -------------------------------------------------------------------------- */
/* Camada de dicas em Canvas: brilho suave + seta direcional (Nível 1).       */
/* Desenho estático, com no máximo um fade-in lento — nunca pisca.           */
/* -------------------------------------------------------------------------- */
class HintOverlay {
  constructor() {
    this.canvas = el('canvas', { class: 'te-hint-canvas', 'aria-hidden': 'true' });
    this.ctx = this.canvas.getContext('2d');
    this.target = null;
    this.level = SUPPORT.NONE;
    this.alpha = 0;
    this.raf = 0;
    this.onResize = () => this.#resize();
    window.addEventListener('resize', this.onResize);
    window.addEventListener('scroll', this.onResize, { passive: true });
    document.body.append(this.canvas);
    this.#resize();
  }

  #resize() {
    const dpr = window.devicePixelRatio || 1;
    this.canvas.width = Math.round(window.innerWidth * dpr);
    this.canvas.height = Math.round(window.innerHeight * dpr);
    this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    this.#draw();
  }

  show(level, target) {
    this.clear();
    if (!target || level === SUPPORT.NONE) return;
    this.level = level;
    this.target = target;
    target.classList.add(level === SUPPORT.FULL ? 'te-hint-full' : 'te-hint-outline');
    if (level === SUPPORT.FULL) {
      if (reducedMotion()) {
        this.alpha = 1;
        this.#draw();
      } else {
        const t0 = performance.now();
        const step = (t) => {
          this.alpha = Math.min(1, (t - t0) / 700);
          this.#draw();
          if (this.alpha < 1) this.raf = requestAnimationFrame(step);
        };
        this.raf = requestAnimationFrame(step);
      }
    }
  }

  clear() {
    cancelAnimationFrame(this.raf);
    this.target?.classList.remove('te-hint-full', 'te-hint-outline');
    this.target = null;
    this.level = SUPPORT.NONE;
    this.alpha = 0;
    this.ctx.clearRect(0, 0, window.innerWidth, window.innerHeight);
  }

  #draw() {
    const { ctx } = this;
    ctx.clearRect(0, 0, window.innerWidth, window.innerHeight);
    if (!this.target || this.level !== SUPPORT.FULL || !this.target.isConnected) return;
    const r = this.target.getBoundingClientRect();
    const cx = r.left + r.width / 2;
    const cy = r.top + r.height / 2;
    ctx.save();
    ctx.globalAlpha = this.alpha;

    // Destaque luminoso: gradiente radial quente e suave.
    const radius = Math.max(r.width, r.height) * 0.85;
    const glow = ctx.createRadialGradient(cx, cy, radius * 0.35, cx, cy, radius);
    glow.addColorStop(0, 'rgba(255, 236, 179, 0.55)');
    glow.addColorStop(1, 'rgba(255, 236, 179, 0)');
    ctx.fillStyle = glow;
    // Recorta o retângulo do cartão: o brilho fica em volta, sem esmaecer a imagem.
    ctx.beginPath();
    ctx.rect(cx - radius, cy - radius, radius * 2, radius * 2);
    ctx.rect(r.left, r.top, r.width, r.height);
    ctx.fill('evenodd');

    // Seta direcional acima do cartão, apontando para baixo.
    const tipY = r.top - 10;
    const size = 36;
    const baseY = Math.max(6, tipY - size * 1.35);
    ctx.fillStyle = '#e0a458';
    ctx.strokeStyle = '#fff8ec';
    ctx.lineWidth = 3;
    ctx.lineJoin = 'round';
    ctx.beginPath();
    ctx.moveTo(cx - size * 0.22, baseY);
    ctx.lineTo(cx + size * 0.22, baseY);
    ctx.lineTo(cx + size * 0.22, tipY - size * 0.6);
    ctx.lineTo(cx + size * 0.55, tipY - size * 0.6);
    ctx.lineTo(cx, tipY);
    ctx.lineTo(cx - size * 0.55, tipY - size * 0.6);
    ctx.lineTo(cx - size * 0.22, tipY - size * 0.6);
    ctx.closePath();
    ctx.stroke();
    ctx.fill();
    ctx.restore();
  }

  destroy() {
    this.clear();
    window.removeEventListener('resize', this.onResize);
    window.removeEventListener('scroll', this.onResize);
    this.canvas.remove();
  }
}

/* -------------------------------------------------------------------------- */
/* Motor                                                                      */
/* -------------------------------------------------------------------------- */
export class TherapeuticEngine {
  /**
   * @param {object} opts
   * @param {HTMLElement} opts.root            elemento onde o jogo é montado
   * @param {object} opts.child               {id, name, latencySeconds, repetitions, voice}
   * @param {string} opts.module              identificador do módulo (ex.: "sequences")
   * @param {string} opts.endpoint            URL da API de sessões
   * @param {string} opts.csrf                token CSRF da sessão
   * @param {string} opts.exitUrl             para onde ir ao sair
   * @param {object} [opts.media]             mapa mediaKey → {image, audio}
   * @param {number} [opts.initialSupport=1]  nível de apoio inicial (1 a 3)
   * @param {number} [opts.fadeAfter=3]       acertos seguidos para reduzir o apoio
   * @param {number} [opts.raiseAfter=2]      erros seguidos para aumentar o apoio
   */
  constructor(opts) {
    this.root = opts.root;
    this.child = opts.child;
    this.module = opts.module;
    this.endpoint = opts.endpoint;
    this.csrf = opts.csrf;
    this.exitUrl = opts.exitUrl || '/';
    this.media = opts.media || {};

    // Latência: limitada ao intervalo clínico de 3 a 12 s.
    this.latencyMs = Math.min(12, Math.max(3, Number(this.child.latencySeconds) || 5)) * 1000;
    // Repetições estruturadas: 5 a 8.
    this.repetitions = Math.min(8, Math.max(5, Number(this.child.repetitions) || 5));

    this.supportLevel = Math.min(3, Math.max(1, Number(opts.initialSupport) || SUPPORT.FULL));
    this.fadeAfter = opts.fadeAfter ?? 3;
    this.raiseAfter = opts.raiseAfter ?? 2;
    this.successStreak = 0;
    this.errorStreak = 0;

    this.sounds = new SoftSounds();
    this.voice = new Voice(this.child.voice !== false);
    this.hints = null;

    this.trial = null;
    this.trials = [];
    this.timers = [];
    this.plannedTrials = 0;
    this.activityKey = null;
    this.startedAt = null;
    this.saved = false;
    this.locked = false;

    this.#buildShell();
    this.onPageHide = () => this.#saveOnExit();
    window.addEventListener('pagehide', this.onPageHide);
  }

  /* ----------------------------- Estrutura ------------------------------ */

  #buildShell() {
    this.root.classList.add('te-root');
    this.root.replaceChildren();

    this.progressFill = el('div', { class: 'te-progress__fill' });
    this.progressText = el('p', { class: 'te-progress__text', 'aria-live': 'polite' });
    this.progressBar = el('div', {
      class: 'te-progress__track', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': '0',
      'aria-label': 'Progresso da atividade',
    }, this.progressFill);

    this.soundBtn = el('button', { type: 'button', class: 'te-btn te-btn--ghost', 'aria-pressed': String(this.sounds.enabled) },
      this.sounds.enabled ? 'Som ligado' : 'Som desligado');
    this.soundBtn.addEventListener('click', () => {
      this.sounds.setEnabled(!this.sounds.enabled);
      this.soundBtn.textContent = this.sounds.enabled ? 'Som ligado' : 'Som desligado';
      this.soundBtn.setAttribute('aria-pressed', String(this.sounds.enabled));
    });

    this.fullBtn = el('button', { type: 'button', class: 'te-btn te-btn--ghost' }, 'Tela cheia');
    this.fullBtn.addEventListener('click', () => this.toggleFullscreen());
    document.addEventListener('fullscreenchange', () => {
      this.fullBtn.textContent = document.fullscreenElement ? 'Sair da tela cheia' : 'Tela cheia';
    });
    if (!document.fullscreenEnabled) this.fullBtn.hidden = true;

    this.exitBtn = this.#holdToExitButton();

    this.header = el('header', { class: 'te-header' },
      el('div', { class: 'te-progress' }, this.progressBar, this.progressText),
      el('div', { class: 'te-controls' }, this.soundBtn, this.fullBtn, this.exitBtn));
    this.stage = el('main', { class: 'te-stage', id: 'te-stage', tabindex: '-1' });
    this.root.append(this.header, this.stage);
    this.setProgress(0, 1, '');
  }

  /** "Segure para sair": evita saídas acidentais por toques da criança. */
  #holdToExitButton() {
    const label = el('span', { class: 'te-hold__label' }, 'Segure para sair');
    const fill = el('span', { class: 'te-hold__fill', 'aria-hidden': 'true' });
    const btn = el('button', { type: 'button', class: 'te-btn te-btn--ghost te-hold', 'aria-label': 'Sair da atividade (segure o botão)' }, fill, label);
    let timer = 0;
    const cancel = () => { clearTimeout(timer); btn.classList.remove('is-holding'); };
    btn.addEventListener('pointerdown', () => {
      btn.classList.add('is-holding');
      timer = setTimeout(() => this.exit(), 1200);
    });
    ['pointerup', 'pointerleave', 'pointercancel'].forEach((ev) => btn.addEventListener(ev, cancel));
    btn.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.exit(); } });
    return btn;
  }

  toggleFullscreen() {
    if (document.fullscreenElement) document.exitFullscreen?.();
    else document.documentElement.requestFullscreen?.().catch(() => {});
  }

  /** Atualiza a barra fixa: quantas etapas foram feitas e quantas faltam. */
  setProgress(done, total, extra = '') {
    const pct = total > 0 ? Math.round((100 * done) / total) : 0;
    this.progressFill.style.width = pct + '%';
    this.progressBar.setAttribute('aria-valuenow', String(pct));
    const left = Math.max(0, total - done);
    this.progressText.textContent = left === 0
      ? 'Tudo pronto!'
      : `Faltam ${left} ${left === 1 ? 'etapa' : 'etapas'}${extra ? ' · ' + extra : ''}`;
  }

  /** Troca o conteúdo do palco com uma transição curta e suave. */
  async showScreen(node) {
    this.hints?.clear();
    if (!reducedMotion() && this.stage.firstChild) {
      this.stage.classList.add('is-leaving');
      await new Promise((r) => setTimeout(r, 220));
    }
    this.stage.replaceChildren(node);
    this.stage.classList.remove('is-leaving');
  }

  /** URL da foto/áudio personalizado de um estímulo, se houver. */
  mediaFor(mediaKey, kind) {
    return this.media?.[mediaKey]?.[kind] || null;
  }

  /* ---------------------------- Sessão/Atividade ------------------------ */

  /** Inicia a coleta de métricas de uma atividade. */
  beginActivity(activityKey, plannedTrials) {
    this.activityKey = activityKey;
    this.plannedTrials = plannedTrials;
    this.trials = [];
    this.startedAt = Math.floor(Date.now() / 1000);
    this.saved = false;
    this.successStreak = 0;
    this.errorStreak = 0;
    this.sounds.unlock();
    this.hints ??= new HintOverlay();
  }

  /**
   * Inicia uma tentativa (trial). Nenhuma dica antes da latência configurada.
   * Depois dela, a dica aparece no nível de apoio atual; se a criança ainda
   * não respondeu, a ajuda aumenta um nível a cada novo período de latência.
   *
   * @param {object} t
   * @param {() => HTMLElement} t.target  elemento correto (alvo das dicas)
   * @param {object} [t.meta]             dados extras gravados na tentativa
   */
  beginTrial({ target, meta = {} }) {
    this.#clearTimers();
    this.hints?.clear();
    this.trial = {
      target,
      meta,
      startedAt: performance.now(),
      firstResponseAt: null,
      attempts: 0,
      errors: 0,
      supportShown: SUPPORT.NONE, // nível mais intrusivo efetivamente exibido
    };
    this.#scheduleHints(this.supportLevel);
  }

  #scheduleHints(firstLevel) {
    this.#clearTimers();
    let level = firstLevel;
    let delay = this.latencyMs;
    // Agenda até 3 períodos: nível atual → mais apoio → apoio total.
    for (let i = 0; i < 3; i++) {
      const lv = level;
      this.timers.push(setTimeout(() => this.#showHint(lv), delay));
      if (level === SUPPORT.FULL) break;
      level -= 1;
      delay += this.latencyMs;
    }
  }

  #showHint(level) {
    if (!this.trial || this.locked) return;
    const target = this.trial.target?.();
    if (!target || level === SUPPORT.NONE) return;
    this.trial.supportShown = Math.min(this.trial.supportShown, level);
    this.hints.show(level, target);
  }

  #clearTimers() {
    this.timers.forEach(clearTimeout);
    this.timers = [];
  }

  /**
   * Registra uma resposta da criança.
   * @param {boolean} correct
   * @param {HTMLElement} [element] elemento tocado/arrastado (para o bloqueio suave)
   * @returns {object|null} registro da tentativa quando ela termina (acerto)
   */
  respond(correct, element = null, { silent = false } = {}) {
    const t = this.trial;
    if (!t || this.locked) return null;
    if (t.firstResponseAt === null) t.firstResponseAt = performance.now();
    t.attempts += 1;

    if (!correct) {
      t.errors += 1;
      this.gentleReject(element);
      // Correção sem punição: a dica volta a contar a partir de agora, e
      // após um erro a primeira dica vem com pelo menos contorno suave.
      this.hints.clear();
      this.#scheduleHints(Math.min(this.supportLevel, SUPPORT.PARTIAL));
      return null;
    }

    this.#clearTimers();
    this.hints.clear();
    const record = {
      ...t.meta,
      attempts: t.attempts,
      latencyMs: Math.round(t.firstResponseAt - t.startedAt),
      support: t.supportShown,
      supportLevel: this.supportLevel,
    };
    this.trials.push(record);
    this.trial = null;
    this.#updateFading(record);
    if (!silent) this.sounds.success();
    return record;
  }

  /**
   * Registra uma tentativa que não passa pelo ciclo de dicas (ex.: uma pausa
   * de espera concluída). Não altera o nível de apoio.
   */
  recordTrial(record) {
    this.trials.push(record);
    return record;
  }

  /** Há uma tentativa em andamento (aguardando a resposta da criança)? */
  get trialActive() {
    return this.trial !== null;
  }

  /** Esvanecimento de dicas: menos apoio após acertos seguidos; mais após erros. */
  #updateFading(record) {
    const success = record.attempts === 1 && record.support >= this.supportLevel;
    if (success) {
      this.successStreak += 1;
      this.errorStreak = 0;
      if (this.successStreak >= this.fadeAfter && this.supportLevel < SUPPORT.NONE) {
        this.supportLevel += 1;
        this.successStreak = 0;
      }
    } else {
      this.successStreak = 0;
      if (record.attempts > 1) this.errorStreak += 1;
      if (this.errorStreak >= this.raiseAfter && this.supportLevel > SUPPORT.FULL) {
        this.supportLevel -= 1;
        this.errorStreak = 0;
      }
    }
  }

  /** Bloqueio suave: o cartão volta devagar e "descansa" por um instante. */
  gentleReject(element) {
    if (!element) return;
    element.classList.add('te-resting');
    element.setAttribute('aria-disabled', 'true');
    setTimeout(() => {
      element.classList.remove('te-resting');
      element.removeAttribute('aria-disabled');
    }, 1300);
  }

  supportDescription() {
    return SUPPORT_LABEL[this.supportLevel];
  }

  /* ------------------------------ Métricas ------------------------------ */

  summary(aborted = false) {
    return {
      module: this.module,
      activityKey: this.activityKey,
      startedAt: this.startedAt,
      finishedAt: Math.floor(Date.now() / 1000),
      plannedTrials: this.plannedTrials,
      finalSupportLevel: this.supportLevel,
      aborted,
      trials: this.trials,
    };
  }

  /** Envia as métricas (silenciosamente, sem interromper a criança). */
  async finishActivity(extra = {}) {
    this.#clearTimers();
    this.hints?.clear();
    if (this.saved || !this.activityKey) return;
    this.saved = true;
    const body = JSON.stringify({ ...this.summary(false), ...extra });
    try {
      await fetch(this.endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf, Accept: 'application/json' },
        body,
        keepalive: true,
      });
    } catch {
      /* falha silenciosa: nunca interrompe a criança */
    }
  }

  /** Sessão interrompida: envia o parcial (se houve alguma tentativa). */
  #saveOnExit(extra = {}) {
    this.beforeSaveOnExit?.();
    if (this.saved || !this.activityKey || this.trials.length === 0) return;
    this.saved = true;
    const payload = JSON.stringify({ ...this.summary(true), ...this.extraOnExit?.(), ...extra, _csrf: this.csrf });
    const blob = new Blob([payload], { type: 'application/json' });
    if (!navigator.sendBeacon?.(this.endpoint, blob)) {
      fetch(this.endpoint, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf }, body: payload }).catch(() => {});
    }
  }

  exit() {
    this.#saveOnExit();
    this.voice.stop();
    if (document.fullscreenElement) document.exitFullscreen?.();
    window.location.href = this.exitUrl;
  }

  /** Encerra o modo de atividade (volta ao menu) sem sair da página. */
  abandonActivity() {
    this.#saveOnExit();
    this.#clearTimers();
    this.hints?.clear();
    this.voice.stop();
    this.trial = null;
    this.activityKey = null;
  }
}
