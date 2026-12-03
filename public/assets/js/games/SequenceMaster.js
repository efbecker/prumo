/**
 * Módulo 1 — Mestre das Sequências (Funções Executivas)
 *
 * A criança monta, em ordem, as etapas de uma atividade do cotidiano
 * (arrumar a mochila, montar uma torre, plantar uma semente...).
 *
 * Progressão de dificuldade ("estágio"):
 *   Estágio 1 → aparece 1 cartão por vez (só o correto: aprendizagem sem erro).
 *   Estágio 2 → 2 cartões simultâneos fora de ordem.
 *   Estágio 3+ → 3 ou mais cartões, até todas as etapas restantes embaralhadas.
 * O estágio sobe após uma sequência completa sem erros e desce após uma
 * sequência com 3 erros ou mais. Estágio e nível de apoio ficam salvos no
 * perfil da criança para a próxima sessão.
 *
 * Interação: tocar no cartão OU arrastá-lo até o próximo espaço da linha do
 * tempo. Teclado: Tab + Enter/Espaço.
 */
import { TherapeuticEngine, el } from '../engine/TherapeuticEngine.js';

const ORDINALS = ['Primeiro', 'Depois', 'Depois', 'Depois', 'Depois', 'Depois', 'Depois', 'Depois'];
const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

function shuffle(list) {
  const a = [...list];
  for (let i = a.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [a[i], a[j]] = [a[j], a[i]];
  }
  return a;
}

class SequenceMaster {
  constructor(root, config) {
    this.config = config;
    this.activities = config.activities;
    this.progress = config.child.progress || {};
    this.engine = new TherapeuticEngine({
      root,
      child: config.child,
      module: 'sequences',
      endpoint: config.endpoint,
      csrf: config.csrf,
      exitUrl: config.exitUrl,
      media: config.media,
    });
    this.engine.extraOnExit = () => ({ finalStage: this.stageNumber || 1 });
    this.showMenu();
  }

  /* ------------------------------- Menu --------------------------------- */

  showMenu() {
    const e = this.engine;
    e.setProgress(0, 1, '');
    e.progressText.textContent = 'Escolha uma atividade';
    const list = el('ul', { class: 'sm-menu' });
    for (const activity of this.activities) {
      const first = activity.steps[0];
      const cover = e.mediaFor(first.mediaKey, 'image') || activity.cover;
      const btn = el('button', { type: 'button', class: 'sm-menu__item' },
        el('img', { src: cover, alt: '' }),
        el('span', { class: 'sm-menu__title' }, activity.title),
        el('span', { class: 'sm-menu__desc' }, `${activity.steps.length} etapas`));
      btn.addEventListener('click', () => this.start(activity));
      list.append(el('li', {}, btn));
    }
    e.showScreen(el('section', { class: 'sm-screen sm-screen--menu' },
      el('h1', { class: 'sm-title' }, `Olá, ${this.config.child.name}!`),
      el('p', { class: 'sm-subtitle' }, 'Vamos colocar as coisas em ordem?'),
      list));
  }

  /* ----------------------------- Atividade ------------------------------ */

  start(activity) {
    const e = this.engine;
    const saved = this.progress[activity.key] || {};
    this.activity = activity;
    this.steps = activity.steps;
    this.stageNumber = Math.min(this.steps.length, Math.max(1, Number(saved.stage) || 1));
    e.supportLevel = Math.min(3, Math.max(1, Number(saved.support) || 1));
    this.rep = 0;
    this.totalTrials = e.repetitions * this.steps.length;
    e.beginActivity(activity.key, this.totalTrials);
    this.startRepetition();
  }

  async startRepetition() {
    this.stepIndex = 0;
    this.repErrors = 0;
    this.placed = [];

    // Linha do tempo com um espaço por etapa.
    this.slots = this.steps.map((step, i) => el('li', { class: 'sm-slot', 'data-index': String(i) },
      el('span', { class: 'sm-slot__number', 'aria-hidden': 'true' }, String(i + 1)),
      el('span', { class: 'visually-hidden' }, `Espaço ${i + 1}`)));
    this.timeline = el('ol', { class: 'sm-timeline', 'aria-label': 'Ordem das etapas' }, this.slots);
    this.instruction = el('p', { class: 'sm-instruction', 'aria-live': 'polite' });
    this.tray = el('div', { class: 'sm-tray', role: 'group', 'aria-label': 'Cartões para escolher' });

    await this.engine.showScreen(el('section', { class: 'sm-screen sm-screen--play' },
      el('h1', { class: 'sm-activity-title' }, this.activity.title),
      this.timeline, this.instruction, this.tray));
    this.nextTrial();
  }

