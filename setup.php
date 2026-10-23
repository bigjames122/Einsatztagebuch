<?php
// setup.php – einmaliger Installer.
// Fragt DB-Zugangsdaten ab, legt das komplette Schema an, schreibt config.php
// und erstellt den ersten Admin-Benutzer.
//
// WICHTIG: Nach erfolgreicher Installation muss diese Datei gesperrt oder
// gelöscht werden. Das geht direkt über die Abschluss-Seite (Löschen oder
// Sperren per .htaccess) oder manuell.

$fehler = [];
$erfolg = false;
$schemaFehler = [];

// --- Abschluss: setup.php löschen oder per .htaccess sperren ---------------
$abschlussErledigt = false;
$abschlussMeldung = '';
$abschlussFehler = '';
$istAbschluss = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'abschluss';

if ($istAbschluss) {
    $art = $_POST['abschluss_art'] ?? '';
    if (empty($_POST['hinweis_gelesen'])) {
        $abschlussFehler = 'Bitte bestätigen, dass du den Hinweis gelesen hast.';
    } elseif ($art === 'loeschen') {
        if (@unlink(__FILE__)) {
            $abschlussErledigt = true;
            $abschlussMeldung = 'setup.php wurde gelöscht.';
        } else {
            $abschlussFehler = 'setup.php konnte nicht gelöscht werden (fehlende Schreibrechte?). Bitte die Datei manuell per FTP löschen.';
        }
    } elseif ($art === 'sperren') {
        $htaccessPfad = __DIR__ . '/.htaccess';
        $htaccess = file_exists($htaccessPfad) ? file_get_contents($htaccessPfad) : false;
        if ($htaccess === false) {
            $abschlussFehler = '.htaccess wurde nicht gefunden. Bitte setup.php manuell löschen.';
        } else {
            // Nur die aktiven Sperr-Regeln erweitern - auskommentierte Zeilen beginnen mit "#".
            $neu = preg_replace(
                '/^(\s*<FilesMatch "\^\(config\|db\|config_save)(\)\\\\\.php\$">)/m',
                '$1|setup$2',
                $htaccess,
                -1,
                $anzahl
            );
            if ($anzahl === 0 && preg_match('/^\s*<FilesMatch "[^"]*\|setup\)/m', $htaccess)) {
                $abschlussErledigt = true;
                $abschlussMeldung = 'setup.php war in der .htaccess bereits gesperrt.';
            } elseif ($anzahl === 0) {
                $abschlussFehler = 'Die Sperr-Regel in der .htaccess wurde nicht gefunden (Datei verändert?). Bitte setup.php manuell löschen.';
            } elseif (@file_put_contents($htaccessPfad, $neu) === false) {
                $abschlussFehler = '.htaccess konnte nicht geschrieben werden (fehlende Schreibrechte?). Bitte setup.php manuell löschen.';
            } else {
                $abschlussErledigt = true;
                $abschlussMeldung = 'setup.php ist jetzt per .htaccess gesperrt.';
            }
        }
    } else {
        $abschlussFehler = 'Bitte auswählen, ob setup.php gelöscht oder gesperrt werden soll.';
    }
    // Bei einem Fehler die Abschluss-Seite erneut anzeigen.
    $erfolg = !$abschlussErledigt;
}

