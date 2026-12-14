/**
 * Mostrador do Relógio de espera, desenhado em SVG para parecer um timer de
 * verdade: moldura colorida (redonda ou quadrada), mostrador com números e
 * marcações de minutos, um disco que encolhe no sentido anti-horário e um
 * botão central grande, que pode ser um "amiguinho" (pato, gato ou panda).
 *
 * Animações suaves e lentas: o disco "ganha corda" no início, o amiguinho
 * pisca de vez em quando e comemora no fim. Nada pisca rápido; com
 * prefers-reduced-motion as animações ficam desligadas.
 */

const NS = 'http://www.w3.org/2000/svg';
const s = (tag, attrs = {}, ...children) => {
  const node = document.createElementNS(NS, tag);
  for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, String(v));
  children.flat().forEach((c) => c && node.append(c));
  return node;
};

export const THEMES = {
  lilas:   { name: 'Lilás',   frame: '#c3b0ea', edge: '#9f86d6', knob: '#a990dc' },
  laranja: { name: 'Laranja', frame: '#f7b25e', edge: '#e28c31', knob: '#f39a3f' },
  azul:    { name: 'Azul',    frame: '#8fc0ec', edge: '#5f98d2', knob: '#6fa6dd' },
  rosa:    { name: 'Rosa',    frame: '#f5b3c3', edge: '#e28aa1', knob: '#ec9cb0' },
  branco:  { name: 'Branco',  frame: '#f4f2ec', edge: '#d6d0c3', knob: '#ffffff' },
};
export const STYLES = { semaforo: 'Semáforo', arcoiris: 'Arco-íris' };
export const BUDDIES = { nenhum: 'Nenhum', pato: 'Pato', gato: 'Gato', panda: 'Panda' };

const TRAFFIC = { green: '#8fc59f', yellow: '#f0cf74', red: '#e8a091' };
const RAINBOW = ['#ef7b7b', '#f6a65a', '#f5d562', '#8fcf8a', '#77b5e6', '#a58ad8'];
const LABEL_COLORS = ['#e2574c', '#f08a3c', '#d9a514', '#5aa95a', '#3f8fd2', '#8a68cc'];
const WARN_AT = 0.25;
const BLEND = 0.04;
/** Escalas do mostrador (minutos) e o passo entre os números. */
const SCALES = [[5, 1], [10, 1], [20, 2], [30, 5], [60, 5], [120, 10]];

const C = 200;          // centro do viewBox 400×400
const R_FACE = 168;
const R_NUM = 146;
const R_TICK_OUT = 128;
const R_SECTOR = 118;
const R_KNOB = 42;

export const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function mix(a, b, t) {
  const pa = [1, 3, 5].map((i) => parseInt(a.slice(i, i + 2), 16));
  const pb = [1, 3, 5].map((i) => parseInt(b.slice(i, i + 2), 16));
  return '#' + pa.map((v, i) => Math.round(v + (pb[i] - v) * t).toString(16).padStart(2, '0')).join('');
}

/** Cor do semáforo conforme a fração de tempo que ainda resta. */
export function trafficColor(fraction) {
  if (fraction <= 0) return TRAFFIC.red;
  if (fraction >= WARN_AT + BLEND) return TRAFFIC.green;
  if (fraction <= WARN_AT) return TRAFFIC.yellow;
  return mix(TRAFFIC.yellow, TRAFFIC.green, (fraction - WARN_AT) / BLEND);
}

/** Setor que começa às 12 h e vai no sentido horário (encolhe no anti-horário). */
export function sectorPath(fraction, r) {
  if (fraction <= 0) return '';
  if (fraction >= 0.9999) return `M ${C} ${C - r} A ${r} ${r} 0 1 1 ${C - 0.001} ${C - r} Z`;
  const a = fraction * 2 * Math.PI;
  const x = C + r * Math.sin(a);
  const y = C - r * Math.cos(a);
  return `M ${C} ${C} L ${C} ${C - r} A ${r} ${r} 0 ${fraction > 0.5 ? 1 : 0} 1 ${x.toFixed(2)} ${y.toFixed(2)} Z`;
}

