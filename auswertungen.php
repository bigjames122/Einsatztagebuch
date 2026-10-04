<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$einsatzIds = zugreifbareEinsatzIds(); // 'ALLE' oder Array erlaubter Einsatz-IDs

$flags = $pdo->query("SELECT id, name FROM tagebuch_flag ORDER BY name")->fetchAll();

$sql = "SELECT te.id, te.zeitstempel, te.von, te.an, te.inhalt,
               e.id AS einsatz_id, e.kuerzel AS einsatz_kuerzel,
               GROUP_CONCAT(tef.flag_id) AS flag_ids,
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

if (!isset($eintraege)) {
    $sql .= " GROUP BY te.id ORDER BY te.zeitstempel DESC, te.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $eintraege = $stmt->fetchAll();
}

require __DIR__ . '/includes/header.php';
?>

<h1 style="font-size:18px; margin-bottom:16px;">Auswertungen</h1>

<div class="card-full">
    <h2>Tagebucheinträge nach Flags</h2>

    <?php if (empty($flags)): ?>
        <p class="sub">Es sind noch keine Flags angelegt.</p>
    <?php else: ?>
        <p class="sub" style="margin-bottom:8px;">
            Flag(s) anklicken, um die Einträge darunter zu filtern (mehrere Flags additiv wählbar – zeigt alle Einträge, die mindestens eines der gewählten Flags haben). Kein Flag gewählt = alle Einträge.
        </p>
        <div id="flagFilterLeiste" style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:20px;">
            <?php foreach ($flags as $f): ?>
                <button type="button" class="flag-pill" data-flag-id="<?= $f['id'] ?>"
                        style="padding:7px 14px; border:1px solid #ccc; border-radius:20px; background:#fff; cursor:pointer; font-size:13px;">
                    <?= htmlspecialchars($f['name']) ?>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <p class="sub" id="trefferAnzeige" style="margin-bottom:8px;"></p>

    <div style="overflow-x:auto;">
    <table id="auswertungTabelle" style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px; width:1%; white-space:nowrap;">Zeit</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Von</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">An</th>
                <th style="padding:8px;">Text</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Flags</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Einsatz</th>
            </tr>
        </thead>
        <tbody>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($eintraege as $e): ?>
            <?php
            $zebraKlasse = ($zeilenzaehler++ % 2 === 0) ? ' row-even' : '';
            $zeitAnzeige = str_replace('T', ' ', substr($e['zeitstempel'], 0, 16));
            $zeitAnzeige = str_replace('-', '.', substr($zeitAnzeige, 0, 10)) . substr($zeitAnzeige, 10);
            ?>
            <tr class="eintrag-zeile klickbare-zeile<?= $zebraKlasse ?>" data-href="eintrag_bearbeiten.php?id=<?= $e['id'] ?>" data-flags="<?= htmlspecialchars($e['flag_ids'] ?? '') ?>" style="border-bottom:1px solid #f0f0f0; cursor:pointer;">
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($zeitAnzeige) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($e['von']) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($e['an']) ?></td>
                <td style="padding:8px;"><?= htmlspecialchars(mb_strimwidth($e['inhalt'], 0, 140, '…')) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($e['flag_namen'] ?? '–') ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($e['einsatz_kuerzel']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($eintraege)): ?>
            <tr class="keine-eintraege-zeile"><td colspan="6" style="padding:8px;" class="sub">Keine Einträge vorhanden.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>

    <div style="display:flex; gap:12px; margin-top:16px; padding-top:16px; border-top:1px solid #eee;">
        <a id="csvExportLink" href="auswertung_export.php" style="padding:10px 16px; background:#b6242a; color:#fff; border-radius:4px; text-decoration:none;">
            Als CSV exportieren
        </a>
        <a id="pdfExportLink" href="auswertung_export_pdf.php" target="_blank" style="padding:10px 16px; background:#444; color:#fff; border-radius:4px; text-decoration:none;">
            Drucken/PDF
        </a>
    </div>
</div>

<script>
(function () {
    var pillLeiste = document.getElementById('flagFilterLeiste');
    var tabelle = document.getElementById('auswertungTabelle');
    var trefferAnzeige = document.getElementById('trefferAnzeige');
    if (!tabelle) { return; }
    var tbody = tabelle.querySelector('tbody');

    tbody.querySelectorAll('.klickbare-zeile').forEach(function (zeile) {
        zeile.addEventListener('click', function () {
            window.location.href = zeile.dataset.href;
        });
    });

    var gewaehlteFlags = [];

    function datenZeilen() {
        return Array.prototype.slice.call(tbody.querySelectorAll('tr.eintrag-zeile'));
    }

    function filternUndAnzeigen() {
        var sichtbarAnzahl = 0;
        datenZeilen().forEach(function (zeile) {
            var eintragFlags = (zeile.dataset.flags || '').split(',').filter(Boolean);
            var sichtbar;
            if (gewaehlteFlags.length === 0) {
                sichtbar = true;
            } else {
                sichtbar = gewaehlteFlags.some(function (fid) { return eintragFlags.indexOf(fid) !== -1; });
            }
            zeile.style.display = sichtbar ? '' : 'none';
            if (sichtbar) { sichtbarAnzahl++; }
        });
        if (trefferAnzeige) {
            trefferAnzeige.textContent = sichtbarAnzahl + ' Eintrag' + (sichtbarAnzahl === 1 ? '' : 'e') + ' angezeigt.';
        }

        // Export-Links immer mit den aktuell gewählten Flags versehen
        var query = gewaehlteFlags.length ? ('?flags=' + gewaehlteFlags.join(',')) : '';
        var csvLink = document.getElementById('csvExportLink');
        var pdfLink = document.getElementById('pdfExportLink');
        if (csvLink) { csvLink.href = 'auswertung_export.php' + query; }
        if (pdfLink) { pdfLink.href = 'auswertung_export_pdf.php' + query; }
    }

    if (pillLeiste) {
        pillLeiste.querySelectorAll('.flag-pill').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var fid = btn.dataset.flagId;
                var index = gewaehlteFlags.indexOf(fid);
                if (index === -1) {
                    gewaehlteFlags.push(fid);
                    btn.style.background = '#b6242a';
                    btn.style.color = '#fff';
                    btn.style.borderColor = '#b6242a';
                } else {
                    gewaehlteFlags.splice(index, 1);
                    btn.style.background = '#fff';
                    btn.style.color = '#333';
                    btn.style.borderColor = '#ccc';
                }
                filternUndAnzeigen();
            });
        });
    }

    filternUndAnzeigen();
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
