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
  Die bestehende Datenbank einmal mit [`server/migration-2026-12-saison.sql`](server/migration-2026-12-saison.sql)
  nachführen (phpMyAdmin → Reiter **SQL**, mehrfach ausführbar). Sie blendet beim ersten Ausführen alle
  bisherigen Einträge aus («neue Saison», nichts wird gelöscht).
- Startseite: [`server/httpdocs-root/index.php`](server/httpdocs-root/index.php) einmal von Hand nach
  `httpdocs/index.php` hochladen und die bisherige Startseite dort löschen. Sie leitet
  `game.ulrich-imboden.ch` auf `/pauer-am-haken/` weiter. Sie wird nicht per Git bereitgestellt.
- Zugangsdaten in `pauer-am-haken-config.php` im obersten Ordner des Abos, **neben** `httpdocs`
  (Vorlage: [`server/pauer-am-haken-config.example.php`](server/pauer-am-haken-config.example.php)).
  Schlüssel: `host`, `port`, `database`, `user`, `password`. Optional `salt` (siehe unten), sonst nichts.
- Plesk → Git: Repository `enya-zip/Pauer-am-Haken`, Branch `plesk`, Pfad `httpdocs/pauer-am-haken`, manuell.

## Schutz gegen Fälschung und Spam
- **Lauf-ID:** Beim Spielstart holt das Spiel eine einmalige Lauf-ID (`POST api/rangliste.php?action=start`).
  Eintragen geht nur mit dieser ID, nur einmal und nur innerhalb von 2 Stunden. Ist der Server beim Start nicht
  erreichbar, bleibt das Spiel spielbar, nur das Eintragen geht für diese Runde nicht.
- **Nachrechnen:** Das Spiel schickt nur die Zeitpunkte der Abwürfe. Der Server spielt die Runde mit einer
  Kopie der Spielregeln (`replay()` in `server/api/rangliste.php`) nach und berechnet Punkte, Höhe, Stockwerke,
  perfekte Treffer und Serie selbst. Werte aus dem Browser zählen nicht. Die Runde muss nach den Regeln beendet sein.
- **Mindestspielzeit:** Der Server misst die Zeit vom Start bis zum Eintrag. Echte Spielzeit ist mindestens
  die Summe aller Abwurf-Zeitpunkte plus 460 ms Fallanimation pro Abwurf; verlangt werden 95 % davon minus 5 s
  Puffer. Herleitung im Kommentar in `server/api/rangliste.php`.
- **Grenzen pro Stunde:** 300 Lauf-Starts und 60 Einträge pro IP-Adresse, 20 Einträge pro E-Mail-Adresse.
  IP-Adressen werden nie im Klartext gespeichert, nur als gesalzener Hash (Tages-Salt; Schlüssel aus dem
  Datenbankpasswort abgeleitet oder aus `salt` in der Config). Diese Zeilen werden nach 24 Stunden gelöscht.
- **Sperrliste für Namen** (grobe Schimpfwörter DE, CH, FR, IT, EN, auch mit Ziffern statt Buchstaben).
  Liste in `server/api/rangliste.php`, `BLOCK_ANYWHERE` und `BLOCK_WORD`.
- Restrisiko: Ein Programm könnte perfekte Abwurf-Zeitpunkte ausrechnen. Es muss dann aber in Echtzeit so lange
  warten wie ein perfekter Mensch. Ganz verhindern liesse sich das nur, wenn der Server live mitspielt.
  Vor einer Gewinnerauswahl die Moderation ansehen.

## Spielregeln ändern
Die Regeln stehen dreimal und müssen gleich bleiben: `app/public/rules.js`, `app/src/logic.js` (identische Kopie)
und `replay()` in `server/api/rangliste.php`. Nach jeder Änderung prüfen:
```sh
node app/tests/rules.check.mjs
node app/tests/difficulty.check.mjs
node server/tests/replay-compare.mjs /pfad/zu/php 10000   # PHP 8.4 mit derselben Rechnung wie das Spiel
```
Schwierigkeit: bis Stockwerk 25 (75 m) wie im Original. Danach wird der Kran schneller (bis 1100 ms Periode
ab Stockwerk 70), der Wind stärker (bis 30 px), Boni geben weniger Breite zurück (bis 120 px), und der Kran startet
jedes Stockwerk an einer anderen Stelle.

## Moderation (phpMyAdmin)
- **`pauer_am_haken_moderation`**: alle Einträge, neueste zuerst, mit `id`, `versteckt`, `nachgerechnet`, Name, E-Mail, Punkten,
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
