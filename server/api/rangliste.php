<?php
// Pauer am Haken – Rangliste (PHP + MySQL/MariaDB auf dem Plesk-Server)
//
//   GET  rangliste.php?limit=10   -> [{ rank, name, score, height }, …]   (nie E-Mail-Adressen)
//   POST rangliste.php            <- { name, email, score, height, floors, perfects, streak }
//                                 -> { rank, best_score, best_height, total }
//
// Zugangsdaten stehen NICHT im Repository, sondern in pauer-am-haken-config.php
// ausserhalb von httpdocs (siehe RANGLISTE.md).

declare(strict_types=1);

const MAX_PER_HOUR = 20;      // Spam-Schutz: Einträge pro E-Mail-Adresse und Stunde
const MAX_POINTS_PER_FLOOR = 350; // 150 perfekt + 200 Pauer-Bonus
const METRES_PER_FLOOR = 3;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function reply(int $status, $body): void {
  http_response_code($status);
  echo json_encode($body, JSON_UNESCAPED_UNICODE);
  exit;
}

function config(): array {
  $candidates = array_filter([
    getenv('PAUER_CONFIG') ?: null,
    // /var/www/vhosts/<domain>/pauer-am-haken-config.php (neben httpdocs, nicht öffentlich)
    dirname(__DIR__, 3) . '/pauer-am-haken-config.php',
  ]);
  foreach ($candidates as $file) {
    if (is_readable($file)) {
      $config = require $file;
      if (is_array($config)) return $config;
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

function int_field(array $body, string $key, int $max): int {
  $value = $body[$key] ?? 0;
  if (!is_int($value) && !(is_string($value) && ctype_digit($value)) && !(is_float($value) && floor($value) === $value)) {
    reply(400, ['error' => 'invalid']);
  }
  $value = (int)$value;
  if ($value < 0 || $value > $max) reply(400, ['error' => 'invalid']);
  return $value;
}

// Bestes Ergebnis pro E-Mail-Adresse, sortiert nach Punkten (bei Gleichstand zählt, wer früher dort war).
const BEST_SQL = '
  SELECT s.name, s.score, s.hoehe, s.created_at
  FROM pauer_am_haken_alle_spiele s
  WHERE s.id = (
    SELECT b.id FROM pauer_am_haken_alle_spiele b
    WHERE b.email = s.email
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

function submit(PDO $pdo, array $body): array {
  $name = trim(preg_replace('/\s+/u', ' ', (string)($body['name'] ?? '')) ?? '');
  $email = strtolower(trim((string)($body['email'] ?? '')));
  if ($name === '' || mb_strlen($name) > 24) reply(400, ['error' => 'invalid']);
  if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) reply(400, ['error' => 'invalid']);

  $score = int_field($body, 'score', 350000);
  $height = int_field($body, 'height', 3000);
  $floors = int_field($body, 'floors', 1000);
  $perfects = int_field($body, 'perfects', 1000);
  $streak = int_field($body, 'streak', 1000);
  // Unmögliche Werte ablehnen (die Punkte werden im Browser berechnet).
  if ($score > $floors * MAX_POINTS_PER_FLOOR || $height !== $floors * METRES_PER_FLOOR) reply(400, ['error' => 'invalid']);

  $recent = $pdo->prepare('SELECT COUNT(*) FROM pauer_am_haken_alle_spiele WHERE email = ? AND created_at > NOW() - INTERVAL 1 HOUR');
  $recent->execute([$email]);
  if ((int)$recent->fetchColumn() >= MAX_PER_HOUR) reply(429, ['error' => 'too_many_entries']);

  $pdo->beginTransaction();
  $pdo->prepare('INSERT INTO pauer_am_haken_alle_spiele (name, email, score, hoehe, stockwerke, perfekt, beste_serie) VALUES (?, ?, ?, ?, ?, ?, ?)')
      ->execute([$name, $email, $score, $height, $floors, $perfects, $streak]);
  // Der zuletzt eingegebene Name gilt für alle Einträge dieses Spielers.
  $pdo->prepare('UPDATE pauer_am_haken_alle_spiele SET name = ? WHERE email = ? AND name <> ?')->execute([$name, $email, $name]);
  $pdo->commit();

  $best = $pdo->prepare('SELECT score, hoehe FROM pauer_am_haken_alle_spiele WHERE email = ? ORDER BY score DESC, created_at ASC, id ASC LIMIT 1');
  $best->execute([$email]);
  $mine = $best->fetch();

  $tops = $pdo->query('SELECT MAX(score) AS top FROM pauer_am_haken_alle_spiele GROUP BY email')->fetchAll(PDO::FETCH_COLUMN);
  $better = count(array_filter($tops, fn($top) => (int)$top > (int)$mine['score']));

  return ['rank' => $better + 1, 'best_score' => (int)$mine['score'], 'best_height' => (int)$mine['hoehe'], 'total' => count($tops)];
}

try {
  $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
  if ($method === 'GET') {
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 10)));
    reply(200, board(db(), $limit));
  }
  if ($method === 'POST') {
    $raw = file_get_contents('php://input', false, null, 0, 4096);
    $body = json_decode($raw ?: '', true);
    if (!is_array($body)) reply(400, ['error' => 'invalid']);
    reply(200, submit(db(), $body));
  }
  header('Allow: GET, POST');
  reply(405, ['error' => 'method_not_allowed']);
} catch (Throwable $e) {
  error_log('pauer-am-haken rangliste: ' . $e->getMessage());
  reply(500, ['error' => 'error']);
}
