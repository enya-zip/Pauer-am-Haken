<?php
// Pauer am Haken – Rangliste (PHP + MariaDB/MySQL auf dem Plesk-Server)
//
//   GET  rangliste.php?limit=10      -> [{ rank, name, score, height }, …]   (nie E-Mail-Adressen)
//   POST rangliste.php?action=start  -> { run }   neue Lauf-ID beim Spielstart
//   POST rangliste.php               <- { run, name, email, drops: [elapsed, …] }
//                                    -> { rank, score, height, floors, total }   nur zu DIESEM Lauf
//
// Der Server rechnet die Runde aus den Zeitpunkten der Abwürfe selbst nach (replay(), eine Kopie
// von app/public/rules.js). Punkte und Höhe aus dem Browser werden nicht angenommen.
//
// Fehler: 400 {"error":"invalid"|"name"|"run"}, 429 {"error":"too_many_entries"},
//         503 {"error":"not_configured"}, 500 {"error":"error"}
//
// Zugangsdaten stehen NICHT im Repository, sondern in pauer-am-haken-config.php
// neben httpdocs (siehe RANGLISTE.md). Schlüssel: host, port, database, user, password,
// optional salt (siehe ip_key()).

declare(strict_types=1);

// Mindestspielzeit. Herleitung aus der Spiellogik (app/public/client.js, rules.js):
// - "elapsed" eines Abwurfs ist die Spielzeit, seit das Bauteil am Haken erschienen ist. Sie läuft nur
//   in der Phase "playing", und dt ist pro Frame auf höchstens 40 ms begrenzt: Spielzeit läuft also
//   nie schneller als echte Zeit. Pausen verlängern nur die echte Zeit.
// - Nach jedem Abwurf fällt das Bauteil: tick() landet es erst bei fallTime > 460 ms. Vorher ist kein
//   weiterer Abwurf möglich.
// - Echte Spielzeit >= Summe aller elapsed + 460 ms pro Abwurf. Das ist ein hartes Minimum.
// - Verlangt werden 95 % davon, abzüglich 5 s Puffer: Der Client holt die Lauf-ID parallel zum
//   Spielstart, bei langsamem Netz kommt die Anfrage verspätet beim Server an.
const FALL_MS = 460;
const MIN_TIME_FACTOR = 0.95;
const START_GRACE_MS = 5000;

// Eine Lauf-ID gilt einmal und höchstens 2 Stunden. Gute Läufe dauern wenige Minuten; selbst
// 1000 Stockwerke (Maximum der Spiellogik) bei ~3 s pro Stockwerk sind rund 50 Minuten.
// Der Rest ist Reserve für Pausen und das Ausfüllen des Formulars.
const RUN_MAX_AGE_SECONDS = 7200;

// Spam-Schutz (gleitende Stunde):
// - 300 Lauf-Starts pro IP: ein Messestand oder Schul-WLAN hinter einer IP schafft kaum mehr als
//   ein Spiel alle 12 s; Skripte, die IDs auf Vorrat holen, werden gebremst.
// - 60 Einträge pro IP: ein Eintrag pro Minute an einem gemeinsamen Gerät. Jeder Eintrag braucht
//   zusätzlich einen echten, genügend langen Lauf.
// - 20 Einträge pro E-Mail-Adresse.
const MAX_STARTS_PER_IP_HOUR = 300;
const MAX_ENTRIES_PER_IP_HOUR = 60;
const MAX_ENTRIES_PER_EMAIL_HOUR = 20;

// IP-Hashes und alte Läufe werden nach 24 Stunden gelöscht (bei jedem Aufruf).
const CLEANUP_HOURS = 24;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function reply(int $status, $body): void {
  http_response_code($status);
  echo json_encode($body, JSON_UNESCAPED_UNICODE);
  exit;
}

function config(): array {
  static $config = null;
  if ($config !== null) return $config;
  $candidates = array_filter([
    getenv('PAUER_CONFIG') ?: null,
    // <Abo>/pauer-am-haken-config.php neben httpdocs, nicht öffentlich
    dirname(__DIR__, 3) . '/pauer-am-haken-config.php',
  ]);
  foreach ($candidates as $file) {
    if (is_readable($file)) {
      $loaded = require $file;
      if (is_array($loaded)) return $config = $loaded;
    }
  }
  reply(503, ['error' => 'not_configured']);
}

