<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$einsatzIds = zugreifbareEinsatzIds();

$flagIds = array_filter(array_map('intval', explode(',', $_GET['flags'] ?? '')));

$sql = "SELECT te.id, te.zeitstempel, te.von, te.an, te.inhalt, e.kuerzel AS einsatz_kuerzel,
               GROUP_CONCAT(tf.name ORDER BY tf.name SEPARATOR ', ') AS flag_namen
        FROM tagebucheintrag te
        JOIN einsatz e ON e.id = te.einsatz_id
        LEFT JOIN tagebucheintrag_flag tef ON tef.tagebucheintrag_id = te.id
        LEFT JOIN tagebuch_flag tf ON tf.id = tef.flag_id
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

if (!empty($flagIds)) {
    $platzhalterFlags = implode(',', array_fill(0, count($flagIds), '?'));
    $sql .= " AND te.id IN (SELECT tagebucheintrag_id FROM tagebucheintrag_flag WHERE flag_id IN ($platzhalterFlags))";
    $params = array_merge($params, $flagIds);
}

if (!isset($eintraege)) {
    $sql .= " GROUP BY te.id ORDER BY te.zeitstempel DESC, " . eintragPositionSql() . " DESC, te.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $eintraege = $stmt->fetchAll();
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="auswertung_' . date('Y-m-d_His') . '.csv"');

echo "\xEF\xBB\xBF"; // UTF-8 BOM für Excel

$ausgabe = fopen('php://output', 'w');
fputcsv($ausgabe, ['Datum', 'Zeit', 'Von', 'An', 'Text', 'Flags', 'Einsatz'], ';');

foreach ($eintraege as $e) {
    $teile = datumZeitTeile($e['zeitstempel']);
    $datum = $teile ? $teile['datum'] : '';
    $zeit = $teile ? $teile['zeit'] : '';
    fputcsv($ausgabe, [
        $datum,
        $zeit,
        $e['von'],
        $e['an'],
        $e['inhalt'],
        $e['flag_namen'] ?? '',
        $e['einsatz_kuerzel'],
    ], ';');
}

fclose($ausgabe);
exit;
