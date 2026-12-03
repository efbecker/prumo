/**
 * Módulo 4 — Pausa Calma e Treino de Espera (Autorregulação)
 *
 * Temporizador visual previsível (30 a 120 s): uma barra que enche de forma
 * contínua e um "balão" que cresce e diminui devagar, no ritmo da respiração
 * guiada (inspira… solta…). Se a família definiu o que vem depois da pausa,
 * esse cartão fica visível durante toda a espera, para apoiar a transição.
 *
 * Métricas: cada ciclo de respiração completo conta como uma etapa. Se a
 * pausa for interrompida, a taxa de conclusão mostra quanto da espera foi
 * tolerado. Não há latência nem dicas: nada aqui depende de uma resposta.
 */
import { TherapeuticEngine, el } from '../engine/TherapeuticEngine.js';
import { boot, doneScreen, menuScreen, picture, reducedMotion, wait } from './common.js';

class CalmPause {
  constructor(root, config) {
    this.config = config;
    this.engine = new TherapeuticEngine({
      root,
      child: config.child,
      module: 'calm',
      endpoint: config.endpoint,
      csrf: config.csrf,
      exitUrl: config.exitUrl,
      media: config.media,
    });
    this.engine.extraOnExit = () => this.extra();
    this.showMenu();
  }

  showMenu() {
    this.stop();
    this.engine.showScreen(menuScreen({
      engine: this.engine,
      config: this.config,
      subtitle: 'Hora de uma pausa calma.',
      firstItem: (a) => a.next,
      count: (a) => `${a.duration} segundos`,
      onPick: (a) => this.start(a),
    }));
  }

  extra() {
    const waited = this.startedAt ? Math.min(this.duration, Math.round((performance.now() - this.startedAt) / 1000)) : 0;
    return { finalSupportLevel: null, summary: { durationSeconds: this.duration || 0, waitedSeconds: waited } };
  }

  async start(activity) {
    const e = this.engine;
    this.activity = activity;
    this.finished = false;
    this.duration = Math.min(120, Math.max(30, Number(activity.duration) || 60));
    this.breath = Math.min(8, Math.max(3, Number(activity.breath) || 5));
    this.cycle = this.breath * 2;
    this.planned = Math.max(1, Math.round(this.duration / this.cycle));
    this.cyclesDone = 0;
    e.beginActivity(activity.key, this.planned);

    this.canvas = el('canvas', { class: 'cp-canvas', 'aria-hidden': 'true' });
    this.cue = el('p', { class: 'cp-cue', 'aria-live': 'polite' }, 'Inspira…');
    this.fill = el('div', { class: 'cp-timer__fill' });
    this.timeLeft = el('p', { class: 'cp-timer__text' });
    const next = activity.next
      ? el('div', { class: 'cp-next' },
        el('span', { class: 'cp-next__label' }, 'Depois da pausa:'),
        el('span', { class: 'cp-next__pic' }, picture(e, activity.next)),
        el('strong', { class: 'cp-next__name' }, activity.next.label))
      : null;

    await e.showScreen(el('section', { class: 'sm-screen sm-screen--play cp-screen' },
      el('h1', { class: 'sm-activity-title' }, activity.title),
      activity.message ? el('p', { class: 'sm-subtitle' }, activity.message) : null,
      el('div', { class: 'cp-main' },
        el('div', { class: 'cp-breath' }, this.canvas, this.cue),
        next),
      el('div', { class: 'cp-timer', role: 'timer', 'aria-label': 'Tempo da pausa' },
        el('div', { class: 'cp-timer__track' }, this.fill), this.timeLeft)));

    e.voice.say(activity.message || 'Vamos respirar devagar.', e.mediaFor(activity.mediaKey, 'audio'));
    this.startedAt = performance.now();
    // Barra contínua: uma única transição linear do início ao fim.
    this.fill.style.transitionDuration = this.duration + 's';
    requestAnimationFrame(() => requestAnimationFrame(() => { this.fill.style.width = '100%'; }));
    this.tickTimer = setInterval(() => this.tick(), 250);
    this.tick();
    this.draw();
  }

