<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$einsatzIds = zugreifbareEinsatzIds();

$sql = "SELECT te.id, te.zeitstempel, te.von, te.an, te.inhalt, e.kuerzel AS einsatz_kuerzel
        FROM tagebucheintrag te
        JOIN einsatz e ON e.id = te.einsatz_id
        WHERE e.ist_bereitstellungsraum = 0";
$params = [];
if ($einsatzIds !== 'ALLE') {
    if (empty($einsatzIds)) {
        $eintraege = [];
    } else {
        $ph = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sql .= " AND te.einsatz_id IN ($ph)";
        $params = $einsatzIds;
    }
}
if (!isset($eintraege)) {
    $sql .= " ORDER BY " . eintragPositionSql() . " DESC, te.zeitstempel DESC, te.id DESC LIMIT 40";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $eintraege = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta http-equiv="refresh" content="20">
<title>Infoscreen – Einsatztagebuch</title>
<style>
    * { box-sizing: border-box; }
    html, body {
        margin: 0;
        height: 100%;
        background: #111;
        color: #f2f2f2;
        font-family: "Segoe UI", Arial, sans-serif;
    }
    .kopf {
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #b6242a;
        padding: 18px 28px;
    }
    .kopf h1 {
        margin: 0;
        font-size: 28px;
    }
    .kopf .uhr {
        font-size: 20px;
        opacity: 0.9;
    }
    #vollbildBtn {
        padding: 10px 18px;
        font-size: 16px;
        background: #fff;
        color: #b6242a;
        border: none;
        border-radius: 4px;
        cursor: pointer;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        font-size: 22px;
    }
    th, td {
        padding: 14px 20px;
        text-align: left;
        border-bottom: 1px solid #333;
    }
    th {
        font-size: 16px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #b6b6b6;
        border-bottom: 2px solid #b6242a;
    }
    tr:nth-child(even) {
        background: #1a1a1a;
    }
    .zeit { white-space: nowrap; color: #ff8a8a; font-weight: bold; width:1%; }
    .von-an { white-space: nowrap; width:1%; }
    .einsatz { white-space: nowrap; width:1%; color: #b6b6b6; }
    .keine { padding: 40px; text-align: center; font-size: 24px; color: #888; }
    .etb-aufgabe { display: inline-block; background: #0c447c; color: #e6f1fb; border-radius: 4px; padding: 0 8px; font-weight: bold; white-space: nowrap; }
    .etb-aufgabe.erledigt { background: #27500a; color: #eaf3de; }
    .etb-aufgabe.abgebrochen { background: #555; color: #eee; }
    .etb-herkunft { color: #9a9a9a; }
</style>
</head>
<body>

<div class="kopf">
    <h1>📖 Einsatztagebuch – Live</h1>
    <div style="display:flex; align-items:center; gap:20px;">
        <div class="uhr" id="uhrzeit"></div>
        <button id="vollbildBtn" type="button" onclick="document.documentElement.requestFullscreen().catch(function(){});">
            Vollbild
        </button>
    </div>
</div>

<?php if (empty($eintraege)): ?>
    <p class="keine">Keine Tagebucheinträge vorhanden.</p>
<?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Zeit</th>
                <th>Von</th>
                <th>An</th>
                <th>Text</th>
                <th>Einsatz</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($eintraege as $e): ?>
                <tr>
                    <td class="zeit"><?= datumZeitHtml($e['zeitstempel']) ?></td>
                    <td class="von-an"><?= htmlspecialchars($e['von']) ?></td>
                    <td class="von-an"><?= htmlspecialchars($e['an']) ?></td>
                    <td><?= tagebuchInhaltHtml($e['inhalt']) ?></td>
                    <td class="einsatz"<?= einsatzKuerzelAttribute($e['einsatz_kuerzel']) ?>><?= einsatzKuerzelHtml($e['einsatz_kuerzel']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<script>
    function uhrAktualisieren() {
        var el = document.getElementById('uhrzeit');
        if (el) { el.textContent = new Date().toLocaleTimeString('de-AT'); }
    }
    uhrAktualisieren();
    setInterval(uhrAktualisieren, 1000);
</script>

</body>
</html>
