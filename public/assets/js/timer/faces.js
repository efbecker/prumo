/** Escolhe o mostrador: relógio (disco) ou ampulheta. */
import { ClockFace } from './ClockFace.js';
import { Hourglass } from './Hourglass.js';

export const KINDS = { relogio: 'Relógio', ampulheta: 'Ampulheta' };
export const LOOK_KEY = 'prumo:timer';
export const LOOK_DEFAULTS = { theme: 'lilas', shape: 'redondo', style: 'arcoiris', buddy: 'pato', dialNumbers: true, kind: 'relogio' };

export function createFace(look) {
  return look.kind === 'ampulheta' ? new Hourglass(look) : new ClockFace(look);
}

/** Aparência escolhida no Relógio de espera deste aparelho. */
export function savedLook() {
  try {
    const p = JSON.parse(localStorage.getItem(LOOK_KEY) || '{}');
    const look = {};
    for (const k of Object.keys(LOOK_DEFAULTS)) look[k] = p[k] ?? LOOK_DEFAULTS[k];
    return look;
  } catch {
    return { ...LOOK_DEFAULTS };
  }
}