/** Menor escala que comporta o tempo (em minutos). */
export function scaleFor(minutes) {
  return SCALES.find(([m]) => minutes <= m + 1e-9) || SCALES[SCALES.length - 1];
}

const polar = (r, turn) => [C + r * Math.sin(turn * 2 * Math.PI), C - r * Math.cos(turn * 2 * Math.PI)];

/* ------------------------------ Amiguinhos -------------------------------- */

function eyes(dx, y, r = 5.5) {
  return s('g', { class: 'cf-eyes' },
    [-dx, dx].map((x) => s('g', {},
      s('circle', { cx: C + x, cy: y, r, fill: '#2f2a2a' }),
      s('circle', { cx: C + x + r * 0.35, cy: y - r * 0.4, r: r * 0.35, fill: '#fff' }))));
}
const cheeks = (dx, y) => [-dx, dx].map((x) => s('ellipse', { cx: C + x, cy: y, rx: 7, ry: 4.5, fill: '#f7a6a6', opacity: 0.75 }));
const smile = (y, w = 7) => s('path', { d: `M ${C - w} ${y} Q ${C} ${y + w * 0.9} ${C + w} ${y}`, fill: 'none', stroke: '#2f2a2a', 'stroke-width': 2.6, 'stroke-linecap': 'round', class: 'cf-smile' });

function buddy(kind, theme) {
  const y = C;
  if (kind === 'pato') {
    return s('g', { class: 'cf-buddy' },
      s('path', { d: `M ${C - 6} ${y - R_KNOB + 4} q 2 -14 10 -12 q -4 4 -2 12`, fill: '#f3c93f' }),
      s('circle', { cx: C, cy: y, r: R_KNOB, fill: '#ffd95a', stroke: '#efbf34', 'stroke-width': 3 }),
      eyes(15, y - 8),
      cheeks(25, y + 6),
      s('ellipse', { cx: C, cy: y + 12, rx: 15, ry: 8, fill: '#f6923a' }),
      s('path', { d: `M ${C - 13} ${y + 12} Q ${C} ${y + 17} ${C + 13} ${y + 12}`, fill: 'none', stroke: '#d9701f', 'stroke-width': 2 }));
  }
  if (kind === 'gato') {
    const ear = (sx) => s('g', {},
      s('path', { d: `M ${C + sx * 14} ${y - 36} L ${C + sx * 38} ${y - 52} L ${C + sx * 36} ${y - 20} Z`, fill: '#fff8ee', stroke: '#e9d9c4', 'stroke-width': 3, 'stroke-linejoin': 'round' }),
      s('path', { d: `M ${C + sx * 20} ${y - 35} L ${C + sx * 33} ${y - 43} L ${C + sx * 32} ${y - 27} Z`, fill: '#f7b7c3' }));
    const whiskers = [-1, 1].map((sx) => s('g', { stroke: '#b9a99a', 'stroke-width': 1.8, 'stroke-linecap': 'round' },
      s('line', { x1: C + sx * 18, y1: y + 6, x2: C + sx * 36, y2: y + 3 }),
      s('line', { x1: C + sx * 18, y1: y + 11, x2: C + sx * 36, y2: y + 13 })));
    return s('g', { class: 'cf-buddy' }, ear(-1), ear(1),
      s('circle', { cx: C, cy: y, r: R_KNOB, fill: '#fff8ee', stroke: '#e9d9c4', 'stroke-width': 3 }),
      s('path', { d: `M ${C - 9} ${y - R_KNOB + 6} q 9 8 18 0`, fill: '#f6b36b', opacity: 0.8 }),
      eyes(15, y - 6),
      cheeks(24, y + 8),
      whiskers,
      s('path', { d: `M ${C - 4} ${y + 3} L ${C + 4} ${y + 3} L ${C} ${y + 8} Z`, fill: '#f08aa0' }),
      smile(y + 11, 6));
  }
  if (kind === 'panda') {
    return s('g', { class: 'cf-buddy' },
      [-1, 1].map((sx) => s('circle', { cx: C + sx * 30, cy: y - 31, r: 13, fill: '#3a3535' })),
      s('circle', { cx: C, cy: y, r: R_KNOB, fill: '#ffffff', stroke: '#e3e0da', 'stroke-width': 3 }),
      [-1, 1].map((sx) => s('ellipse', { cx: C + sx * 15, cy: y - 5, rx: 10, ry: 12, fill: '#3a3535', transform: `rotate(${sx * 25} ${C + sx * 15} ${y - 5})` })),
      s('g', { class: 'cf-eyes' }, [-1, 1].map((sx) => s('g', {},
        s('circle', { cx: C + sx * 15, cy: y - 6, r: 4.5, fill: '#fff' }),
        s('circle', { cx: C + sx * 15 + 1, cy: y - 6, r: 2.4, fill: '#2f2a2a' })))),
      cheeks(25, y + 12),
      s('ellipse', { cx: C, cy: y + 8, rx: 5, ry: 3.5, fill: '#3a3535' }),
      smile(y + 14, 6));
  }
  // Sem amiguinho: botão redondo com brilho, na cor da moldura.
  return s('g', { class: 'cf-buddy' },
    s('circle', { cx: C, cy: y, r: R_KNOB, fill: theme.knob, stroke: theme.edge, 'stroke-width': 3 }),
    s('circle', { cx: C, cy: y, r: R_KNOB - 12, fill: 'url(#cf-knob-shine)' }),
    s('rect', { x: C - 5, y: y - 30, width: 10, height: 60, rx: 5, fill: '#ffffff', opacity: 0.55 }));
}