// Bestehende config.php einlesen (falls vorhanden), um das Formular vorzubefüllen -
// wird per Regex ausgelesen statt eingebunden, damit keine Konstanten doppelt
// definiert werden, wenn wir später eine neue config.php schreiben.
$vorhandeneConfig = [];
$configPfad = __DIR__ . '/config.php';
if (file_exists($configPfad)) {
    $configInhaltBestehend = file_get_contents($configPfad);
    $konstantenZuFeldern = ['DB_HOST' => 'db_host', 'DB_NAME' => 'db_name', 'DB_USER' => 'db_user', 'DB_PASS' => 'db_pass', 'ORG_NAME' => 'org_name'];
    foreach ($konstantenZuFeldern as $konstante => $feld) {
        // Platzhalter aus der mitgelieferten config.php ("HIER_...") nicht vorbefüllen.
        if (preg_match("/define\('" . $konstante . "',\s*'(.*?)'\)/", $configInhaltBestehend, $treffer)
            && strpos($treffer[1], 'HIER_') !== 0) {
            $vorhandeneConfig[$feld] = stripslashes($treffer[1]);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$istAbschluss) {
    $dbHost = trim($_POST['db_host'] ?? '');
    $dbName = trim($_POST['db_name'] ?? '');
    $dbUser = trim($_POST['db_user'] ?? '');
    $dbPass = $_POST['db_pass'] ?? '';
    $orgName = trim($_POST['org_name'] ?? '');

    $adminName        = trim($_POST['admin_name'] ?? '');
    $adminBenutzername = trim($_POST['admin_benutzername'] ?? '');
    $adminPasswort     = $_POST['admin_passwort'] ?? '';

    if ($dbHost === '' || $dbName === '' || $dbUser === '') {
        $fehler[] = 'Bitte Server, Datenbankname und Benutzer angeben.';
    }
    if ($adminName === '' || $adminBenutzername === '' || strlen($adminPasswort) < 5) {
        $fehler[] = 'Bitte Name, Benutzername und ein Admin-Passwort mit mind. 5 Zeichen angeben.';
    }

    $pdo = null;
    if (empty($fehler)) {
        try {
            $dsn = "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4";
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        } catch (PDOException $e) {
            $fehler[] = 'Verbindung zur Datenbank fehlgeschlagen: ' . $e->getMessage();
        }
    }

    // --- Schema anlegen ---------------------------------------------------
    if ($pdo) {
        $statements = [
            "CREATE TABLE IF NOT EXISTS stabsfunktion (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kuerzel VARCHAR(10) NOT NULL UNIQUE,
                bezeichnung VARCHAR(100) NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS person (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                rolle VARCHAR(100),
                stabsfunktion_id INT,
                FOREIGN KEY (stabsfunktion_id) REFERENCES stabsfunktion(id)
            )",
            "CREATE TABLE IF NOT EXISTS person_stabsfunktion (
                person_id INT NOT NULL,
                stabsfunktion_id INT NOT NULL,
                PRIMARY KEY (person_id, stabsfunktion_id),
                FOREIGN KEY (person_id) REFERENCES person(id),
                FOREIGN KEY (stabsfunktion_id) REFERENCES stabsfunktion(id)
            )",
            "CREATE TABLE IF NOT EXISTS benutzer (
                id INT AUTO_INCREMENT PRIMARY KEY,
                person_id INT UNIQUE,
                benutzername VARCHAR(50) NOT NULL UNIQUE,
                email VARCHAR(150) UNIQUE,
                passwort_hash VARCHAR(255) NOT NULL,
                aktiv BOOLEAN NOT NULL DEFAULT TRUE,
                letzter_login DATETIME,
                erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                globaler_einsatzzugriff BOOLEAN NOT NULL DEFAULT FALSE,
                FOREIGN KEY (person_id) REFERENCES person(id)
            )",
            // Migration für bereits bestehende benutzer-Tabellen:
            "ALTER TABLE benutzer ADD COLUMN globaler_einsatzzugriff BOOLEAN NOT NULL DEFAULT FALSE",
            "CREATE TABLE IF NOT EXISTS login_log (
                id INT AUTO_INCREMENT PRIMARY KEY,
                benutzer_id INT NULL,
                benutzername VARCHAR(50) NOT NULL,
                zeitpunkt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                ip_adresse VARCHAR(45) NULL,
                user_agent VARCHAR(500) NULL,
                FOREIGN KEY (benutzer_id) REFERENCES benutzer(id)
            )",
            "CREATE TABLE IF NOT EXISTS rolle (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(50) NOT NULL UNIQUE,
                beschreibung VARCHAR(200),
                globaler_zugriff BOOLEAN NOT NULL DEFAULT FALSE,
                zugriff_archiv BOOLEAN NOT NULL DEFAULT FALSE
            )",
            "CREATE TABLE IF NOT EXISTS benutzer_rolle (
                benutzer_id INT NOT NULL,
                rolle_id INT NOT NULL,
                PRIMARY KEY (benutzer_id, rolle_id),
                FOREIGN KEY (benutzer_id) REFERENCES benutzer(id),
                FOREIGN KEY (rolle_id) REFERENCES rolle(id)
            )",
            "CREATE TABLE IF NOT EXISTS einsatz (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(200) NOT NULL,
                kuerzel VARCHAR(20) NOT NULL UNIQUE,
                ort VARCHAR(200),
                breitengrad DECIMAL(10,7) NULL,
                laengengrad DECIMAL(10,7) NULL,
                beginn DATETIME NOT NULL,
                ende DATETIME,
                status VARCHAR(30) NOT NULL DEFAULT 'aktiv',
                archiviert_am DATETIME,
                archiviert_von INT,
                ist_bereitstellungsraum BOOLEAN NOT NULL DEFAULT FALSE,
                gesperrt BOOLEAN NOT NULL DEFAULT FALSE,
                uebertragen_am DATETIME NULL,
                uebertragen_art VARCHAR(10) NULL,
                FOREIGN KEY (archiviert_von) REFERENCES person(id)
            )",
            // Migration für bereits bestehende einsatz-Tabellen:
            "ALTER TABLE einsatz ADD COLUMN ist_bereitstellungsraum BOOLEAN NOT NULL DEFAULT FALSE",
            "ALTER TABLE einsatz ADD COLUMN gesperrt BOOLEAN NOT NULL DEFAULT FALSE",
            // Datenübergabe: wann wurde der Einsatz zuletzt exportiert bzw. importiert ('export'/'import')
            "ALTER TABLE einsatz ADD COLUMN uebertragen_am DATETIME NULL",
            "ALTER TABLE einsatz ADD COLUMN uebertragen_art VARCHAR(10) NULL",
            "CREATE TABLE IF NOT EXISTS einsatz_zuweisung (
                id INT AUTO_INCREMENT PRIMARY KEY,
                benutzer_id INT NOT NULL,
                einsatz_id INT NOT NULL,
                rolle_id INT NULL,
                zugewiesen_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (benutzer_id, einsatz_id),
                FOREIGN KEY (benutzer_id) REFERENCES benutzer(id),
                FOREIGN KEY (einsatz_id) REFERENCES einsatz(id),
                FOREIGN KEY (rolle_id) REFERENCES rolle(id)
            )",
            // Migration: rolle_id wird für die einfache Einsatz-Zuweisung nicht
            // gebraucht (kein eigenes Rollenkonzept je Zuweisung), daher optional.
            "ALTER TABLE einsatz_zuweisung MODIFY COLUMN rolle_id INT NULL",
            "CREATE TABLE IF NOT EXISTS einstellung (
                schluessel VARCHAR(100) PRIMARY KEY,
                wert VARCHAR(255) NOT NULL,
                geaendert_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                geaendert_von INT NULL,
                FOREIGN KEY (geaendert_von) REFERENCES benutzer(id)
            )",
            "CREATE TABLE IF NOT EXISTS tagebucheintrag (
                id INT AUTO_INCREMENT PRIMARY KEY,
                einsatz_id INT NOT NULL,
                zeitstempel DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                ersteller_id INT NOT NULL,
                von VARCHAR(150),
                an VARCHAR(150),
                inhalt TEXT NOT NULL,
                bezug_eintrag_id INT,
                FOREIGN KEY (einsatz_id) REFERENCES einsatz(id),
                FOREIGN KEY (ersteller_id) REFERENCES benutzer(id),
                FOREIGN KEY (bezug_eintrag_id) REFERENCES tagebucheintrag(id)
            )",
            "CREATE TABLE IF NOT EXISTS tagebuch_flag (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(50) NOT NULL UNIQUE,
                aktiv BOOLEAN NOT NULL DEFAULT TRUE,
                reihenfolge INT NOT NULL DEFAULT 0,
                systemschluessel VARCHAR(30) NULL UNIQUE
            )",
            // Migration: Flags verwaltbar (deaktivieren, sortieren) und vom Programm
            // benötigte Flags über einen festen Schlüssel statt über den Namen finden.
            "ALTER TABLE tagebuch_flag ADD COLUMN aktiv BOOLEAN NOT NULL DEFAULT TRUE",
            "ALTER TABLE tagebuch_flag ADD COLUMN reihenfolge INT NOT NULL DEFAULT 0",
            "ALTER TABLE tagebuch_flag ADD COLUMN systemschluessel VARCHAR(30) NULL UNIQUE",
            "CREATE TABLE IF NOT EXISTS tagebucheintrag_flag (
                tagebucheintrag_id INT NOT NULL,
                flag_id INT NOT NULL,
                PRIMARY KEY (tagebucheintrag_id, flag_id),
                FOREIGN KEY (tagebucheintrag_id) REFERENCES tagebucheintrag(id),
                FOREIGN KEY (flag_id) REFERENCES tagebuch_flag(id)
            )",
            "CREATE TABLE IF NOT EXISTS fahrzeug_einheit (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kuerzel VARCHAR(50) NOT NULL UNIQUE,
                bezeichnung VARCHAR(150) NULL,
                aktiv BOOLEAN NOT NULL DEFAULT TRUE
            )",
            "CREATE TABLE IF NOT EXISTS fahrzeug_eigenschaft_definition (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(50) NOT NULL UNIQUE,
                typ VARCHAR(20) NOT NULL,
                einheit VARCHAR(20) NULL,
                reihenfolge INT NOT NULL DEFAULT 0
            )",
            // Migration: Maßeinheit für Zahl-Eigenschaften (z. B. "L", "Träger")
            "ALTER TABLE fahrzeug_eigenschaft_definition ADD COLUMN einheit VARCHAR(20) NULL",
            "CREATE TABLE IF NOT EXISTS einsatz_fahrzeug (
                id INT AUTO_INCREMENT PRIMARY KEY,
                einsatz_id INT NULL,
                fahrzeug_einheit_id INT NOT NULL,
                gesamtmannschaft INT NULL,
                anzahl_fahrzeuge INT NOT NULL DEFAULT 1,
                status VARCHAR(20) NOT NULL DEFAULT 'angerueckt',
                angerueckt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                abgerueckt_am DATETIME NULL,
                FOREIGN KEY (einsatz_id) REFERENCES einsatz(id),
                FOREIGN KEY (fahrzeug_einheit_id) REFERENCES fahrzeug_einheit(id)
            )",
            // Migration: Mannschaft/Ausstattung sind pro Zuweisung neu zu erfassen
            // (unterschiedliche Besatzung/Beladung je Einsatz), nicht fix am Fahrzeugtyp.
            "ALTER TABLE einsatz_fahrzeug ADD COLUMN gesamtmannschaft INT NULL",
            // Migration: Einheiten aus mehreren Fahrzeugen - bestehende Zuweisungen zählen als 1 Fahrzeug
            "ALTER TABLE einsatz_fahrzeug ADD COLUMN anzahl_fahrzeuge INT NOT NULL DEFAULT 1",
            "CREATE TABLE IF NOT EXISTS einsatz_fahrzeug_eigenschaft_wert (
                id INT AUTO_INCREMENT PRIMARY KEY,
                einsatz_fahrzeug_id INT NOT NULL,
                eigenschaft_id INT NOT NULL,
                wert VARCHAR(50) NULL,
                UNIQUE (einsatz_fahrzeug_id, eigenschaft_id),
                FOREIGN KEY (einsatz_fahrzeug_id) REFERENCES einsatz_fahrzeug(id),
                FOREIGN KEY (eigenschaft_id) REFERENCES fahrzeug_eigenschaft_definition(id)
            )",
            "CREATE TABLE IF NOT EXISTS einsatz_person (
                id INT AUTO_INCREMENT PRIMARY KEY,
                einsatz_id INT NOT NULL,
                person_id INT NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'angerueckt',
                angerueckt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                abgerueckt_am DATETIME NULL,
                FOREIGN KEY (einsatz_id) REFERENCES einsatz(id),
                FOREIGN KEY (person_id) REFERENCES person(id)
            )",
            // Migration für bereits bestehende tagebucheintrag-Tabellen (Neuinstallationen
            // haben von/an schon oben in der CREATE TABLE-Definition):
            "ALTER TABLE tagebucheintrag ADD COLUMN von VARCHAR(150) NULL",
            "ALTER TABLE tagebucheintrag ADD COLUMN an VARCHAR(150) NULL",
            "ALTER TABLE tagebucheintrag MODIFY kategorie VARCHAR(30) NULL",
            // Sachgebiets-Kürzel sind frei pflegbar (Einstellungen) - mehr Platz als die ursprünglichen 4 Zeichen
            "ALTER TABLE stabsfunktion MODIFY kuerzel VARCHAR(10) NOT NULL",
            // Geschützte Sachgebiete (S1-S6): Kürzel fix und nicht löschbar, das Programm verweist darauf
            "ALTER TABLE stabsfunktion ADD COLUMN geschuetzt BOOLEAN NOT NULL DEFAULT FALSE",
            "CREATE TABLE IF NOT EXISTS aufgabe (
                id INT AUTO_INCREMENT PRIMARY KEY,
                einsatz_id INT NOT NULL,
                ursprung_eintrag_id INT,
                beschreibung TEXT NOT NULL,
                stabsfunktion_id INT,
                prioritaet VARCHAR(20) NOT NULL DEFAULT 'normal',
                frist DATETIME,
                status VARCHAR(30) NOT NULL DEFAULT 'offen',
                erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                erledigt_am DATETIME,
                erledigt_von INT,
                erledigt_protokolliert_am DATETIME,
                FOREIGN KEY (einsatz_id) REFERENCES einsatz(id),
                FOREIGN KEY (ursprung_eintrag_id) REFERENCES tagebucheintrag(id),
                FOREIGN KEY (stabsfunktion_id) REFERENCES stabsfunktion(id),
                FOREIGN KEY (erledigt_von) REFERENCES benutzer(id)
            )",
            "CREATE TABLE IF NOT EXISTS aufgabe_statusverlauf (
                id INT AUTO_INCREMENT PRIMARY KEY,
                aufgabe_id INT NOT NULL,
                status VARCHAR(30) NOT NULL,
                zeitstempel DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                kommentar TEXT,
                geaendert_von INT,
                FOREIGN KEY (aufgabe_id) REFERENCES aufgabe(id),
                FOREIGN KEY (geaendert_von) REFERENCES benutzer(id)
            )",
            "CREATE INDEX idx_aufgabe_einsatz ON aufgabe(einsatz_id)",
            "CREATE INDEX idx_aufgabe_status ON aufgabe(status)",
            "CREATE INDEX idx_tagebuch_einsatz ON tagebucheintrag(einsatz_id)",
            "CREATE INDEX idx_zuweisung_einsatz ON einsatz_zuweisung(einsatz_id)",
            "CREATE INDEX idx_zuweisung_benutzer ON einsatz_zuweisung(benutzer_id)",
            // Hinweis: Kein DB-Trigger für erledigt_protokolliert_am mehr - viele
            // Shared-Hosting-Anbieter (u.a. world4you) erlauben Trigger nur mit
            // SUPER-Recht, das normale DB-Benutzer dort nicht haben. Die Spalte
            // erledigt_protokolliert_am wird stattdessen im PHP-Code gesetzt,
            // sobald eine Aufgabe als erledigt markiert wird.
            "CREATE OR REPLACE VIEW v_aufgaben_gesamt AS
                SELECT a.*, e.kuerzel AS einsatz_kuerzel, e.name AS einsatz_name, e.status AS einsatz_status
                FROM aufgabe a
                JOIN einsatz e ON e.id = a.einsatz_id",
        ];

        // Alten Trigger entfernen, falls er bei einem früheren Setup-Lauf
        // (vor diesem Fix) angelegt werden konnte - schlägt er fehl, ignorieren
        // wir das, da ohne SUPER-Recht ohnehin kein Trigger existiert.
        try {
            $pdo->exec("DROP TRIGGER IF EXISTS trg_aufgabe_erledigt");
        } catch (PDOException $e) {
            // bewusst ignoriert
        }

        foreach ($statements as $sql) {
            try {
                $pdo->exec($sql);
            } catch (PDOException $e) {
                // CREATE INDEX kennt kein "IF NOT EXISTS" in MySQL, und ALTER TABLE ADD COLUMN
                // ebenfalls nicht - beim erneuten Ausführen des Installers sind
                // "Duplicate key name" bzw. "Duplicate column name" daher normal.
                $msg = $e->getMessage();
                $harmlos = strpos($msg, 'Duplicate key name') !== false
                    || strpos($msg, 'Duplicate column name') !== false
                    || strpos($msg, 'Unknown column') !== false;
                if (!$harmlos) {
                    $schemaFehler[] = substr(trim($sql), 0, 50) . '... : ' . $msg;
                }
            }
        }

        // --- Migration: aufgabe_statusverlauf.geaendert_von verweist auf benutzer ---
        // Ältere Installationen hatten hier einen Fremdschlüssel auf person(id), obwohl
        // das Programm immer die Benutzer-ID speichert. Den alten Verweis entfernen und
        // durch einen auf benutzer(id) ersetzen. Daten werden dabei nicht verändert.
        try {
            $fkAbfrage = $pdo->prepare(
                "SELECT CONSTRAINT_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'aufgabe_statusverlauf'
                   AND COLUMN_NAME = 'geaendert_von' AND REFERENCED_TABLE_NAME IS NOT NULL"
            );
            $fkAbfrage->execute();
            $hatBenutzerFk = false;
            foreach ($fkAbfrage->fetchAll() as $fk) {
                if ($fk['REFERENCED_TABLE_NAME'] === 'person') {
                    $pdo->exec("ALTER TABLE aufgabe_statusverlauf DROP FOREIGN KEY `" . str_replace('`', '', $fk['CONSTRAINT_NAME']) . "`");
                } elseif ($fk['REFERENCED_TABLE_NAME'] === 'benutzer') {
                    $hatBenutzerFk = true;
                }
            }
            if (!$hatBenutzerFk) {
                // Nur setzen, wenn alle vorhandenen Werte gültige Benutzer sind - sonst Hinweis statt Fehler
                $ungueltig = (int) $pdo->query(
                    "SELECT COUNT(*) FROM aufgabe_statusverlauf v
                     LEFT JOIN benutzer b ON b.id = v.geaendert_von
                     WHERE v.geaendert_von IS NOT NULL AND b.id IS NULL"
                )->fetchColumn();
                if ($ungueltig === 0) {
                    $pdo->exec("ALTER TABLE aufgabe_statusverlauf ADD CONSTRAINT fk_statusverlauf_benutzer
                                FOREIGN KEY (geaendert_von) REFERENCES benutzer(id)");
                } else {
                    $schemaFehler[] = "Aufgabenverlauf: {$ungueltig} Einträge verweisen auf keinen gültigen Benutzer – Fremdschlüssel auf benutzer wurde nicht gesetzt (Daten bleiben unverändert).";
                }
            }
        } catch (PDOException $e) {
            $schemaFehler[] = 'Migration Aufgabenverlauf: ' . $e->getMessage();
        }

        // --- Stabsfunktionen (Sachgebiete) ---
        // Standard-Sachgebiete nur bei leerer Tabelle (Neuinstallation). Danach pflegen
        // Admin/Chef des Stabes die Liste unter "Sachgebiete" (Einstellungen) - sonst
        // kämen gelöschte oder umbenannte Sachgebiete bei jedem Setup-Lauf zurück.
        $stabsfunktionenSeed = [
            ['S1', 'Sachgebiet 1 Personal'],
            ['S2', 'Sachgebiet 2 Lage'],
            ['S3', 'Sachgebiet 3 Einsatz'],
            ['S4', 'Sachgebiet 4 Versorgung'],
            ['S5', 'Sachgebiet 5 Öffentlichkeitsarbeit'],
            ['S6', 'Sachgebiet 6 Kommunikation'],
            ['VO', 'Verbindungsoffizier'],
            ['BAZ', 'Bereichsalarmzentrale'],
            ['MSSt', 'Meldesammelstelle'],
        ];
        try {
            if ((int) $pdo->query("SELECT COUNT(*) FROM stabsfunktion")->fetchColumn() === 0) {
                foreach ($stabsfunktionenSeed as [$kuerzel, $bezeichnung]) {
                    $pdo->prepare("INSERT IGNORE INTO stabsfunktion (kuerzel, bezeichnung) VALUES (?, ?)")
                        ->execute([$kuerzel, $bezeichnung]);
                }
            }
            // S1-S6 müssen immer existieren und sind geschützt (auch bei bestehenden Installationen).
            // Eine vorhandene, geänderte Bezeichnung bleibt unangetastet.
            foreach ($stabsfunktionenSeed as [$kuerzel, $bezeichnung]) {
                if (preg_match('/^S[1-6]$/', $kuerzel)) {
                    $pdo->prepare("INSERT IGNORE INTO stabsfunktion (kuerzel, bezeichnung) VALUES (?, ?)")
                        ->execute([$kuerzel, $bezeichnung]);
                    $pdo->prepare("UPDATE stabsfunktion SET geschuetzt = TRUE WHERE kuerzel = ?")
                        ->execute([$kuerzel]);
                }
            }
        } catch (PDOException $e) {
            $schemaFehler[] = 'Stabsfunktionen: ' . $e->getMessage();
        }

        // --- Grundeinstellungen anlegen, falls noch nicht vorhanden --------------
        try {
            $pdo->prepare("INSERT IGNORE INTO einstellung (schluessel, wert) VALUES ('alle_einsaetze_gesperrt', '0')")
                ->execute();
        } catch (PDOException $e) {
            $schemaFehler[] = "Einstellung alle_einsaetze_gesperrt: " . $e->getMessage();
        }

        // --- Tagebuch-Flags --------------------------------------------------------
        // Standard-Flags nur bei leerer Tabelle (Neuinstallation). Danach pflegt der
        // Admin die Flags unter "Flags verwalten" - sonst kämen gelöschte Flags bei
        // jedem Setup-Lauf zurück.
        // [Name, Systemschlüssel] - Flags mit Systemschlüssel setzt das Programm selbst.
        $flagsSeed = [
            ['Presse', null],
            ['Schaden - Objekt', null],
            ['Schaden - Fahrzeug', null],
            ['Schaden - Person', null],
            ['Lage', null],
            ['Personal', 'personal'],
        ];
        try {
            $flagsVorhanden = (int) $pdo->query("SELECT COUNT(*) FROM tagebuch_flag")->fetchColumn() > 0;
            if (!$flagsVorhanden) {
                foreach ($flagsSeed as $i => [$flagName, $schluessel]) {
                    $pdo->prepare("INSERT IGNORE INTO tagebuch_flag (name, reihenfolge, systemschluessel) VALUES (?, ?, ?)")
                        ->execute([$flagName, $i + 1, $schluessel]);
                }
            } else {
                // Bestehende Installation: Systemschlüssel für "Personal" nachtragen, falls noch keiner vergeben ist
                if (!$pdo->query("SELECT COUNT(*) FROM tagebuch_flag WHERE systemschluessel = 'personal'")->fetchColumn()) {
                    $pdo->prepare("UPDATE tagebuch_flag SET systemschluessel = 'personal' WHERE name = 'Personal'")->execute();
                }
                // Reihenfolge einmalig alphabetisch vorbelegen, solange noch keine vergeben ist
                if (!$pdo->query("SELECT COUNT(*) FROM tagebuch_flag WHERE reihenfolge <> 0")->fetchColumn()) {
                    $ids = $pdo->query("SELECT id FROM tagebuch_flag ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
                    $stmtR = $pdo->prepare("UPDATE tagebuch_flag SET reihenfolge = ? WHERE id = ?");
                    foreach ($ids as $i => $id) {
                        $stmtR->execute([$i + 1, $id]);
                    }
                }
            }
        } catch (PDOException $e) {
            $schemaFehler[] = 'Tagebuch-Flags: ' . $e->getMessage();
        }

        // --- Fahrzeug-Eigenschaften (erweiterbar) ---------------------------------
        // Standard-Eigenschaften nur bei leerer Tabelle (Neuinstallation) anlegen.
        // Bei bestehenden Installationen pflegt der Admin die Liste selbst - sonst
        // entstehen Doppelungen, wenn eine Eigenschaft dort anders heißt
        // (z. B. "Schaummittel" statt "Schaum") oder bewusst gelöscht wurde.
        $fahrzeugEigenschaftenSeed = [
            ['ATS', 'zahl', 'Träger', 1],
            ['Starke Pumpe', 'ja_nein', null, 2],
            ['Wasserwerfer', 'ja_nein', null, 3],
            ['hydr. Rettungssatz', 'ja_nein', null, 4],
            ['Wasser', 'zahl', 'L', 5],
            ['Schaum', 'zahl', 'L', 6],
        ];
        $eigenschaftenVorhanden = false;
        try {
            $eigenschaftenVorhanden = (int) $pdo->query("SELECT COUNT(*) FROM fahrzeug_eigenschaft_definition")->fetchColumn() > 0;
        } catch (PDOException $e) {
            $schemaFehler[] = 'Fahrzeug-Eigenschaften prüfen: ' . $e->getMessage();
        }
        foreach ($fahrzeugEigenschaftenSeed as [$name, $typ, $einheit, $reihenfolge]) {
            try {
                if (!$eigenschaftenVorhanden) {
                    $pdo->prepare(
                        "INSERT IGNORE INTO fahrzeug_eigenschaft_definition (name, typ, einheit, reihenfolge) VALUES (?, ?, ?, ?)"
                    )->execute([$name, $typ, $einheit, $reihenfolge]);
                }
                // Bestehende Eigenschaften gleichen Namens ohne Einheit nachträglich ergänzen
                if ($einheit !== null) {
                    $pdo->prepare(
                        "UPDATE fahrzeug_eigenschaft_definition SET einheit = ?
                         WHERE name = ? AND typ = 'zahl' AND (einheit IS NULL OR einheit = '')"
                    )->execute([$einheit, $name]);
                }
            } catch (PDOException $e) {
                $schemaFehler[] = "Fahrzeug-Eigenschaft {$name}: " . $e->getMessage();
            }
        }

        // --- Admin-Rolle, Person und Benutzer anlegen -----------------------
        try {
            $stmt = $pdo->prepare("SELECT id FROM rolle WHERE name = 'Admin'");
            $stmt->execute();
            $rolle = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$rolle) {
                $pdo->prepare(
                    "INSERT INTO rolle (name, beschreibung, globaler_zugriff, zugriff_archiv)
                     VALUES ('Admin', 'Systemverwaltung, voller Zugriff', 1, 1)"
                )->execute();
                $rolleId = (int) $pdo->lastInsertId();
            } else {
                $rolleId = (int) $rolle['id'];
            }

            // Weitere Standardrolle: Chef des Stabes (nur zugewiesene Einsätze, kein Archiv-Zugriff)
            $stmt = $pdo->prepare("SELECT id FROM rolle WHERE name = 'Chef des Stabes'");
            $stmt->execute();
            if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
                $pdo->prepare(
                    "INSERT INTO rolle (name, beschreibung, globaler_zugriff, zugriff_archiv)
                     VALUES ('Chef des Stabes', 'Leitet den Stab im zugewiesenen Einsatz', 0, 0)"
                )->execute();
            }

            // Standardrolle für die meisten Benutzer: nur zugewiesene Einsätze, kein Archiv-Zugriff
            $stmt = $pdo->prepare("SELECT id FROM rolle WHERE name = 'Benutzer'");
            $stmt->execute();
            if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
                $pdo->prepare(
                    "INSERT INTO rolle (name, beschreibung, globaler_zugriff, zugriff_archiv)
                     VALUES ('Benutzer', 'Standardrolle - Zugriff nur auf zugewiesene Einsätze', 0, 0)"
                )->execute();
            }

            $stmt = $pdo->prepare("SELECT id FROM benutzer WHERE benutzername = ?");
            $stmt->execute([$adminBenutzername]);
            $bestehenderBenutzer = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($bestehenderBenutzer) {
                $schemaFehler[] = "Benutzer '{$adminBenutzername}' existiert bereits – Admin-Anlage übersprungen.";
            } else {
                $pdo->prepare("INSERT INTO person (name) VALUES (?)")->execute([$adminName]);
                $personId = (int) $pdo->lastInsertId();

                $hash = password_hash($adminPasswort, PASSWORD_DEFAULT);
                $pdo->prepare(
                    "INSERT INTO benutzer (person_id, benutzername, passwort_hash, aktiv)
                     VALUES (?, ?, ?, 1)"
                )->execute([$personId, $adminBenutzername, $hash]);
                $benutzerId = (int) $pdo->lastInsertId();

                $pdo->prepare("INSERT INTO benutzer_rolle (benutzer_id, rolle_id) VALUES (?, ?)")
                    ->execute([$benutzerId, $rolleId]);
            }
        } catch (PDOException $e) {
            $schemaFehler[] = 'Admin-Benutzer anlegen fehlgeschlagen: ' . $e->getMessage();
        }

        // --- config.php schreiben -------------------------------------------
        if (empty($fehler)) {
            $configInhalt = "<?php\n"
                . "// config.php - automatisch von setup.php erzeugt\n\n"
                . "define('DB_HOST', " . var_export($dbHost, true) . ");\n"
                . "define('DB_NAME', " . var_export($dbName, true) . ");\n"
                . "define('DB_USER', " . var_export($dbUser, true) . ");\n"
                . "define('DB_PASS', " . var_export($dbPass, true) . ");\n"
                . "define('ORG_NAME', " . var_export($orgName, true) . ");\n";

            if (@file_put_contents(__DIR__ . '/config.php', $configInhalt) === false) {
                $fehler[] = 'config.php konnte nicht geschrieben werden – bitte Schreibrechte im Ordner prüfen und ggf. manuell eintragen.';
            } else {
                $erfolg = true;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Installation – Einsatztagebuch</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div style="max-width:520px; margin:40px auto; padding:0 16px;">
    <h1 style="color:#b6242a;">Einsatztagebuch – Installation</h1>

    <?php if ($abschlussErledigt): ?>
        <div class="card-full">
            <p style="color:#1fa855; font-weight:600;"><?= htmlspecialchars($abschlussMeldung) ?></p>
            <p>Jetzt mit dem Admin-Benutzer unter <a href="index.php">index.php</a> einloggen.</p>
        </div>
    <?php elseif ($erfolg): ?>
        <div class="card-full">
            <?php if (!$istAbschluss): ?>
                <p style="color:#1fa855; font-weight:600;">Installation abgeschlossen.</p>
            <?php endif; ?>
            <?php if (!empty($schemaFehler)): ?>
                <p class="sub">Hinweise:</p>
                <ul class="sub">
                    <?php foreach ($schemaFehler as $s): ?>
                        <li><?= htmlspecialchars($s) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($abschlussFehler): ?>
                <p class="error"><?= htmlspecialchars($abschlussFehler) ?></p>
            <?php endif; ?>

            <h2>Installation absichern</h2>
            <p>
                Solange <code>setup.php</code> erreichbar ist, kann jeder die Installation erneut
                aufrufen und die Datenbank-Zugangsdaten auslesen. Die Datei muss daher jetzt
                gelöscht oder gesperrt werden.
            </p>
            <form method="post">
                <input type="hidden" name="aktion" value="abschluss">
                <label style="display:block; margin-bottom:8px;">
                    <input type="radio" name="abschluss_art" value="loeschen" checked>
                    <strong>setup.php löschen</strong> (empfohlen) – für spätere Updates muss die Datei
                    erneut hochgeladen werden.
                </label>
                <label style="display:block; margin-bottom:16px;">
                    <input type="radio" name="abschluss_art" value="sperren">
                    <strong>setup.php per .htaccess sperren</strong> – für spätere Updates muss die Sperre
                    in der <code>.htaccess</code> vorübergehend wieder entfernt werden.
                </label>
                <label style="display:block; margin-bottom:20px;">
                    <input type="checkbox" name="hinweis_gelesen" value="1" required>
                    Ich habe den Hinweis gelesen.
                </label>
                <button type="submit" style="width:100%; padding:12px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
                    Installation abschließen
                </button>
            </form>
            <p class="sub" style="margin-top:20px;">
                Falls das automatische Sperren nicht funktioniert, die Datei per FTP löschen oder in der
                <code>.htaccess</code> diese Regel verwenden:<br>
                <code>&lt;FilesMatch "^(config|db|config_save|setup)\.php$"&gt;<br>
                &nbsp;&nbsp;Require all denied<br>
                &lt;/FilesMatch&gt;</code>
            </p>
        </div>
    <?php else: ?>

        <?php if (!empty($fehler)): ?>
            <div class="card-full">
                <?php foreach ($fehler as $f): ?>
                    <p class="error"><?= htmlspecialchars($f) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="card-full">
            <p class="sub">
                Diese Seite legt beim ersten Start alle Tabellen an, schreibt die
                Zugangsdaten in <code>config.php</code> und erstellt den ersten
                Admin-Benutzer. Danach die Datei wieder sperren oder löschen.
            </p>
            <form method="post">
                <h2>Datenbank-Zugang</h2>
                <input type="text" name="db_host" placeholder="DB-Server (Host)" required
                       value="<?= htmlspecialchars($_POST['db_host'] ?? $vorhandeneConfig['db_host'] ?? '') ?>"
                       style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
                <input type="text" name="db_name" placeholder="Datenbankname" required
                       value="<?= htmlspecialchars($_POST['db_name'] ?? $vorhandeneConfig['db_name'] ?? '') ?>"
                       style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
                <input type="text" name="db_user" placeholder="Datenbank-Benutzer" required
                       value="<?= htmlspecialchars($_POST['db_user'] ?? $vorhandeneConfig['db_user'] ?? '') ?>"
                       style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
                <input type="password" name="db_pass" placeholder="Datenbank-Passwort"
                       value="<?= htmlspecialchars($_POST['db_pass'] ?? $vorhandeneConfig['db_pass'] ?? '') ?>"
                       style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
                <?php if (!empty($vorhandeneConfig)): ?>
                    <p class="sub" style="margin-top:-6px; margin-bottom:20px;">Zugangsdaten aus bestehender config.php vorbefüllt.</p>
                <?php else: ?>
                    <div style="margin-bottom:20px;"></div>
                <?php endif; ?>

                <h2>Organisation</h2>
                <input type="text" name="org_name" placeholder="Name der Organisation (optional)"
                       value="<?= htmlspecialchars($_POST['org_name'] ?? $vorhandeneConfig['org_name'] ?? '') ?>"
                       style="width:100%; padding:10px; margin-bottom:20px; border:1px solid #ccc; border-radius:4px;">

                <h2>Erster Admin-Benutzer</h2>
                <input type="text" name="admin_name" placeholder="Name" required
                       value="<?= htmlspecialchars($_POST['admin_name'] ?? '') ?>"
                       style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
                <input type="text" name="admin_benutzername" placeholder="Benutzername" required
                       value="<?= htmlspecialchars($_POST['admin_benutzername'] ?? '') ?>"
                       style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
                <input type="password" name="admin_passwort" placeholder="Passwort (mind. 5 Zeichen)" required
                       style="width:100%; padding:10px; margin-bottom:20px; border:1px solid #ccc; border-radius:4px;">

                <button type="submit" style="width:100%; padding:12px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
                    Installieren
                </button>
            </form>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
