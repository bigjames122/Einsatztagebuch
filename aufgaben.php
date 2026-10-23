<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$einsatzIds = zugreifbareEinsatzIds(); // 'ALLE' oder Array erlaubter Einsatz-IDs

// Eigene Sachgebiete (für "Mir zugewiesen" und die Default-Ansicht)
$stmtMeineSg = $pdo->prepare("SELECT stabsfunktion_id FROM person_stabsfunktion WHERE person_id = ?");
$stmtMeineSg->execute([$_SESSION['person_id'] ?? 0]);
$meineStabsfunktionIds = array_map('intval', array_column($stmtMeineSg->fetchAll(), 'stabsfunktion_id'));
$hatEigeneSachgebiete = !empty($meineStabsfunktionIds);

// --- Ansicht bestimmen ---------------------------------------------------
$erlaubteAnsichten = ['mir', 'offen', 'alle'];
if (isset($_GET['ansicht'])) {
    $ansicht = in_array($_GET['ansicht'], $erlaubteAnsichten, true) ? $_GET['ansicht'] : 'offen';
} else {
    // Standard: "Mir zugewiesen", falls der Benutzer Sachgebiete hat - sonst "Offene" wie bisher
    $ansicht = $hatEigeneSachgebiete ? 'mir' : 'offen';
}

$sql = "SELECT a.id, a.beschreibung, a.prioritaet, a.status, a.frist, a.erstellt_am,
               a.ursprung_eintrag_id,
               e.id AS einsatz_id, e.kuerzel AS einsatz_kuerzel, e.status AS einsatz_status,
               sf.kuerzel AS stabsfunktion_kuerzel
        FROM aufgabe a
        JOIN einsatz e ON e.id = a.einsatz_id
        LEFT JOIN stabsfunktion sf ON sf.id = a.stabsfunktion_id
        WHERE 1=1";
$params = [];

if ($einsatzIds !== 'ALLE') {
    if (empty($einsatzIds)) {
        $aufgaben = [];
    } else {
        $platzhalter = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sql .= " AND a.einsatz_id IN ($platzhalter)";
        $params = $einsatzIds;
    }
}

// Archivierte Einsätze nur für wer Archiv-Berechtigung ODER Admin/CdS ist
// (letztere brauchen sie für die "Archivierte Einsätze"-Filteroption unten).
if (empty($_SESSION['zugriff_archiv']) && !darfAufgabeNachtraeglichErstellen()) {
    $sql .= " AND e.status != 'archiviert'";
}

if ($ansicht === 'offen') {
    $sql .= " AND a.status IN ('offen', 'in_bearbeitung')";
} elseif ($ansicht === 'mir') {
    if (empty($meineStabsfunktionIds)) {
        $aufgaben = [];
    } else {
        $platzhalterSg = implode(',', array_fill(0, count($meineStabsfunktionIds), '?'));
        $sql .= " AND a.stabsfunktion_id IN ($platzhalterSg) AND a.status IN ('offen', 'in_bearbeitung')";
        $params = array_merge($params, $meineStabsfunktionIds);
    }
}

if (!isset($aufgaben)) {
    $sql .= " ORDER BY (a.frist IS NULL), a.frist ASC, a.erstellt_am DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $aufgaben = $stmt->fetchAll();
}

// Einsätze fürs Filter-Dropdown (aktiv für alle, beendet/archiviert nur Admin/CdS)
function ladeEinsaetzeFuerFilter(PDO $pdo, string $status, $einsatzIds): array {
    $sql = "SELECT kuerzel FROM einsatz WHERE status = ? AND ist_bereitstellungsraum = 0";
    $params = [$status];
    if ($einsatzIds !== 'ALLE') {
        if (empty($einsatzIds)) {
            return [];
        }
        $platzhalter = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sql .= " AND id IN ($platzhalter)";
        $params = array_merge($params, $einsatzIds);
    }
    $sql .= " ORDER BY kuerzel";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return array_column($stmt->fetchAll(), 'kuerzel');
}

$aktiveEinsaetzeFuerFilter = ladeEinsaetzeFuerFilter($pdo, 'aktiv', $einsatzIds);
$beendeteEinsaetzeFuerFilter = [];
$archivierteEinsaetzeFuerFilter = [];
if (darfAufgabeNachtraeglichErstellen()) {
    $beendeteEinsaetzeFuerFilter = ladeEinsaetzeFuerFilter($pdo, 'beendet', $einsatzIds);
    $archivierteEinsaetzeFuerFilter = ladeEinsaetzeFuerFilter($pdo, 'archiviert', $einsatzIds);
}


