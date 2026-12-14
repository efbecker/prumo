/**
 * Ampulheta animada para intervalos curtos (1 a 5 minutos): a areia desce
 * devagar da parte de cima para a de baixo. Mesma interface do ClockFace,
 * para o Relógio de espera e o relógio das atividades usarem qualquer um.
 *
 * No início a ampulheta "vira" (giro lento de meia volta); o fio de areia
 * cai com um movimento contínuo e calmo; no fim surgem estrelinhas.
 * Com prefers-reduced-motion nada se move além do nível da areia.
 */
import { THEMES, reducedMotion, trafficColor } from './ClockFace.js';

const NS = 'http://www.w3.org/2000/svg';
const s = (tag, attrs = {}, ...children) => {
  const node = document.createElementNS(NS, tag);
  for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, String(v));
  children.flat().forEach((c) => c && node.append(c));
  return node;
};

const RAINBOW = ['#ef7b7b', '#f6a65a', '#f5d562', '#8fcf8a', '#77b5e6', '#a58ad8'];
const GLASS = 'M 132 64 H 268 C 268 132 214 172 205 200 C 214 228 268 268 268 336 H 132 C 132 268 186 228 195 200 C 186 172 132 132 132 64 Z';
const TOP_FULL = 78;    // nível da areia em cima quando cheia
const NECK = 198;
const BOTTOM = 334;
const BOTTOM_FULL = 214; // nível da areia embaixo quando toda a areia desceu

export class Hourglass {
  constructor(look) {
    this.look = look;
    this.progress = 1;
    this.svg = s('svg', { viewBox: '0 0 400 400', class: 'cf hg', role: 'img', 'aria-label': 'Ampulheta' });
    this.render();
  }

  setLook(look) {
    this.look = look;
    this.render();
    this.draw();
  }

  render() {
    const theme = THEMES[this.look.theme] || THEMES.lilas;
    const defs = s('defs', {},
      s('clipPath', { id: 'hg-clip' }, s('path', { d: GLASS })),
      s('linearGradient', { id: 'hg-rainbow', gradientUnits: 'userSpaceOnUse', x1: 0, y1: 70, x2: 0, y2: 336 },
        RAINBOW.map((c, i) => s('stop', { offset: i / (RAINBOW.length - 1), 'stop-color': c }))),
      s('filter', { id: 'hg-shadow', x: -0.2, y: -0.2, width: 1.4, height: 1.4 },
        s('feDropShadow', { dx: 0, dy: 3, stdDeviation: 3, 'flood-color': '#3a3535', 'flood-opacity': 0.2 })));

    this.topSand = s('rect', { x: 120, width: 160 });
    this.bottomSand = s('rect', { x: 120, width: 160 });
    this.mound = s('ellipse', { cx: 200, rx: 60, ry: 14 });
    this.stream = s('line', { x1: 200, y1: NECK - 4, x2: 200, class: 'hg-stream' });

    const cap = (y) => [
      s('rect', { x: 84, y: y + 4, width: 232, height: 30, rx: 15, fill: theme.edge }),
      s('rect', { x: 84, y, width: 232, height: 30, rx: 15, fill: theme.frame }),
      s('rect', { x: 100, y: y + 6, width: 120, height: 6, rx: 3, fill: '#ffffff', opacity: 0.45 }),
    ];
    const pillar = (x) => s('rect', { x, y: 56, width: 12, height: 290, rx: 6, fill: theme.edge });

    this.stars = s('g', { class: 'cf-stars' }, [[70, 120], [330, 110], [60, 280], [340, 290], [200, 22]].map(([x, y], i) =>
      s('path', { d: starPath(x, y, i % 2 ? 10 : 13), fill: RAINBOW[i] })));

    this.body = s('g', { class: 'hg-body', filter: 'url(#hg-shadow)' },
      pillar(98), pillar(290),
      s('path', { d: GLASS, class: 'hg-glass' }),
      s('g', { 'clip-path': 'url(#hg-clip)' }, this.topSand, this.bottomSand, this.mound, this.stream),
      s('path', { d: GLASS, class: 'hg-glass-edge' }),
      s('path', { d: 'M 150 84 C 152 120 170 150 186 170', class: 'hg-shine' }),
      s('path', { d: 'M 150 320 C 152 290 166 262 182 246', class: 'hg-shine' }),
      cap(30), cap(336));
    this.svg.replaceChildren(defs, this.stars, this.body);
    this.svg.classList.remove('is-done');
  }

  setScale() { /* a ampulheta não tem escala: mostra sempre a fração que falta */ }

  setProgress(progress) {
    this.progress = Math.max(0, Math.min(1, progress));
  }

  set() {
    this.draw();
  }

  draw() {
    const p = this.progress;
    const fill = this.look.style === 'arcoiris' ? 'url(#hg-rainbow)' : trafficColor(p);
    const topY = TOP_FULL + (1 - p) * (NECK - TOP_FULL);
    this.topSand.setAttribute('y', topY.toFixed(1));
    this.topSand.setAttribute('height', Math.max(0, NECK + 2 - topY).toFixed(1));
    const botY = BOTTOM - (1 - p) * (BOTTOM - BOTTOM_FULL);
    this.bottomSand.setAttribute('y', botY.toFixed(1));
    this.bottomSand.setAttribute('height', Math.max(0, BOTTOM + 4 - botY).toFixed(1));
    this.mound.setAttribute('cy', botY.toFixed(1));
    this.mound.setAttribute('ry', p < 1 ? '14' : '0');
    this.stream.setAttribute('y2', botY.toFixed(1));
    this.stream.style.display = p > 0 && p < 1 ? '' : 'none';
    [this.topSand, this.bottomSand, this.mound].forEach((n) => n.setAttribute('fill', fill));
    this.stream.setAttribute('stroke', this.look.style === 'arcoiris' ? '#f5d562' : fill);
  }

  /** A ampulheta vira devagar antes de começar. */
  windUp() {
    this.progress = 1;
    this.draw();
    if (reducedMotion()) return Promise.resolve();
    this.svg.classList.add('is-flipping');
    return new Promise((resolve) => setTimeout(() => { this.svg.classList.remove('is-flipping'); resolve(); }, 1000));
  }

  setDone(done) {
    this.svg.classList.toggle('is-done', done);
  }
}

function starPath(x, y, r) {
  const pts = [];
  for (let i = 0; i < 10; i += 1) {
    const rr = i % 2 ? r * 0.45 : r;
    const a = (i / 10) * 2 * Math.PI;
    pts.push(`${(x + rr * Math.sin(a)).toFixed(1)} ${(y - rr * Math.cos(a)).toFixed(1)}`);
  }
  return `M ${pts.join(' L ')} Z`;
}
