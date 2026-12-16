<?php
// Vorlage. Kopie als "pauer-am-haken-config.php" auf dem Server ablegen, und zwar
// NEBEN httpdocs (z. B. /var/www/vhosts/<abo>/pauer-am-haken-config.php),
// damit sie nicht über das Web abrufbar ist. Diese Datei nie mit echten Daten committen.
return [
  'host'     => 'localhost',
  'port'     => 3306,
  'database' => 'trieder_pauer_am_haken',
  'user'     => 'pauer_am_haken',
  'password' => 'HIER-DAS-PASSWORT-AUS-PLESK',
  // 'salt' => 'langer-zufallswert', // optional: Schlüssel für die IP-Hashes (sonst aus dem Passwort abgeleitet)
];
