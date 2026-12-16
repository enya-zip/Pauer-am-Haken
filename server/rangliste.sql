-- Pauer am Haken (Ulrich Imboden) – Rangliste für MariaDB/MySQL auf dem Plesk-Server
-- FRISCHE INSTALLATION: einmal in phpMyAdmin (Datenbank trieder_pauer_am_haken) -> Reiter "SQL"
-- einfügen und ausführen. Kann gefahrlos mehrmals ausgeführt werden.
-- Für eine bestehende Datenbank: server/migration-2026-12-saison.sql verwenden.
--
-- Die E-Mail-Adresse wird nur hier gespeichert. Die Schnittstelle (api/rangliste.php)
-- gibt sie nie an den Browser zurück. IP-Adressen werden nie im Klartext gespeichert.

-- Jedes eingetragene Spiel ist eine Zeile.
CREATE TABLE IF NOT EXISTS pauer_am_haken_alle_spiele (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(24)  NOT NULL,
  email          VARCHAR(254) NOT NULL,
  score          INT UNSIGNED NOT NULL,
  hoehe          INT UNSIGNED NOT NULL DEFAULT 0,
  stockwerke     INT UNSIGNED NOT NULL DEFAULT 0,
  perfekt        INT UNSIGNED NOT NULL DEFAULT 0,
  beste_serie    INT UNSIGNED NOT NULL DEFAULT 0,
  dauer_sekunden INT UNSIGNED NULL,               -- vom Server gemessene Spieldauer (Moderation)
  versteckt      TINYINT(1)   NOT NULL DEFAULT 0, -- 1 = erscheint nicht in der Rangliste
  nachgerechnet  TINYINT(1)   NOT NULL DEFAULT 0, -- 1 = Server hat die Runde aus den Abwürfen nachgerechnet
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY pauer_am_haken_email_idx (email, created_at),
  KEY pauer_am_haken_score_idx (score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Gestartete Läufe. Ein Eintrag ist nur mit einer gültigen, unbenutzten Lauf-ID möglich.
-- id = SHA-256 der Lauf-ID; die ID selbst kennt nur der Browser.
CREATE TABLE IF NOT EXISTS pauer_am_haken_laeufe (
  id         CHAR(64)    NOT NULL PRIMARY KEY,
  started_at DATETIME(3) NOT NULL,
  used_at    DATETIME(3) NULL,
  KEY pauer_am_haken_laeufe_start_idx (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;

-- Spam-Schutz pro IP-Adresse: nur ein gesalzener Hash, Zeilen werden nach 24 Stunden gelöscht.
CREATE TABLE IF NOT EXISTS pauer_am_haken_ip_log (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_hash    CHAR(64) NOT NULL,
  art        ENUM('start','eintrag') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY pauer_am_haken_ip_idx (ip_hash, art, created_at),
  KEY pauer_am_haken_ip_zeit_idx (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;

-- Übersicht: bestes sichtbares Ergebnis pro Spieler mit E-Mail und Anzahl Läufe.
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

-- Moderation: alle Einträge, neueste zuerst, mit dem Feld "versteckt".
-- Ausblenden: in der Tabelle pauer_am_haken_alle_spiele bei der Zeile versteckt = 1 setzen, oder
--   UPDATE pauer_am_haken_alle_spiele SET versteckt = 1 WHERE id = 123;
-- Wieder einblenden: dasselbe mit versteckt = 0.
CREATE OR REPLACE VIEW pauer_am_haken_moderation AS
  SELECT s.id, s.versteckt, s.nachgerechnet, s.name, s.email, s.score AS punkte, s.hoehe AS hoehe_meter, s.stockwerke,
         s.dauer_sekunden,
         CASE WHEN s.dauer_sekunden IS NULL OR s.stockwerke = 0 THEN NULL
              ELSE ROUND(s.dauer_sekunden / s.stockwerke, 1) END AS sekunden_pro_stockwerk,
         s.created_at AS datum
  FROM pauer_am_haken_alle_spiele s
  ORDER BY s.created_at DESC, s.id DESC;
