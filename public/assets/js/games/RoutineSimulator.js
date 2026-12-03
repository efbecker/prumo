/**
 * Módulo 2 — Simulador de Rotinas e AVDs (Autonomia)
 *
 * Análise de tarefas do dia a dia (escovar os dentes, lavar as mãos ou uma
 * rotina criada pela família). A criança escolhe, passo a passo, o que vem
 * agora. O apoio esvanece junto com o nível do motor:
 *
 *   Nível 1 (apoio total)  → a instrução nomeia o passo ("Agora: molhar as
 *                            mãos"), a agenda mostra todos os passos e há só
 *                            2 cartões para escolher.
 *   Nível 2 (parcial)      → "O que fazemos agora?"; a agenda visual continua
 *                            mostrando o passo atual; 3 cartões.
 *   Nível 3 (independente) → "E agora?"; os próximos passos da agenda ficam
 *                            ocultos ("?"): a criança executa de memória.
 *
 * Depois da latência configurada, o motor acrescenta as dicas visuais
 * (contorno / destaque com seta) no cartão certo, como em todos os jogos.
 */
import { TherapeuticEngine, el } from '../engine/TherapeuticEngine.js';
import { boot, doneScreen, menuScreen, picture, shuffle, wait } from './common.js';

class RoutineSimulator {
  constructor(root, config) {
    this.config = config;
    this.progress = config.child.progress || {};
    this.engine = new TherapeuticEngine({
      root,
      child: config.child,
      module: 'routines',
      endpoint: config.endpoint,
      csrf: config.csrf,
      exitUrl: config.exitUrl,
      media: config.media,
    });
    this.showMenu();
  }

  showMenu() {
    this.engine.showScreen(menuScreen({
      engine: this.engine,
      config: this.config,
      subtitle: 'Vamos treinar uma rotina, passo a passo?',
      firstItem: (a) => a.steps[0],
      count: (a) => `${a.steps.length} passos`,
      onPick: (a) => this.start(a),
    }));
  }

  start(activity) {
    const e = this.engine;
    const saved = this.progress[activity.key] || {};
    this.activity = activity;
    this.steps = activity.steps;
    e.supportLevel = Math.min(3, Math.max(1, Number(saved.support) || 1));
    this.rep = 0;
    this.totalTrials = e.repetitions * this.steps.length;
    e.beginActivity(activity.key, this.totalTrials);
    this.startRepetition();
  }

  async startRepetition() {
    this.stepIndex = 0;
    this.scheduleItems = this.steps.map((step, i) => el('li', { class: 'rs-step', 'data-index': String(i) },
      el('span', { class: 'rs-step__pic' }, this.engine.mediaFor(step.mediaKey, 'image') || step.image
        ? picture(this.engine, step)
        : el('span', { class: 'g-textpic rs-step__num', 'aria-hidden': 'true' }, String(i + 1))),
      el('span', { class: 'rs-step__label' }, step.label),
      el('span', { class: 'rs-step__mask', 'aria-hidden': 'true' }, '?'),
      el('span', { class: 'rs-step__check', 'aria-hidden': 'true' }, '✓')));
    this.schedule = el('ol', { class: 'rs-schedule', 'aria-label': 'Agenda da rotina' }, this.scheduleItems);
    this.instruction = el('p', { class: 'sm-instruction', 'aria-live': 'polite' });
    this.tray = el('div', { class: 'sm-tray rs-tray', role: 'group', 'aria-label': 'Cartões para escolher' });

    await this.engine.showScreen(el('section', { class: 'sm-screen sm-screen--play' },
      el('h1', { class: 'sm-activity-title' }, this.activity.title),
      this.schedule, this.instruction, this.tray));
    this.nextTrial();
  }

  updateSchedule(level) {
    this.scheduleItems.forEach((li, i) => {
      li.classList.toggle('is-done', i < this.stepIndex);
      li.classList.toggle('is-now', i === this.stepIndex);
      // Independente: o que ainda não foi feito fica oculto na agenda.
      li.classList.toggle('is-masked', level === 3 && i >= this.stepIndex);
    });
  }