/* ------------------------------- Mostrador -------------------------------- */

export class ClockFace {
  /**
   * @param {{theme:string, shape:string, style:string, buddy:string, dialNumbers:boolean}} look
   */
  constructor(look) {
    this.look = look;
    this.scale = 60;
    this.fraction = 0;
    this.svg = s('svg', { viewBox: '0 0 400 400', class: 'cf', role: 'img', 'aria-label': 'Relógio de espera' });
    this.render();
  }

  setLook(look) {
    this.look = look;
    this.render();
    this.draw();
  }

  render() {
    const theme = THEMES[this.look.theme] || THEMES.lilas;
    const id = (n) => `cf-${n}`;
    const defs = s('defs', {},
      s('linearGradient', { id: id('frame'), x1: 0, y1: 0, x2: 0, y2: 1 },
        s('stop', { offset: 0, 'stop-color': mix(theme.frame, '#ffffff', 0.35) }),
        s('stop', { offset: 1, 'stop-color': theme.frame })),
      s('radialGradient', { id: id('knob-shine'), cx: 0.4, cy: 0.35, r: 0.7 },
        s('stop', { offset: 0, 'stop-color': '#ffffff', 'stop-opacity': 0.6 }),
        s('stop', { offset: 1, 'stop-color': '#ffffff', 'stop-opacity': 0 })),
      s('filter', { id: id('shadow'), x: -0.2, y: -0.2, width: 1.4, height: 1.4 },
        s('feDropShadow', { dx: 0, dy: 3, stdDeviation: 3, 'flood-color': '#3a3535', 'flood-opacity': 0.22 })));

    const square = this.look.shape === 'quadrado';
    const frame = square
      ? [s('rect', { x: 8, y: 12, width: 384, height: 384, rx: 78, fill: theme.edge }),
        s('rect', { x: 8, y: 6, width: 384, height: 380, rx: 78, fill: `url(#${id('frame')})` })]
      : [s('circle', { cx: C, cy: C + 5, r: 194, fill: theme.edge }),
        s('circle', { cx: C, cy: C, r: 192, fill: `url(#${id('frame')})` })];
    const rim = s('circle', { cx: C, cy: C, r: R_FACE + 6, fill: theme.edge, opacity: 0.55 });
    this.faceEl = s('circle', { cx: C, cy: C, r: R_FACE, class: 'cf-face' });

    this.dial = s('g', { class: 'cf-dial' });
    this.sectorGroup = s('g', { class: 'cf-sector' });
    this.pointer = s('g', { class: 'cf-pointer' },
      s('path', { d: `M ${C - 7} ${C - R_KNOB + 2} L ${C} ${C - R_KNOB - 12} L ${C + 7} ${C - R_KNOB + 2} Z`, fill: theme.edge }));
    this.knob = s('g', { class: 'cf-knob', filter: `url(#${id('shadow')})` }, this.pointer, buddy(this.look.buddy, theme));
    this.stars = s('g', { class: 'cf-stars' }, [0.1, 0.3, 0.5, 0.7, 0.9].map((t, i) => {
      const [x, y] = polar(R_SECTOR * 0.62, t);
      return s('path', { d: starPath(x, y, i % 2 ? 9 : 12), fill: RAINBOW[i] });
    }));

    this.svg.replaceChildren(defs, ...frame, rim, this.faceEl, this.dial, this.sectorGroup, this.stars, this.knob);
    this.svg.classList.toggle('is-done', false);
    this.drawDial();
  }