function db(): PDO {
  $c = config();
  $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'] ?? 'localhost', (int)($c['port'] ?? 3306), $c['database'] ?? '');
  return new PDO($dsn, $c['user'] ?? '', $c['password'] ?? '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
  ]);
}

// ---------- IP-Adressen: nur als gesalzener Hash ----------

// Schlüssel für den IP-Hash. Ein fester Wert im Code genügt nicht: Das Repository ist öffentlich
// einsehbar, und alle IPv4-Adressen lassen sich in Minuten durchrechnen. Deshalb wird der Schlüssel
// aus dem geheimen Datenbankpasswort der Config abgeleitet (kein neuer Pflichtschlüssel).
// Optional: 'salt' => '…' in der Config setzen.
function ip_key(): string {
  $c = config();
  $secret = (string)($c['salt'] ?? '') !== '' ? (string)$c['salt'] : (string)($c['password'] ?? '') . '|' . (string)($c['user'] ?? '') . '|' . (string)($c['database'] ?? '');
  return hash('sha256', 'pauer-am-haken-ip-v1|' . $secret, true);
}

// Salt pro Tag: Datum + Schlüssel. Gezählt werden heute und gestern, damit die Grenze um Mitternacht nicht zurückspringt.
function ip_hashes(): array {
  $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
  $key = ip_key();
  $today = gmdate('Y-m-d');
  $yesterday = gmdate('Y-m-d', time() - 86400);
  return [hash_hmac('sha256', $today . '|' . $ip, $key), hash_hmac('sha256', $yesterday . '|' . $ip, $key)];
}

function ip_limit(PDO $pdo, string $kind, int $max): void {
  [$today, $yesterday] = ip_hashes();
  $count = $pdo->prepare('SELECT COUNT(*) FROM pauer_am_haken_ip_log WHERE ip_hash IN (?, ?) AND art = ? AND created_at > NOW() - INTERVAL 1 HOUR');
  $count->execute([$today, $yesterday, $kind]);
  if ((int)$count->fetchColumn() >= $max) reply(429, ['error' => 'too_many_entries']);
  $pdo->prepare('INSERT INTO pauer_am_haken_ip_log (ip_hash, art) VALUES (?, ?)')->execute([$today, $kind]);
}

function cleanup(PDO $pdo): void {
  $pdo->prepare('DELETE FROM pauer_am_haken_ip_log WHERE created_at < NOW() - INTERVAL ? HOUR')->execute([CLEANUP_HOURS]);
  $pdo->prepare('DELETE FROM pauer_am_haken_laeufe WHERE started_at < NOW(3) - INTERVAL ? HOUR')->execute([CLEANUP_HOURS]);
}

// ---------- Namen: Sperrliste ----------

// Eindeutige Wörter: gesperrt, wo immer sie im Namen vorkommen (auch über Leerzeichen und Punkte hinweg).
const BLOCK_ANYWHERE = [
  // Deutsch / Schweizerdeutsch
  'arschloch', 'arschgeige', 'wichser', 'wixer', 'hurensohn', 'missgeburt', 'spast', 'schlampe',
  'schwuchtel', 'kanake', 'hitler', 'schafseckel', 'schofseckel', 'figger',
  // Französisch
  'putain', 'salope', 'connard', 'connasse', 'encule', 'batard', 'niquetamere', 'niqueta',
  // Italienisch
  'stronzo', 'stronza', 'vaffanculo', 'fanculo', 'cazzo', 'minchia', 'puttana', 'coglion', 'frocio',
  'porcodio', 'diocane',
  // Englisch
  'fuck', 'shit', 'bitch', 'asshole', 'whore', 'nigger', 'nigga', 'faggot', 'retarded',
];
// Mehrdeutige kurze Wörter: nur als ganzes Wort gesperrt, damit längere harmlose Namen durchkommen
// («Fotzelschnitte» ist ein Gericht, in «Sennegger» steckt «neger», in «Ignazio» «nazi», in «Merdan» «merda»).
// Wer wirklich nur «Fick» oder «Troia» heisst, muss einen anderen Namen wählen.
const BLOCK_WORD = [
  'fick', 'ficker', 'ficken', 'figg', 'figge', 'figga', 'arsch', 'fotze', 'fotzen', 'hure', 'huren',
  'neger', 'nazi', 'nazis', 'spasti',
  'con', 'conne', 'pute', 'pd', 'fdp', 'nique', 'merde', 'cul',
  'merda', 'troia',
  'cunt', 'cunts', 'cock', 'fag', 'retard', 'slut',
];

