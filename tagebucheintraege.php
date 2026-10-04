<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$einsatzIds = zugreifbareEinsatzIds(); // 'ALLE' oder Array erlaubter Einsatz-IDs

$erlaubteAnzahlen = ['50', '100', '200', 'alle'];
$angefordert = $_GET['anzahl'] ?? '50';
$anzahl = in_array($angefordert, $erlaubteAnzahlen, true) ? $angefordert : '50';

$sql = "SELECT te.id, te.zeitstempel, te.von, te.an, te.inhalt,
               e.id AS einsatz_id, e.kuerzel AS einsatz_kuerzel, e.name AS einsatz_name, e.status AS einsatz_status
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

if (!isset($eintraege)) {
    $sql .= " ORDER BY te.id DESC";
    if ($anzahl !== 'alle') {
        $sql .= " LIMIT " . (int) $anzahl;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $eintraege = $stmt->fetchAll();
}

// Laufende Nummer je Einsatz (nach Eingabereihenfolge, zuerst eingegebener
// Eintrag des jeweiligen Einsatzes = 1 - nicht nach taktischer Uhrzeit, damit
// nachträgliche Einträge mit früherer taktischer Zeit die bestehende
// Nummerierung nicht verschieben) - unabhängig von der hier gewählten
// Anzeigemenge/Sortierung.
$laufendeNummerJeId = [];
if (!empty($eintraege)) {
    $einsatzIdsVorhanden = array_values(array_unique(array_column($eintraege, 'einsatz_id')));
    $platzhalterEi = implode(',', array_fill(0, count($einsatzIdsVorhanden), '?'));
    $stmtNr = $pdo->prepare(
        "SELECT id, einsatz_id FROM tagebucheintrag
         WHERE einsatz_id IN ($platzhalterEi)
         ORDER BY einsatz_id, id ASC"
    );
    $stmtNr->execute($einsatzIdsVorhanden);
    $zaehlerJeEinsatz = [];
    foreach ($stmtNr->fetchAll() as $row) {
        $eid = $row['einsatz_id'];
        $zaehlerJeEinsatz[$eid] = ($zaehlerJeEinsatz[$eid] ?? 0) + 1;
        $laufendeNummerJeId[$row['id']] = $zaehlerJeEinsatz[$eid];
    }
}

// Offene Aufgaben je Eintrag (für rote Hervorhebung) und alle Aufgaben je Eintrag (für die Ausklapp-Ansicht)
$eintragIdsMitOffenerAufgabe = [];
$aufgabenJeEintrag = [];
if (!empty($eintraege)) {
    $eintragIds = array_column($eintraege, 'id');
    $platzhalter = implode(',', array_fill(0, count($eintragIds), '?'));

    $stmtOffen = $pdo->prepare(
        "SELECT DISTINCT ursprung_eintrag_id FROM aufgabe
         WHERE ursprung_eintrag_id IN ($platzhalter) AND status IN ('offen', 'in_bearbeitung')"
    );
    $stmtOffen->execute($eintragIds);
    $eintragIdsMitOffenerAufgabe = array_map('intval', array_column($stmtOffen->fetchAll(), 'ursprung_eintrag_id'));

    $stmtAufg = $pdo->prepare(
        "SELECT a.id, a.ursprung_eintrag_id, a.beschreibung, a.status, a.prioritaet, a.frist, a.erstellt_am,
                sf.kuerzel AS stabsfunktion_kuerzel
         FROM aufgabe a
         LEFT JOIN stabsfunktion sf ON sf.id = a.stabsfunktion_id
         WHERE a.ursprung_eintrag_id IN ($platzhalter)
         ORDER BY a.erstellt_am DESC"
    );
    $stmtAufg->execute($eintragIds);
    foreach ($stmtAufg->fetchAll() as $row) {
        $aufgabenJeEintrag[$row['ursprung_eintrag_id']][] = $row;
    }
}

// Aktive Einsätze für das Filter-Dropdown (nur die, die der Benutzer auch sehen darf)
$sqlAktiveEinsaetze = "SELECT kuerzel FROM einsatz WHERE status = 'aktiv' AND ist_bereitstellungsraum = 0";
$paramsAktiveEinsaetze = [];
if ($einsatzIds !== 'ALLE') {
    if (empty($einsatzIds)) {
        $aktiveEinsaetzeFuerFilter = [];
    } else {
        $platzhalterAE = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sqlAktiveEinsaetze .= " AND id IN ($platzhalterAE)";
        $paramsAktiveEinsaetze = $einsatzIds;
    }
}
if (!isset($aktiveEinsaetzeFuerFilter)) {
    $sqlAktiveEinsaetze .= " ORDER BY kuerzel";
    $stmtAE = $pdo->prepare($sqlAktiveEinsaetze);
    $stmtAE->execute($paramsAktiveEinsaetze);
    $aktiveEinsaetzeFuerFilter = array_column($stmtAE->fetchAll(), 'kuerzel');
}

// Beendete/archivierte Einsätze fürs Dropdown - nur relevant für Admin/CdS
$beendeteEinsaetzeFuerFilter = [];
$archivierteEinsaetzeFuerFilter = [];
if (darfAufgabeNachtraeglichErstellen()) {
    foreach (['beendet' => 'beendeteEinsaetzeFuerFilter', 'archiviert' => 'archivierteEinsaetzeFuerFilter'] as $statusWert => $zielVar) {
        $sqlS = "SELECT kuerzel FROM einsatz WHERE status = ? AND ist_bereitstellungsraum = 0";
        $paramsS = [$statusWert];
        if ($einsatzIds !== 'ALLE') {
            if (empty($einsatzIds)) {
                continue;
            }
            $platzhalterS = implode(',', array_fill(0, count($einsatzIds), '?'));
            $sqlS .= " AND id IN ($platzhalterS)";
            $paramsS = array_merge($paramsS, $einsatzIds);
        }
        $sqlS .= " ORDER BY kuerzel";
        $stmtS = $pdo->prepare($sqlS);
        $stmtS->execute($paramsS);
        $$zielVar = array_column($stmtS->fetchAll(), 'kuerzel');
    }
}


// --- Wiederverwendbarer Zeilen-Renderer (auch fuer AJAX-Teilaktualisierung) ---
function renderAuswertungTagebuchZeilen($eintraege, $eintragIdsMitOffenerAufgabe, $aufgabenJeEintrag, $laufendeNummerJeId) {
?>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($eintraege as $e): ?>
            <?php
            $hatOffeneAufgabe = in_array((int) $e['id'], $eintragIdsMitOffenerAufgabe, true);
            $aufgabenDesEintrags = $aufgabenJeEintrag[$e['id']] ?? [];
            $eintragDatum = substr($e['zeitstempel'], 0, 10);
            $eintragUhrzeit = substr($e['zeitstempel'], 11, 5);
            $zeitAnzeige = ($eintragDatum === date('Y-m-d'))
                ? $eintragUhrzeit
                : str_replace('-', '.', $eintragDatum) . ' ' . $eintragUhrzeit;
            $zebraKlasse = (!$hatOffeneAufgabe && $zeilenzaehler % 2 === 0) ? ' row-even' : '';
            $zeilenzaehler++;
            ?>
            <tr class="eintrag-zeile<?= $zebraKlasse ?>" data-einsatz-status="<?= htmlspecialchars($e['einsatz_status']) ?>" style="border-bottom:1px solid #f0f0f0;<?= $hatOffeneAufgabe ? ' background:#fdecea;' : '' ?>">
                <td style="padding:8px;">
                    <?php if (!empty($aufgabenDesEintrags)): ?>
                        <button type="button" class="aufgaben-toggle" data-target="aufg-<?= $e['id'] ?>"
                                style="background:none; border:1px solid #ccc; border-radius:4px; width:24px; height:24px; cursor:pointer; line-height:1;">▸</button>
                    <?php endif; ?>
                </td>
                <td style="padding:8px; white-space:nowrap;"><?= $laufendeNummerJeId[$e['id']] ?? '–' ?></td>
                <td class="klickbare-zelle" data-href="eintrag_bearbeiten.php?id=<?= $e['id'] ?>" data-sort="<?= htmlspecialchars($e['zeitstempel']) ?>" style="padding:8px; white-space:nowrap; cursor:pointer;"><?= htmlspecialchars($zeitAnzeige) ?></td>
                <td class="klickbare-zelle" data-href="eintrag_bearbeiten.php?id=<?= $e['id'] ?>" style="padding:8px; white-space:nowrap; cursor:pointer;"><?= htmlspecialchars($e['von']) ?></td>
                <td class="klickbare-zelle" data-href="eintrag_bearbeiten.php?id=<?= $e['id'] ?>" style="padding:8px; white-space:nowrap; cursor:pointer;"><?= htmlspecialchars($e['an']) ?></td>
                <td class="klickbare-zelle" data-href="eintrag_bearbeiten.php?id=<?= $e['id'] ?>" style="padding:8px; cursor:pointer;" data-filtertext="<?= htmlspecialchars($e['inhalt']) ?>"><?= htmlspecialchars(mb_strimwidth($e['inhalt'], 0, 120, '…')) ?></td>
                <td class="klickbare-zelle" data-href="eintrag_bearbeiten.php?id=<?= $e['id'] ?>" style="padding:8px; white-space:nowrap; cursor:pointer;"><?= htmlspecialchars($e['einsatz_kuerzel']) ?></td>
                <?php if (darfAufgabeNachtraeglichErstellen()): ?>
                    <td style="padding:8px; white-space:nowrap;">
                        <a href="aufgabe_aus_eintrag.php?eintrag_id=<?= $e['id'] ?>" class="icon-btn" title="Aufgabe aus diesem Eintrag erstellen">➡️</a>
                    </td>
                <?php endif; ?>
            </tr>
            <?php if (!empty($aufgabenDesEintrags)): ?>
                <tr id="aufg-<?= $e['id'] ?>" class="aufgaben-zeile" style="display:none;">
                    <td></td>
                    <td colspan="7" style="padding:4px 8px 16px;">
                        <div style="background:#f9f9f9; border-radius:4px; padding:10px;">
                            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                                <?php $innererZaehler = 0; ?>
                                <?php foreach ($aufgabenDesEintrags as $a): ?>
                                    <?php $innereZebra = ($innererZaehler++ % 2 === 0) ? ' row-even' : ''; ?>
                                    <tr class="klickbare-zeile<?= $innereZebra ?>" data-href="aufgabe_bearbeiten.php?id=<?= $a['id'] ?>" style="border-bottom:1px solid #eee; cursor:pointer;">
                                        <td style="padding:4px 8px 4px 0; white-space:nowrap; color:#6b6b6b;"><?= htmlspecialchars(str_replace('-', '.', substr($a['erstellt_am'], 0, 10)) . ' ' . substr($a['erstellt_am'], 11, 5)) ?></td>
                                        <td style="padding:4px 8px;"><?= htmlspecialchars($a['beschreibung']) ?></td>
                                        <td style="padding:4px 8px; white-space:nowrap;"><?= htmlspecialchars($a['stabsfunktion_kuerzel'] ?? '–') ?></td>
                                        <td style="padding:4px 8px; white-space:nowrap;<?= $a['prioritaet'] === 'hoch' ? ' color:#8b0000; font-weight:bold;' : '' ?>"><?= htmlspecialchars($a['prioritaet']) ?></td>
                                        <td style="padding:4px 8px; white-space:nowrap;"><?= htmlspecialchars($a['status']) ?></td>
                                        <td style="padding:4px 0; white-space:nowrap;">
                                            <?= $a['frist'] ? htmlspecialchars(str_replace('T', ' ', substr($a['frist'], 0, 16))) : '–' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (empty($eintraege)): ?>
            <tr class="keine-eintraege-zeile"><td colspan="8" style="padding:8px;" class="sub">Keine Einträge vorhanden.</td></tr>
        <?php endif; ?>
<?php
}

// --- AJAX-Teilaktualisierung: nur die Tabellenzeilen liefern ---
if (($_GET['partial'] ?? '') === 'eintraege') {
    renderAuswertungTagebuchZeilen($eintraege, $eintragIdsMitOffenerAufgabe, $aufgabenJeEintrag, $laufendeNummerJeId);
    exit;
}

require __DIR__ . '/includes/header.php';
?>

<h1 style="font-size:18px; margin-bottom:16px; display:flex; align-items:center; gap:16px;">
    Tagebucheinträge
    <a href="#" onclick="window.open('infoscreen_tagebuch.php', 'infoscreenTagebuch', 'width=' + screen.width + ',height=' + screen.height); return false;"
       style="font-size:13px; font-weight:normal;">🖥️ Infoscreen öffnen</a>
</h1>

<div class="card-full">
    <div style="overflow-x:auto;">
    <table id="alleEintraegeTabelle" style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px; width:1%; white-space:nowrap;"></th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Nr.</th>
                <th class="sortierbar" data-index="2" style="padding:8px; width:1%; white-space:nowrap; cursor:pointer;">Zeit <span class="sort-pfeil"></span></th>
                <th class="sortierbar" data-index="3" style="padding:8px; width:1%; white-space:nowrap; cursor:pointer;">Von <span class="sort-pfeil"></span></th>
                <th class="sortierbar" data-index="4" style="padding:8px; width:1%; white-space:nowrap; cursor:pointer;">An <span class="sort-pfeil"></span></th>
                <th class="sortierbar" data-index="5" style="padding:8px; cursor:pointer;">Text <span class="sort-pfeil"></span></th>
                <th class="sortierbar" data-index="6" style="padding:8px; width:1%; white-space:nowrap; cursor:pointer;">Einsatz <span class="sort-pfeil"></span></th>
                <?php if (darfAufgabeNachtraeglichErstellen()): ?>
                    <th style="padding:8px; width:1%; white-space:nowrap;"></th>
                <?php endif; ?>
            </tr>
            <tr class="filter-zeile">
                <td></td>
                <td></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="2" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="3" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="4" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="5" placeholder="Filter…"></td>
                <td style="padding:4px 8px;">
                    <select class="tabellen-filter einsatz-status-filter" data-index="6" style="width:100%; padding:5px 6px; border:1px solid #ddd; border-radius:4px; font-size:12px;">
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
                <?php if (darfAufgabeNachtraeglichErstellen()): ?>
                    <td></td>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php renderAuswertungTagebuchZeilen($eintraege, $eintragIdsMitOffenerAufgabe, $aufgabenJeEintrag, $laufendeNummerJeId); ?>
        </tbody>
    </table>
    </div>

    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-top:16px; padding-top:16px; border-top:1px solid #eee;">
        <div>
            <span class="sub">Anzeigen: </span>
            <?php foreach ($erlaubteAnzahlen as $option): ?>
                <?php if ($option === $anzahl): ?>
                    <strong style="margin-right:10px;"><?= $option === 'alle' ? 'alle' : $option ?></strong>
                <?php else: ?>
                    <a href="?anzahl=<?= $option ?>" style="margin-right:10px;"><?= $option === 'alle' ? 'alle' : $option ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <a href="tagebuch_export.php?anzahl=<?= htmlspecialchars($anzahl) ?>"
           style="padding:10px 16px; background:#b6242a; color:#fff; border-radius:4px; text-decoration:none;">
            Als CSV exportieren
        </a>
    </div>
</div>

<script>
(function () {
    var tabelle = document.getElementById('alleEintraegeTabelle');
    if (!tabelle) { return; }
    var tbody = tabelle.querySelector('tbody');

    function datenZeilen() {
        return Array.prototype.slice.call(tbody.querySelectorAll('tr.eintrag-zeile'));
    }

    function bindeZeilenEvents() {
        tbody.querySelectorAll('.klickbare-zelle').forEach(function (zelle) {
            zelle.addEventListener('click', function () {
                window.location.href = zelle.dataset.href;
            });
        });
        tbody.querySelectorAll('.klickbare-zeile').forEach(function (zeile) {
            zeile.addEventListener('click', function () {
                window.location.href = zeile.dataset.href;
            });
        });
        tbody.querySelectorAll('.aufgaben-toggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var zeile = document.getElementById(btn.dataset.target);
                var offen = zeile.style.display !== 'none';
                zeile.style.display = offen ? 'none' : 'table-row';
                btn.textContent = offen ? '▸' : '▾';
            });
        });
    }

    // Kein aktiver Standard-Sort: die Server-Reihenfolge (Eingabereihenfolge,
    // zuletzt eingegeben zuerst) bleibt bestehen, bis aktiv auf eine Spalte
    // geklickt wird - z.B. um nach taktischer Uhrzeit zu sortieren.
    var aktuellerSort = { index: null, richtung: -1 };

    function wendeSortAn() {
        if (aktuellerSort.index === null) { return; }
        var index = aktuellerSort.index;
        var zeilen = datenZeilen();
        zeilen.sort(function (a, b) {
            var zellElA = a.children[index];
            var zellElB = b.children[index];
            var zellA = (zellElA.dataset.sort || zellElA.textContent).trim().toLowerCase();
            var zellB = (zellElB.dataset.sort || zellElB.textContent).trim().toLowerCase();
            if (zellA < zellB) return -1 * aktuellerSort.richtung;
            if (zellA > zellB) return 1 * aktuellerSort.richtung;
            return 0;
        });
        zeilen.forEach(function (zeile) {
            tbody.appendChild(zeile);
            var naechste = zeile.nextElementSibling;
            if (naechste && naechste.classList.contains('aufgaben-zeile')) {
                tbody.appendChild(naechste);
            }
        });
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
        var exakt = {};
        var statusFilter = null;
        filterEingaben.forEach(function (input) {
            var wert = input.value.trim();
            if (input.classList.contains('einsatz-status-filter') && wert.indexOf('__') === 0) {
                statusFilter = wert.replace(/__/g, ''); // "aktiv" | "beendet" | "archiviert"
                return;
            }
            wert = wert.toLowerCase();
            if (wert !== '') {
                filter[input.dataset.index] = wert;
                exakt[input.dataset.index] = (input.tagName === 'SELECT');
            }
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
                    var treffer = exakt[index] ? (text === filter[index]) : (text.indexOf(filter[index]) !== -1);
                    if (!treffer) {
                        sichtbar = false;
                        break;
                    }
                }
            }
            zeile.style.display = sichtbar ? '' : 'none';
            var aufgabenZeile = zeile.nextElementSibling;
            if (aufgabenZeile && aufgabenZeile.classList.contains('aufgaben-zeile') && !sichtbar) {
                aufgabenZeile.style.display = 'none';
            }
        });
    }
    filterEingaben.forEach(function (input) {
        input.addEventListener('input', filternAnwenden);
        input.addEventListener('change', filternAnwenden);
    });

    bindeZeilenEvents();
    wendeSortAn();
    filternAnwenden(); // Default "Aktive Einsätze" direkt beim Laden anwenden

    // Automatische Teilaktualisierung: nur die Tabellenzeilen neu laden
    var aktuelleAnzahl = <?= json_encode($anzahl) ?>;
    function aktualisieren() {
        fetch('tagebucheintraege.php?anzahl=' + encodeURIComponent(aktuelleAnzahl) + '&partial=eintraege', { cache: 'no-store' })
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