  /** Marcações de minuto e números (ou só as marcações, se os números estiverem desligados). */
  drawDial() {
    const [scale, step] = scaleFor(this.scale);
    this.scaleMinutes = scale;
    const nodes = [];
    for (let i = 0; i < 60; i += 1) {
      const t = i / 60;
      const m = (scale * i) / 60 / step;
      const major = Math.abs(m - Math.round(m)) < 1e-9;
      const [x1, y1] = polar(R_TICK_OUT, t);
      const [x2, y2] = polar(R_TICK_OUT - (major ? 12 : 6), t);
      nodes.push(s('line', { x1, y1, x2, y2, class: major ? 'cf-tick cf-tick--major' : 'cf-tick' }));
    }
    if (this.look.dialNumbers) {
      const count = scale / step;
      for (let i = 0; i < count; i += 1) {
        const [x, y] = polar(R_NUM, i / count);
        const text = s('text', { x, y, class: 'cf-num', fill: LABEL_COLORS[i % LABEL_COLORS.length] });
        text.textContent = String(i * step);
        nodes.push(text);
      }
    }
    this.dial.replaceChildren(...nodes);
  }

  /** Define a escala do mostrador conforme o maior tempo em jogo (minutos). */
  setScale(minutes) {
    const [next] = scaleFor(minutes);
    if (next !== this.scaleMinutes) {
      this.scale = minutes;
      this.drawDial();
    }
  }

  /** remainingMs: tempo que falta; o disco mostra esse tempo na escala do mostrador. */
  set(remainingMs) {
    this.fraction = Math.max(0, Math.min(1, remainingMs / (this.scaleMinutes * 60_000)));
    this.draw();
  }

  /** Fração do tempo total que ainda resta (usada para a cor do semáforo). */
  setProgress(progress) {
    this.progress = progress;
  }

  draw() {
    const f = this.fraction;
    const nodes = [];
    if (this.look.style === 'arcoiris') {
      const band = (R_SECTOR - R_KNOB - 4) / RAINBOW.length;
      RAINBOW.forEach((color, i) => nodes.push(s('path', { d: sectorPath(f, R_SECTOR - i * band), fill: color })));
    } else {
      nodes.push(s('path', { d: sectorPath(f, R_SECTOR), fill: trafficColor(this.progress ?? f) }));
    }
    this.sectorGroup.replaceChildren(...nodes);
    this.pointer.setAttribute('transform', `rotate(${(f * 360).toFixed(2)} ${C} ${C})`);
  }

  /** "Dar corda": o disco cresce do zero até o tempo escolhido. */
  windUp(remainingMs, durationMs = 900) {
    if (reducedMotion()) { this.set(remainingMs); return Promise.resolve(); }
    const start = performance.now();
    return new Promise((resolve) => {
      const step = (now) => {
        const t = Math.min(1, (now - start) / durationMs);
        const eased = 1 - (1 - t) ** 3;
        this.set(remainingMs * eased);
        if (t < 1) requestAnimationFrame(step); else resolve();
      };
      requestAnimationFrame(step);
    });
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
