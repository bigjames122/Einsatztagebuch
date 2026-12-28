<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM einsatz WHERE id = ?");
$stmt->execute([$id]);
$einsatz = $stmt->fetch();

if (!$einsatz) {
    http_response_code(404);
    die('Einsatz nicht gefunden.');
}

// Zugriffsprüfung wie überall
$einsatzIds = zugreifbareEinsatzIds();
$hatZugriff = ($einsatzIds === 'ALLE') || in_array($id, $einsatzIds, true);
if ($einsatz['status'] === 'archiviert' && empty($_SESSION['zugriff_archiv'])) {
    $hatZugriff = false;
}
if (!$hatZugriff) {
    http_response_code(403);
    die('Kein Zugriff auf diesen Einsatz.');
}

// Alle Tagebucheinträge chronologisch (älteste zuerst)
$stmtEintraege = $pdo->prepare(
    "SELECT te.id, te.zeitstempel, te.von, te.an, te.inhalt
     FROM tagebucheintrag te
     WHERE te.einsatz_id = ?
     ORDER BY te.zeitstempel ASC, " . eintragPositionSql() . " ASC, te.id ASC"
);
$stmtEintraege->execute([$id]);
$eintraege = $stmtEintraege->fetchAll();

// Aufgaben je auslösendem Eintrag
$aufgabenJeEintrag = [];
if (!empty($eintraege)) {
    $eintragIds = array_column($eintraege, 'id');
    $platzhalter = implode(',', array_fill(0, count($eintragIds), '?'));
    $stmtAufg = $pdo->prepare(
        "SELECT a.ursprung_eintrag_id, a.beschreibung, a.status, a.prioritaet, a.erstellt_am,
                sf.kuerzel AS stabsfunktion_kuerzel
         FROM aufgabe a
         LEFT JOIN stabsfunktion sf ON sf.id = a.stabsfunktion_id
         WHERE a.ursprung_eintrag_id IN ($platzhalter)
         ORDER BY a.erstellt_am ASC"
    );
    $stmtAufg->execute($eintragIds);
    foreach ($stmtAufg->fetchAll() as $row) {
        $aufgabenJeEintrag[$row['ursprung_eintrag_id']][] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<title>Einsatzbericht – <?= htmlspecialchars($einsatz['kuerzel']) ?></title>
<style>
    @page {
        size: A4;
        margin: 20mm 15mm 20mm 15mm;
        @bottom-right {
            content: "Blatt-Nr.: " counter(page);
        }
    }
    body {
        font-family: Arial, sans-serif;
        font-size: 11px;
        color: #000;
        margin: 0;
    }
    h1 {
        font-size: 18px;
        margin: 0 0 10px;
    }
    table.kopf {
        width: 100%;
        margin-bottom: 14px;
        border-collapse: collapse;
    }
    table.kopf td {
        padding: 2px 0;
        vertical-align: top;
    }
    table.kopf td.label {
        font-weight: bold;
        width: 110px;
    }
    table.eintraege {
        width: 100%;
        border-collapse: collapse;
    }
    table.eintraege th, table.eintraege td {
        border: 1px solid #999;
        padding: 4px 6px;
        text-align: left;
        vertical-align: top;
    }
    table.eintraege th {
        background: #eee;
    }
    .aufgabe-hinweis {
        margin-top: 5px;
        padding-left: 6px;
        border-left: 3px solid #b6242a;
        font-size: 10px;
        color: #333;
    }
    .aufgabe-hinweis .prio-hoch {
        color: #8b0000;
        font-weight: bold;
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
</div>

<h1>Einsatztagebuch</h1>

<table class="kopf">
    <tr>
        <td class="label">Feuerwehr:</td>
        <td><?= (defined('ORG_NAME') && ORG_NAME !== '') ? htmlspecialchars(ORG_NAME) : '–' ?></td>
        <td class="label">Einsatz:</td>
        <td><?= htmlspecialchars($einsatz['kuerzel']) ?> – <?= htmlspecialchars($einsatz['name']) ?></td>
    </tr>
    <tr>
        <td class="label">Einsatzort:</td>
        <td><?= htmlspecialchars($einsatz['ort'] ?? '–') ?></td>
        <td class="label">Beginn:</td>
        <td><?= htmlspecialchars(formatDatumZeit($einsatz['beginn'])) ?></td>
    </tr>
</table>

<table class="eintraege">
    <thead>
        <tr>
            <th style="width:5%;">Lfd. Nr.</th>
            <th style="width:12%;">Uhrzeit</th>
            <th style="width:10%;">Von</th>
            <th style="width:10%;">An</th>
            <th>Inhalt</th>
        </tr>
    </thead>
    <tbody>
        <?php $lfdNr = 0; ?>
        <?php foreach ($eintraege as $e): ?>
            <?php $lfdNr++; ?>
            <tr>
                <td><?= $lfdNr ?></td>
                <td><?= datumZeitHtml($e['zeitstempel']) ?></td>
                <td><?= htmlspecialchars($e['von']) ?></td>
                <td><?= htmlspecialchars($e['an']) ?></td>
                <td>
                    <?= tagebuchInhaltHtml($e['inhalt']) ?>
                    <?php if (!empty($aufgabenJeEintrag[$e['id']])): ?>
                        <?php foreach ($aufgabenJeEintrag[$e['id']] as $a): ?>
                            <div class="aufgabe-hinweis">
                                Aufgabe (<?= htmlspecialchars(formatDatumZeit($a['erstellt_am'])) ?>,
                                <?= htmlspecialchars($a['stabsfunktion_kuerzel'] ?? '–') ?>,
                                <span class="<?= $a['prioritaet'] === 'hoch' ? 'prio-hoch' : '' ?>"><?= htmlspecialchars($a['prioritaet']) ?></span>,
                                <?= htmlspecialchars($a['status']) ?>): <?= htmlspecialchars($a['beschreibung']) ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($eintraege)): ?>
            <tr><td colspan="5">Keine Einträge vorhanden.</td></tr>
        <?php endif; ?>
    </tbody>
</table>

</body>
</html>
