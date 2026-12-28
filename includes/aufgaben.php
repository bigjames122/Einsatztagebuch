<?php
// includes/aufgaben.php
// Gemeinsame Logik für Aufgaben, damit Tagebuch, Dashboard, "Aufgabe aus Eintrag",
// Aufgabe erledigen und Einsatz beenden dieselben Tagebuchtexte erzeugen.
//
// Tagebuchtexte (reiner Text in der DB; Hervorhebung erst bei der Anzeige, siehe tagebuchInhaltHtml()):
//   Anlegen mit Aufgabentext:   Aufgabe #13: „Aufgabentext“
//                               aus Tagebucheintrag #14 „Originaleintrag“
//   Anlegen ohne Aufgabentext:  Aufgabe #13 aus Tagebucheintrag #14: „Originaleintrag“
//   Statuswechsel/Notiz:        Aufgabe #13 erledigt (Kommentar): „Aufgabentext“
//                               aus Tagebucheintrag #14 „Originaleintrag“
//     statt "erledigt" je nach Vorgang: "in Bearbeitung", "abgebrochen", "wieder offen",
//     bzw. "Notiz", wenn sich der Status nicht ändert (nur ein Kommentar wurde erfasst).
//   (Kommentar in Klammern nur, wenn einer eingegeben wurde.)

/** Wort für den Tagebuchtext je Aufgaben-Vorgang. */
function aufgabeVorgangWort(string $alterStatus, string $neuerStatus): string {
    if ($alterStatus === $neuerStatus) {
        return 'Notiz';
    }
    switch ($neuerStatus) {
        case 'erledigt':       return 'erledigt';
        case 'in_bearbeitung': return 'in Bearbeitung';
        case 'abgebrochen':    return 'abgebrochen';
        default:               return 'wieder offen';
    }
}

const AUFGABE_PRIORITAETEN = ['niedrig', 'normal', 'hoch', 'sofort'];

/** Text in deutsche Anführungszeichen setzen. */
function inAnfuehrungszeichen(string $text): string {
    return '„' . trim($text) . '“';
}

/**
 * Baut den Tagebuchtext zu einer Aufgabe.
 * $ursprung: ['nummer' => laufende Nr. im Einsatz, 'inhalt' => Text] oder null (Aufgabe ohne Ursprungseintrag).
 * $kommentar: null = Anlegen; sonst Vorgang ('' = ohne Kommentar).
 * $vorgang: Wort hinter der Aufgabennummer, z. B. "erledigt", "in Bearbeitung", "Notiz".
 */
function aufgabeTagebuchText(int $aufgabeId, string $aufgabentext, ?array $ursprung, ?string $kommentar = null, string $vorgang = 'erledigt'): string {
    $kopf = "Aufgabe #{$aufgabeId}";
    if ($kommentar !== null) {
        $kopf .= ' ' . $vorgang . (trim($kommentar) !== '' ? ' (' . trim($kommentar) . ')' : '');
    }
    $aufgabentext = trim($aufgabentext);

    if ($ursprung === null) {
        return "{$kopf}: " . inAnfuehrungszeichen($aufgabentext);
    }

    $ursprungText = trim((string) $ursprung['inhalt']);
    $herkunft = "aus Tagebucheintrag #{$ursprung['nummer']}";

    // Ohne eigenen Aufgabentext (bzw. identisch mit dem Original): einzeilig, keine Doppelung
    if ($aufgabentext === '' || $aufgabentext === $ursprungText) {
        return "{$kopf} {$herkunft}: " . inAnfuehrungszeichen($ursprungText);
    }
    return "{$kopf}: " . inAnfuehrungszeichen($aufgabentext) . "\n{$herkunft} " . inAnfuehrungszeichen($ursprungText);
}

/** Laufende Nummer und Text des Ursprungseintrags einer Aufgabe, oder null. */
function aufgabeUrsprung(PDO $pdo, ?int $ursprungEintragId): ?array {
    if (!$ursprungEintragId) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id, einsatz_id, zeitstempel, inhalt FROM tagebucheintrag WHERE id = ?");
    $stmt->execute([$ursprungEintragId]);
    $e = $stmt->fetch();
    if (!$e) {
        return null;
    }
    return [
        'nummer' => laufendeNummerTagebucheintrag($pdo, (int) $e['einsatz_id'], (string) $e['zeitstempel'], (int) $e['id']),
        'inhalt' => eintragTextOhneKommentar($e['inhalt']),
    ];
}

/** Schreibt einen automatischen Tagebucheintrag (Von: ETB). */
function etbEintragSchreiben(PDO $pdo, int $einsatzId, int $benutzerId, string $an, string $text): void {
    $pdo->prepare(
        "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
         VALUES (?, NOW(), ?, 'ETB', ?, ?)"
    )->execute([$einsatzId, $benutzerId, $an !== '' ? $an : '–', $text]);
}

/**
 * Legt eine Aufgabe zu einem Tagebucheintrag an und dokumentiert das im Tagebuch.
 *
 * $ursprung: Tagebucheintrag mit den Schlüsseln id, einsatz_id, zeitstempel, inhalt.
 * $aufgabentext: optional. Leer = die Aufgabe übernimmt den Text des Ursprungseintrags.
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
    $ursprungText = eintragTextOhneKommentar($ursprung['inhalt']);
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
    etbEintragSchreiben(
        $pdo, (int) $ursprung['einsatz_id'], $benutzerId, $sachgebietKuerzel,
        aufgabeTagebuchText($aufgabeId, $aufgabentext, ['nummer' => $nummer, 'inhalt' => $ursprungText])
    );

    return $aufgabeId;
}

/**
 * Dokumentiert einen Vorgang an einer Aufgabe (Statuswechsel oder Notiz) im Tagebuch.
 * $aufgabe braucht: id, einsatz_id, beschreibung, ursprung_eintrag_id, stabsfunktion_kuerzel.
 */
function aufgabeVorgangDokumentieren(PDO $pdo, array $aufgabe, string $vorgang, string $kommentar, int $benutzerId): void {
    $ursprung = aufgabeUrsprung($pdo, $aufgabe['ursprung_eintrag_id'] ? (int) $aufgabe['ursprung_eintrag_id'] : null);
    etbEintragSchreiben(
        $pdo, (int) $aufgabe['einsatz_id'], $benutzerId, (string) ($aufgabe['stabsfunktion_kuerzel'] ?? ''),
        aufgabeTagebuchText((int) $aufgabe['id'], (string) $aufgabe['beschreibung'], $ursprung, $kommentar, $vorgang)
    );
}

/** Dokumentiert die Erledigung einer Aufgabe im Tagebuch (z. B. beim Beenden eines Einsatzes). */
function aufgabeErledigtDokumentieren(PDO $pdo, array $aufgabe, string $kommentar, int $benutzerId): void {
    aufgabeVorgangDokumentieren($pdo, $aufgabe, 'erledigt', $kommentar, $benutzerId);
}
