<?php
// includes/fahrzeuge.php
// Stärke eines Einsatzes (eingetroffene Einheiten, Mannschaft, Ausstattung) - einmal berechnet
// für die Summenzeile in fahrzeuge.php und für den Tagebucheintrag "in ETB eintragen".

/** Gibt es schon die Spalte einsatz_fahrzeug.anzahl_fahrzeuge (kommt mit dem Setup-Lauf)? */
function fahrzeugAnzahlVorhanden(PDO $pdo): bool {
    static $vorhanden = null;
    if ($vorhanden === null) {
        $vorhanden = (bool) $pdo->query("SHOW COLUMNS FROM einsatz_fahrzeug LIKE 'anzahl_fahrzeuge'")->fetch();
    }
    return $vorhanden;
}

/** Eingabe "Anzahl Fahrzeuge" bereinigen: leer, 0 oder ungültig = 1. */
function anzahlFahrzeugeAusEingabe($wert): int {
    $zahl = (int) $wert;
    return $zahl >= 1 ? $zahl : 1;
}

/** "3 Fahrzeuge" bzw. "1 Fahrzeug". */
function fahrzeugeText(int $anzahl): string {
    return $anzahl === 1 ? '1 Fahrzeug' : "{$anzahl} Fahrzeuge";
}

/** "2 Einheiten (4 Fahrzeuge)" bzw. "1 Einheit (1 Fahrzeug)". */
function einheitenFahrzeugeText(int $einheiten, int $fahrzeuge): string {
    return ($einheiten === 1 ? '1 Einheit' : "{$einheiten} Einheiten") . ' (' . fahrzeugeText($fahrzeuge) . ')';
}

/**
 * Summen über alle aktuell eingetroffenen (nicht eingerückten) Einheiten eines Einsatzes.
 * Liefert ['einheiten' => int, 'fahrzeuge' => int, 'mannschaft' => int, 'ausstattung' => [...]].
 * 'ausstattung' enthält je Eigenschaft mit Wert > 0 (in der Reihenfolge der Eigenschaften):
 *   ['name', 'typ' (zahl|ja_nein), 'einheit' (z. B. "L"), 'wert' (Summe bzw. Anzahl Einheiten mit "Ja")]
 */
function einsatzStaerke(PDO $pdo, int $einsatzId): array {
    // SELECT *, damit es auch vor dem Setup-Lauf (ohne Spalte anzahl_fahrzeuge) funktioniert
    $stmt = $pdo->prepare("SELECT * FROM einsatz_fahrzeug WHERE einsatz_id = ? AND status = 'angerueckt'");
    $stmt->execute([$einsatzId]);
    $zuweisungen = $stmt->fetchAll();

    $staerke = ['einheiten' => count($zuweisungen), 'fahrzeuge' => 0, 'mannschaft' => 0, 'ausstattung' => []];
    foreach ($zuweisungen as $z) {
        $staerke['mannschaft'] += (int) ($z['gesamtmannschaft'] ?? 0);
        $staerke['fahrzeuge'] += anzahlFahrzeugeAusEingabe($z['anzahl_fahrzeuge'] ?? 1);
    }
    if (!$zuweisungen) {
        return $staerke;
    }

    $ids = array_map('intval', array_column($zuweisungen, 'id'));
    $stmtW = $pdo->prepare(
        "SELECT eigenschaft_id, wert FROM einsatz_fahrzeug_eigenschaft_wert
         WHERE einsatz_fahrzeug_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")"
    );
    $stmtW->execute($ids);
    $summen = [];
    foreach ($stmtW->fetchAll() as $w) {
        $summen[$w['eigenschaft_id']][] = $w['wert'];
    }

    // SELECT *, damit es auch vor dem Setup-Lauf (ohne Spalte "einheit") funktioniert
    foreach ($pdo->query("SELECT * FROM fahrzeug_eigenschaft_definition ORDER BY reihenfolge, name") as $eig) {
        $werte = $summen[$eig['id']] ?? [];
        $summe = $eig['typ'] === 'ja_nein'
            ? count(array_filter($werte, fn($v) => $v === '1'))
            : array_sum(array_map('intval', array_filter($werte, fn($v) => $v !== null && $v !== '')));
        if ($summe > 0) {
            $staerke['ausstattung'][] = [
                'name'    => $eig['name'],
                'typ'     => $eig['typ'],
                'einheit' => trim((string) ($eig['einheit'] ?? '')),
                'wert'    => $summe,
            ];
        }
    }
    return $staerke;
}

/** Ein Ausstattungsposten als Text, z. B. "100 L Wasser", "2 Träger ATS", "1 Kran". */
function ausstattungText(array $posten): string {
    $zahl = number_format($posten['wert'], 0, ',', '.');
    return $zahl . ($posten['einheit'] !== '' ? ' ' . $posten['einheit'] : '') . ' ' . $posten['name'];
}

/**
 * Tagebuchtext zur Stärke, z. B.
 *   Mannschaftsstand aktuell: 5 – 2 Einheiten (4 Fahrzeuge) eingetroffen
 *   Ausstattung: 100 L Wasser, 2 Träger ATS, 1 Kran
 */
function staerkeTagebuchText(array $staerke): string {
    $text = "Mannschaftsstand aktuell: {$staerke['mannschaft']} – "
        . einheitenFahrzeugeText($staerke['einheiten'], $staerke['fahrzeuge']) . ' eingetroffen';
    if ($staerke['ausstattung']) {
        $text .= "\nAusstattung: " . implode(', ', array_map('ausstattungText', $staerke['ausstattung']));
    }
    return $text;
}
