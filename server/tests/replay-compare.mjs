// Prüft, dass der Server (replay() in server/api/rangliste.php) jede Runde genau so rechnet wie das Spiel
// (app/public/rules.js). Aufruf: node server/tests/replay-compare.mjs [pfad/zu/php] [anzahl]
import { spawnSync } from 'node:child_process';
import { setup, applyAction, viewFor } from '../../app/public/rules.js';

const php = process.argv[2] || 'php';
const count = Number(process.argv[3] || 10000);
const P = 'p';
let seed = 12345;
const rand = () => ((seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648);
const gauss = () => Math.sqrt(-2 * Math.log(rand() || 1e-9)) * Math.cos(2 * Math.PI * rand());

// Zeitpunkt, an dem das Bauteil am nächsten über dem Turm steht (wie ein guter Spieler zielt).
function aim(s) {
  const v = viewFor(s, P), m = v.motion;
  let best = 0, bestDist = Infinity;
  for (let t = 0; t < m.period * 1.2; t++) {
    const range = 480 - 44 - s.width;
    const ph = t / m.period * Math.PI * 2 - Math.PI / 2 + (s.level % 2 ? Math.PI : 0) + m.offset;
    const wind = m.wind ? Math.sin(t / 680 + s.level) * m.wind : 0;
    const x = Math.max(22, Math.min(480 - 22 - s.width, 22 + range * (.5 + .5 * Math.sin(ph)) + wind));
    const d = Math.abs(x - s.x);
    if (d < bestDist) { bestDist = d; best = t; }
  }
  return best;
}

const cases = [], expected = [];
for (let i = 0; i < count; i++) {
  const mode = i % 4; // 0: zufällig, 1-3: zielend mit ±40/±15/±3 ms
  const sigma = [0, 40, 15, 3][mode];
  let s = setup([P]); const drops = [];
  while (!s.ended) {
    const t = mode === 0 ? Math.floor(rand() * 4000) : Math.min(120000, Math.max(0, Math.round(aim(s) + gauss() * sigma)));
    drops.push(t);
    s = applyAction(s, P, { type: 'drop', level: s.level, elapsed: t });
  }
  cases.push(drops);
  expected.push({ score: s.score, floors: s.level, height: s.level * 3, perfects: s.perfects, streak: s.bestStreak });
}

const run = spawnSync(php, [new URL('./replay-compare.php', import.meta.url).pathname], { input: JSON.stringify(cases), maxBuffer: 1 << 28 });
if (run.status !== 0) { console.error(run.stderr.toString()); process.exit(1); }
const actual = JSON.parse(run.stdout.toString());
let mismatches = 0, deepest = 0, beyond25 = 0;
for (let i = 0; i < count; i++) {
  deepest = Math.max(deepest, expected[i].floors);
  if (expected[i].floors > 25) beyond25++;
  if (JSON.stringify(actual[i]) !== JSON.stringify(expected[i])) {
    if (mismatches++ < 5) console.error('Abweichung', i, JSON.stringify(expected[i]), JSON.stringify(actual[i]));
  }
}
console.log(`${count} Runden verglichen, ${beyond25} über Stockwerk 25, tiefste ${deepest} Stockwerke: ${mismatches} Abweichungen`);
process.exit(mismatches ? 1 : 0);
