<?php
// includes/aufgaben.php
// Gemeinsame Logik für Aufgaben, damit Tagebuch, Dashboard und "Aufgabe aus Eintrag"
// dieselben Texte erzeugen.

const AUFGABE_PRIORITAETEN = ['niedrig', 'normal', 'hoch', 'sofort'];

/**
 * Legt eine Aufgabe zu einem Tagebucheintrag an und dokumentiert das im Tagebuch.
 *
 * $ursprung: Tagebucheintrag mit den Schlüsseln id, einsatz_id, zeitstempel, inhalt.
 * $aufgabentext: optional. Leer = die Aufgabe übernimmt den Text des Ursprungseintrags.
 *
 * Tagebuchtext: "Aufgabe zu #13: <Ursprungstext>" bzw. "... → <Aufgabentext>",
 * Von: ETB, An: zuständiges Sachgebiet (oder "–").
 * Liefert die ID der neuen Aufgabe.
 */
function aufgabeAusEintragAnlegen(
    PDO $pdo,
    array $ursprung,
    string $aufgabentext,
    ?int $stabsfunktionId,
    string $prioritaet,
    ?string $frist,
    int $benutzerId
): int {
    $aufgabentext = trim($aufgabentext);
    $ursprungText = trim((string) $ursprung['inhalt']);
    if (!in_array($prioritaet, AUFGABE_PRIORITAETEN, true)) {
        $prioritaet = 'normal';
    }

    $pdo->prepare(
        "INSERT INTO aufgabe (einsatz_id, ursprung_eintrag_id, beschreibung, stabsfunktion_id, prioritaet, frist)
         VALUES (?, ?, ?, ?, ?, ?)"
    )->execute([
        $ursprung['einsatz_id'],
        $ursprung['id'],
        $aufgabentext !== '' ? $aufgabentext : $ursprungText,
        $stabsfunktionId,
        $prioritaet,
        $frist,
    ]);
    $aufgabeId = (int) $pdo->lastInsertId();

    $sachgebietKuerzel = '–';
    if ($stabsfunktionId) {
        $stmt = $pdo->prepare("SELECT kuerzel FROM stabsfunktion WHERE id = ?");
        $stmt->execute([$stabsfunktionId]);
        $sachgebietKuerzel = $stmt->fetchColumn() ?: '–';
    }

    $nummer = laufendeNummerTagebucheintrag($pdo, (int) $ursprung['einsatz_id'], (string) $ursprung['zeitstempel'], (int) $ursprung['id']);
    $text = "Aufgabe zu #{$nummer}: {$ursprungText}" . ($aufgabentext !== '' ? " → {$aufgabentext}" : '');

    $pdo->prepare(
        "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
         VALUES (?, NOW(), ?, 'ETB', ?, ?)"
    )->execute([$ursprung['einsatz_id'], $benutzerId, $sachgebietKuerzel, $text]);

    return $aufgabeId;
}