// --- Wiederverwendbarer Zeilen-Renderer (auch fuer AJAX-Teilaktualisierung) ---
function renderAufgabenZeilen($aufgaben) {
?>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($aufgaben as $a): ?>
            <?php
            $istErledigtOderAbgebrochen = in_array($a['status'], ['erledigt', 'abgebrochen'], true);
            $istUeberfaellig = $a['frist'] && !$istErledigtOderAbgebrochen && strtotime($a['frist']) < time();
            $zebraKlasse = (!$istUeberfaellig && $zeilenzaehler % 2 === 0) ? ' row-even' : '';
            $zeilenzaehler++;
            ?>
            <tr class="aufgabe-zeile<?= $zebraKlasse ?>" data-einsatz-status="<?= htmlspecialchars($a['einsatz_status']) ?>" style="border-bottom:1px solid #f0f0f0;<?= $istUeberfaellig ? ' background:#fdecea;' : '' ?>">
                <td class="klickbare-zelle" data-href="aufgabe_bearbeiten.php?id=<?= $a['id'] ?>" style="padding:8px; white-space:nowrap; cursor:pointer;"<?= einsatzKuerzelAttribute($a['einsatz_kuerzel']) ?>><?= einsatzKuerzelHtml($a['einsatz_kuerzel']) ?></td>
                <td class="klickbare-zelle" data-href="aufgabe_bearbeiten.php?id=<?= $a['id'] ?>" style="padding:8px; max-width:360px; cursor:pointer;"><?= htmlspecialchars($a['beschreibung']) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($a['stabsfunktion_kuerzel'] ?? '–') ?></td>
                <td style="padding:8px; white-space:nowrap;<?= $a['prioritaet'] === 'hoch' ? ' color:#8b0000; font-weight:bold;' : '' ?>"><?= htmlspecialchars($a['prioritaet']) ?></td>
                <td style="padding:8px; white-space:nowrap;"<?= datumZeitAttribute($a['frist']) ?>><?= datumZeitHtml($a['frist']) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($a['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($aufgaben)): ?>
            <tr class="keine-eintraege-zeile"><td colspan="6" style="padding:8px;" class="sub">Keine Aufgaben vorhanden.</td></tr>
        <?php endif; ?>
<?php
}

// --- AJAX-Teilaktualisierung: nur die Tabellenzeilen liefern ---
if (($_GET['partial'] ?? '') === 'aufgaben') {
    renderAufgabenZeilen($aufgaben);
    exit;
}

require __DIR__ . '/includes/header.php';
?>

<h1 style="font-size:18px; margin-bottom:16px; display:flex; align-items:center; gap:16px;">
    Aufgaben
    <a href="#" onclick="window.open('infoscreen_aufgaben.php', 'infoscreenAufgaben', 'width=' + screen.width + ',height=' + screen.height); return false;"
       style="font-size:13px; font-weight:normal;">🖥️ Infoscreen öffnen</a>
</h1>

<div class="card-full">
    <p class="sub" style="margin-bottom:12px;">
        Ansicht:
        <?= $ansicht === 'mir' ? '<strong>Mir zugewiesen</strong>' : '<a href="?ansicht=mir">Mir zugewiesen</a>' ?>
        ·
        <?= $ansicht === 'offen' ? '<strong>Offene</strong>' : '<a href="?ansicht=offen">Offene</a>' ?>
        ·
        <?= $ansicht === 'alle' ? '<strong>Alle</strong>' : '<a href="?ansicht=alle">Alle</a>' ?>
    </p>

    <div style="overflow-x:auto;">
    <table id="aufgabenTabelle" style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th class="sortierbar" data-index="0" style="padding:8px; cursor:pointer;">Einsatz <span class="sort-pfeil"></span></th>
                <th class="sortierbar" data-index="1" style="padding:8px; cursor:pointer;">Beschreibung <span class="sort-pfeil"></span></th>
                <th class="sortierbar" data-index="2" style="padding:8px; cursor:pointer;">Sachgebiet <span class="sort-pfeil"></span></th>
                <th class="sortierbar" data-index="3" style="padding:8px; cursor:pointer;">Priorität <span class="sort-pfeil"></span></th>
                <th class="sortierbar" data-index="4" style="padding:8px; cursor:pointer;">Frist <span class="sort-pfeil"></span></th>
                <th class="sortierbar" data-index="5" style="padding:8px; cursor:pointer;">Status <span class="sort-pfeil"></span></th>
            </tr>
            <tr class="filter-zeile">
                <td style="padding:4px 8px;">
                    <select class="tabellen-filter einsatz-status-filter" data-index="0" style="width:100%; padding:5px 6px; border:1px solid #ddd; border-radius:4px; font-size:12px;">
                        <option value="__aktiv__" selected>Aktive Einsätze</option>
                        <?php foreach ($aktiveEinsaetzeFuerFilter as $kuerzel): ?>
                            <option value="<?= htmlspecialchars($kuerzel) ?>"><?= htmlspecialchars($kuerzel) ?></option>
                        <?php endforeach; ?>
                        <?php if (darfAufgabeNachtraeglichErstellen()): ?>
                            <?php if (!empty($beendeteEinsaetzeFuerFilter)): ?>
                                <optgroup label="Beendet">
                                    <option value="__beendet__">Alle beendeten</option>
                                    <?php foreach ($beendeteEinsaetzeFuerFilter as $kuerzel): ?>
                                        <option value="<?= htmlspecialchars($kuerzel) ?>"><?= htmlspecialchars($kuerzel) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                            <?php if (!empty($archivierteEinsaetzeFuerFilter)): ?>
                                <optgroup label="Archiviert">
                                    <option value="__archiviert__">Alle archivierten</option>
                                    <?php foreach ($archivierteEinsaetzeFuerFilter as $kuerzel): ?>
                                        <option value="<?= htmlspecialchars($kuerzel) ?>"><?= htmlspecialchars($kuerzel) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        <?php endif; ?>
                    </select>
                </td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="1" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="2" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="3" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="4" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="5" placeholder="Filter…"></td>
            </tr>
        </thead>
        <tbody>
        <?php renderAufgabenZeilen($aufgaben); ?>
        </tbody>
    </table>
    </div>
</div>

<script>
(function () {
    var tabelle = document.getElementById('aufgabenTabelle');
    if (!tabelle) { return; }
    var tbody = tabelle.querySelector('tbody');

    function datenZeilen() {
        return Array.prototype.slice.call(tbody.querySelectorAll('tr.aufgabe-zeile'));
    }

    function bindeZeilenEvents() {
        tbody.querySelectorAll('.klickbare-zelle').forEach(function (zelle) {
            zelle.addEventListener('click', function () {
                window.location.href = zelle.dataset.href;
            });
        });
    }

    var aktuellerSort = { index: null, richtung: 1 };
    function wendeSortAn() {
        if (aktuellerSort.index === null) { return; }
        var index = aktuellerSort.index;
        var zeilen = datenZeilen();
        zeilen.sort(function (a, b) {
            var zellA = (a.children[index].dataset.sort || a.children[index].textContent).trim().toLowerCase();
            var zellB = (b.children[index].dataset.sort || b.children[index].textContent).trim().toLowerCase();
            if (zellA < zellB) return -1 * aktuellerSort.richtung;
            if (zellA > zellB) return 1 * aktuellerSort.richtung;
            return 0;
        });
        zeilen.forEach(function (zeile) { tbody.appendChild(zeile); });
    }

    tabelle.querySelectorAll('th.sortierbar').forEach(function (th) {
        th.addEventListener('click', function () {
            var index = parseInt(th.dataset.index, 10);
            if (aktuellerSort.index === index) {
                aktuellerSort.richtung *= -1;
            } else {
                aktuellerSort.index = index;
                aktuellerSort.richtung = 1;
            }
            tabelle.querySelectorAll('.sort-pfeil').forEach(function (p) { p.textContent = ''; });
            th.querySelector('.sort-pfeil').textContent = aktuellerSort.richtung === 1 ? '▲' : '▼';
            wendeSortAn();
        });
    });

    var filterEingaben = tabelle.querySelectorAll('.tabellen-filter');
    function filternAnwenden() {
        var filter = {};
        var statusFilter = null;
        filterEingaben.forEach(function (input) {
            var wert = input.value.trim();
            if (input.classList.contains('einsatz-status-filter') && wert.indexOf('__') === 0) {
                statusFilter = wert.replace(/__/g, '');
                return;
            }
            wert = wert.toLowerCase();
            if (wert !== '') { filter[input.dataset.index] = wert; }
        });

        datenZeilen().forEach(function (zeile) {
            var sichtbar = true;
            if (statusFilter !== null && zeile.dataset.einsatzStatus !== statusFilter) {
                sichtbar = false;
            }
            if (sichtbar) {
                for (var index in filter) {
                    var zelle = zeile.children[index];
                    var text = (zelle.dataset.filtertext || zelle.textContent).toLowerCase();
                    if (text.indexOf(filter[index]) === -1) {
                        sichtbar = false;
                        break;
                    }
                }
            }
            zeile.style.display = sichtbar ? '' : 'none';
        });
    }
    filterEingaben.forEach(function (input) {
        input.addEventListener('input', filternAnwenden);
        input.addEventListener('change', filternAnwenden);
    });

    bindeZeilenEvents();
    filternAnwenden(); // Default "Aktive Einsätze" direkt beim Laden anwenden

    // Automatische Teilaktualisierung: nur die Tabellenzeilen neu laden
    var aktuelleAnsicht = <?= json_encode($ansicht) ?>;
    function aktualisieren() {
        fetch('aufgaben.php?ansicht=' + encodeURIComponent(aktuelleAnsicht) + '&partial=aufgaben', { cache: 'no-store' })
            .then(function (r) { return r.text(); })
            .then(function (html) {
                tbody.innerHTML = html;
                bindeZeilenEvents();
                wendeSortAn();
                filternAnwenden();
            })
            .catch(function () {});
    }
    setInterval(aktualisieren, 20000);
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
