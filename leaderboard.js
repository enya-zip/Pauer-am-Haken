import { LEADERBOARD } from './leaderboard-config.js';

const BOARD_SIZE = 10;
const PLAYER_KEY = 'pauer-am-haken-player';
// Lauf-ID der aktuellen Runde. Im sessionStorage, damit eine nach dem Neuladen fortgesetzte Runde sie behält.
const RUN_KEY = 'pauer-am-haken-run';
// Zeitpunkte aller Abwürfe dieser Runde (ms seit Erscheinen des Bauteils). Der Server rechnet damit
// die Runde nach; Punkte und Höhe aus dem Browser zählen nicht.
const DROPS_KEY = 'pauer-am-haken-drops';

const words = {
  saving: 'WIRD GESPEICHERT …',
  submit: 'EINTRAGEN ↗',
  loading: 'Rangliste wird geladen …',
  error: 'Die Rangliste ist gerade nicht erreichbar. Versuch es später nochmal.',
  notConfigured: 'Die Rangliste ist noch nicht verbunden.',
  tooMany: 'Zu viele Einträge in kurzer Zeit. Versuch es später nochmal.',
  name: 'Dieser Name passt nicht auf die Baustelle. Versuch einen anderen.',
  run: 'Diese Runde kann nicht eingetragen werden. Spiel eine neue Runde und versuch es nochmal.',
  noRun: 'Beim Start dieser Runde war die Rangliste nicht erreichbar. Diese Runde kann leider nicht eingetragen werden.',
  empty: 'Noch keine Einträge. Sei die erste Person auf der Rangliste!',
  yourRank: 'Dein Platz: {rank} von {total}',
  you: 'DU',
  metres: '{height} m'
};

const configured = () => Boolean(LEADERBOARD.api);
const number = n => Math.round(Number(n) || 0).toLocaleString('de-CH');

async function api(method, body, query = '') {
  const response = await fetch(LEADERBOARD.api + query, {
    method,
    headers: body ? { 'Content-Type': 'application/json' } : {},
    body: body ? JSON.stringify(body) : undefined,
    cache: 'no-store'
  });
  if (!response.ok) {
    if (response.status === 429) throw new Error('tooMany');
    const data = await response.json().catch(() => ({}));
    throw new Error(data && (data.error === 'name' || data.error === 'run') ? data.error : 'error');
  }
  return response.json();
}

function readRun() {
  try { return sessionStorage.getItem(RUN_KEY) || ''; } catch { return ''; }
}
function writeRun(value) {
  try { if (value) sessionStorage.setItem(RUN_KEY, value); else sessionStorage.removeItem(RUN_KEY); } catch {}
}
function readDrops() {
  try { const v = JSON.parse(sessionStorage.getItem(DROPS_KEY) || '[]'); return Array.isArray(v) ? v : []; } catch { return []; }
}
function writeDrops(value) {
  try { sessionStorage.setItem(DROPS_KEY, JSON.stringify(value)); } catch {}
}

function readPlayer() {
  try { const v = JSON.parse(localStorage.getItem(PLAYER_KEY) || '{}'); return v && typeof v === 'object' ? v : {}; } catch { return {}; }
}
function writePlayer(value) {
  try { localStorage.setItem(PLAYER_KEY, JSON.stringify(value)); } catch {}
}

