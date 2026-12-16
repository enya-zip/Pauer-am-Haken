-- Pauer am Haken (Ulrich Imboden) – Rangliste für MySQL/MariaDB auf dem Plesk-Server
-- Einmal in Plesk unter "Datenbanken" -> phpMyAdmin -> Reiter "SQL" einfügen und ausführen.
-- Kann gefahrlos mehrmals ausgeführt werden.
--
-- Jedes gespielte und eingetragene Spiel ist eine Zeile. Die E-Mail-Adresse wird nur hier
-- gespeichert. Die Schnittstelle (api/rangliste.php) gibt sie nie an den Browser zurück.

CREATE TABLE IF NOT EXISTS pauer_am_haken_alle_spiele (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(24)  NOT NULL,
  email       VARCHAR(254) NOT NULL,
  score       INT UNSIGNED NOT NULL,
  hoehe       INT UNSIGNED NOT NULL DEFAULT 0,
  stockwerke  INT UNSIGNED NOT NULL DEFAULT 0,
  perfekt     INT UNSIGNED NOT NULL DEFAULT 0,
  beste_serie INT UNSIGNED NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY pauer_am_haken_email_idx (email, created_at),
  KEY pauer_am_haken_score_idx (score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Übersicht in phpMyAdmin: bestes Ergebnis pro Spieler mit E-Mail und Anzahl Läufe.
-- (Ohne Fensterfunktionen, damit es auch auf älteren MySQL/MariaDB-Versionen läuft.)
CREATE OR REPLACE VIEW pauer_am_haken_rangliste AS
  SELECT s.name, s.email, s.score AS punkte, s.hoehe AS hoehe_meter, s.stockwerke,
         s.perfekt AS perfekte_treffer, s.beste_serie,
         (SELECT COUNT(*) FROM pauer_am_haken_alle_spiele c WHERE c.email = s.email) AS laeufe,
         s.created_at AS datum
  FROM pauer_am_haken_alle_spiele s
  WHERE s.id = (
    SELECT b.id FROM pauer_am_haken_alle_spiele b
    WHERE b.email = s.email
    ORDER BY b.score DESC, b.created_at ASC, b.id ASC
    LIMIT 1
  )
  ORDER BY s.score DESC, s.created_at ASC;
