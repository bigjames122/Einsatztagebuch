<?php
// includes/format.php
// Einheitliche Datums-/Zeitanzeige im österreichischen Format (TT.MM.JJJJ).
// Eingabe sind Datenbankwerte ("2026-10-11 14:30:00") oder Formularwerte ("2026-10-11T14:30").

/** Zerlegt einen Zeitstempel in ['datum' => 'TT.MM.JJJJ', 'zeit' => 'HH:MM', 'sekunden' => 'SS'] oder null. */
function datumZeitTeile(?string $ts): ?array {
    if ($ts === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/', $ts, $m)) {
        return null;
    }
    return [
        'datum'    => "{$m[3]}.{$m[2]}.{$m[1]}",
        'zeit'     => isset($m[4]) && $m[4] !== '' ? "{$m[4]}:{$m[5]}" : '',
        'sekunden' => $m[6] ?? '',
        'iso'      => "{$m[1]}-{$m[2]}-{$m[3]}",
    ];
}

/** "11.10.2026" bzw. "–" */
function formatDatum(?string $ts): string {
    $t = datumZeitTeile($ts);
    return $t ? $t['datum'] : '–';
}

/** Einzeilig als Text: "11.10.2026 14:30" (optional mit Sekunden) bzw. "–". Für Fließtext, CSV, Exporte. */
function formatDatumZeit(?string $ts, bool $mitSekunden = false): string {
    $t = datumZeitTeile($ts);
    if (!$t) {
        return '–';
    }
    $zeit = $t['zeit'] . ($mitSekunden && $t['sekunden'] !== '' ? ':' . $t['sekunden'] : '');
    return trim($t['datum'] . ' ' . $zeit);
}

/**
 * Zweizeilig als HTML für Tabellen: Datum, darunter Uhrzeit (bereits escaped).
 * $heuteNurZeit: bei Einträgen von heute nur die Uhrzeit anzeigen.
 */
function datumZeitHtml(?string $ts, bool $heuteNurZeit = false, bool $mitSekunden = false): string {
    $t = datumZeitTeile($ts);
    if (!$t) {
        return '–';
    }
    $zeit = $t['zeit'] . ($mitSekunden && $t['sekunden'] !== '' ? ':' . $t['sekunden'] : '');
    if ($heuteNurZeit && $t['iso'] === date('Y-m-d') && $zeit !== '') {
        return '<span class="datum-zeit">' . htmlspecialchars($zeit) . '</span>';
    }
    if ($zeit === '') {
        return '<span class="datum-zeit">' . htmlspecialchars($t['datum']) . '</span>';
    }
    return '<span class="datum-zeit">' . htmlspecialchars($t['datum']) . '<br>' . htmlspecialchars($zeit) . '</span>';
}

/**
 * Einsatz-Kürzel für Tabellen (bereits escaped): Beginnt es mit einem gültigen Datum
 * JJJJMMTT (Regelfall "20260919-Test1"), wird nach dem Datum umgebrochen und ein
 * Trennzeichen (- _ . /) samt Leerzeichen entfernt: "20260919" / "Test1".
 * Filter/Sortierung brauchen dann den vollen Kürzel -> einsatzKuerzelAttribute() an der Zelle.
 */
function einsatzKuerzelHtml(?string $kuerzel): string {
    $kuerzel = (string) $kuerzel;
    if (preg_match('/^(\d{4})(\d{2})(\d{2})\s*[-_.\/]?\s*([^-_.\/\s].*)$/u', $kuerzel, $m)
        && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return htmlspecialchars($m[1] . $m[2] . $m[3]) . '<br>' . htmlspecialchars($m[4]);
    }
    return htmlspecialchars($kuerzel);
}

/** Beginn der Kommentarzeile, die eintragVerschieben() an einen verschobenen Eintrag anhängt (Regex). */
const VERSCHIEBE_KOMMENTAR_MUSTER = 'Verschoben am \d{2}\.\d{2}\.\d{4} \d{2}:\d{2} durch ';

/**
 * Text eines Tagebucheintrags als HTML (bereits escaped, Zeilenumbrüche als <br>).
 * Automatische Aufgaben-Einträge ("Aufgabe #13 …", "Aufgabe #13 erledigt …", "… in Bearbeitung",
 * "… abgebrochen", "… wieder offen", "… Notiz") bekommen ein farbiges Etikett mit Symbol,
 * die Zeile "aus Tagebucheintrag #…" und Verschiebe-Kommentare werden dezent dargestellt.
 * Der gespeicherte Text bleibt unverändert reiner Text.
 * Bewusst KEINE Kürzung: Im Tagebuch muss immer der vollständige Eintrag sichtbar sein.
 */
function tagebuchInhaltHtml(?string $inhalt): string {
    $text = (string) $inhalt;
    if (!preg_match('/^Aufgabe #\d+( erledigt| in Bearbeitung| abgebrochen| wieder offen| Notiz)?/u', $text, $m)) {
        return preg_replace(
            '/^(?:' . VERSCHIEBE_KOMMENTAR_MUSTER . '|Eintrag verschoben am \d{2}\.).*$/mu',
            '<span class="etb-herkunft">$0</span>',
            nl2br(htmlspecialchars($text))
        );
    }
    $vorgang = trim($m[1] ?? '');
    [$klasse, $symbol] = match ($vorgang) {
        'erledigt'    => [' erledigt', '✔'],
        'abgebrochen' => [' abgebrochen', '✖'],
        'Notiz'       => ['', '✎'],
        default       => ['', '📋'],
    };
    $html = '<span class="etb-aufgabe' . $klasse . '">' . $symbol . ' ' . htmlspecialchars($m[0]) . '</span>';
    $zeilen = explode("\n", substr($text, strlen($m[0])));
    $html .= htmlspecialchars(array_shift($zeilen));
    foreach ($zeilen as $zeile) {
        $html .= '<br>' . (strpos($zeile, 'aus Tagebucheintrag') === 0
            ? '<span class="etb-herkunft">' . htmlspecialchars($zeile) . '</span>'
            : htmlspecialchars($zeile));
    }
    return $html;
}

/** Sortier- und Filterwert (voller Kürzel) für eine Zelle mit einsatzKuerzelHtml(). Bereits escaped. */
function einsatzKuerzelAttribute(?string $kuerzel): string {
    $k = htmlspecialchars((string) $kuerzel);
    return ' data-sort="' . $k . '" data-filtertext="' . $k . '"';
}

/**
 * Attribute für eine Tabellenzelle mit Datum: Sortierwert (ISO, sortiert korrekt als Text)
 * und Filtertext (einzeilig, damit z. B. "11.10.2026 14" beim Filtern findet). Bereits escaped.
 */
function datumZeitAttribute(?string $ts): string {
    if (!datumZeitTeile($ts)) {
        return ' data-sort="" data-filtertext="–"';
    }
    return ' data-sort="' . htmlspecialchars(str_replace('T', ' ', $ts)) . '"'
        . ' data-filtertext="' . htmlspecialchars(formatDatumZeit($ts)) . '"';
}
