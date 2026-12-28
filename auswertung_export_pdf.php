<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$einsatzIds = zugreifbareEinsatzIds();

$flagIds = array_filter(array_map('intval', explode(',', $_GET['flags'] ?? '')));

$flagNamenGewaehlt = [];
if (!empty($flagIds)) {
    $ph = implode(',', array_fill(0, count($flagIds), '?'));
    $stmtFn = $pdo->prepare("SELECT name FROM tagebuch_flag WHERE id IN ($ph) ORDER BY name");
    $stmtFn->execute($flagIds);
    $flagNamenGewaehlt = array_column($stmtFn->fetchAll(), 'name');
}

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
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<title>Auswertung – Export</title>
<style>
    @page {
        size: A4 landscape;
        margin: 12mm;
    }
    body {
        font-family: Arial, sans-serif;
        font-size: 11px;
        color: #000;
        margin: 0;
    }
    h1 {
        font-size: 16px;
        margin: 0 0 4px;
    }
    p.sub {
        margin: 0 0 12px;
        color: #555;
        font-size: 11px;
    }
    table {
        width: 100%;
        border-collapse: collapse;
    }
    th, td {
        border: 1px solid #999;
        padding: 4px 6px;
        text-align: left;
        vertical-align: top;
    }
    th {
        background: #eee;
    }
    .keine-daten-hinweis {
        display: none;
    }
    @media print {
        .keine-daten-hinweis { display: none; }
    }
    @media screen {
        .drucken-leiste {
            margin-bottom: 16px;
        }
        .drucken-leiste button {
            padding: 10px 16px;
            background: #b6242a;
            color: #fff;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
        }
    }
    @media print {
        .drucken-leiste { display: none; }
    }
    /* Aufgaben-Einträge: Rahmen statt reiner Hintergrundfarbe, damit es auch ohne Hintergrunddruck erkennbar bleibt */
    .etb-aufgabe { display: inline-block; background: #e6f1fb; color: #0c447c; border: 1px solid #85b7eb; border-radius: 3px; padding: 0 5px; font-weight: bold; white-space: nowrap; }
    .etb-aufgabe.erledigt { background: #eaf3de; color: #27500a; border-color: #97c459; }
    .etb-aufgabe.abgebrochen { background: #ececec; color: #444; border-color: #999; }
    .etb-herkunft { color: #555; }
</style>
</head>
<body>

<div class="drucken-leiste">
    <button type="button" onclick="window.print()">Drucken / Als PDF speichern</button>
    <span style="margin-left:12px; color:#666;">Im Druckdialog als Ziel "Als PDF speichern" wählen.</span>
</div>

<h1>Auswertung – Tagebucheinträge<?php if (defined('ORG_NAME') && ORG_NAME !== ''): ?> – <?= htmlspecialchars(ORG_NAME) ?><?php endif; ?></h1>
<p class="sub">
    Erstellt am <?= date('d.m.Y H:i') ?>
    <?php if (!empty($flagNamenGewaehlt)): ?>
        · Gefiltert nach Flag(s): <?= htmlspecialchars(implode(', ', $flagNamenGewaehlt)) ?>
    <?php else: ?>
        · Ohne Flag-Filter (alle Einträge)
    <?php endif; ?>
    · <?= count($eintraege) ?> Einträge
</p>

<table>
    <thead>
        <tr>
            <th style="width:8%;">Datum</th>
            <th style="width:5%;">Zeit</th>
            <th style="width:8%;">Von</th>
            <th style="width:8%;">An</th>
            <th>Text</th>
            <th style="width:12%;">Flags</th>
            <th style="width:8%;">Einsatz</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($eintraege as $e): ?>
            <tr>
                <td><?= htmlspecialchars(formatDatum($e['zeitstempel'])) ?></td>
                <td><?= htmlspecialchars(datumZeitTeile($e['zeitstempel'])['zeit'] ?? '') ?></td>
                <td><?= htmlspecialchars($e['von']) ?></td>
                <td><?= htmlspecialchars($e['an']) ?></td>
                <td><?= tagebuchInhaltHtml($e['inhalt']) ?></td>
                <td><?= htmlspecialchars($e['flag_namen'] ?? '') ?></td>
                <td<?= einsatzKuerzelAttribute($e['einsatz_kuerzel']) ?>><?= einsatzKuerzelHtml($e['einsatz_kuerzel']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($eintraege)): ?>
            <tr><td colspan="7">Keine Einträge vorhanden.</td></tr>
        <?php endif; ?>
    </tbody>
</table>

</body>
</html>
