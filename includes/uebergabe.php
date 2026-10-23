<?php
// includes/uebergabe.php
// Datenübergabe: Einsätze (samt Tagebuch, Aufgaben, Einheiten, Personal) als JSON-Datei
// exportieren und auf einem anderen Server importieren.
//
// Verweise werden nicht als Datenbank-IDs übergeben (die sind auf jedem Server anders),
// sondern über natürliche Schlüssel: Benutzername, Kürzel, Name. Beim Import werden die
// IDs neu vergeben und Bezüge (z. B. Aufgabe -> Tagebucheintrag) umgehängt.

const UEBERGABE_FORMAT  = 'etb-uebergabe';
const UEBERGABE_VERSION = 1;

/** Führt eine Abfrage aus und liefert alle Zeilen. */
function ueQuery(PDO $pdo, string $sql, array $params = []): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Gibt es die Spalten einsatz.uebertragen_am/-art? Sie kommen aus setup.php; auf einem Server, auf dem
 * setup.php nach einem Update noch nicht lief, fehlen sie - dann läuft alles ohne diese Anzeige weiter.
 */
function einsatzHatUebertragungsSpalten(PDO $pdo): bool {
    static $vorhanden = null;
    if ($vorhanden === null) {
        $vorhanden = !empty(ueQuery($pdo, "SHOW COLUMNS FROM einsatz LIKE 'uebertragen_am'"));
    }
    return $vorhanden;
}

/** Vermerkt am Einsatz, dass er jetzt exportiert bzw. importiert wurde. */
function einsatzMarkiereUebertragen(PDO $pdo, int $einsatzId, string $art): void {
    if (!einsatzHatUebertragungsSpalten($pdo)) {
        return;
    }
    $pdo->prepare("UPDATE einsatz SET uebertragen_am = NOW(), uebertragen_art = ? WHERE id = ?")->execute([$art, $einsatzId]);
}

/** "06.10.2026 10:28 (Export)" für die Anzeige, oder null wenn nie übertragen. */
function einsatzUebertragenText(?string $am, ?string $art): ?string {
    if ($am === null || $am === '' || ($zeit = strtotime($am)) === false) {
        return null;
    }
    return date('d.m.Y H:i', $zeit) . ($art === 'import' ? ' (importiert)' : ($art === 'export' ? ' (exportiert)' : ''));
}

/** Leere Strings als NULL (für optionale Datums-/Textspalten). */
function ueNull($wert): ?string {
    if ($wert === null) {
        return null;
    }
    $wert = (string) $wert;
    return $wert === '' ? null : $wert;
}

// ---------------------------------------------------------------------------
// Export
// ---------------------------------------------------------------------------

/**
 * Baut die Übergabe-Daten für die angegebenen Einsätze (inkl. Bereitstellungsräume).
 * Die Einsatz-/Eintrags-IDs im Export ("ref") dienen nur dazu, Bezüge innerhalb der Datei
 * zu erhalten; sie haben auf dem Zielserver keine Bedeutung.
 */
