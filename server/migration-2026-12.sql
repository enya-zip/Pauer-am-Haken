-- Pauer am Haken – Migration Dezember 2026 für die BESTEHENDE Datenbank trieder_pauer_am_haken
-- In phpMyAdmin -> Datenbank trieder_pauer_am_haken -> Reiter "SQL" einfügen und ausführen.
-- Gefahrlos mehrmals ausführbar. Löscht und ändert keine bestehenden Einträge:
-- neue Spalten bekommen für alte Zeilen versteckt = 0 und dauer_sekunden = NULL.
-- Benötigt MariaDB 10.3 oder neuer (Server: MariaDB 10.11).

ALTER TABLE pauer_am_haken_alle_spiele
  ADD COLUMN IF NOT EXISTS dauer_sekunden INT UNSIGNED NULL AFTER beste_serie,
  ADD COLUMN IF NOT EXISTS versteckt TINYINT(1) NOT NULL DEFAULT 0 AFTER dauer_sekunden;

CREATE TABLE IF NOT EXISTS pauer_am_haken_laeufe (
  id         CHAR(64)    NOT NULL PRIMARY KEY,
  started_at DATETIME(3) NOT NULL,
  used_at    DATETIME(3) NULL,
  KEY pauer_am_haken_laeufe_start_idx (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;

CREATE TABLE IF NOT EXISTS pauer_am_haken_ip_log (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_hash    CHAR(64) NOT NULL,
  art        ENUM('start','eintrag') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY pauer_am_haken_ip_idx (ip_hash, art, created_at),
  KEY pauer_am_haken_ip_zeit_idx (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;

CREATE OR REPLACE VIEW pauer_am_haken_rangliste AS
  SELECT s.name, s.email, s.score AS punkte, s.hoehe AS hoehe_meter, s.stockwerke,
         s.perfekt AS perfekte_treffer, s.beste_serie, s.dauer_sekunden,
         (SELECT COUNT(*) FROM pauer_am_haken_alle_spiele c WHERE c.email = s.email) AS laeufe,
         s.created_at AS datum
  FROM pauer_am_haken_alle_spiele s
  WHERE s.versteckt = 0 AND s.id = (
    SELECT b.id FROM pauer_am_haken_alle_spiele b
    WHERE b.email = s.email AND b.versteckt = 0
    ORDER BY b.score DESC, b.created_at ASC, b.id ASC
    LIMIT 1
  )
  ORDER BY s.score DESC, s.created_at ASC;

CREATE OR REPLACE VIEW pauer_am_haken_moderation AS
  SELECT s.id, s.versteckt, s.name, s.email, s.score AS punkte, s.hoehe AS hoehe_meter, s.stockwerke,
         s.dauer_sekunden,
         CASE WHEN s.dauer_sekunden IS NULL OR s.stockwerke = 0 THEN NULL
              ELSE ROUND(s.dauer_sekunden / s.stockwerke, 1) END AS sekunden_pro_stockwerk,
         s.created_at AS datum
  FROM pauer_am_haken_alle_spiele s
  ORDER BY s.created_at DESC, s.id DESC;