  tick() {
    const e = this.engine;
    const elapsed = (performance.now() - this.startedAt) / 1000;
    const left = Math.max(0, Math.ceil(this.duration - elapsed));
    this.timeLeft.textContent = left > 0 ? `Faltam ${left} segundos` : 'Pronto!';
    e.setProgress(Math.min(this.duration, elapsed), this.duration);
    e.progressText.textContent = left > 0 ? `Pausa calma · faltam ${left} s` : 'Tudo pronto!';

    const inhale = Math.floor(elapsed / this.breath) % 2 === 0;
    const text = inhale ? 'Inspira…' : 'Solta…';
    if (this.cue.textContent !== text) this.cue.textContent = text;

    // Um ciclo de respiração completo = uma etapa registrada.
    const cycles = Math.min(this.planned, Math.floor(elapsed / this.cycle));
    while (this.cyclesDone < cycles) {
      this.cyclesDone += 1;
      e.recordTrial({ rep: 1, step: this.cyclesDone, attempts: 1, seconds: this.cycle });
    }
    if (elapsed >= this.duration) this.complete();
  }

  /** Balão de respiração em Canvas: cresce e diminui devagar, sem piscar. */
  draw() {
    const canvas = this.canvas;
    if (!canvas?.isConnected) return;
    const size = Math.min(canvas.parentElement.clientWidth, 320);
    const dpr = window.devicePixelRatio || 1;
    if (canvas.width !== Math.round(size * dpr)) {
      canvas.width = Math.round(size * dpr);
      canvas.height = Math.round(size * dpr);
      canvas.style.width = size + 'px';
      canvas.style.height = size + 'px';
    }
    const ctx = canvas.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, size, size);
    const elapsed = (performance.now() - this.startedAt) / 1000;
    // 0 → 1 ao inspirar, 1 → 0 ao soltar (curva suave de cosseno).
    const phase = reducedMotion() ? 0.6 : 0.5 - 0.5 * Math.cos((Math.PI * elapsed) / this.breath);
    const c = size / 2;
    const rMin = size * 0.2;
    const rMax = size * 0.46;
    const r = rMin + (rMax - rMin) * phase;

    ctx.beginPath();
    ctx.arc(c, c, rMax, 0, Math.PI * 2);
    ctx.fillStyle = '#eef6f2';
    ctx.fill();
    ctx.setLineDash([6, 8]);
    ctx.strokeStyle = '#cfe0d9';
    ctx.lineWidth = 2;
    ctx.stroke();
    ctx.setLineDash([]);

    const g = ctx.createRadialGradient(c, c, r * 0.2, c, c, r);
    g.addColorStop(0, '#c4ddd5');
    g.addColorStop(1, '#9cc3b8');
    ctx.beginPath();
    ctx.arc(c, c, r, 0, Math.PI * 2);
    ctx.fillStyle = g;
    ctx.fill();

    if (!this.finished) this.raf = requestAnimationFrame(() => this.draw());
  }

  stop() {
    clearInterval(this.tickTimer);
    cancelAnimationFrame(this.raf);
    this.tickTimer = null;
  }

  async complete() {
    if (this.finished) return;
    this.finished = true;
    this.stop();
    const e = this.engine;
    while (this.cyclesDone < this.planned) {
      this.cyclesDone += 1;
      e.recordTrial({ rep: 1, step: this.cyclesDone, attempts: 1, seconds: this.cycle });
    }
    e.sounds.activityDone();
    await e.finishActivity(this.extra());
    await wait(600);
    const next = this.activity.next;
    await e.showScreen(doneScreen({
      engine: e,
      config: this.config,
      image: next ? (e.mediaFor(next.mediaKey, 'image') || next.image) : '/assets/img/games/calma.svg',
      title: `Você esperou com calma, ${this.config.child.name}!`,
      subtitle: next ? `Agora: ${next.label}` : 'A pausa terminou.',
      onAgain: () => this.start(this.activity),
      onMenu: () => this.showMenu(),
    }));
    if (next) {
      await wait(2200);
      e.voice.say(`Agora: ${next.label}`, e.mediaFor(next.mediaKey, 'audio'));
    }
  }
}

boot(CalmPause);
