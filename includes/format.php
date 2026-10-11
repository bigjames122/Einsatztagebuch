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
