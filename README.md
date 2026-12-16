# Pauer am Haken – Ulrich Imboden

Das Baustellenspiel von Ulrich Imboden: Ein Kran, dein Timing. Stockwerk um Stockwerk bauen,
dreimal perfekt = Pauer-Bonus.

- Öffentlich unter https://game.ulrich-imboden.ch/pauer-am-haken (Plesk-Server bei Hosttech).
- Spiel: `app/public`. Ranglisten-Schnittstelle (PHP + MariaDB, Datenbank `trieder_pauer_am_haken`): `server/`.
  Jeder Push auf `main` baut den Branch `plesk`; Plesk holt ihn manuell (Pull + Deploy).
  Der Server rechnet jede Runde aus den Abwurf-Zeitpunkten nach.
  Einrichtung, Schutzmassnahmen, Regeländerungen und Moderation: siehe [RANGLISTE.md](RANGLISTE.md).
- Das Spiel braucht keinen Spielserver. `app/public/local-room.js` ersetzt deshalb die WebSocket-Verbindung
  zum Higgsfield-Server und rechnet mit denselben Spielregeln (`app/public/rules.js`) direkt im Browser.
  Der ursprüngliche Server-Code in `app/src` ist unverändert geblieben.
- Originalexport vom 11.11.2026: `IMPORTPROMPT.txt`, `README_IMPORT.txt`, `export-manifest.json`, `SHA256SUMS.txt`.
