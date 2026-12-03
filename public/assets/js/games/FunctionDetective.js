/**
 * Módulo 3 — Detetive de Funções e Classes (Repertório Verbal / LRFFC)
 *
 * Uma pergunta falada e escrita ("Qual destes usamos para cortar papel?")
 * com 2 a 4 cartas, ilustradas ou com fotos reais da família. A criança
 * toca na carta certa. Cada rodada traz até 4 perguntas do conjunto, em
 * ordem embaralhada; as rodadas se repetem conforme o perfil (5 a 8).
 *
 * As dicas (contorno / destaque com seta) só aparecem depois do tempo de
 * latência configurado e esvanecem com os acertos seguidos.
 */
import { TherapeuticEngine, el } from '../engine/TherapeuticEngine.js';
import { boot, doneScreen, menuScreen, picture, shuffle, wait } from './common.js';

const PER_ROUND = 4;

class FunctionDetective {
  constructor(root, config) {
    this.config = config;
    this.progress = config.child.progress || {};
    this.engine = new TherapeuticEngine({
      root,
      child: config.child,
      module: 'detective',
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
      subtitle: 'Vamos ser detetives?',
      firstItem: (a) => a.questions[0]?.options.find((o) => o.key === a.questions[0].answer),
      count: (a) => `${a.questions.length} ${a.questions.length === 1 ? 'pergunta' : 'perguntas'}`,
      onPick: (a) => this.start(a),
    }));
  }

  start(activity) {
    const e = this.engine;
    const saved = this.progress[activity.key] || {};
    this.activity = activity;
    this.perRound = Math.min(PER_ROUND, activity.questions.length);
    e.supportLevel = Math.min(3, Math.max(1, Number(saved.support) || 1));
    this.rep = 0;
    this.inRound = 0;
    this.queue = [];
    this.last = null;
    this.totalTrials = e.repetitions * this.perRound;
    e.beginActivity(activity.key, this.totalTrials);
    this.buildScreen().then(() => this.nextTrial());
  }

  async buildScreen() {
    this.questionText = el('p', { class: 'fd-question', 'aria-live': 'polite' });
    this.replay = el('button', { type: 'button', class: 'te-btn te-btn--ghost fd-replay' }, 'Ouvir de novo');
    this.replay.addEventListener('click', () => this.sayQuestion());
    this.feedback = el('p', { class: 'fd-feedback', 'aria-live': 'polite' });
    this.tray = el('div', { class: 'sm-tray fd-tray', role: 'group', 'aria-label': 'Cartas para escolher' });
    await this.engine.showScreen(el('section', { class: 'sm-screen sm-screen--play' },
      el('h1', { class: 'sm-activity-title' }, this.activity.title),
      el('div', { class: 'fd-ask' }, this.questionText, this.replay),
      this.tray, this.feedback));
  }

  /** Próxima pergunta: percorre o conjunto embaralhado sem repetir em seguida. */
  pickQuestion() {
    if (this.queue.length === 0) {
      this.queue = shuffle(this.activity.questions);
      if (this.queue.length > 1 && this.queue[0] === this.last) this.queue.push(this.queue.shift());
    }
    this.last = this.queue.shift();
    return this.last;
  }

  sayQuestion() {
    const e = this.engine;
    e.voice.say(this.question.text, e.mediaFor(this.question.mediaKey, 'audio'));
  }

  nextTrial() {
    const e = this.engine;
    const done = this.rep * this.perRound + this.inRound;
    e.setProgress(done, this.totalTrials, `rodada ${this.rep + 1} de ${e.repetitions}`);
    this.question = this.pickQuestion();
    this.questionText.textContent = this.question.text;
    this.feedback.textContent = '';

    const options = shuffle(this.question.options);
    this.cards = options.map((o) => {
      const card = el('button', { type: 'button', class: 'sm-card fd-card', 'data-key': o.key, 'aria-label': o.label },
        picture(e, o),
        el('span', { class: 'sm-card__label' }, o.label));
      card.addEventListener('click', () => this.choose(card, o));
      return card;
    });
    this.tray.replaceChildren(...this.cards);
    this.sayQuestion();

    e.beginTrial({
      target: () => this.cards.find((c) => c.dataset.key === this.question.answer),
      meta: { rep: this.rep + 1, step: this.inRound + 1, options: options.length },
    });
  }

  async choose(card, option) {
    const e = this.engine;
    if (e.locked || card.classList.contains('te-resting')) return;
    if (option.key !== this.question.answer) {
      e.respond(false, card);
      this.feedback.textContent = 'Vamos olhar de novo, com calma.';
      return;
    }
    e.respond(true, card);
    e.locked = true;
    card.classList.add('is-chosen');
    this.cards.filter((c) => c !== card).forEach((c) => c.classList.add('is-faded'));
    this.feedback.textContent = `Isso! ${option.label}.`;
    await e.voice.say(option.label, e.mediaFor(option.mediaKey, 'audio'));
    await wait(900);
    e.locked = false;

    this.inRound += 1;
    if (this.inRound >= this.perRound) {
      this.rep += 1;
      this.inRound = 0;
      if (this.rep >= e.repetitions) { this.finishActivity(); return; }
      e.sounds.sequenceDone();
      this.tray.replaceChildren(el('p', { class: 'sm-praise' }, 'Muito bem, detetive!'));
      this.questionText.textContent = '';
      this.feedback.textContent = '';
      e.setProgress(this.rep * this.perRound, this.totalTrials, `rodada ${this.rep + 1} de ${e.repetitions}`);
      await e.voice.say('Muito bem, detetive!');
      await wait(1200);
    }
    this.nextTrial();
  }

  async finishActivity() {
    const e = this.engine;
    e.sounds.activityDone();
    await e.finishActivity();
    this.progress[this.activity.key] = { stage: 1, support: e.supportLevel };
    await e.showScreen(doneScreen({
      engine: e,
      config: this.config,
      image: '/assets/img/objects/lapis.svg',
      title: `Caso resolvido, ${this.config.child.name}!`,
      subtitle: `${e.repetitions} rodadas de "${this.activity.title}" concluídas.`,
      onAgain: () => this.start(this.activity),
      onMenu: () => this.showMenu(),
    }));
  }
}

boot(FunctionDetective);