  optionsFor(level) {
    const correct = this.steps[this.stepIndex];
    const count = Math.min(this.steps.length, level === 1 ? 2 : 3);
    const others = shuffle(this.steps.filter((s) => s.key !== correct.key)).slice(0, count - 1);
    return shuffle([correct, ...others]);
  }

  nextTrial() {
    const e = this.engine;
    const level = e.supportLevel;
    const step = this.steps[this.stepIndex];
    const done = this.rep * this.steps.length + this.stepIndex;
    e.setProgress(done, this.totalTrials, `rodada ${this.rep + 1} de ${e.repetitions}`);
    this.updateSchedule(level);

    const options = this.optionsFor(level);
    this.cards = options.map((s) => this.buildCard(s));
    this.tray.replaceChildren(...this.cards);

    if (level === 1) {
      this.instruction.textContent = `Agora: ${step.label}`;
      e.voice.say(`Agora: ${step.label}`, e.mediaFor(step.mediaKey, 'audio'));
    } else {
      const text = level === 2 ? 'O que fazemos agora?' : 'E agora?';
      this.instruction.textContent = text;
      e.voice.say(text);
    }

    e.beginTrial({
      target: () => this.cards.find((c) => c.dataset.key === step.key),
      meta: { rep: this.rep + 1, step: this.stepIndex + 1, stage: level, options: options.length },
    });
  }

  buildCard(step) {
    const card = el('button', { type: 'button', class: 'sm-card rs-card', 'data-key': step.key, 'aria-label': step.label },
      picture(this.engine, step),
      el('span', { class: 'sm-card__label' }, step.label));
    card.addEventListener('click', () => this.choose(card, step));
    return card;
  }

  async choose(card, step) {
    const e = this.engine;
    if (e.locked || card.classList.contains('te-resting')) return;
    const correct = step.key === this.steps[this.stepIndex].key;
    if (!correct) {
      e.respond(false, card);
      this.instruction.textContent = 'Quase! Olhe a agenda com calma.';
      return;
    }
    e.respond(true, card);
    e.locked = true;
    card.classList.add('is-chosen');
    const li = this.scheduleItems[this.stepIndex];
    li.classList.remove('is-masked', 'is-now');
    li.classList.add('is-done');
    await e.voice.say(step.label, e.mediaFor(step.mediaKey, 'audio'));
    await wait(500);
    this.stepIndex += 1;
    e.locked = false;
    if (this.stepIndex >= this.steps.length) this.finishRepetition();
    else this.nextTrial();
  }

  async finishRepetition() {
    const e = this.engine;
    this.rep += 1;
    e.sounds.sequenceDone();
    this.updateSchedule(1);
    e.setProgress(this.rep * this.steps.length, this.totalTrials, this.rep < e.repetitions ? `rodada ${this.rep + 1} de ${e.repetitions}` : '');
    this.tray.replaceChildren(el('p', { class: 'sm-praise' }, 'Muito bem! Rotina completa.'));
    this.instruction.textContent = '';
    await e.voice.say(`Muito bem! Você fez tudo: ${this.activity.title.toLowerCase()}.`);
    await wait(1500);
    if (this.rep >= e.repetitions) this.finishActivity();
    else this.startRepetition();
  }

  async finishActivity() {
    const e = this.engine;
    e.sounds.activityDone();
    await e.finishActivity();
    this.progress[this.activity.key] = { stage: 1, support: e.supportLevel };
    const last = this.steps[this.steps.length - 1];
    await e.showScreen(doneScreen({
      engine: e,
      config: this.config,
      image: e.mediaFor(last.mediaKey, 'image') || last.image || this.activity.cover,
      title: `Você conseguiu, ${this.config.child.name}!`,
      subtitle: `${e.repetitions} rodadas de "${this.activity.title}" concluídas.`,
      onAgain: () => this.start(this.activity),
      onMenu: () => this.showMenu(),
    }));
  }
}

boot(RoutineSimulator);
