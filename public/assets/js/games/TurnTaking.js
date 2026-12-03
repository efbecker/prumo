/**
 * Módulo 5 — Jogo de Turnos com Parceiro Virtual (Habilidades Sociais)
 *
 * Jogo da memória em dupla com o "Amigo", um parceiro virtual calmo e
 * previsível. Os turnos SEMPRE se alternam (mesmo depois de um par), e um
 * sinalizador grande mostra de quem é a vez: "Sua vez" ou "Vez do amigo".
 * O jogo é cooperativo: no fim, "encontramos todos os pares juntos".
 *
 * Métricas: cada turno da criança é uma tentativa. A latência é o tempo até
 * a primeira carta virada; "outOfTurn" conta toques durante a vez do amigo
 * (treino de espera), que só recebem um bloqueio suave, sem punição.
 * As dicas do motor (após a latência) indicam uma carta para virar e, com
 * apoio total, uma carta cujo par a criança já viu.
 */
import { TherapeuticEngine, el } from '../engine/TherapeuticEngine.js';
import { boot, doneScreen, menuScreen, picture, shuffle, wait } from './common.js';

const FRIEND_IMG = '/assets/img/games/amigo.svg';

class TurnTaking {
  constructor(root, config) {
    this.config = config;
    this.progress = config.child.progress || {};
    this.engine = new TherapeuticEngine({
      root,
      child: config.child,
      module: 'turns',
      endpoint: config.endpoint,
      csrf: config.csrf,
      exitUrl: config.exitUrl,
      media: config.media,
    });
    this.engine.extraOnExit = () => this.extra();
    this.showMenu();
  }

  showMenu() {
    this.engine.showScreen(menuScreen({
      engine: this.engine,
      config: this.config,
      subtitle: 'Vamos jogar a memória com o Amigo?',
      firstItem: (a) => a.cards[0],
      count: (a) => `${a.cards.length} pares`,
      onPick: (a) => this.start(a),
    }));
  }

  extra() {
    // Turnos previstos: os já jogados + um por par que ainda falta (estimativa).
    const left = this.activity ? this.activity.cards.length - (this.matched?.size || 0) / 2 : 0;
    return {
      plannedTrials: this.engine.trials.length + Math.ceil(left / 2),
      summary: {
        pairs: this.activity?.cards.length || 0,
        childPairs: this.childPairs || 0,
        friendPairs: this.friendPairs || 0,
        outOfTurnTaps: this.outOfTurnTotal || 0,
      },
    };
  }

  async start(activity) {
    const e = this.engine;
    const saved = this.progress[activity.key] || {};
    this.activity = activity;
    e.supportLevel = Math.min(3, Math.max(1, Number(saved.support) || 1));
    this.deck = shuffle(activity.cards.flatMap((c) => [{ ...c, uid: c.key + '-a' }, { ...c, uid: c.key + '-b' }]));
    this.matched = new Set();
    this.seen = new Map(); // índice → chave (memória compartilhada do que já apareceu)
    this.childPairs = 0;
    this.friendPairs = 0;
    this.outOfTurnTotal = 0;
    this.outOfTurnPending = 0;
    this.turnNumber = 0;
    this.warnedThisTurn = false;
    e.beginActivity(activity.key, activity.cards.length);

    this.banner = {
      child: el('div', { class: 'tt-turn tt-turn--child' },
        el('span', { class: 'tt-turn__avatar', 'aria-hidden': 'true' }, (this.config.child.name || '?').slice(0, 1).toUpperCase()),
        el('span', { class: 'tt-turn__text' }, 'Sua vez')),
      friend: el('div', { class: 'tt-turn tt-turn--friend' },
        el('img', { class: 'tt-turn__avatar', src: FRIEND_IMG, alt: '' }),
        el('span', { class: 'tt-turn__text' }, 'Vez do amigo')),
    };
    this.status = el('p', { class: 'visually-hidden', 'aria-live': 'polite' });
    this.score = el('p', { class: 'tt-score' });
    this.cards = this.deck.map((card, i) => {
      const btn = el('button', { type: 'button', class: 'tt-card', 'data-index': String(i), 'aria-label': 'Carta virada para baixo' },
        el('span', { class: 'tt-card__back', 'aria-hidden': 'true' }),
        el('span', { class: 'tt-card__front' }, picture(e, card), el('span', { class: 'tt-card__label' }, card.label)));
      btn.addEventListener('click', () => this.childFlip(i));
      return btn;
    });
    this.grid = el('div', { class: 'tt-grid', 'data-count': String(this.deck.length) }, this.cards);

    await e.showScreen(el('section', { class: 'sm-screen sm-screen--play tt-screen' },
      el('div', { class: 'tt-banner' }, this.banner.child, this.banner.friend),
      this.status, this.grid, this.score));
    this.updateScore();
    this.childTurn();
  }

  updateScore() {
    const found = this.matched.size / 2;
    const total = this.activity.cards.length;
    this.engine.setProgress(found, total, `você ${this.childPairs} · amigo ${this.friendPairs}`);
    this.score.textContent = `Pares encontrados: ${found} de ${total}`;
  }

  setTurn(who) {
    this.turn = who;
    this.banner.child.classList.toggle('is-active', who === 'child');
    this.banner.friend.classList.toggle('is-active', who === 'friend');
    this.grid.classList.toggle('is-waiting', who === 'friend');
    this.status.textContent = who === 'child' ? 'Sua vez' : 'Vez do amigo';
  }

