<?php
// includes/fahrzeuge.php
// Stärke eines Einsatzes (eingetroffene Einheiten, Mannschaft, Ausstattung) - einmal berechnet
// für die Summenzeile in fahrzeuge.php und für den Tagebucheintrag "in ETB eintragen".

/**
 * Summen über alle aktuell eingetroffenen (nicht eingerückten) Einheiten eines Einsatzes.
 * Liefert ['einheiten' => int, 'mannschaft' => int, 'ausstattung' => [...]].
 * 'ausstattung' enthält je Eigenschaft mit Wert > 0 (in der Reihenfolge der Eigenschaften):
 *   ['name', 'typ' (zahl|ja_nein), 'einheit' (z. B. "L"), 'wert' (Summe bzw. Anzahl Einheiten mit "Ja")]
 */
function einsatzStaerke(PDO $pdo, int $einsatzId): array {
    $stmt = $pdo->prepare(
        "SELECT id, gesamtmannschaft FROM einsatz_fahrzeug WHERE einsatz_id = ? AND status = 'angerueckt'"
    );
    $stmt->execute([$einsatzId]);
    $zuweisungen = $stmt->fetchAll();

    $staerke = ['einheiten' => count($zuweisungen), 'mannschaft' => 0, 'ausstattung' => []];
    foreach ($zuweisungen as $z) {
        $staerke['mannschaft'] += (int) ($z['gesamtmannschaft'] ?? 0);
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
 *   Mannschaftsstand aktuell: 5 (2 Einheiten eingetroffen)
 *   Ausstattung: 100 L Wasser, 2 Träger ATS, 1 Kran
 */
function staerkeTagebuchText(array $staerke): string {
    $einheiten = $staerke['einheiten'] === 1 ? '1 Einheit' : "{$staerke['einheiten']} Einheiten";
    $text = "Mannschaftsstand aktuell: {$staerke['mannschaft']} ({$einheiten} eingetroffen)";
    if ($staerke['ausstattung']) {
        $text .= "\nAusstattung: " . implode(', ', array_map('ausstattungText', $staerke['ausstattung']));
    }
    return $text;
}
