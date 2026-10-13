<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDB();

// Optionaler Filter auf ein Sachgebiet, z. B. infoscreen_aufgaben.php?sachgebiet=BAZ
$sachgebietFilter = trim($_GET['sachgebiet'] ?? '');

// Angemeldet: normale Zugriffsrechte. Nicht angemeldet: ausschließlich der
// BAZ-Infoscreen und nur von freigegebenen IP-Adressen (Einstellungen) -
// alle anderen Ansichten verlangen wie gewohnt die Anmeldung.
if (!empty($_SESSION['benutzer_id'])) {
    $einsatzIds = zugreifbareEinsatzIds();
} elseif ($sachgebietFilter === 'BAZ' && sachgebietBazVorhanden($pdo) && infoscreenOhneLoginErlaubt($pdo)) {
    $einsatzIds = infoscreenEinsatzIdsOhneLogin($pdo);
} else {
    checkLogin();
}

$sql = "SELECT a.beschreibung, a.prioritaet, a.status, a.frist,
               e.kuerzel AS einsatz_kuerzel, sf.kuerzel AS stabsfunktion_kuerzel
        FROM aufgabe a
        JOIN einsatz e ON e.id = a.einsatz_id
        LEFT JOIN stabsfunktion sf ON sf.id = a.stabsfunktion_id
        WHERE a.status IN ('offen', 'in_bearbeitung') AND e.ist_bereitstellungsraum = 0";
$params = [];
if ($sachgebietFilter !== '') {
    $sql .= " AND sf.kuerzel = ?";
    $params[] = $sachgebietFilter;
}
if ($einsatzIds !== 'ALLE') {
    if (empty($einsatzIds)) {
        $aufgaben = [];
    } else {
        $ph = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sql .= " AND a.einsatz_id IN ($ph)";
        $params = array_merge($params, $einsatzIds);
    }
}
if (!isset($aufgaben)) {
    $sql .= " ORDER BY (a.frist IS NULL), a.frist ASC, a.erstellt_am DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $aufgaben = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta http-equiv="refresh" content="20">
<title>Infoscreen – Offene Aufgaben<?= $sachgebietFilter !== '' ? ' ' . htmlspecialchars($sachgebietFilter) : '' ?></title>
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
    .einsatz { white-space: nowrap; width:1%; color: #b6b6b6; }
    .sachgebiet { white-space: nowrap; width:1%; }
    .prio-hoch { color: #ff5252; font-weight: bold; }
    .frist { white-space: nowrap; width:1%; }
    .frist.ueberfaellig { color: #ff5252; font-weight: bold; }
    .status { white-space: nowrap; width:1%; color: #b6b6b6; }
    .keine { padding: 40px; text-align: center; font-size: 24px; color: #888; }
</style>
</head>
<body>

<div class="kopf">
    <h1>📋 Offene Aufgaben<?= $sachgebietFilter !== '' ? ' ' . htmlspecialchars($sachgebietFilter) : '' ?> – Live</h1>
    <div style="display:flex; align-items:center; gap:20px;">
        <div class="uhr" id="uhrzeit"></div>
        <button id="vollbildBtn" type="button" onclick="document.documentElement.requestFullscreen().catch(function(){});">
            Vollbild
        </button>
    </div>
</div>

<?php if (empty($aufgaben)): ?>
    <p class="keine">Keine offenen Aufgaben<?= $sachgebietFilter !== '' ? ' für ' . htmlspecialchars($sachgebietFilter) : '' ?> vorhanden.</p>
<?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Einsatz</th>
                <th>Sachgebiet</th>
                <th>Beschreibung</th>
                <th>Priorität</th>
                <th>Frist</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($aufgaben as $a): ?>
                <?php $istUeberfaellig = $a['frist'] && strtotime($a['frist']) < time(); ?>
                <tr>
                    <td class="einsatz"<?= einsatzKuerzelAttribute($a['einsatz_kuerzel']) ?>><?= einsatzKuerzelHtml($a['einsatz_kuerzel']) ?></td>
                    <td class="sachgebiet"><?= htmlspecialchars($a['stabsfunktion_kuerzel'] ?? '–') ?></td>
                    <td><?= htmlspecialchars($a['beschreibung']) ?></td>
                    <td class="<?= $a['prioritaet'] === 'hoch' ? 'prio-hoch' : '' ?>"><?= htmlspecialchars($a['prioritaet']) ?></td>
                    <td class="frist <?= $istUeberfaellig ? 'ueberfaellig' : '' ?>"><?= datumZeitHtml($a['frist']) ?></td>
                    <td class="status"><?= $a['status'] === 'offen' ? 'offen' : 'in Bearbeitung' ?></td>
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
