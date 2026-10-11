# Einsatztagebuch

Webbasiertes Einsatztagebuch (ETB) für Feuerwehr-/BOS-Einsätze nach dem SKKM-Stabsschema (Sachgebiete S1–S6). Ersetzt das Papierformular durch eine mehrbenutzerfähige Lösung mit Aufgabenverfolgung, Fahrzeug- und Personalübersicht und automatischer Dokumentation.

## Funktionen

- Einsätze anlegen und verwalten, mit Karte (Leaflet/OpenStreetMap) und Adresssuche
- Tagebucheinträge mit Flags; Einträge sind nach dem Erfassen nicht mehr änderbar
- Aufgaben aus Tagebucheinträgen, mit Sachgebiet, Priorität, Frist und Statusverlauf
- Fahrzeuge & Einheiten, Bereitstellungsräume, Personal-Bestand
- Automatische Tagebucheinträge bei Aufgaben, Fahrzeug- und Personalbewegungen (`Von: ETB`)
- Auswertung nach Flags (CSV/Druck), Einsatzbericht, Infoscreens
- Benutzer, Rollen (Admin, Chef des Stabes, Benutzer) und Anmeldeprotokoll

Details: [docs/Dokumentation.md](docs/Dokumentation.md)

## Voraussetzungen

- Webserver mit PHP (getestet mit PHP 8.2) und PDO-MySQL
- MySQL- oder MariaDB-Datenbank
- Apache mit `.htaccess`-Unterstützung (schützt `config.php` und `db.php`)

## Installation

1. Alle Dateien per FTP in das gewünschte Verzeichnis am Webserver hochladen.
2. Im Browser `setup.php` aufrufen – oder einfach die Startseite: Solange noch keine `config.php` eingerichtet ist, leitet `index.php` automatisch zur Installation weiter.
3. Datenbank-Zugangsdaten, Organisationsname und den ersten Admin-Benutzer eingeben und auf **Installieren** klicken. `setup.php` legt alle Tabellen an und schreibt die `config.php`.
4. Auf der Abschluss-Seite **setup.php löschen** (empfohlen) oder **per .htaccess sperren** wählen und bestätigen.
5. Unter `index.php` mit dem Admin-Benutzer anmelden.

> **Wichtig:** Solange `setup.php` erreichbar ist, kann jeder die Installation aufrufen und die Datenbank-Zugangsdaten auslesen. Schritt 4 nicht auslassen.

## Update

1. Neue Dateien hochladen – **außer `config.php`**, sonst werden die Zugangsdaten mit den Platzhaltern überschrieben.
2. Falls sich das Datenbankschema geändert hat: `setup.php` erneut hochladen bzw. entsperren und aufrufen. Bestehende Daten bleiben erhalten, es werden nur fehlende Tabellen/Spalten ergänzt.
3. `setup.php` danach wieder löschen oder sperren.

## Hinweise

- `config.php` enthält im Repository nur Platzhalter (`HIER_...`). Echte Zugangsdaten niemals committen.
- Das Anmeldeprotokoll speichert IP-Adresse und Browserkennung jeder Anmeldung (Datenschutz beachten).

## Lizenz

Copyright (c) 2026 Roland Zenz

Lizenziert unter der EUPL-1.2 – siehe [LICENSE](LICENSE).
Die EUPL ist in allen Amtssprachen der EU gleichermaßen gültig; die deutsche Fassung ist auf der [Website der EU-Kommission](https://interoperable-europe.ec.europa.eu/collection/eupl/eupl-text-eupl-12) verfügbar.

Wer das Einsatztagebuch verändert und weitergibt oder als Webanwendung für andere betreibt, muss den geänderten Quellcode ebenfalls unter der EUPL zur Verfügung stellen.
