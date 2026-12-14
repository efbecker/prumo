/**
 * Peças comuns aos jogos: menu de atividades, imagens com fallback,
 * tela de conclusão e utilidades. Todo jogo continua herdando as regras
 * clínicas do TherapeuticEngine; aqui só há apresentação.
 */
import { el } from '../engine/TherapeuticEngine.js';
import { attachActivityTimers } from '../timer/ActivityTimer.js';

export const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
export const wait = (ms) => new Promise((r) => setTimeout(r, ms));

export function shuffle(list) {
  const a = [...list];
  for (let i = a.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [a[i], a[j]] = [a[j], a[i]];
  }
  return a;
}

/**
 * Imagem de um item: foto da família > ilustração padrão > cartão liso com
 * o nome escrito (atividades criadas sem foto).
 */
export function picture(engine, item, extraClass = '') {
  const src = engine.mediaFor(item.mediaKey, 'image') || item.image;
  if (src) return el('img', { src, alt: '', draggable: 'false', class: extraClass || null });
  return el('span', { class: 'g-textpic ' + extraClass, 'aria-hidden': 'true' }, item.label || item.title || '');
}

/** Capa de uma atividade no menu. */
function coverFor(engine, activity, fallbackItem) {
  const custom = activity.coverKey && engine.mediaFor(activity.coverKey, 'image');
  const fromItem = fallbackItem && engine.mediaFor(fallbackItem.mediaKey, 'image');
  const src = custom || fromItem || activity.cover || fallbackItem?.image;
  return src
    ? el('img', { src, alt: '' })
    : el('span', { class: 'g-textpic g-textpic--cover', 'aria-hidden': 'true' }, activity.title);
}

/**
 * Menu de atividades (lista previsível de cartões grandes).
 * @param {object} o
 * @param {TherapeuticEngine} o.engine
 * @param {object} o.config            configuração do jogo vinda do servidor
 * @param {string} o.subtitle
 * @param {(a: object) => object} [o.firstItem]  item usado como capa
 * @param {(a: object) => string} o.count        texto pequeno do cartão
 * @param {(a: object) => void} o.onPick
 */
export function menuScreen({ engine, config, subtitle, firstItem, count, onPick }) {
  engine.stopActivityTimer?.();
  // Veio da ponte do relógio ("Agora: …"): abre direto a atividade pedida.
  if (config.autostart) {
    const wanted = config.activities.find((a) => String(a.key) === String(config.autostart));
    config.autostart = null;
    if (wanted) setTimeout(() => onPick(wanted), 0);
  }
  engine.setProgress(0, 1, '');
  engine.progressText.textContent = 'Escolha uma atividade';
  const list = el('ul', { class: 'sm-menu' });
  for (const activity of config.activities) {
    const btn = el('button', { type: 'button', class: 'sm-menu__item' },
      coverFor(engine, activity, firstItem?.(activity)),
      el('span', { class: 'sm-menu__title' }, activity.title),
      el('span', { class: 'sm-menu__desc' }, count(activity)));
    btn.addEventListener('click', () => onPick(activity));
    list.append(el('li', {}, btn));
  }
  const create = config.createUrl
    ? el('a', { class: 'g-create-link', href: config.createUrl }, '+ Criar nova atividade (para adultos)')
    : null;
  return el('section', { class: 'sm-screen sm-screen--menu' },
    el('h1', { class: 'sm-title' }, `Olá, ${config.child.name}!`),
    el('p', { class: 'sm-subtitle' }, subtitle),
    list,
    create);
}

/** Tela final com "jogar de novo" e "escolher outra". */
export function doneScreen({ engine, config, image, title, subtitle, onAgain, onMenu }) {
  const again = el('button', { type: 'button', class: 'te-btn te-btn--primary te-btn--large' }, 'Jogar de novo');
  again.addEventListener('click', onAgain);
  const other = el('button', { type: 'button', class: 'te-btn te-btn--large' }, 'Escolher outra atividade');
  other.addEventListener('click', onMenu);
  engine.voice.say(title);
  return el('section', { class: 'sm-screen sm-screen--done' },
    image ? el('img', { class: 'sm-done__img', src: image, alt: '' }) : null,
    el('h1', { class: 'sm-title' }, title),
    subtitle ? el('p', { class: 'sm-subtitle' }, subtitle) : null,
    el('div', { class: 'sm-actions' }, again, other));
}

/** Lê a configuração JSON embutida na página e monta o jogo. */
export function boot(GameClass) {
  const root = document.getElementById('game-root');
  const config = JSON.parse(document.getElementById(root.dataset.configId).textContent);
  const game = new GameClass(root, config);
  const timer = game.engine ? attachActivityTimers(game.engine, config) : null;
  if (timer) game.engine.stopActivityTimer = () => timer.stop();
  return game;
}