  faceDown() {
    return this.deck.map((_, i) => i).filter((i) => !this.matched.has(i) && !this.cards[i].classList.contains('is-up'));
  }

  /** Um par que já apareceu inteiro e ainda está virado para baixo. */
  knownPair(except = null) {
    const byKey = new Map();
    for (const [i, key] of this.seen) {
      if (this.matched.has(i) || i === except) continue;
      if (byKey.has(key)) return [byKey.get(key), i];
      byKey.set(key, i);
    }
    return null;
  }

  childTurn() {
    const e = this.engine;
    this.setTurn('child');
    this.turnNumber += 1;
    this.flipped = [];
    this.warnedThisTurn = false;
    this.hintIndex = null;
    e.voice.say('Sua vez!');
    e.beginTrial({
      target: () => {
        if (this.hintIndex === null) {
          const pair = e.supportLevel === 1 ? this.knownPair() : null;
          const options = this.faceDown();
          this.hintIndex = pair ? pair[0] : options[Math.floor(Math.random() * options.length)];
        }
        return this.cards[this.hintIndex];
      },
      meta: { rep: this.turnNumber, step: this.matched.size / 2 + 1, outOfTurn: this.outOfTurnPending },
    });
    this.outOfTurnPending = 0;
  }

  reveal(i) {
    const card = this.cards[i];
    card.classList.add('is-up');
    card.setAttribute('aria-label', this.deck[i].label);
    this.seen.set(i, this.deck[i].key);
    const e = this.engine;
    e.voice.say(this.deck[i].label, e.mediaFor(this.deck[i].mediaKey, 'audio'));
  }

  hide(i) {
    const card = this.cards[i];
    card.classList.remove('is-up');
    card.setAttribute('aria-label', 'Carta virada para baixo');
  }

  async childFlip(i) {
    const e = this.engine;
    const card = this.cards[i];
    if (this.turn !== 'child') {
      // Treino de espera: toque fora da vez recebe só um bloqueio suave.
      this.outOfTurnPending += 1;
      this.outOfTurnTotal += 1;
      e.gentleReject(card);
      if (!this.warnedThisTurn) {
        this.warnedThisTurn = true;
        e.voice.say('Agora é a vez do amigo. Vamos esperar.');
      }
      return;
    }
    if (e.locked || this.matched.has(i) || card.classList.contains('is-up')) return;

    if (this.flipped.length === 0 && e.trialActive) e.respond(true, card, { silent: true });
    this.reveal(i);
    this.flipped.push(i);
    if (this.flipped.length < 2) return;

    // Fica bloqueado até a vez do amigo começar: nada de terceira carta.
    e.locked = true;
    await wait(1300);
    const found = await this.resolvePair('child');
    if (this.matched.size === this.deck.length) { e.locked = false; this.finish(); return; }
    await wait(found ? 300 : 600);
    e.locked = false;
    this.friendTurn();
  }

  /** Confere as duas cartas viradas: par fica aberto; senão, voltam devagar. */
  async resolvePair(who) {
    const e = this.engine;
    const [a, b] = this.flipped;
    if (this.deck[a].key === this.deck[b].key) {
      this.matched.add(a).add(b);
      this.cards[a].classList.add('is-matched');
      this.cards[b].classList.add('is-matched');
      if (who === 'child') this.childPairs += 1; else this.friendPairs += 1;
      e.sounds.success();
      this.updateScore();
      await e.voice.say(who === 'child' ? 'Você achou um par!' : 'O amigo achou um par!');
      return true;
    }
    this.hide(a);
    this.hide(b);
    return false;
  }

  async friendTurn() {
    const e = this.engine;
    this.setTurn('friend');
    this.flipped = [];
    this.warnedThisTurn = false;
    await e.voice.say('Vez do amigo.');
    await wait(1200);

    // Parceiro previsível: lembra de pares já vistos na maioria das vezes.
    const known = Math.random() < 0.7 ? this.knownPair() : null;
    const down = this.faceDown();
    const unseen = down.filter((i) => !this.seen.has(i));
    const first = known ? known[0] : (unseen.length ? unseen : down)[Math.floor(Math.random() * (unseen.length || down.length))];
    this.reveal(first);
    this.flipped.push(first);
    await wait(1500);

    const key = this.deck[first].key;
    const match = [...this.seen].find(([i, k]) => k === key && i !== first && !this.matched.has(i));
    let second;
    if (known) second = known[1];
    else if (match && Math.random() < 0.7) second = match[0];
    else {
      const rest = this.faceDown();
      second = rest[Math.floor(Math.random() * rest.length)];
    }
    this.reveal(second);
    this.flipped.push(second);
    await wait(1500);
    await this.resolvePair('friend');
    await wait(500);
    if (this.matched.size === this.deck.length) this.finish();
    else this.childTurn();
  }

  async finish() {
    const e = this.engine;
    this.setTurn('none');
    e.sounds.activityDone();
    await e.finishActivity({ ...this.extra(), finalStage: 1 });
    this.progress[this.activity.key] = { stage: 1, support: e.supportLevel };
    await wait(800);
    await e.showScreen(doneScreen({
      engine: e,
      config: this.config,
      image: FRIEND_IMG,
      title: 'Encontramos todos os pares juntos!',
      subtitle: `Você achou ${this.childPairs} e o amigo achou ${this.friendPairs}. Obrigado por esperar a sua vez!`,
      onAgain: () => this.start(this.activity),
      onMenu: () => this.showMenu(),
    }));
  }
}

boot(TurnTaking);
