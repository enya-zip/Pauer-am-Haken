# Pauer am Haken auf dem Plesk-Server (Hosttech)

Öffentliche Adresse: **https://ulrich-imboden.ch/pauer-am-haken**

So läuft es:
1. Push auf `main` → GitHub Action [`.github/workflows/plesk.yml`](.github/workflows/plesk.yml) legt Spiel
   (`app/public`) und Ranglisten-Schnittstelle (`server/api`) fertig in den Branch **`plesk`**.
2. GitHub meldet den Push per **Webhook** an Plesk → Plesk holt `plesk` und kopiert ihn nach
   `httpdocs/pauer-am-haken`.
3. Die Rangliste speichert in einer **MySQL-Datenbank** auf demselben Server. Spieler geben Name und
   E-Mail-Adresse ein. Sichtbar sind nur **Platz, Name, Höhe und Punkte**, die E-Mail-Adresse bleibt in der Datenbank.

Voraussetzung: Die Domain `ulrich-imboden.ch` liegt in diesem Plesk-Abo, mit PHP 8 (Standard bei Hosttech).

## 1. Datenbank anlegen (einmalig)
1. Plesk → `ulrich-imboden.ch` → **Datenbanken** → **Datenbank hinzufügen**.
   Name z. B. `pauer_am_haken`, Benutzer und Passwort anlegen (Passwort notieren).
2. Bei der neuen Datenbank auf **phpMyAdmin** → Reiter **SQL** → Inhalt von
   [`server/rangliste.sql`](server/rangliste.sql) einfügen → **OK**.

## 2. Zugangsdaten hinterlegen (einmalig, nicht im Repository)
1. Plesk → **Dateien**. Im obersten Ordner des Abos (dort, wo auch `httpdocs` liegt, **nicht** darin)
   die Datei `pauer-am-haken-config.php` anlegen.
2. Inhalt aus [`server/pauer-am-haken-config.example.php`](server/pauer-am-haken-config.example.php)
   übernehmen und Datenbankname, Benutzer und Passwort eintragen. `host` ist meist `localhost`
   (steht in Plesk bei der Datenbank).

Liegt die Website nicht unter `httpdocs`, sondern tiefer verschachtelt, findet die Schnittstelle die Datei
nicht. Dann in Plesk unter **PHP-Einstellungen** → zusätzliche Direktiven eine Umgebungsvariable `PAUER_CONFIG`
mit dem vollen Pfad setzen oder die Datei so ablegen, dass sie drei Ordner über `pauer-am-haken/api/` liegt.

## 3. Git-Deployment mit Webhook (einmalig)
1. Plesk → `ulrich-imboden.ch` → **Git** → **Repository hinzufügen** → **Remote-Git-Hosting**.
2. Repository-URL: `https://github.com/enya-zip/Pauer-am-Haken.git`
   (privates Repository: SSH-Adresse `git@github.com:enya-zip/Pauer-am-Haken.git` verwenden und den von
   Plesk angezeigten öffentlichen Schlüssel auf GitHub unter **Settings → Deploy keys** eintragen, nur Lesezugriff).
3. **Bereitstellungsmodus: Automatisch**. **Bereitstellungspfad:** `httpdocs/pauer-am-haken`.
4. Nach dem Anlegen in den Repository-Einstellungen den **Branch** auf `plesk` stellen.
   (Der Branch existiert erst nach dem ersten Lauf der GitHub Action, also nach dem ersten Push auf `main`.)
5. Plesk zeigt eine **Webhook-URL**. Auf GitHub: **Settings → Webhooks → Add webhook** →
   Payload URL = diese Adresse, Content type `application/json`, Event **Just the push event** → speichern.

Ab jetzt: Commit auf `main` → nach etwa einer Minute ist die neue Version unter
`ulrich-imboden.ch/pauer-am-haken` online.

## Einträge ansehen und löschen
Plesk → Datenbanken → phpMyAdmin:
- `pauer_am_haken_rangliste`: bestes Ergebnis pro Spieler mit Name, E-Mail, Punkten, Höhe, Stockwerken,
  perfekten Treffern, bester Serie, Anzahl Läufe und Datum.
- `pauer_am_haken_alle_spiele`: alle einzelnen Spiele. Hier lassen sich Einträge löschen
  (Auskunfts- oder Löschanfragen nach Datenschutzgesetz, verdächtige Punktzahlen).

## Gut zu wissen
- Rangiert wird nach **Punkten**. Pro E-Mail-Adresse zählt nur das beste Ergebnis.
- Höchstens 20 Einträge pro E-Mail-Adresse und Stunde (Spam-Schutz).
- Die Punkte werden im Browser berechnet. Die Schnittstelle lehnt unmögliche Werte ab
  (mehr als 350 Punkte pro Stockwerk). Verdächtige Einträge vor einer Gewinnerauswahl trotzdem prüfen.
- Die bisherige Supabase-Rangliste und die GitHub-Pages-Version werden nicht mehr verwendet.