function uebergabeExportiere(PDO $pdo, array $einsatzIds): array {
    $benutzerNamen   = [];
    $stabsfunktionen = [];

    $benutzerName = function (?int $id) use ($pdo, &$benutzerNamen): ?string {
        if (!$id) {
            return null;
        }
        $zeile = ueQuery($pdo, "SELECT benutzername FROM benutzer WHERE id = ?", [$id])[0] ?? null;
        if ($zeile === null) {
            return null;
        }
        $benutzerNamen[(string) $zeile['benutzername']] = true;
        return (string) $zeile['benutzername'];
    };
    $personName = function (?int $id) use ($pdo): ?string {
        if (!$id) {
            return null;
        }
        return ueQuery($pdo, "SELECT name FROM person WHERE id = ?", [$id])[0]['name'] ?? null;
    };

    $einsaetze = [];
    foreach ($einsatzIds as $einsatzId) {
        $e = ueQuery($pdo, "SELECT * FROM einsatz WHERE id = ?", [(int) $einsatzId])[0] ?? null;
        if (!$e) {
            continue;
        }
        $id = (int) $e['id'];

        // Tagebuch (mit Flags und Bezügen zwischen Einträgen)
        $flagsJeEintrag = [];
        foreach (ueQuery(
            $pdo,
            "SELECT tf.tagebucheintrag_id, f.name
             FROM tagebucheintrag_flag tf
             JOIN tagebuch_flag f ON f.id = tf.flag_id
             JOIN tagebucheintrag te ON te.id = tf.tagebucheintrag_id
             WHERE te.einsatz_id = ?
             ORDER BY f.name",
            [$id]
        ) as $z) {
            $flagsJeEintrag[(int) $z['tagebucheintrag_id']][] = $z['name'];
        }
        $tagebuch = [];
        foreach (ueQuery($pdo, "SELECT * FROM tagebucheintrag WHERE einsatz_id = ? ORDER BY id", [$id]) as $t) {
            $tagebuch[] = [
                'ref'         => (int) $t['id'],
                'zeitstempel' => $t['zeitstempel'],
                'ersteller'   => $benutzerName((int) $t['ersteller_id']),
                'von'         => $t['von'],
                'an'          => $t['an'],
                'inhalt'      => $t['inhalt'],
                'bezug_ref'   => $t['bezug_eintrag_id'] !== null ? (int) $t['bezug_eintrag_id'] : null,
                'flags'       => $flagsJeEintrag[(int) $t['id']] ?? [],
            ];
        }

        // Aufgaben (mit Statusverlauf)
        $aufgaben = [];
        foreach (ueQuery(
            $pdo,
            "SELECT a.*, sf.kuerzel AS sf_kuerzel, sf.bezeichnung AS sf_bezeichnung
             FROM aufgabe a
             LEFT JOIN stabsfunktion sf ON sf.id = a.stabsfunktion_id
             WHERE a.einsatz_id = ?
             ORDER BY a.id",
            [$id]
        ) as $a) {
            if ($a['sf_kuerzel'] !== null) {
                $stabsfunktionen[$a['sf_kuerzel']] = $a['sf_bezeichnung'];
            }
            $verlauf = [];
            foreach (ueQuery($pdo, "SELECT * FROM aufgabe_statusverlauf WHERE aufgabe_id = ? ORDER BY id", [(int) $a['id']]) as $v) {
                $verlauf[] = [
                    'status'       => $v['status'],
                    'zeitstempel'  => $v['zeitstempel'],
                    'kommentar'    => $v['kommentar'],
                    // Seit der Schema-Anpassung verweist geaendert_von auf benutzer (nicht mehr auf person)
                    'geaendert_von' => $benutzerName($v['geaendert_von'] !== null ? (int) $v['geaendert_von'] : null),
                ];
            }
            $aufgaben[] = [
                'ursprung_ref'  => $a['ursprung_eintrag_id'] !== null ? (int) $a['ursprung_eintrag_id'] : null,
                'beschreibung'  => $a['beschreibung'],
                'stabsfunktion' => $a['sf_kuerzel'],
                'prioritaet'    => $a['prioritaet'],
                'frist'         => $a['frist'],
                'status'        => $a['status'],
                'erstellt_am'   => $a['erstellt_am'],
                'erledigt_am'   => $a['erledigt_am'],
                'erledigt_von'  => $benutzerName($a['erledigt_von'] !== null ? (int) $a['erledigt_von'] : null),
                'erledigt_protokolliert_am' => $a['erledigt_protokolliert_am'],
                'verlauf'       => $verlauf,
            ];
        }

        // Einheiten (mit Mannschaft und Eigenschaftswerten dieser Zuweisung)
        $fahrzeuge = [];
        foreach (ueQuery(
            $pdo,
            "SELECT ef.*, fe.kuerzel, fe.bezeichnung, fe.aktiv
             FROM einsatz_fahrzeug ef
             JOIN fahrzeug_einheit fe ON fe.id = ef.fahrzeug_einheit_id
             WHERE ef.einsatz_id = ?
             ORDER BY ef.id",
            [$id]
        ) as $f) {
            $werte = [];
            foreach (ueQuery(
                $pdo,
                "SELECT w.wert, d.*
                 FROM einsatz_fahrzeug_eigenschaft_wert w
                 JOIN fahrzeug_eigenschaft_definition d ON d.id = w.eigenschaft_id
                 WHERE w.einsatz_fahrzeug_id = ?
                 ORDER BY d.reihenfolge, d.name",
                [(int) $f['id']]
            ) as $w) {
                $werte[] = [
                    'eigenschaft' => $w['name'],
                    'typ'         => $w['typ'],
                    'einheit'     => $w['einheit'] ?? null,
                    'wert'        => $w['wert'],
                ];
            }
            $fahrzeuge[] = [
                'einheit'            => $f['kuerzel'],
                'einheit_bezeichnung' => $f['bezeichnung'],
                'einheit_aktiv'      => (int) $f['aktiv'],
                'gesamtmannschaft'   => $f['gesamtmannschaft'] !== null ? (int) $f['gesamtmannschaft'] : null,
                'anzahl_fahrzeuge'   => (int) ($f['anzahl_fahrzeuge'] ?? 1),
                'status'             => $f['status'],
                'angerueckt_am'      => $f['angerueckt_am'],
                'abgerueckt_am'      => $f['abgerueckt_am'],
                'werte'              => $werte,
            ];
        }

        // Personal
        $personen = [];
        foreach (ueQuery(
            $pdo,
            "SELECT ep.status, ep.angerueckt_am, ep.abgerueckt_am, p.name, p.rolle
             FROM einsatz_person ep
             JOIN person p ON p.id = ep.person_id
             WHERE ep.einsatz_id = ?
             ORDER BY ep.id",
            [$id]
        ) as $p) {
            $personen[] = [
                'name'          => $p['name'],
                'rolle'         => $p['rolle'],
                'status'        => $p['status'],
                'angerueckt_am' => $p['angerueckt_am'],
                'abgerueckt_am' => $p['abgerueckt_am'],
            ];
        }

        // Einzelzuweisungen von Benutzern (Zugriff auf gesperrte Einsätze)
        $zuweisungen = [];
        foreach (ueQuery(
            $pdo,
            "SELECT b.id FROM einsatz_zuweisung z JOIN benutzer b ON b.id = z.benutzer_id WHERE z.einsatz_id = ? ORDER BY z.id",
            [$id]
        ) as $z) {
            $name = $benutzerName((int) $z['id']);
            if ($name !== null) {
                $zuweisungen[] = $name;
            }
        }

        $einsaetze[] = [
            'ref'      => $id,
            'name'     => $e['name'],
            'kuerzel'  => $e['kuerzel'],
            'ort'      => $e['ort'],
            'breitengrad' => $e['breitengrad'],
            'laengengrad' => $e['laengengrad'],
            'beginn'   => $e['beginn'],
            'ende'     => $e['ende'],
            'status'   => $e['status'],
            'archiviert_am'  => $e['archiviert_am'],
            'archiviert_von' => $personName($e['archiviert_von'] !== null ? (int) $e['archiviert_von'] : null),
            'ist_bereitstellungsraum' => (int) $e['ist_bereitstellungsraum'],
            'gesperrt' => (int) $e['gesperrt'],
            'tagebuch'    => $tagebuch,
            'aufgaben'    => $aufgaben,
            'fahrzeuge'   => $fahrzeuge,
            'personen'    => $personen,
            'zuweisungen' => $zuweisungen,
        ];
    }

    // Benutzer-Block: nur die, auf die sich der Export bezieht (ohne Passwort-Hash)
    $benutzer = [];
    foreach (array_keys($benutzerNamen) as $name) {
        $b = ueQuery(
            $pdo,
            "SELECT b.id, b.benutzername, b.person_id, p.name
             FROM benutzer b LEFT JOIN person p ON p.id = b.person_id
             WHERE b.benutzername = ?",
            [(string) $name]
        )[0] ?? null;
        if (!$b) {
            continue;
        }
        $rollen = array_column(ueQuery(
            $pdo,
            "SELECT r.name FROM rolle r JOIN benutzer_rolle br ON br.rolle_id = r.id WHERE br.benutzer_id = ? ORDER BY r.name",
            [(int) $b['id']]
        ), 'name');
        $sf = [];
        if ($b['person_id'] !== null) {
            foreach (ueQuery(
                $pdo,
                "SELECT sf.kuerzel, sf.bezeichnung
                 FROM person_stabsfunktion ps JOIN stabsfunktion sf ON sf.id = ps.stabsfunktion_id
                 WHERE ps.person_id = ? ORDER BY sf.kuerzel",
                [(int) $b['person_id']]
            ) as $s) {
                $sf[] = $s['kuerzel'];
                $stabsfunktionen[$s['kuerzel']] = $s['bezeichnung'];
            }
        }
        $benutzer[] = [
            'benutzername'    => $b['benutzername'],
            'name'            => $b['name'],
            'rollen'          => $rollen,
            'stabsfunktionen' => $sf,
        ];
    }

    $sfListe = [];
    foreach ($stabsfunktionen as $kuerzel => $bezeichnung) {
        $sfListe[] = ['kuerzel' => (string) $kuerzel, 'bezeichnung' => $bezeichnung];
    }

    return [
        'format'          => UEBERGABE_FORMAT,
        'version'         => UEBERGABE_VERSION,
        'exportiert_am'   => date('Y-m-d H:i:s'),
        'exportiert_von'  => $_SESSION['benutzername'] ?? null,
        'organisation'    => defined('ORG_NAME') ? ORG_NAME : '',
        'einsaetze'       => $einsaetze,
        'benutzer'        => $benutzer,
        'stabsfunktionen' => $sfListe,
    ];
}

