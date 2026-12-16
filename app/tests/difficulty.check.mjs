// Prüft die Schwierigkeitskurve: bis Stockwerk 25 rechnet das Spiel exakt wie das Original,
// danach wird es schrittweise schwerer. Aufruf: node app/tests/difficulty.check.mjs
import assert from 'node:assert/strict';
import { setup, applyAction, viewFor } from '../src/logic.js';
const P = 'p';

// Original-Regeln (Export vom 11.11.2026) zum Vergleich.
function oldMotion(s, t) {
  const width = s.width, range = 480 - 44 - width, period = Math.max(1550, 3900 - s.level * 95);
  const phase = t / period * Math.PI * 2 - Math.PI / 2 + (s.level % 2 ? Math.PI : 0);
  const wind = s.level >= 7 ? Math.sin(t / 680 + s.level) * Math.min(13, s.level * .55) : 0;
  return Math.max(22, Math.min(480 - 22 - width, 22 + range * (.5 + .5 * Math.sin(phase)) + wind));
}
function oldApply(s, t) {
  const rawX = oldMotion(s, t), delta = rawX - s.x, tolerance = Math.max(5, Math.min(10, s.width * .047));
  const perfect = Math.abs(delta) <= tolerance, left = Math.max(rawX, s.x), right = Math.min(rawX + s.width, s.x + s.width), overlap = right - left;
  if (overlap < 9) return { ...s, ended: true };
  const streak = perfect ? s.streak + 1 : 0, bonus = perfect && streak % 3 === 0;
  let width = perfect ? s.width : overlap, x = perfect ? s.x : left;
  if (bonus) { const gain = Math.min(18, 210 - width); width += gain; x = Math.max(22, Math.min(480 - 22 - width, x - gain / 2)); }
  const points = perfect ? 150 + (bonus ? 200 : 0) : Math.round(50 + 50 * overlap / s.width);
  return { ...s, level: s.level + 1, score: s.score + points, x, width, streak, ended: s.level >= 999 };
}

// 1. Bis Stockwerk 25 identisch: viele Zustände und Zeitpunkte.
let checked = 0;
for (let level = 0; level <= 25; level++) {
  for (let width = 20; width <= 210; width += 7) for (let x = 22; x <= 458 - width; x += 23) for (let streak = 0; streak < 3; streak++) for (let t = 0; t < 4000; t += 37) {
    const s = { ...setup([P]), level, width, x, streak };
    const a = applyAction(s, P, { type: 'drop', level, elapsed: t }), b = oldApply(s, t);
    for (const k of ['level', 'score', 'x', 'width', 'streak', 'ended']) assert.equal(a[k], b[k], `Stockwerk ${level}, ${k}`);
    checked++;
  }
  const v = viewFor({ ...setup([P]), level }, P).motion;
  assert.equal(v.period, Math.max(1550, 3900 - level * 95)); assert.equal(v.offset, 0);
  assert.equal(v.wind, level >= 7 ? Math.min(13, level * .55) : 0);
}

// 2. Ab Stockwerk 26 schwerer, mit Grenzen.
const m = level => viewFor({ ...setup([P]), level }, P).motion;
assert.equal(m(26).period, 1540); assert.equal(m(70).period, 1100); assert.equal(m(500).period, 1100);
assert.ok(Math.abs(m(26).wind - 13.4) < 1e-9); assert.equal(m(200).wind, 30);
assert.notEqual(m(26).offset, 0);
// Boni geben ab Stockwerk 26 weniger Breite zurück, nie negativ.
const bonusAt = (level, width) => { const s = { ...setup([P]), level, width, x: 200, streak: 2 }; let t = 0; for (; t < 5000; t++) if (applyAction(s, P, { type: 'drop', level, elapsed: t }).last?.type === 'bonus') break; return applyAction(s, P, { type: 'drop', level, elapsed: t }).width; };
assert.equal(bonusAt(10, 150), 168); assert.equal(bonusAt(40, 150), 168); assert.equal(bonusAt(40, 175), 180); assert.equal(bonusAt(80, 150), 150);
console.log(`Schwierigkeit geprüft: ${checked} Zustände bis Stockwerk 25 identisch mit dem Original, Kurve ab 26 wie vorgesehen.`);