  /** Cartões visíveis: a etapa correta + as próximas, até o tamanho do estágio. */
  optionsForStep() {
    const remaining = this.steps.slice(this.stepIndex);
    return shuffle(remaining.slice(0, this.stageNumber));
  }

  nextTrial() {
    const e = this.engine;
    const doneTrials = this.rep * this.steps.length + this.stepIndex;
    e.setProgress(doneTrials, this.totalTrials, `rodada ${this.rep + 1} de ${e.repetitions}`);

    this.slots.forEach((s, i) => s.classList.toggle('is-next', i === this.stepIndex));
    const options = this.optionsForStep();
    this.cards = options.map((step) => this.buildCard(step));
    this.tray.replaceChildren(...this.cards);
    this.tray.dataset.count = String(this.cards.length);

    const text = this.stepIndex === 0
      ? (options.length === 1 ? 'Coloque o primeiro cartão.' : 'O que vem primeiro?')
      : (options.length === 1 ? 'Coloque o próximo cartão.' : 'E agora, o que vem depois?');
    this.instruction.textContent = text;
    if (this.stepIndex === 0 || options.length > 1) e.voice.say(text);

    const correct = this.steps[this.stepIndex];
    e.beginTrial({
      target: () => this.cards.find((c) => c.dataset.key === correct.key),
      meta: { rep: this.rep + 1, step: this.stepIndex + 1, stage: this.stageNumber },
    });
  }