// ---------------------------------------------------------------------------
// Import
// ---------------------------------------------------------------------------

/** Liest und prüft eine Übergabedatei. Wirft RuntimeException mit verständlicher Meldung. */
function uebergabeLese(string $json): array {
    try {
        $daten = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new RuntimeException('Die Datei ist keine gültige JSON-Datei.');
    }
    if (!is_array($daten) || ($daten['format'] ?? '') !== UEBERGABE_FORMAT) {
        throw new RuntimeException('Die Datei ist keine Übergabedatei des Einsatztagebuchs.');
    }
    if ((int) ($daten['version'] ?? 0) !== UEBERGABE_VERSION) {
        throw new RuntimeException('Nicht unterstützte Version der Übergabedatei (' . (int) ($daten['version'] ?? 0) . ').');
    }
    if (!isset($daten['einsaetze']) || !is_array($daten['einsaetze'])) {
        throw new RuntimeException('Die Übergabedatei enthält keine Einsätze.');
    }
    foreach ($daten['einsaetze'] as $i => $e) {
        if (!is_array($e) || trim((string) ($e['kuerzel'] ?? '')) === '' || trim((string) ($e['name'] ?? '')) === ''
            || trim((string) ($e['beginn'] ?? '')) === '') {
            throw new RuntimeException('Die Übergabedatei enthält einen unvollständigen Einsatz (Kürzel, Name und Beginn sind Pflicht).');
        }
        // Interne Kennung für die Auswahl im Formular: Position in der Datei
        $daten['einsaetze'][$i]['ref'] = $i;
        foreach (['tagebuch', 'aufgaben', 'fahrzeuge', 'personen', 'zuweisungen'] as $teil) {
            if (!isset($e[$teil]) || !is_array($e[$teil])) {
                $daten['einsaetze'][$i][$teil] = [];
            }
        }
    }
    return $daten;
}

