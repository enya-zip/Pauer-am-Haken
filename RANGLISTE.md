# Pauer am Haken auf dem Plesk-Server (Hosttech)

Öffentliche Adresse: **https://game.ulrich-imboden.ch/pauer-am-haken**

So läuft es:
1. Push auf `main` → GitHub Action [`.github/workflows/plesk.yml`](.github/workflows/plesk.yml) legt Spiel
   (`app/public`) und Ranglisten-Schnittstelle (`server/api`) fertig in den Branch **`plesk`**.
2. In Plesk wird dieser Branch **manuell** geholt (bewusst ohne Webhook):
   Plesk → `game.ulrich-imboden.ch` → **Git** → **Pull updates**, danach **Deploy**.
   Ziel: `httpdocs/pauer-am-haken`.
3. Die Rangliste speichert in der MariaDB-Datenbank **`trieder_pauer_am_haken`** auf demselben Server.
   Spieler geben Name und E-Mail-Adresse ein. Sichtbar sind nur **Platz, Name, Höhe und Punkte**,
   die E-Mail-Adresse verlässt den Server nie.

Server: PHP 8.4 (FPM), MariaDB 10.11.

## Einrichtung (einmalig, bereits erledigt)
- Datenbank `trieder_pauer_am_haken` mit [`server/rangliste.sql`](server/rangliste.sql) (frische Installation).
  Eine Datenbank von vor Dezember 2026 einmal mit [`server/migration-2026-12.sql`](server/migration-2026-12.sql)
  nachführen (phpMyAdmin → Reiter **SQL**, mehrfach ausführbar, ändert keine Einträge).
- Zugangsdaten in `pauer-am-haken-config.php` im obersten Ordner des Abos, **neben** `httpdocs`
  (Vorlage: [`server/pauer-am-haken-config.example.php`](server/pauer-am-haken-config.example.php)).
  Schlüssel: `host`, `port`, `database`, `user`, `password`. Optional `salt` (siehe unten), sonst nichts.
- Plesk → Git: Repository `enya-zip/Pauer-am-Haken`, Branch `plesk`, Pfad `httpdocs/pauer-am-haken`, manuell.

## Schutz gegen Fälschung und Spam
- **Lauf-ID:** Beim Spielstart holt das Spiel eine einmalige Lauf-ID (`POST api/rangliste.php?action=start`).
  Eintragen geht nur mit dieser ID, nur einmal und nur innerhalb von 2 Stunden. Ist der Server beim Start nicht
  erreichbar, bleibt das Spiel spielbar, nur das Eintragen geht für diese Runde nicht.
- **Mindestspielzeit:** Der Server misst die Zeit vom Start bis zum Eintrag und verlangt mindestens
  0,4 s pro Stockwerk (minus 5 s Puffer). Herleitung im Kommentar in `server/api/rangliste.php`.
- **Plausibilität:** höchstens 350 Punkte pro Stockwerk, 3 m pro Stockwerk.
- **Grenzen pro Stunde:** 300 Lauf-Starts und 60 Einträge pro IP-Adresse, 20 Einträge pro E-Mail-Adresse.
  IP-Adressen werden nie im Klartext gespeichert, nur als gesalzener Hash (Tages-Salt; Schlüssel aus dem
  Datenbankpasswort abgeleitet oder aus `salt` in der Config). Diese Zeilen werden nach 24 Stunden gelöscht.
- **Sperrliste für Namen** (grobe Schimpfwörter DE, CH, FR, IT, EN, auch mit Ziffern statt Buchstaben).
  Liste in `server/api/rangliste.php`, `BLOCK_ANYWHERE` und `BLOCK_WORD`.
- Restrisiko: Die Punkte rechnet weiterhin der Browser. Wer sich auskennt und die Mindestzeit abwartet, kann
  eine plausible, aber falsche Punktzahl einsenden. Darum vor einer Gewinnerauswahl die Moderation ansehen.

## Moderation (phpMyAdmin)
- **`pauer_am_haken_moderation`**: alle Einträge, neueste zuerst, mit `id`, `versteckt`, Name, E-Mail, Punkten,
  Stockwerken, `dauer_sekunden` und `sekunden_pro_stockwerk`. Sehr kleine Werte bei `sekunden_pro_stockwerk`
  (unter etwa 1) sind verdächtig.
- **Ausblenden:** in der Tabelle `pauer_am_haken_alle_spiele` beim Eintrag `versteckt` auf `1` setzen, oder:
  ```sql
  UPDATE pauer_am_haken_alle_spiele SET versteckt = 1 WHERE id = 123;
  ```
  Wieder einblenden mit `versteckt = 0`. Versteckte Einträge erscheinen weder im Spiel noch in
  `pauer_am_haken_rangliste`. Hat dieselbe E-Mail einen anderen sichtbaren Eintrag, rückt dieser nach.
- Alle Einträge einer Person ausblenden:
  ```sql
  UPDATE pauer_am_haken_alle_spiele SET versteckt = 1 WHERE email = 'name@example.ch';
  ```
- **`pauer_am_haken_rangliste`**: bestes sichtbares Ergebnis pro Spieler mit E-Mail, Anzahl Läufe und Datum.
- **Löschen** (Auskunfts- oder Löschanfragen nach Datenschutzgesetz): Zeilen in `pauer_am_haken_alle_spiele` löschen.

## Gut zu wissen
- Rangiert wird nach **Punkten**. Pro E-Mail-Adresse zählt nur das beste sichtbare Ergebnis, mit dem Namen,
  der bei diesem Eintrag angegeben wurde.
- Die Antwort auf einen Eintrag nennt nur Platz und Werte dieses Laufs, nie frühere Einträge derselben E-Mail.