  buildCard(step) {
    const e = this.engine;
    const image = e.mediaFor(step.mediaKey, 'image') || step.image;
    const card = el('button', { type: 'button', class: 'sm-card', 'data-key': step.key, 'aria-label': step.label },
      el('img', { src: image, alt: '', draggable: 'false' }),
      el('span', { class: 'sm-card__label' }, step.label));
    this.enableDrag(card, step);
    card.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); this.choose(card, step); }
    });
    return card;
  }

  /** Arrastar com Pointer Events (mouse, toque e caneta) ou simplesmente tocar. */
  enableDrag(card, step) {
    let start = null;
    let dragging = false;

    card.addEventListener('pointerdown', (ev) => {
      if (this.engine.locked || card.classList.contains('te-resting')) return;
      if (ev.button !== undefined && ev.button !== 0) return;
      card.setPointerCapture(ev.pointerId);
      start = { x: ev.clientX, y: ev.clientY };
      dragging = false;
    });

    card.addEventListener('pointermove', (ev) => {
      if (!start) return;
      const dx = ev.clientX - start.x;
      const dy = ev.clientY - start.y;
      if (!dragging && Math.hypot(dx, dy) > 10) {
        dragging = true;
        card.classList.add('is-dragging');
      }
      if (dragging) card.style.transform = `translate(${dx}px, ${dy}px)`;
    });

    const end = (ev, cancelled = false) => {
      if (!start) return;
      const wasDragging = dragging;
      start = null;
      dragging = false;
      card.classList.remove('is-dragging');
      if (cancelled) { this.returnCard(card); return; }
      if (!wasDragging) { this.choose(card, step); return; }
      // Soltou sobre o próximo espaço (ou perto dele)?
      const slot = this.slots[this.stepIndex].getBoundingClientRect();
      const pad = 40;
      const over = ev.clientX > slot.left - pad && ev.clientX < slot.right + pad
        && ev.clientY > slot.top - pad && ev.clientY < slot.bottom + pad;
      if (over) this.choose(card, step);
      else this.returnCard(card); // soltar em outro lugar não conta como resposta
    };
    card.addEventListener('pointerup', (ev) => end(ev));
    card.addEventListener('pointercancel', (ev) => end(ev, true));
    card.addEventListener('click', (ev) => ev.preventDefault()); // ativação vem do pointerup/teclado
  }

  returnCard(card) {
    card.classList.add('is-returning');
    card.style.transform = '';
    setTimeout(() => card.classList.remove('is-returning'), 450);
  }

  async choose(card, step) {
    const e = this.engine;
    if (e.locked || card.classList.contains('te-resting')) return;
    const correct = step.key === this.steps[this.stepIndex].key;

    if (!correct) {
      this.repErrors += 1;
      this.returnCard(card);
      e.respond(false, card);
      this.instruction.textContent = 'Quase! Olhe de novo com calma.';
      return;
    }

    e.respond(true, card);
    e.locked = true;
    await this.placeCard(card, step);
    e.voice.say(step.label, e.mediaFor(step.mediaKey, 'audio'));
    this.stepIndex += 1;
    await wait(650);
    e.locked = false;

    if (this.stepIndex >= this.steps.length) {
      this.finishRepetition();
    } else {
      this.nextTrial();
    }
  }

  /** Move o cartão até o espaço (técnica FLIP, transição lenta e linear). */
  async placeCard(card, step) {
    const slot = this.slots[this.stepIndex];
    const from = card.getBoundingClientRect();
    const to = slot.getBoundingClientRect();
    if (!reducedMotion()) {
      card.classList.add('is-placing');
      card.style.transform = `translate(${to.left + to.width / 2 - (from.left + from.width / 2)}px, ${to.top + to.height / 2 - (from.top + from.height / 2)}px) scale(${Math.min(1, to.width / from.width)})`;
      await wait(420);
    }
    const image = this.engine.mediaFor(step.mediaKey, 'image') || step.image;
    slot.replaceChildren(
      el('img', { src: image, alt: '' }),
      el('span', { class: 'sm-slot__label' }, step.label));
    slot.classList.add('is-filled');
    slot.classList.remove('is-next');
    card.remove();
    this.cards = this.cards.filter((c) => c !== card);
  }

  async finishRepetition() {
    const e = this.engine;
    this.rep += 1;
    e.sounds.sequenceDone();
    e.setProgress(this.rep * this.steps.length, this.totalTrials, this.rep < e.repetitions ? `rodada ${this.rep + 1} de ${e.repetitions}` : '');
    this.tray.replaceChildren(el('p', { class: 'sm-praise' }, 'Muito bem! Sequência completa.'));
    this.instruction.textContent = '';

    // Narração do encadeamento: "Primeiro..., depois..., por último...".
    const parts = this.steps.map((s, i) => (i === this.steps.length - 1 ? 'por último, ' : (i === 0 ? 'primeiro, ' : 'depois, ')) + s.label.toLowerCase());
    await e.voice.say('Muito bem! ' + parts.join('; ') + '.');
    await wait(1500);

    // Ajuste do estágio (quantos cartões simultâneos).
    if (this.repErrors === 0) this.stageNumber = Math.min(this.steps.length, this.stageNumber + 1);
    else if (this.repErrors >= 3) this.stageNumber = Math.max(1, this.stageNumber - 1);

    if (this.rep >= e.repetitions) {
      this.finishActivity();
    } else {
      this.startRepetition();
    }
  }

  async finishActivity() {
    const e = this.engine;
    e.sounds.activityDone();
    await e.finishActivity({ finalStage: this.stageNumber });
    this.progress[this.activity.key] = { stage: this.stageNumber, support: e.supportLevel };

    const again = el('button', { type: 'button', class: 'te-btn te-btn--primary te-btn--large' }, 'Jogar de novo');
    again.addEventListener('click', () => this.start(this.activity));
    const other = el('button', { type: 'button', class: 'te-btn te-btn--large' }, 'Escolher outra atividade');
    other.addEventListener('click', () => this.showMenu());

    await e.showScreen(el('section', { class: 'sm-screen sm-screen--done' },
      el('img', { class: 'sm-done__img', src: '/assets/img/sequences/planta-regar.svg', alt: '' }),
      el('h1', { class: 'sm-title' }, `Você conseguiu, ${this.config.child.name}!`),
      el('p', { class: 'sm-subtitle' }, `${e.repetitions} rodadas de "${this.activity.title}" concluídas.`),
      el('div', { class: 'sm-actions' }, again, other)));
    e.voice.say(`Você conseguiu, ${this.config.child.name}!`);
  }
}

const root = document.getElementById('game-root');
const config = JSON.parse(document.getElementById(root.dataset.configId).textContent);
new SequenceMaster(root, config);
