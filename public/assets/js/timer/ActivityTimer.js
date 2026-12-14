/**
 * Relógio dentro das atividades.
 *
 * Quando o adulto definiu um tempo para a atividade (página "Relógio" da
 * criança), um relógio pequeno aparece na barra do alto assim que ela
 * começa. Quando o tempo acaba, uma tela calma mostra "Acabou o tempo!" e a
 * figura do que vem depois, com um botão para ir direto para a próxima
 * atividade: a ponte entre o relógio e a rotina visual.
 *
 * O relógio não interrompe nada antes da hora; se a atividade terminar
 * antes, ele simplesmente some.
 */
import { el } from '../engine/TherapeuticEngine.js';
import { createFace, savedLook } from './faces.js';

class ActivityTimer {
  constructor(engine, config) {
    this.engine = engine;
    this.config = config;
    this.timers = config.timers || {};
    this.look = savedLook();
  }

  start(activityKey) {
    this.stop();
    const t = this.timers[activityKey];
    if (!t) return;
    this.timer = t;
    this.total = t.minutes * 60_000;
    this.endAt = Date.now() + this.total;

    this.face = createFace({ ...this.look, kind: t.kind });
    this.face.setScale(t.minutes);
    this.face.setProgress(1);
    this.face.set(0);
    this.face.svg.classList.add('at-mini__face', 'is-animated');
    this.winding = true;
    this.face.windUp(this.total).then(() => { this.winding = false; });

    this.mini = el('div', { class: 'at-mini', role: 'timer', title: 'Tempo da atividade' }, this.face.svg);
    this.engine.header.prepend(this.mini);
    this.tick = setInterval(() => this.update(), 250);
  }

  update() {
    const left = Math.max(0, this.endAt - Date.now());
    this.face.setProgress(left / this.total);
    if (!this.winding) this.face.set(left);
    this.mini.setAttribute('aria-label', `Tempo da atividade: faltam ${Math.ceil(left / 60_000)} minuto(s)`);
    if (left <= 0) this.timeUp();
  }

  stop() {
    clearInterval(this.tick);
    this.tick = null;
    this.mini?.remove();
    this.mini = null;
  }

  timeUp() {
    const t = this.timer;
    this.stop();
    const e = this.engine;
    e.sounds.activityDone();

    const face = createFace({ ...this.look, kind: t.kind });
    face.setScale(t.minutes);
    face.setProgress(0);
    face.set(0);
    face.setDone(true);
    face.svg.classList.add('at-overlay__face', 'is-animated');

    const next = t.next;
    const pic = next ? (e.mediaFor(next.mediaKey, 'image') || next.image) : null;
    const close = () => overlay.remove();
    const go = el('button', { type: 'button', class: 'te-btn te-btn--primary te-btn--large' }, next?.url ? `Ir para: ${next.label}` : 'Tudo bem');
    go.addEventListener('click', () => {
      if (next?.url) {
        e.abandonActivity();
        window.location.href = next.url;
      } else {
        close();
      }
    });
    const stay = el('button', { type: 'button', class: 'te-btn te-btn--ghost' }, 'Continuar nesta atividade (adulto)');
    stay.addEventListener('click', close);

    const overlay = el('div', { class: 'at-overlay', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'at-title' },
      el('div', { class: 'at-overlay__card' },
        face.svg,
        el('h2', { class: 'at-overlay__title', id: 'at-title' }, 'Acabou o tempo!'),
        next ? el('div', { class: 'at-next' },
          el('span', { class: 'at-next__label' }, 'Agora:'),
          pic ? el('img', { class: 'at-next__pic', src: pic, alt: '' }) : null,
          el('strong', { class: 'at-next__name' }, next.label)) : null,
        el('div', { class: 'at-overlay__actions' }, go, next?.url ? stay : null)));
    document.body.append(overlay);
    go.focus();
    e.voice.say(next ? `Acabou o tempo. Agora: ${next.label}` : 'Acabou o tempo.');
  }
}

/** Liga o relógio às atividades de um jogo (início, fim e saída). */
export function attachActivityTimers(engine, config) {
  if (!config.timers || !Object.keys(config.timers).length) return null;
  const timer = new ActivityTimer(engine, config);
  const begin = engine.beginActivity.bind(engine);
  const finish = engine.finishActivity.bind(engine);
  const abandon = engine.abandonActivity.bind(engine);
  engine.beginActivity = (key, planned) => { begin(key, planned); timer.start(key); };
  engine.finishActivity = (extra) => { timer.stop(); return finish(extra); };
  engine.abandonActivity = () => { timer.stop(); abandon(); };
  return timer;
}