/** Für die Vorschau: je Einsatz der Datei, ob es ihn lokal schon gibt (mit Mengen). */
function uebergabeVorschau(PDO $pdo, array $daten): array {
    $zeilen = [];
    foreach ($daten['einsaetze'] as $e) {
        $lokal = ueQuery($pdo, "SELECT id, name, status FROM einsatz WHERE kuerzel = ?", [(string) $e['kuerzel']])[0] ?? null;
        $lokalMengen = null;
        if ($lokal) {
            $lid = (int) $lokal['id'];
            $lokalMengen = [
                'tagebuch'  => (int) ueQuery($pdo, "SELECT COUNT(*) AS n FROM tagebucheintrag WHERE einsatz_id = ?", [$lid])[0]['n'],
                'aufgaben'  => (int) ueQuery($pdo, "SELECT COUNT(*) AS n FROM aufgabe WHERE einsatz_id = ?", [$lid])[0]['n'],
                'fahrzeuge' => (int) ueQuery($pdo, "SELECT COUNT(*) AS n FROM einsatz_fahrzeug WHERE einsatz_id = ?", [$lid])[0]['n'],
            ];
        }
        $zeilen[] = [
            'ref'         => (int) $e['ref'],
            'einsatz'     => $e,
            'lokal'       => $lokal,
            'lokalMengen' => $lokalMengen,
            'mengen'      => [
                'tagebuch'  => count($e['tagebuch']),
                'aufgaben'  => count($e['aufgaben']),
                'fahrzeuge' => count($e['fahrzeuge']),
                'personen'  => count($e['personen']),
            ],
        ];
    }
    return $zeilen;
}

/** Löscht einen Einsatz samt aller zugehörigen Daten (für "ersetzen"). */
function uebergabeLoescheEinsatz(PDO $pdo, int $einsatzId): void {
    $schritte = [
        "DELETE v FROM aufgabe_statusverlauf v JOIN aufgabe a ON a.id = v.aufgabe_id WHERE a.einsatz_id = ?",
        "DELETE FROM aufgabe WHERE einsatz_id = ?",
        "DELETE tf FROM tagebucheintrag_flag tf JOIN tagebucheintrag te ON te.id = tf.tagebucheintrag_id WHERE te.einsatz_id = ?",
        "UPDATE tagebucheintrag SET bezug_eintrag_id = NULL WHERE einsatz_id = ?",
        "DELETE FROM tagebucheintrag WHERE einsatz_id = ?",
        "DELETE w FROM einsatz_fahrzeug_eigenschaft_wert w JOIN einsatz_fahrzeug ef ON ef.id = w.einsatz_fahrzeug_id WHERE ef.einsatz_id = ?",
        "DELETE FROM einsatz_fahrzeug WHERE einsatz_id = ?",
        "DELETE FROM einsatz_person WHERE einsatz_id = ?",
        "DELETE FROM einsatz_zuweisung WHERE einsatz_id = ?",
        "DELETE FROM einsatz WHERE id = ?",
    ];
    foreach ($schritte as $sql) {
        $pdo->prepare($sql)->execute([$einsatzId]);
    }
}

/**
 * Importiert die ausgewählten Einsätze in einer einzigen Transaktion (alles oder nichts).
 *
 * @param array $aktionen  ref => 'neu' (nur anlegen, überspringen falls vorhanden) | 'ersetzen'
 * @return array Bericht: einsaetze (Zeilen), neu (angelegte Stammdaten/Benutzer), warnungen
 */