// Kleinbuchstaben, Akzente weg, Ziffern/Zeichen als Buchstaben lesen. Zwei Lesarten für «1» (i und l).
function name_variants(string $name): array {
  $s = mb_strtolower($name, 'UTF-8');
  $s = strtr($s, [
    'ä' => 'a', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae',
    'ö' => 'o', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o', 'œ' => 'oe',
    'ü' => 'u', 'ù' => 'u', 'ú' => 'u', 'û' => 'u',
    'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
    'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss', 'ÿ' => 'y',
    '0' => 'o', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '8' => 'b', '@' => 'a', '$' => 's', '!' => 'i', '€' => 'e',
  ]);
  return [strtr($s, ['1' => 'i', '|' => 'i']), strtr($s, ['1' => 'l', '|' => 'l'])];
}

// "fuck" -> /f+u+c+k+/ : findet auch «fuuuck», aber nicht «niger» für «nigger».
function word_pattern(string $word): string {
  $parts = [];
  foreach (str_split($word) as $char) $parts[] = preg_quote($char, '/') . '+';
  return implode('', $parts);
}

function name_blocked(string $name): bool {
  foreach (name_variants($name) as $variant) {
    $joined = preg_replace('/[^a-z]/', '', $variant) ?? '';
    $words = preg_split('/[^a-z]+/', $variant, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $words[] = $joined; // «f i c k» als Ganzes
    foreach (BLOCK_ANYWHERE as $bad) {
      if (preg_match('/' . word_pattern($bad) . '/', $joined)) return true;
    }
    foreach (BLOCK_WORD as $bad) {
      $pattern = '/^' . word_pattern($bad) . '$/';
      foreach ($words as $word) if (preg_match($pattern, $word)) return true;
    }
  }
  return false;
}

// ---------- Rangliste ----------

// ---------- Nachrechnen der Runde (Kopie von app/public/rules.js) ----------
// Muss bei jeder Regeländerung mitgezogen werden. JavaScript rechnet mit denselben 64-Bit-Gleitkommazahlen;
// Math.round wird unten genau nachgebaut (PHP round() rundet anders).

const WORLD = 480;
const MAX_DROPS = 1000;          // Spiel endet spätestens nach Stockwerk 1000 (rules.js: s.level >= 999)
const MAX_ELAPSED_MS = 120000;   // wie validateAction()

function js_round(float $x): float {
  $floor = floor($x);
  return ($x - $floor >= 0.5) ? $floor + 1 : $floor;
}

function difficulty(int $level): array {
  $over = max(0, $level - 25);
  return [
    'period' => max(1100, max(1550, 3900 - $level * 95) - $over * 10),
    'wind' => $level >= 7 ? min(30, min(13, $level * .55) + $over * .4) : 0,
    'offset' => $over > 0 ? $level * .7 : 0,
    'cap' => max(120, 210 - $over * 2),
  ];
}

function motion(array $s, int $t): float {
  $width = $s['width'];
  $range = WORLD - 44 - $width;
  $d = difficulty($s['level']);
  $phase = $t / $d['period'] * M_PI * 2 - M_PI / 2 + ($s['level'] % 2 ? M_PI : 0) + $d['offset'];
  $wind = $d['wind'] ? sin($t / 680 + $s['level']) * $d['wind'] : 0;
  return max(22, min(WORLD - 22 - $width, 22 + $range * (.5 + .5 * sin($phase)) + $wind));
}

// Spielt alle Abwürfe nach. Gibt das Ergebnis zurück oder null, wenn die Folge nach den Regeln
// unmöglich ist (ungültiger Zeitpunkt, Abwurf nach Spielende, Runde nicht beendet).
function replay(array $drops): ?array {
  if (count($drops) < 1 || count($drops) > MAX_DROPS || !array_is_list($drops)) return null;
  $s = ['level' => 0, 'score' => 0, 'width' => 210, 'x' => 135, 'streak' => 0, 'perfects' => 0, 'bestStreak' => 0, 'ended' => false];
  foreach ($drops as $t) {
    if ($s['ended'] || !is_int($t) || $t < 0 || $t > MAX_ELAPSED_MS) return null;
    $rawX = motion($s, $t);
    $delta = $rawX - $s['x'];
    $tolerance = max(5, min(10, $s['width'] * .047));
    $perfect = abs($delta) <= $tolerance;
    $left = max($rawX, $s['x']);
    $right = min($rawX + $s['width'], $s['x'] + $s['width']);
    $overlap = $right - $left;
    if ($overlap < 9) { $s['ended'] = true; continue; }
    $streak = $perfect ? $s['streak'] + 1 : 0;
    $bonus = $perfect && $streak % 3 === 0;
    $width = $perfect ? $s['width'] : $overlap;
    $x = $perfect ? $s['x'] : $left;
    if ($bonus) {
      $gain = max(0, min(18, difficulty($s['level'])['cap'] - $width));
      $width += $gain;
      $x = max(22, min(WORLD - 22 - $width, $x - $gain / 2));
    }
    $points = $perfect ? 150 + ($bonus ? 200 : 0) : (int)js_round(50 + 50 * $overlap / $s['width']);
    $s = [
      'level' => $s['level'] + 1, 'score' => $s['score'] + $points, 'width' => $width, 'x' => $x, 'streak' => $streak,
      'perfects' => $s['perfects'] + ($perfect ? 1 : 0), 'bestStreak' => max($s['bestStreak'], $streak), 'ended' => $s['level'] >= 999,
    ];
  }
  if (!$s['ended']) return null;
  return ['score' => $s['score'], 'floors' => $s['level'], 'height' => $s['level'] * 3, 'perfects' => $s['perfects'], 'streak' => $s['bestStreak']];
}

// Mindestdauer in ms für diese Abwürfe (Herleitung oben bei FALL_MS).
function min_duration_ms(array $drops): int {
  return (int)floor(MIN_TIME_FACTOR * (array_sum($drops) + FALL_MS * count($drops)) - START_GRACE_MS);
}

// ---------- Rangliste ----------

// Bestes sichtbares Ergebnis pro E-Mail-Adresse (bei Gleichstand zählt, wer früher dort war).
const BEST_SQL = '
  SELECT s.name, s.score, s.hoehe, s.created_at
  FROM pauer_am_haken_alle_spiele s
  WHERE s.versteckt = 0 AND s.id = (
    SELECT b.id FROM pauer_am_haken_alle_spiele b
    WHERE b.email = s.email AND b.versteckt = 0
    ORDER BY b.score DESC, b.created_at ASC, b.id ASC
    LIMIT 1
  )';

function board(PDO $pdo, int $limit): array {
  $stmt = $pdo->prepare(BEST_SQL . ' ORDER BY s.score DESC, s.created_at ASC LIMIT ' . $limit);
  $stmt->execute();
  $rows = [];
  $rank = 0; $previous = null;
  foreach ($stmt->fetchAll() as $i => $row) {
    $score = (int)$row['score'];
    if ($score !== $previous) { $rank = $i + 1; $previous = $score; } // gleiche Punkte = gleicher Platz
    $rows[] = ['rank' => $rank, 'name' => $row['name'], 'score' => $score, 'height' => (int)$row['hoehe']];
  }
  return $rows;
}

function start_run(PDO $pdo): array {
  ip_limit($pdo, 'start', MAX_STARTS_PER_IP_HOUR);
  $token = bin2hex(random_bytes(32));
  $pdo->prepare('INSERT INTO pauer_am_haken_laeufe (id, started_at) VALUES (?, NOW(3))')->execute([hash('sha256', $token)]);
  return ['run' => $token];
}

function submit(PDO $pdo, array $body): array {
  $name = trim(preg_replace('/\s+/u', ' ', (string)($body['name'] ?? '')) ?? '');
  $email = strtolower(trim((string)($body['email'] ?? '')));
  if ($name === '' || mb_strlen($name) > 24) reply(400, ['error' => 'invalid']);
  if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) reply(400, ['error' => 'invalid']);
  if (name_blocked($name)) reply(400, ['error' => 'name']);

  // Runde aus den Abwürfen nachrechnen. Was der Browser sonst noch schickt, zählt nicht.
  $result = is_array($body['drops'] ?? null) ? replay($body['drops']) : null;
  if ($result === null) reply(400, ['error' => 'invalid']);
  ['score' => $score, 'height' => $height, 'floors' => $floors, 'perfects' => $perfects, 'streak' => $streak] = $result;
  $run = (string)($body['run'] ?? '');
  if (!preg_match('/^[0-9a-f]{64}$/', $run)) reply(400, ['error' => 'run']);

  // Grenzen prüfen, bevor die Lauf-ID verbraucht wird.
  $recent = $pdo->prepare('SELECT COUNT(*) FROM pauer_am_haken_alle_spiele WHERE email = ? AND created_at > NOW() - INTERVAL 1 HOUR');
  $recent->execute([$email]);
  if ((int)$recent->fetchColumn() >= MAX_ENTRIES_PER_EMAIL_HOUR) reply(429, ['error' => 'too_many_entries']);
  ip_limit($pdo, 'eintrag', MAX_ENTRIES_PER_IP_HOUR);

  // Lauf-ID atomar verbrauchen: nur einmal und nur innerhalb von 2 Stunden gültig.
  $runId = hash('sha256', $run);
  $use = $pdo->prepare('UPDATE pauer_am_haken_laeufe SET used_at = NOW(3) WHERE id = ? AND used_at IS NULL AND started_at > NOW(3) - INTERVAL ? SECOND');
  $use->execute([$runId, RUN_MAX_AGE_SECONDS]);
  if ($use->rowCount() !== 1) reply(400, ['error' => 'run']);

  $duration = $pdo->prepare('SELECT TIMESTAMPDIFF(MICROSECOND, started_at, used_at) DIV 1000 FROM pauer_am_haken_laeufe WHERE id = ?');
  $duration->execute([$runId]);
  $ms = (int)$duration->fetchColumn();
  if ($ms < min_duration_ms($body['drops'])) reply(400, ['error' => 'run']);

  $pdo->prepare('INSERT INTO pauer_am_haken_alle_spiele (name, email, score, hoehe, stockwerke, perfekt, beste_serie, dauer_sekunden, nachgerechnet) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)')
      ->execute([$name, $email, $score, $height, $floors, $perfects, $streak, intdiv($ms, 1000)]);

  // Platz DIESES Laufs unter den anderen Spielern. Frühere Einträge derselben E-Mail zählen nicht mit,
  // damit weder Platz noch Gesamtzahl verraten, ob und wie gut diese E-Mail schon gespielt hat.
  $better = $pdo->prepare('SELECT COUNT(DISTINCT email) FROM pauer_am_haken_alle_spiele WHERE versteckt = 0 AND email <> ? AND score > ?');
  $better->execute([$email, $score]);
  $others = $pdo->prepare('SELECT COUNT(DISTINCT email) FROM pauer_am_haken_alle_spiele WHERE versteckt = 0 AND email <> ?');
  $others->execute([$email]);

  return ['rank' => (int)$better->fetchColumn() + 1, 'score' => $score, 'height' => $height, 'floors' => $floors, 'total' => (int)$others->fetchColumn() + 1];
}

// Tests (server/tests/replay-compare.php) binden diese Datei nur für replay() ein und setzen dafür PAUER_LIB_ONLY.
if (defined('PAUER_LIB_ONLY')) return;

try {
  $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
  if ($method === 'GET') {
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 10)));
    $pdo = db();
    cleanup($pdo);
    reply(200, board($pdo, $limit));
  }
  if ($method === 'POST') {
    $pdo = db();
    cleanup($pdo);
    if (($_GET['action'] ?? '') === 'start') reply(200, start_run($pdo));
    $raw = file_get_contents('php://input', false, null, 0, 16384);
    $body = json_decode($raw ?: '', true);
    if (!is_array($body)) reply(400, ['error' => 'invalid']);
    reply(200, submit($pdo, $body));
  }
  header('Allow: GET, POST');
  reply(405, ['error' => 'method_not_allowed']);
} catch (Throwable $e) {
  error_log('pauer-am-haken rangliste: ' . $e->getMessage());
  reply(500, ['error' => 'error']);
}
