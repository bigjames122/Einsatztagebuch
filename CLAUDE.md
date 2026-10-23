# Einsatztagebuch – Hinweise für Claude

Webanwendung (PHP, prozedural, MySQL/PDO, kein Framework, kein Build). Fachliche und technische Details: `docs/Dokumentation.md`. Antworten auf Deutsch.

## Verbindlicher Stand

- Dieses Git-Repository (`C:\Projekte\einsatztagebuch`, GitHub `bigjames122/Einsatztagebuch`) ist die **einzige** gültige Quelle.
- Der Ordner `ETB` im OneDrive (NÖ Landesfeuerwehrverband) ist nur Archiv bzw. enthält die Live-`config.php` – dort nichts entwickeln.

## Regeln

- `config.php` enthält im Repository **ausschließlich Platzhalter** (`HIER_DEIN_DB_SERVER`, `HIER_DEIN_DB_NAME`, `HIER_DEIN_DB_BENUTZER`, `HIER_DEIN_PASSWORT`). Niemals echte oder lokale Zugangsdaten eintragen. Der versionierte pre-commit-Hook `.githooks/pre-commit` blockiert solche Commits (sowie Altdateien). Er muss pro Klon/Gerät einmal aktiviert werden: `git config core.hooksPath .githooks`.
- Keine Altdateien wieder einführen: keine `*-RZ-Buero*`-Dateien, kein `public/`-Ordner, keine ZIP-Dateien im Repo.
- Das Repository entspricht immer einer **sauberen Neuinstallation**: Dateien per FTP hochladen, `setup.php` aufrufen, danach `setup.php` über die Abschluss-Seite löschen oder per `.htaccess` sperren.
- Schemaänderungen nur idempotent in `setup.php` (CREATE TABLE IF NOT EXISTS / ALTER TABLE ADD COLUMN, „Duplicate…“-Fehler gelten als harmlos). `setup.php` darf bestehende Daten nie zerstören.
- Tagebucheinträge (und Aufgabenbeschreibungen) werden **nirgends gekürzt** angezeigt – immer der vollständige Text, Anzeige über `tagebuchInhaltHtml()`. Im Einsatz darf keine Information versteckt sein.
- Zeilenenden LF (`.gitattributes`). Dateien UTF-8 ohne BOM.
- Lizenz: EUPL-1.2, Copyright Roland Zenz (siehe `LICENSE`, `README.md`).

## Werkzeuge

- Git ist nicht im PATH; das mit GitHub Desktop gelieferte Git verwenden:
  `%LOCALAPPDATA%\GitHubDesktop\app-*\resources\app\git\cmd\git.exe`
  (Benutzerprofil und Versionsordner `app-*` unterscheiden sich je Gerät und ändern sich bei Updates – vorher mit `Test-Path` bzw. `Get-ChildItem` prüfen.)
- Änderungen lokal committen; **Push** macht der Benutzer in GitHub Desktop („Push origin“). Vor dem Arbeiten Stand mit `origin` abgleichen (Fetch/Pull), da an mehreren Geräten gearbeitet wird.
- PHP zum Prüfen (`php -l`, kleine Tests): `C:\xampp\php\php.exe` (PHP 8.2).
- Lokale Testkopie (XAMPP): `powershell -ExecutionPolicy Bypass -File tools\sync-testkopie.ps1` kopiert das Repo nach `C:\xampp\htdocs\etb-test` und lässt deren `config.php` unangetastet. `setup.php` im Repo-Ordner **nie** ausführen (schreibt Zugangsdaten in `config.php`) – nur in der Testkopie.
- Eine ZIP für Tester/Installation kommt von GitHub („Code → Download ZIP“ oder Release) – nicht selbst bauen.
