<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$einsatzIds = zugreifbareEinsatzIds();

$erlaubteAnzahlen = ['50', '100', '200', 'alle'];
$angefordert = $_GET['anzahl'] ?? 'alle';
$anzahl = in_array($angefordert, $erlaubteAnzahlen, true) ? $angefordert : 'alle';

$sql = "SELECT te.zeitstempel, te.von, te.an, te.inhalt, e.kuerzel AS einsatz_kuerzel
        FROM tagebucheintrag te
        JOIN einsatz e ON e.id = te.einsatz_id
        WHERE 1=1";
$params = [];

if ($einsatzIds !== 'ALLE') {
    if (empty($einsatzIds)) {
        $eintraege = [];
    } else {
        $platzhalter = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sql .= " AND te.einsatz_id IN ($platzhalter)";
        $params = $einsatzIds;
    }
}

// Kein Status-Filter mehr - siehe tagebucheintraege.php

if (!isset($eintraege)) {
    $sql .= " ORDER BY te.zeitstempel DESC, " . eintragPositionSql() . " DESC, te.id DESC";
    if ($anzahl !== 'alle') {
        $sql .= " LIMIT " . (int) $anzahl;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $eintraege = $stmt->fetchAll();
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="tagebucheintraege_' . date('Y-m-d_His') . '.csv"');

// UTF-8 BOM, damit Excel Umlaute korrekt anzeigt
echo "\xEF\xBB\xBF";

$ausgabe = fopen('php://output', 'w');
fputcsv($ausgabe, ['Zeit', 'Von', 'An', 'Text', 'Einsatz'], ';');

foreach ($eintraege as $e) {
    fputcsv($ausgabe, [
        formatDatumZeit($e['zeitstempel']),
        $e['von'],
        $e['an'],
        $e['inhalt'],
        $e['einsatz_kuerzel'],
    ], ';');
}

fclose($ausgabe);
exit;
