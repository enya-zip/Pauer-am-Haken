<?php
// Liest Abwurf-Folgen als JSON von stdin, rechnet sie mit replay() aus api/rangliste.php nach
// und gibt die Ergebnisse als JSON aus. Wird von replay-compare.mjs aufgerufen.
declare(strict_types=1);
define('PAUER_LIB_ONLY', true);
require __DIR__ . '/../api/rangliste.php';
$cases = json_decode(stream_get_contents(STDIN), true);
$out = [];
foreach ($cases as $drops) $out[] = replay($drops);
echo json_encode($out);