// Rangliste nach dem Spiel: Formular (Name, E-Mail) -> Bestenliste mit eigenem Platz.
// getRun() liefert das zuletzt beendete Spiel: { id, score, height, floors, perfects, bestStreak } oder null.
export function setupLeaderboard({ getRun }) {
  const $ = id => document.getElementById(id);
  const dialog = $('board-dialog');
  const form = $('board-form');
  const list = $('board-list');
  const message = $('board-message');
  const submit = $('board-submit');
  let submittedRunId = null, lastResult = null, busy = false, runRequest = null;

  // Neue Runde: Lauf-ID beim Server holen. Das Spiel wartet nicht darauf; schlägt es fehl,
  // bleibt das Spiel spielbar und nur das Eintragen geht für diese Runde nicht.
  function startRun() {
    writeRun('');
    writeDrops([]);
    if (!configured()) return;
    const request = api('POST', {}, '?action=start')
      .then(data => { if (runRequest === request && typeof data?.run === 'string') writeRun(data.run); })
      .catch(() => {});
    runRequest = request;
  }

  function show(view) {
    $('board-entry').hidden = view !== 'form';
    $('board-view').hidden = view !== 'list';
  }
  function setMessage(key) {
    message.textContent = key ? words[key] : '';
    message.hidden = !key;
  }
  function row(rank, name, score, height, mine) {
    const li = document.createElement('li');
    if (mine) li.className = 'mine';
    const r = document.createElement('span'); r.className = 'board-rank'; r.textContent = rank;
    const n = document.createElement('span'); n.className = 'board-name'; n.textContent = name;
    if (mine) { const you = document.createElement('small'); you.textContent = words.you; n.append(' ', you); }
    const s = document.createElement('strong'); s.textContent = number(score);
    const h = document.createElement('span'); h.className = 'board-height'; h.textContent = words.metres.replace('{height}', number(height));
    li.append(r, n, h, s);
    return li;
  }

  async function loadBoard() {
    show('list');
    list.replaceChildren();
    $('board-rank').hidden = true;
    if (!configured()) { setMessage('notConfigured'); return; }
    setMessage('loading');
    try {
      const rows = await api('GET', null, '?limit=' + BOARD_SIZE);
      let marked = false;
      for (const entry of rows) {
        const mine = Boolean(lastResult) && !marked && Number(entry.rank) === lastResult.rank && entry.name === lastResult.name && Number(entry.score) === lastResult.best;
        if (mine) marked = true;
        list.append(row(entry.rank, entry.name, entry.score, entry.height, mine));
      }
      if (lastResult && !marked) {
        // Lauf ausserhalb der gezeigten Plätze: mit «…» darunter. Steht dort schon ein besserer Lauf
        // derselben Person, erscheint dieser Lauf ohne «…» als eigene Zeile.
        if (lastResult.rank > rows.length) {
          const gap = document.createElement('li'); gap.className = 'board-gap'; gap.textContent = '…';
          list.append(gap);
        }
        list.append(row(lastResult.rank, lastResult.name, lastResult.best, lastResult.height, true));
      }
      if (lastResult) {
        $('board-rank').textContent = words.yourRank.replace('{rank}', lastResult.rank).replace('{total}', lastResult.total);
        $('board-rank').hidden = false;
      }
      setMessage(rows.length ? '' : 'empty');
    } catch {
      setMessage('error');
    }
  }

  function open() {
    const run = getRun();
    setMessage('');
    $('board-score-box').hidden = !run;
    if (run) $('board-score').textContent = number(run.score);
    const saved = readPlayer();
    if (!$('board-name').value) $('board-name').value = saved.name || '';
    if (!$('board-email').value) $('board-email').value = saved.email || '';
    document.dispatchEvent(new Event('pauer:pause'));
    if (!run || submittedRunId === run.id) loadBoard();
    else { lastResult = null; show('form'); }
    dialog.showModal();
    document.body.style.overflow = 'hidden';
    if (run && submittedRunId !== run.id) (!$('board-name').value ? $('board-name') : submit).focus();
  }

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy) return;
    const run = getRun();
    if (!run) return;
    const name = $('board-name').value.trim().replace(/\s+/g, ' ');
    const email = $('board-email').value.trim();
    if (!configured()) { setMessage('notConfigured'); return; }
    busy = true; submit.disabled = true; submit.textContent = words.saving; setMessage('');
    try {
      await runRequest;
      const runToken = readRun();
      if (!runToken) { setMessage('noRun'); return; }
      const result = await api('POST', { run: runToken, name, email, drops: readDrops() });
      writePlayer({ name, email });
      writeRun('');
      submittedRunId = run.id;
      // Die Antwort betrifft nur diesen Lauf, nie frühere Einträge derselben E-Mail-Adresse.
      // Punkte und Höhe hat der Server aus den Abwürfen nachgerechnet.
      $('board-score').textContent = number(result.score);
      lastResult = { name, rank: Number(result.rank), best: Number(result.score), height: Number(result.height), total: Number(result.total) };
      await loadBoard();
    } catch (error) {
      // Lauf-ID ungültig (abgelaufen, schon benutzt): Sie ist verbraucht, ein neuer Versuch hilft nicht.
      if (error.message === 'run') writeRun('');
      setMessage(['tooMany', 'name', 'run'].includes(error.message) ? error.message : 'error');
    } finally {
      busy = false; submit.disabled = false; submit.textContent = words.submit;
    }
  });

  document.addEventListener('pauer:board', open);
  document.querySelectorAll('[data-board]').forEach(button => button.addEventListener('click', open));
  $('board-view-only').addEventListener('click', () => { lastResult = null; loadBoard(); });
  $('board-again').addEventListener('click', () => { dialog.close(); document.dispatchEvent(new Event('pauer:again')); });
  dialog.addEventListener('close', () => { document.body.style.overflow = ''; });
  dialog.querySelectorAll('.close-dialog').forEach(button => button.addEventListener('click', () => dialog.close()));
  dialog.addEventListener('click', event => {
    if (event.target !== dialog) return;
    const r = dialog.getBoundingClientRect();
    if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) dialog.close();
  });

  return {
    // Neues Spiel: Ansicht für den nächsten Eintrag zurücksetzen.
    reset() { lastResult = null; setMessage(''); },
    // Neues Spiel ab Stockwerk 0: neue Lauf-ID holen.
    startRun,
    // Jeder Abwurf: Zeitpunkt merken (überlebt das Neuladen der Seite).
    recordDrop(elapsed) { const drops = readDrops(); drops.push(elapsed); writeDrops(drops); }
  };
}
