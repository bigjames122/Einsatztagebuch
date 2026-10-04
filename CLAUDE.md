# Einsatztagebuch – Hinweise für Claude

Webanwendung (PHP, prozedural, MySQL/PDO, kein Framework, kein Build). Fachliche und technische Details: `docs/Dokumentation.md`. Antworten auf Deutsch.

## Verbindlicher Stand

- Dieses Git-Repository (`C:\Projekte\einsatztagebuch`, GitHub `bigjames122/Einsatztagebuch`) ist die **einzige** gültige Quelle.
- Der Ordner `ETB` im OneDrive (NÖ Landesfeuerwehrverband) ist nur Archiv bzw. enthält die Live-`config.php` – dort nichts entwickeln.

## Regeln

- `config.php` enthält im Repository **ausschließlich Platzhalter** (`HIER_DEIN_DB_SERVER`, `HIER_DEIN_DB_NAME`, `HIER_DEIN_DB_BENUTZER`, `HIER_DEIN_PASSWORT`). Niemals echte oder lokale Zugangsdaten eintragen. Ein pre-commit-Hook in `.git/hooks/pre-commit` blockiert solche Commits.
- Keine Altdateien wieder einführen: keine `*-RZ-Buero*`-Dateien, kein `public/`-Ordner, keine ZIP-Dateien im Repo.
- Das Repository entspricht immer einer **sauberen Neuinstallation**: Dateien per FTP hochladen, `setup.php` aufrufen, danach `setup.php` über die Abschluss-Seite löschen oder per `.htaccess` sperren.
- Schemaänderungen nur idempotent in `setup.php` (CREATE TABLE IF NOT EXISTS / ALTER TABLE ADD COLUMN, „Duplicate…“-Fehler gelten als harmlos). `setup.php` darf bestehende Daten nie zerstören.
- Zeilenenden LF (`.gitattributes`). Dateien UTF-8 ohne BOM.
- Lizenz: EUPL-1.2, Copyright Roland Zenz (siehe `LICENSE`, `README.md`).

## Werkzeuge

- Git ist nicht im PATH; das mit GitHub Desktop gelieferte Git verwenden:
  `C:\Users\rolan\AppData\Local\GitHubDesktop\app-3.6.6\resources\app\git\cmd\git.exe`
  (Versionsordner `app-*` kann sich bei Updates ändern.)
- Änderungen lokal committen; **Push** macht der Benutzer in GitHub Desktop („Push origin“).
- PHP zum Prüfen (`php -l`, kleine Tests): `C:\xampp\php\php.exe` (PHP 8.2).
- Eine ZIP für Tester/Installation kommt von GitHub („Code → Download ZIP“ oder Release) – nicht selbst bauen.