function uebergabeImportiere(PDO $pdo, array $daten, array $aktionen, int $importBenutzerId, string $importName): array {
    $bericht = ['einsaetze' => [], 'neu' => [], 'warnungen' => []];

    $benutzerMeta = [];
    foreach (($daten['benutzer'] ?? []) as $b) {
        if (is_array($b) && isset($b['benutzername'])) {
            $benutzerMeta[(string) $b['benutzername']] = $b;
        }
    }
    $sfBezeichnung = [];
    foreach (($daten['stabsfunktionen'] ?? []) as $s) {
        if (is_array($s) && isset($s['kuerzel'])) {
            $sfBezeichnung[(string) $s['kuerzel']] = (string) ($s['bezeichnung'] ?? $s['kuerzel']);
        }
    }

    $hatEinheitSpalte = !empty(ueQuery($pdo, "SHOW COLUMNS FROM fahrzeug_eigenschaft_definition LIKE 'einheit'"));

    $cache = ['benutzer' => [], 'person' => [], 'flag' => [], 'sf' => [], 'einheit' => [], 'eigenschaft' => []];

    $stabsfunktionId = function (?string $kuerzel) use ($pdo, &$cache, &$bericht, $sfBezeichnung): ?int {
        if ($kuerzel === null || $kuerzel === '') {
            return null;
        }
        if (array_key_exists($kuerzel, $cache['sf'])) {
            return $cache['sf'][$kuerzel];
        }
        $id = ueQuery($pdo, "SELECT id FROM stabsfunktion WHERE kuerzel = ?", [$kuerzel])[0]['id'] ?? null;
        if ($id === null) {
            if (mb_strlen($kuerzel) > 10) {
                $bericht['warnungen'][] = "Sachgebiet „{$kuerzel}“ ist zu lang und wurde nicht angelegt (Aufgaben ohne Sachgebiet importiert).";
                return $cache['sf'][$kuerzel] = null;
            }
            $pdo->prepare("INSERT INTO stabsfunktion (kuerzel, bezeichnung) VALUES (?, ?)")
                ->execute([$kuerzel, mb_substr($sfBezeichnung[$kuerzel] ?? $kuerzel, 0, 100)]);
            $id = (int) $pdo->lastInsertId();
            $bericht['neu'][] = "Sachgebiet {$kuerzel} angelegt";
        }
        return $cache['sf'][$kuerzel] = (int) $id;
    };

    $personId = function (?string $name) use ($pdo, &$cache): ?int {
        if ($name === null || $name === '') {
            return null;
        }
        if (isset($cache['person'][$name])) {
            return $cache['person'][$name];
        }
        $id = ueQuery($pdo, "SELECT id FROM person WHERE name = ? ORDER BY id LIMIT 1", [$name])[0]['id'] ?? null;
        if ($id === null) {
            $pdo->prepare("INSERT INTO person (name) VALUES (?)")->execute([mb_substr($name, 0, 150)]);
            $id = (int) $pdo->lastInsertId();
        }
        return $cache['person'][$name] = (int) $id;
    };

    $benutzerId = function (?string $benutzername) use ($pdo, &$cache, &$bericht, $benutzerMeta, $stabsfunktionId): ?int {
        if ($benutzername === null || $benutzername === '') {
            return null;
        }
        if (isset($cache['benutzer'][$benutzername])) {
            return $cache['benutzer'][$benutzername];
        }
        $id = ueQuery($pdo, "SELECT id FROM benutzer WHERE benutzername = ?", [$benutzername])[0]['id'] ?? null;
        if ($id !== null) {
            return $cache['benutzer'][$benutzername] = (int) $id;
        }

        // Unbekannter Benutzer: inaktiv anlegen (kein Login möglich), damit "Erfasst von" erhalten bleibt.
        // Ein Admin kann den Benutzer später aktivieren und ein Passwort vergeben.
        $meta = $benutzerMeta[$benutzername] ?? [];
        $pdo->prepare("INSERT INTO person (name) VALUES (?)")
            ->execute([mb_substr((string) (($meta['name'] ?? '') !== '' ? $meta['name'] : $benutzername), 0, 150)]);
        $neuePersonId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO benutzer (person_id, benutzername, email, passwort_hash, aktiv)
             VALUES (?, ?, NULL, ?, 0)"
        )->execute([$neuePersonId, mb_substr($benutzername, 0, 50), password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
        $neueId = (int) $pdo->lastInsertId();

        $rollenText = [];
        foreach (($meta['rollen'] ?? []) as $rolleName) {
            $rolleId = ueQuery($pdo, "SELECT id FROM rolle WHERE name = ?", [(string) $rolleName])[0]['id'] ?? null;
            if ($rolleId === null) {
                $bericht['warnungen'][] = "Rolle „{$rolleName}“ von Benutzer {$benutzername} gibt es hier nicht – ohne diese Rolle angelegt.";
                continue;
            }
            $pdo->prepare("INSERT INTO benutzer_rolle (benutzer_id, rolle_id) VALUES (?, ?)")->execute([$neueId, (int) $rolleId]);
            $rollenText[] = $rolleName;
        }
        foreach (($meta['stabsfunktionen'] ?? []) as $sfKuerzel) {
            $sfId = $stabsfunktionId((string) $sfKuerzel);
            if ($sfId !== null) {
                $pdo->prepare("INSERT IGNORE INTO person_stabsfunktion (person_id, stabsfunktion_id) VALUES (?, ?)")
                    ->execute([$neuePersonId, $sfId]);
            }
        }
        $bericht['neu'][] = "Benutzer {$benutzername} angelegt (inaktiv" . ($rollenText ? ', Rollen: ' . implode(', ', $rollenText) : ', ohne Rolle') . ')';
        return $cache['benutzer'][$benutzername] = $neueId;
    };

    $flagId = function (string $name) use ($pdo, &$cache, &$bericht): int {
        if (isset($cache['flag'][$name])) {
            return $cache['flag'][$name];
        }
        $id = ueQuery($pdo, "SELECT id FROM tagebuch_flag WHERE name = ?", [$name])[0]['id'] ?? null;
        if ($id === null) {
            $pdo->prepare("INSERT INTO tagebuch_flag (name) VALUES (?)")->execute([mb_substr($name, 0, 50)]);
            $id = (int) $pdo->lastInsertId();
            $bericht['neu'][] = "Flag „{$name}“ angelegt";
        }
        return $cache['flag'][$name] = (int) $id;
    };

    $einheitId = function (array $f) use ($pdo, &$cache, &$bericht): int {
        $kuerzel = (string) $f['einheit'];
        if (isset($cache['einheit'][$kuerzel])) {
            return $cache['einheit'][$kuerzel];
        }
        $id = ueQuery($pdo, "SELECT id FROM fahrzeug_einheit WHERE kuerzel = ?", [$kuerzel])[0]['id'] ?? null;
        if ($id === null) {
            $pdo->prepare("INSERT INTO fahrzeug_einheit (kuerzel, bezeichnung, aktiv) VALUES (?, ?, ?)")
                ->execute([mb_substr($kuerzel, 0, 50), ueNull($f['einheit_bezeichnung'] ?? null), (int) ($f['einheit_aktiv'] ?? 1)]);
            $id = (int) $pdo->lastInsertId();
            $bericht['neu'][] = "Einheit {$kuerzel} angelegt";
        }
        return $cache['einheit'][$kuerzel] = (int) $id;
    };

    $eigenschaftId = function (array $w) use ($pdo, &$cache, &$bericht, $hatEinheitSpalte): int {
        $name = (string) $w['eigenschaft'];
        if (isset($cache['eigenschaft'][$name])) {
            return $cache['eigenschaft'][$name];
        }
        $id = ueQuery($pdo, "SELECT id FROM fahrzeug_eigenschaft_definition WHERE name = ?", [$name])[0]['id'] ?? null;
        if ($id === null) {
            $typ = in_array($w['typ'] ?? '', ['zahl', 'ja_nein'], true) ? $w['typ'] : 'zahl';
            $reihenfolge = (int) ueQuery($pdo, "SELECT COALESCE(MAX(reihenfolge), 0) + 1 AS n FROM fahrzeug_eigenschaft_definition")[0]['n'];
            if ($hatEinheitSpalte) {
                $pdo->prepare("INSERT INTO fahrzeug_eigenschaft_definition (name, typ, einheit, reihenfolge) VALUES (?, ?, ?, ?)")
                    ->execute([mb_substr($name, 0, 50), $typ, ueNull(isset($w['einheit']) ? mb_substr((string) $w['einheit'], 0, 20) : null), $reihenfolge]);
            } else {
                $pdo->prepare("INSERT INTO fahrzeug_eigenschaft_definition (name, typ, reihenfolge) VALUES (?, ?, ?)")
                    ->execute([mb_substr($name, 0, 50), $typ, $reihenfolge]);
            }
            $id = (int) $pdo->lastInsertId();
            $bericht['neu'][] = "Eigenschaft „{$name}“ angelegt";
        }
        return $cache['eigenschaft'][$name] = (int) $id;
    };

    $erlaubteStatus = ['aktiv', 'beendet', 'archiviert'];

    $pdo->beginTransaction();
    try {
        foreach ($daten['einsaetze'] as $e) {
            $ref = (int) $e['ref'];
            if (!isset($aktionen[$ref])) {
                continue; // nicht ausgewählt
            }
            $kuerzel = (string) $e['kuerzel'];
            $istRaum = !empty($e['ist_bereitstellungsraum']);
            $art     = $istRaum ? 'Bereitstellungsraum' : 'Einsatz';

            $lokal = ueQuery($pdo, "SELECT id FROM einsatz WHERE kuerzel = ?", [$kuerzel])[0] ?? null;
            $ersetzt = false;
            if ($lokal) {
                if ($aktionen[$ref] !== 'ersetzen') {
                    $bericht['einsaetze'][] = ['kuerzel' => $kuerzel, 'name' => $e['name'], 'ergebnis' => 'übersprungen', 'text' => "{$art} ist hier bereits vorhanden."];
                    continue;
                }
                uebergabeLoescheEinsatz($pdo, (int) $lokal['id']);
                $ersetzt = true;
            }

            $status = in_array($e['status'] ?? '', $erlaubteStatus, true) ? $e['status'] : 'aktiv';
            $pdo->prepare(
                "INSERT INTO einsatz (name, kuerzel, ort, breitengrad, laengengrad, beginn, ende, status,
                                      archiviert_am, archiviert_von, ist_bereitstellungsraum, gesperrt)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                mb_substr((string) $e['name'], 0, 200), mb_substr($kuerzel, 0, 20), ueNull($e['ort'] ?? null),
                ueNull($e['breitengrad'] ?? null), ueNull($e['laengengrad'] ?? null),
                (string) $e['beginn'], ueNull($e['ende'] ?? null), $status,
                ueNull($e['archiviert_am'] ?? null), $personId(ueNull($e['archiviert_von'] ?? null)),
                $istRaum ? 1 : 0, !empty($e['gesperrt']) ? 1 : 0,
            ]);
            $neueEinsatzId = (int) $pdo->lastInsertId();
            einsatzMarkiereUebertragen($pdo, $neueEinsatzId, 'import');

            // Tagebuch: erst alle Einträge, danach die Bezüge zwischen ihnen
            $eintragIds = [];
            foreach ($e['tagebuch'] as $t) {
                $erstellerId = $benutzerId(ueNull($t['ersteller'] ?? null)) ?? $importBenutzerId;
                $pdo->prepare(
                    "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
                     VALUES (?, ?, ?, ?, ?, ?)"
                )->execute([$neueEinsatzId, (string) $t['zeitstempel'], $erstellerId, ueNull($t['von'] ?? null), ueNull($t['an'] ?? null), (string) $t['inhalt']]);
                $neuerEintrag = (int) $pdo->lastInsertId();
                $eintragIds[(int) $t['ref']] = $neuerEintrag;
                foreach (($t['flags'] ?? []) as $flagName) {
                    $pdo->prepare("INSERT IGNORE INTO tagebucheintrag_flag (tagebucheintrag_id, flag_id) VALUES (?, ?)")
                        ->execute([$neuerEintrag, $flagId((string) $flagName)]);
                }
            }
            foreach ($e['tagebuch'] as $t) {
                if (($t['bezug_ref'] ?? null) !== null && isset($eintragIds[(int) $t['bezug_ref']])) {
                    $pdo->prepare("UPDATE tagebucheintrag SET bezug_eintrag_id = ? WHERE id = ?")
                        ->execute([$eintragIds[(int) $t['bezug_ref']], $eintragIds[(int) $t['ref']]]);
                }
            }

            // Aufgaben
            foreach ($e['aufgaben'] as $a) {
                $ursprung = ($a['ursprung_ref'] ?? null) !== null ? ($eintragIds[(int) $a['ursprung_ref']] ?? null) : null;
                $pdo->prepare(
                    "INSERT INTO aufgabe (einsatz_id, ursprung_eintrag_id, beschreibung, stabsfunktion_id, prioritaet, frist,
                                          status, erstellt_am, erledigt_am, erledigt_von, erledigt_protokolliert_am)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $neueEinsatzId, $ursprung, (string) $a['beschreibung'], $stabsfunktionId(ueNull($a['stabsfunktion'] ?? null)),
                    (string) ($a['prioritaet'] ?? 'normal'), ueNull($a['frist'] ?? null), (string) ($a['status'] ?? 'offen'),
                    ueNull($a['erstellt_am'] ?? null) ?? date('Y-m-d H:i:s'), ueNull($a['erledigt_am'] ?? null),
                    $benutzerId(ueNull($a['erledigt_von'] ?? null)), ueNull($a['erledigt_protokolliert_am'] ?? null),
                ]);
                $neueAufgabeId = (int) $pdo->lastInsertId();
                foreach (($a['verlauf'] ?? []) as $v) {
                    $pdo->prepare(
                        "INSERT INTO aufgabe_statusverlauf (aufgabe_id, status, zeitstempel, kommentar, geaendert_von)
                         VALUES (?, ?, ?, ?, ?)"
                    )->execute([
                        $neueAufgabeId, (string) $v['status'], ueNull($v['zeitstempel'] ?? null) ?? date('Y-m-d H:i:s'),
                        ueNull($v['kommentar'] ?? null), $benutzerId(ueNull($v['geaendert_von'] ?? null)),
                    ]);
                }
            }

            // Einheiten: eine Einheit kann nur an einem Ort gleichzeitig eingetroffen sein
            foreach ($e['fahrzeuge'] as $f) {
                $fzId = $einheitId($f);
                $fzStatus = ($f['status'] ?? '') === 'abgerueckt' ? 'abgerueckt' : 'angerueckt';
                if ($fzStatus === 'angerueckt') {
                    $belegt = ueQuery(
                        $pdo,
                        "SELECT e2.kuerzel FROM einsatz_fahrzeug ef2 JOIN einsatz e2 ON e2.id = ef2.einsatz_id
                         WHERE ef2.fahrzeug_einheit_id = ? AND ef2.status = 'angerueckt'",
                        [$fzId]
                    )[0] ?? null;
                    if ($belegt) {
                        $bericht['warnungen'][] = "Einheit {$f['einheit']} ({$kuerzel}) ist hier bereits bei „{$belegt['kuerzel']}“ eingetroffen – Zuweisung nicht übernommen.";
                        continue;
                    }
                }
                $pdo->prepare(
                    "INSERT INTO einsatz_fahrzeug (einsatz_id, fahrzeug_einheit_id, gesamtmannschaft, anzahl_fahrzeuge, status, angerueckt_am, abgerueckt_am)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $neueEinsatzId, $fzId, ($f['gesamtmannschaft'] ?? null) !== null ? (int) $f['gesamtmannschaft'] : null,
                    max(1, (int) ($f['anzahl_fahrzeuge'] ?? 1)),
                    $fzStatus, ueNull($f['angerueckt_am'] ?? null) ?? date('Y-m-d H:i:s'), ueNull($f['abgerueckt_am'] ?? null),
                ]);
                $neueZuweisungId = (int) $pdo->lastInsertId();
                foreach (($f['werte'] ?? []) as $w) {
                    $pdo->prepare(
                        "INSERT INTO einsatz_fahrzeug_eigenschaft_wert (einsatz_fahrzeug_id, eigenschaft_id, wert) VALUES (?, ?, ?)"
                    )->execute([$neueZuweisungId, $eigenschaftId($w), ueNull(isset($w['wert']) ? mb_substr((string) $w['wert'], 0, 50) : null)]);
                }
            }

            // Personal
            foreach ($e['personen'] as $p) {
                $pid = $personId(ueNull($p['name'] ?? null));
                if ($pid === null) {
                    continue;
                }
                $pdo->prepare(
                    "INSERT INTO einsatz_person (einsatz_id, person_id, status, angerueckt_am, abgerueckt_am) VALUES (?, ?, ?, ?, ?)"
                )->execute([
                    $neueEinsatzId, $pid, ($p['status'] ?? '') === 'abgerueckt' ? 'abgerueckt' : 'angerueckt',
                    ueNull($p['angerueckt_am'] ?? null) ?? date('Y-m-d H:i:s'), ueNull($p['abgerueckt_am'] ?? null),
                ]);
            }

            // Einzelzuweisungen
            foreach ($e['zuweisungen'] as $zName) {
                $zId = $benutzerId(ueNull($zName));
                if ($zId !== null) {
                    $pdo->prepare("INSERT IGNORE INTO einsatz_zuweisung (benutzer_id, einsatz_id) VALUES (?, ?)")
                        ->execute([$zId, $neueEinsatzId]);
                }
            }

            // Nachvollziehbarkeit im Tagebuch (nicht bei Bereitstellungsräumen, die haben kein Tagebuch)
            if (!$istRaum) {
                $quelle = trim((string) ($daten['organisation'] ?? ''));
                $pdo->prepare(
                    "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
                     VALUES (?, NOW(), ?, 'ETB', '–', ?)"
                )->execute([
                    $neueEinsatzId, $importBenutzerId,
                    'Einsatz per Datenübergabe importiert durch ' . $importName
                    . ($quelle !== '' ? " (Quelle: {$quelle}, exportiert am " : ' (exportiert am ')
                    . ($daten['exportiert_am'] ?? '?') . ').',
                ]);
            }

            $bericht['einsaetze'][] = [
                'kuerzel' => $kuerzel, 'name' => $e['name'], 'ergebnis' => $ersetzt ? 'ersetzt' : 'neu angelegt',
                'text' => count($e['tagebuch']) . ' Einträge, ' . count($e['aufgaben']) . ' Aufgaben, '
                    . count($e['fahrzeuge']) . ' Einheiten, ' . count($e['personen']) . ' Personen',
            ];
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw new RuntimeException('Import abgebrochen, es wurde nichts verändert: ' . $ex->getMessage());
    }

    return $bericht;
}
