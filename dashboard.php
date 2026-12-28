<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$einsatzIds = zugreifbareEinsatzIds(); // 'ALLE' (String) oder Array von Einsatz-IDs

// --- Neuer Tagebucheintrag (Formular am Dashboard) ------------------------
$neuerEintragFehler = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'neuer_eintrag') {
    $formEinsatzId            = (int) ($_POST['einsatz_id'] ?? 0);
    $formZeitstempel          = $_POST['zeitstempel'] ?? '';
    $formVon                  = trim($_POST['von'] ?? '');
    $formAn                   = trim($_POST['an'] ?? '');
    $formInhalt                = trim($_POST['inhalt'] ?? '');
    $formFlagIds               = array_map('intval', $_POST['flag_ids'] ?? []);
    // Aufgabe direkt beim Eintragen generieren: nur Admin/Chef des Stabes (serverseitig, nicht nur ausgeblendet)
    $formAufgabeGenerieren     = darfAufgabeNachtraeglichErstellen() && isset($_POST['aufgabe_generieren']);
    $formAufgabeBeschreibung   = trim($_POST['aufgabe_beschreibung'] ?? '');
    $formAufgabeStabsfunktion  = ($_POST['aufgabe_stabsfunktion_id'] ?? '') !== '' ? (int) $_POST['aufgabe_stabsfunktion_id'] : null;
    $formAufgabePrioritaet     = $_POST['aufgabe_prioritaet'] ?? 'normal';
    $formAufgabeFrist          = ($_POST['aufgabe_frist'] ?? '') !== '' ? $_POST['aufgabe_frist'] : null;

    $stmtEinsatzCheck = $pdo->prepare("SELECT status FROM einsatz WHERE id = ?");
    $stmtEinsatzCheck->execute([$formEinsatzId]);
    $formEinsatzRow = $stmtEinsatzCheck->fetch();

    $formHatZugriff = $formEinsatzRow && ($einsatzIds === 'ALLE' || in_array($formEinsatzId, $einsatzIds, true));
    if ($formEinsatzRow && $formEinsatzRow['status'] === 'archiviert' && empty($_SESSION['zugriff_archiv'])) {
        $formHatZugriff = false;
    }

    if (!$formHatZugriff) {
        $neuerEintragFehler = 'Kein Zugriff auf den gewählten Einsatz.';
    } elseif ($formZeitstempel === '' || $formInhalt === '') {
        $neuerEintragFehler = 'Einsatz, Wann und der Text sind erforderlich.';
    } elseif (($vonAnFehler = vonAnFehler($pdo, $formVon, $formAn)) !== null) {
        $neuerEintragFehler = $vonAnFehler;
    } else {
        $pdo->prepare(
            "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
             VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([$formEinsatzId, $formZeitstempel, $_SESSION['benutzer_id'], $formVon, $formAn, $formInhalt]);
        $neuerEintragId = (int) $pdo->lastInsertId();

        foreach ($formFlagIds as $flagId) {
            $pdo->prepare("INSERT INTO tagebucheintrag_flag (tagebucheintrag_id, flag_id) VALUES (?, ?)")
                ->execute([$neuerEintragId, $flagId]);
        }

        if ($formAufgabeGenerieren) {
            aufgabeAusEintragAnlegen(
                $pdo,
                ['id' => $neuerEintragId, 'einsatz_id' => $formEinsatzId, 'zeitstempel' => $formZeitstempel, 'inhalt' => $formInhalt],
                $formAufgabeBeschreibung, $formAufgabeStabsfunktion, $formAufgabePrioritaet, $formAufgabeFrist, (int) $_SESSION['benutzer_id']
            );
        }

        // Zuletzt verwendeten Einsatz für das nächste Formular merken
        $_SESSION['letzter_einsatz_id'] = $formEinsatzId;

        header('Location: dashboard.php');
        exit;
    }
}

// Einsätze, Flags und Sachgebiete fürs Eingabeformular
$einsaetzeFuerFormular = [];
if ($einsatzIds === 'ALLE' || !empty($einsatzIds)) {
    $sqlEinsaetzeForm = "SELECT id, kuerzel, name FROM einsatz WHERE status = 'aktiv' AND ist_bereitstellungsraum = 0";
    $paramsEinsaetzeForm = [];
    if ($einsatzIds !== 'ALLE') {
        $platzhalterEF = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sqlEinsaetzeForm .= " AND id IN ($platzhalterEF)";
        $paramsEinsaetzeForm = $einsatzIds;
    }
    $sqlEinsaetzeForm .= " ORDER BY kuerzel";
    $stmtEinsaetzeForm = $pdo->prepare($sqlEinsaetzeForm);
    $stmtEinsaetzeForm->execute($paramsEinsaetzeForm);
    $einsaetzeFuerFormular = $stmtEinsaetzeForm->fetchAll();
}
$flagsFuerFormular = ladeFlags($pdo);
$stabsfunktionenFuerFormular = $pdo->query("SELECT id, kuerzel, bezeichnung FROM stabsfunktion ORDER BY kuerzel")->fetchAll();

/**
 * Zählt Zeilen einer Tabelle mit optionalem Filter auf zugreifbare Einsätze.
 * $spalte ist die Spalte, über die gefiltert wird (id bei einsatz selbst,
 * einsatz_id bei allen anderen Tabellen).
 */
function zaehleMitZugriff(PDO $pdo, string $sql, string $spalte, $einsatzIds): int {
    if ($einsatzIds === 'ALLE') {
        $stmt = $pdo->query($sql);
        return (int) ($stmt->fetch()['n'] ?? 0);
    }
    if (empty($einsatzIds)) {
        return 0;
    }
    $platzhalter = implode(',', array_fill(0, count($einsatzIds), '?'));
    $stmt = $pdo->prepare($sql . " AND {$spalte} IN ($platzhalter)");
    $stmt->execute($einsatzIds);
    return (int) ($stmt->fetch()['n'] ?? 0);
}

$anzahlAktiv = zaehleMitZugriff(
    $pdo,
    "SELECT COUNT(*) AS n FROM einsatz WHERE status = 'aktiv' AND ist_bereitstellungsraum = 0",
    'id',
    $einsatzIds
);

$anzahlOffen = zaehleMitZugriff(
    $pdo,
    "SELECT COUNT(*) AS n FROM aufgabe WHERE status IN ('offen','in_bearbeitung')",
    'einsatz_id',
    $einsatzIds
);

// Für die Admin/CdS-Kartenansicht: Liste der offenen Aufgaben (neueste zuerst, max. 10)
$offeneAufgabenListe = [];
$sqlOffeneListe = "SELECT a.id, a.beschreibung, a.erstellt_am, e.kuerzel AS einsatz_kuerzel
                    FROM aufgabe a
                    JOIN einsatz e ON e.id = a.einsatz_id
                    WHERE a.status IN ('offen', 'in_bearbeitung')";
$paramsOffeneListe = [];
$keineOffeneListe = false;

if ($einsatzIds !== 'ALLE') {
    if (empty($einsatzIds)) {
        $keineOffeneListe = true;
    } else {
        $platzhalterOL = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sqlOffeneListe .= " AND a.einsatz_id IN ($platzhalterOL)";
        $paramsOffeneListe = $einsatzIds;
    }
}
if (empty($_SESSION['zugriff_archiv'])) {
    $sqlOffeneListe .= " AND e.status != 'archiviert'";
}
if (!$keineOffeneListe) {
    $sqlOffeneListe .= " ORDER BY a.erstellt_am DESC LIMIT 10";
    $stmtOffeneListe = $pdo->prepare($sqlOffeneListe);
    $stmtOffeneListe->execute($paramsOffeneListe);
    $offeneAufgabenListe = $stmtOffeneListe->fetchAll();
}

// Normale Benutzer (ohne Admin/Chef des Stabes) bekommen statt der beiden Zähler-Karten
// oben direkt ihre eigenen offenen Aufgaben zu sehen.
$istNormalerBenutzer = !darfAufgabeNachtraeglichErstellen();
$meineOffenenAufgaben = [];

if ($istNormalerBenutzer) {
    $stmtMeineSg = $pdo->prepare("SELECT stabsfunktion_id FROM person_stabsfunktion WHERE person_id = ?");
    $stmtMeineSg->execute([$_SESSION['person_id'] ?? 0]);
    $meineStabsfunktionIds = array_map('intval', array_column($stmtMeineSg->fetchAll(), 'stabsfunktion_id'));

    if (!empty($meineStabsfunktionIds)) {
        $sqlMeine = "SELECT a.id, a.beschreibung, a.prioritaet, a.status, a.frist,
                            e.kuerzel AS einsatz_kuerzel, sf.kuerzel AS stabsfunktion_kuerzel
                     FROM aufgabe a
                     JOIN einsatz e ON e.id = a.einsatz_id
                     LEFT JOIN stabsfunktion sf ON sf.id = a.stabsfunktion_id
                     WHERE a.status IN ('offen', 'in_bearbeitung')";
        $paramsMeine = [];
        $keineDaten = false;

        if ($einsatzIds !== 'ALLE') {
            if (empty($einsatzIds)) {
                $keineDaten = true;
            } else {
                $platzhalterE = implode(',', array_fill(0, count($einsatzIds), '?'));
                $sqlMeine .= " AND a.einsatz_id IN ($platzhalterE)";
                $paramsMeine = $einsatzIds;
            }
        }

        if (empty($_SESSION['zugriff_archiv'])) {
            $sqlMeine .= " AND e.status != 'archiviert'";
        }

        $platzhalterSg = implode(',', array_fill(0, count($meineStabsfunktionIds), '?'));
        $sqlMeine .= " AND a.stabsfunktion_id IN ($platzhalterSg)";
        $paramsMeine = array_merge($paramsMeine, $meineStabsfunktionIds);

        if (!$keineDaten) {
            $sqlMeine .= " ORDER BY (a.frist IS NULL), a.frist ASC, a.erstellt_am DESC";
            $stmtMeine = $pdo->prepare($sqlMeine);
            $stmtMeine->execute($paramsMeine);
            $meineOffenenAufgaben = $stmtMeine->fetchAll();
        }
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

// Letzte 50 Tagebucheinträge über alle sichtbaren Einsätze
$sql = "SELECT te.id, te.zeitstempel, te.von, te.an, te.inhalt,
               e.id AS einsatz_id, e.kuerzel AS einsatz_kuerzel, e.name AS einsatz_name, e.status AS einsatz_status
        FROM tagebucheintrag te
        JOIN einsatz e ON e.id = te.einsatz_id
        WHERE 1=1";
$params = [];

if ($einsatzIds !== 'ALLE') {
    if (empty($einsatzIds)) {
        $letzteEintraege = [];
    } else {
        $platzhalter = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sql .= " AND te.einsatz_id IN ($platzhalter)";
        $params = $einsatzIds;
    }
}

// Archivierte Einsätze nur für wer Archiv-Berechtigung ODER Admin/CdS ist
// (letztere brauchen sie für die "Archivierte Einsätze"-Filteroption unten).
if (empty($_SESSION['zugriff_archiv']) && !darfAufgabeNachtraeglichErstellen()) {
    $sql .= " AND e.status != 'archiviert'";
}

if (!isset($letzteEintraege)) {
    $sql .= " ORDER BY " . eintragPositionSql() . " DESC, te.zeitstempel DESC, te.id DESC LIMIT 50";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $letzteEintraege = $stmt->fetchAll();
}

// Laufende Nummer je Einsatz (chronologisch, ältester Eintrag des jeweiligen
// Einsatzes = 1, nach Eingabereihenfolge/ID statt taktischer Uhrzeit) -
// identisch zur Berechnung in tagebuch.php/tagebucheintraege.php.
$laufendeNummerJeId = [];
if (!empty($letzteEintraege)) {
    $einsatzIdsVorhanden = array_values(array_unique(array_column($letzteEintraege, 'einsatz_id')));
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

$eintragIdsMitOffenerAufgabe = [];
$aufgabenJeEintrag = [];
if (!empty($letzteEintraege)) {
    $eintragIds = array_column($letzteEintraege, 'id');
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


// --- Wiederverwendbare Zeilen-Renderer (auch fuer AJAX-Teilaktualisierung) ---
function renderMeineAufgabenZeilen($meineOffenenAufgaben) {
?>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($meineOffenenAufgaben as $a): ?>
            <?php
            $istUeberfaellig = $a['frist'] && strtotime($a['frist']) < time();
            $zebraKlasse = (!$istUeberfaellig && $zeilenzaehler % 2 === 0) ? ' row-even' : '';
            $zeilenzaehler++;
            ?>
            <tr class="meine-aufgabe-zeile klickbare-zeile<?= $zebraKlasse ?>" data-href="aufgabe_bearbeiten.php?id=<?= $a['id'] ?>" style="border-bottom:1px solid #f0f0f0; cursor:pointer;<?= $istUeberfaellig ? ' background:#fdecea;' : '' ?>">
                <td style="padding:8px; white-space:nowrap;"<?= einsatzKuerzelAttribute($a['einsatz_kuerzel']) ?>><?= einsatzKuerzelHtml($a['einsatz_kuerzel']) ?></td>
                <td style="padding:8px; max-width:360px;"><?= htmlspecialchars($a['beschreibung']) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($a['stabsfunktion_kuerzel'] ?? '–') ?></td>
                <td style="padding:8px; white-space:nowrap;<?= $a['prioritaet'] === 'hoch' ? ' color:#8b0000; font-weight:bold;' : '' ?>"><?= htmlspecialchars($a['prioritaet']) ?></td>
                <td style="padding:8px; white-space:nowrap;"<?= datumZeitAttribute($a['frist']) ?>><?= datumZeitHtml($a['frist']) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($a['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($meineOffenenAufgaben)): ?>
            <tr class="keine-eintraege-zeile"><td colspan="6" style="padding:8px;" class="sub">Keine offenen Aufgaben für deine Sachgebiete.</td></tr>
        <?php endif; ?>
<?php
}

function renderLetzteEintraegeZeilen($letzteEintraege, $eintragIdsMitOffenerAufgabe, $aufgabenJeEintrag, $laufendeNummerJeId) {
?>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($letzteEintraege as $le): ?>
            <?php
            $hatOffeneAufgabe = in_array((int) $le['id'], $eintragIdsMitOffenerAufgabe, true);
            $aufgabenDesEintrags = $aufgabenJeEintrag[$le['id']] ?? [];
            $zebraKlasse = (!$hatOffeneAufgabe && $zeilenzaehler % 2 === 0) ? ' row-even' : '';
            $zeilenzaehler++;
            ?>
            <tr class="eintrag-zeile<?= $zebraKlasse ?>" data-einsatz-status="<?= htmlspecialchars($le['einsatz_status']) ?>" style="border-bottom:1px solid #f0f0f0;<?= $hatOffeneAufgabe ? ' background:#fdecea;' : '' ?>">
                <td style="padding:8px;">
                    <?php if (!empty($aufgabenDesEintrags)): ?>
                        <button type="button" class="aufgaben-toggle" data-target="aufg-<?= $le['id'] ?>"
                                style="background:none; border:1px solid #ccc; border-radius:4px; width:24px; height:24px; cursor:pointer; line-height:1;">▸</button>
                    <?php endif; ?>
                </td>
                <td style="padding:8px; white-space:nowrap;"><?= $laufendeNummerJeId[$le['id']] ?? '–' ?></td>
                <td class="klickbare-zelle" data-href="eintrag_bearbeiten.php?id=<?= $le['id'] ?>" <?= datumZeitAttribute($le['zeitstempel']) ?> style="padding:8px; white-space:nowrap; cursor:pointer;"><?= datumZeitHtml($le['zeitstempel'], true) ?></td>
                <td class="klickbare-zelle" data-href="eintrag_bearbeiten.php?id=<?= $le['id'] ?>" style="padding:8px; white-space:nowrap; cursor:pointer;"><?= htmlspecialchars($le['von']) ?></td>
                <td class="klickbare-zelle" data-href="eintrag_bearbeiten.php?id=<?= $le['id'] ?>" style="padding:8px; white-space:nowrap; cursor:pointer;"><?= htmlspecialchars($le['an']) ?></td>
                <td class="klickbare-zelle" data-href="eintrag_bearbeiten.php?id=<?= $le['id'] ?>" style="padding:8px; cursor:pointer;" data-filtertext="<?= htmlspecialchars($le['inhalt']) ?>"><?= tagebuchInhaltHtml($le['inhalt']) ?></td>
                <td class="klickbare-zelle" data-href="eintrag_bearbeiten.php?id=<?= $le['id'] ?>" style="padding:8px; white-space:nowrap; cursor:pointer;"<?= einsatzKuerzelAttribute($le['einsatz_kuerzel']) ?>><?= einsatzKuerzelHtml($le['einsatz_kuerzel']) ?></td>
                <?php if (darfAufgabeNachtraeglichErstellen()): ?>
                    <td style="padding:8px; white-space:nowrap;">
                        <?php if (!istVerschiebeVerweis($le['inhalt'])): ?>
                        <a href="aufgabe_aus_eintrag.php?eintrag_id=<?= $le['id'] ?>" class="icon-btn" title="Aufgabe aus diesem Eintrag erstellen">➡️</a>
                        <?php endif; ?>
                        <?php if (verschiebenMoeglich(getDB(), $le)): ?>
                            <a href="eintrag_verschieben.php?id=<?= $le['id'] ?>" class="icon-btn symbol-grau" title="Falscher Einsatz? In anderen Einsatz verschieben">↪️</a>
                        <?php endif; ?>
                    </td>
                <?php endif; ?>
            </tr>
            <?php if (!empty($aufgabenDesEintrags)): ?>
                <tr id="aufg-<?= $le['id'] ?>" class="aufgaben-zeile" style="display:none;">
                    <td></td>
                    <td colspan="7" style="padding:4px 8px 16px;">
                        <div style="background:#f9f9f9; border-radius:4px; padding:10px;">
                            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                                <?php $innererZaehler = 0; ?>
                                <?php foreach ($aufgabenDesEintrags as $a): ?>
                                    <?php $innereZebra = ($innererZaehler++ % 2 === 0) ? ' row-even' : ''; ?>
                                    <tr class="klickbare-zeile<?= $innereZebra ?>" data-href="aufgabe_bearbeiten.php?id=<?= $a['id'] ?>" style="border-bottom:1px solid #eee; cursor:pointer;">
                                        <td style="padding:4px 8px 4px 0; white-space:nowrap; color:#6b6b6b;"><?= datumZeitHtml($a['erstellt_am']) ?></td>
                                        <td style="padding:4px 8px;"><?= htmlspecialchars($a['beschreibung']) ?></td>
                                        <td style="padding:4px 8px; white-space:nowrap;"><?= htmlspecialchars($a['stabsfunktion_kuerzel'] ?? '–') ?></td>
                                        <td style="padding:4px 8px; white-space:nowrap;<?= $a['prioritaet'] === 'hoch' ? ' color:#8b0000; font-weight:bold;' : '' ?>"><?= htmlspecialchars($a['prioritaet']) ?></td>
                                        <td style="padding:4px 8px; white-space:nowrap;"><?= htmlspecialchars($a['status']) ?></td>
                                        <td style="padding:4px 0; white-space:nowrap;"><?= datumZeitHtml($a['frist']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (empty($letzteEintraege)): ?>
            <tr class="keine-eintraege-zeile"><td colspan="8" style="padding:8px;" class="sub">Noch keine Einträge vorhanden.</td></tr>
        <?php endif; ?>
<?php
}

// --- AJAX-Teilaktualisierung: nur die Tabellenzeilen liefern, kein volles Layout ---
if (($_GET['partial'] ?? '') === 'meine_aufgaben') {
    renderMeineAufgabenZeilen($meineOffenenAufgaben);
    exit;
}
if (($_GET['partial'] ?? '') === 'letzte_eintraege') {
    renderLetzteEintraegeZeilen($letzteEintraege, $eintragIdsMitOffenerAufgabe, $aufgabenJeEintrag, $laufendeNummerJeId);
    exit;
}

require __DIR__ . '/includes/header.php';
?>


<?php if (!$istNormalerBenutzer): ?>
<div class="cards-row" style="align-items:flex-start;">
    <div class="card" style="flex:3; min-width:260px;">
        <h3><a href="aufgaben.php" style="color:inherit; text-decoration:none;">Offene Aufgaben</a></h3>
        <div class="big-number"><?= $anzahlOffen ?></div>
        <div class="sub" style="margin-bottom:10px;">über alle sichtbaren Einsätze</div>
        <?php if (!empty($offeneAufgabenListe)): ?>
            <ul style="list-style:none; padding:0; margin:0;">
                <?php foreach ($offeneAufgabenListe as $a): ?>
                    <?php $stundenHer = max(0, floor((time() - strtotime($a['erstellt_am'])) / 3600)); ?>
                    <li style="padding:7px 0; border-top:1px solid #f0f0f0;">
                        <a href="aufgabe_bearbeiten.php?id=<?= $a['id'] ?>" style="color:#333; font-size:14px;">
                            <?= nl2br(htmlspecialchars($a['beschreibung'])) ?>
                        </a>
                        <div class="sub" style="font-size:12px;"><?= htmlspecialchars($a['einsatz_kuerzel']) ?> · vor <?= $stundenHer ?> Std erstellt</div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($anzahlOffen > count($offeneAufgabenListe)): ?>
                <p class="sub" style="margin-top:10px;"><a href="aufgaben.php">Alle <?= $anzahlOffen ?> offenen Aufgaben ansehen →</a></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <div class="card" style="flex:0 0 auto; min-width:120px; width:150px;">
        <h3><a href="einsaetze.php?status=aktiv&nurliste=1" style="color:inherit; text-decoration:none;">Einsätze</a></h3>
        <div class="big-number"><?= $anzahlAktiv ?></div>
        <div class="sub">aktiv</div>
    </div>
</div>
<?php else: ?>
<div class="card-full">
    <h2>Meine offenen Aufgaben</h2>
    <div style="overflow-x:auto;">
    <table id="meineAufgabenTabelle" style="width:100%; border-collapse: collapse; font-size:14px;">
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
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="0" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="1" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="2" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="3" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="4" placeholder="Filter…"></td>
                <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="5" placeholder="Filter…"></td>
            </tr>
        </thead>
        <tbody>
        <?php renderMeineAufgabenZeilen($meineOffenenAufgaben); ?>
        </tbody>
    </table>
    </div>
</div>
<script>
(function () {
    var tabelle = document.getElementById('meineAufgabenTabelle');
    if (!tabelle) { return; }
    var tbody = tabelle.querySelector('tbody');
    var aktuellerSort = { index: null, richtung: 1 };

    function datenZeilen() {
        return Array.prototype.slice.call(tbody.querySelectorAll('tr.meine-aufgabe-zeile'));
    }

    function bindeZeilenEvents() {
        tbody.querySelectorAll('.klickbare-zeile').forEach(function (zeile) {
            zeile.addEventListener('click', function () {
                window.location.href = zeile.dataset.href;
            });
        });
    }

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

    function filternAnwenden() {
        var filterEingaben = tabelle.querySelectorAll('.tabellen-filter');
        var filter = {};
        filterEingaben.forEach(function (input) {
            var wert = input.value.trim().toLowerCase();
            if (wert !== '') { filter[input.dataset.index] = wert; }
        });
        datenZeilen().forEach(function (zeile) {
            var sichtbar = true;
            for (var index in filter) {
                var zelleF = zeile.children[index];
                var text = (zelleF.dataset.filtertext || zelleF.textContent).toLowerCase();
                if (text.indexOf(filter[index]) === -1) {
                    sichtbar = false;
                    break;
                }
            }
            zeile.style.display = sichtbar ? '' : 'none';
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

    tabelle.querySelectorAll('.tabellen-filter').forEach(function (input) {
        input.addEventListener('input', filternAnwenden);
    });

    bindeZeilenEvents();

    // Automatische Teilaktualisierung: nur die Tabellenzeilen neu laden,
    // der Rest der Seite (z.B. offene Formulare) bleibt unberührt.
    function aktualisieren() {
        fetch('dashboard.php?partial=meine_aufgaben', { cache: 'no-store' })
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
<?php endif; ?>

<div class="card-full">
    <h2>Neuer Tagebucheintrag</h2>

    <?php if ($neuerEintragFehler): ?>
        <p class="error"><?= htmlspecialchars($neuerEintragFehler) ?></p>
    <?php endif; ?>

    <?php if (empty($einsaetzeFuerFormular)): ?>
        <p class="sub">Kein aktiver Einsatz verfügbar, dem du einen Eintrag hinzufügen könntest.</p>
    <?php else: ?>
        <form method="post">
            <input type="hidden" name="aktion" value="neuer_eintrag">

            <div class="tagebuch-form-grid">
            <div class="tagebuch-form-main">

            <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
                <div style="flex:1; min-width:180px;">
                    <label class="sub">Einsatz</label>
                    <select name="einsatz_id" required style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                        <?php
                        // Vorbelegung: Formularwert (nach Fehler) > zuletzt verwendeter Einsatz
                        // dieser Sitzung (falls noch aktiv) > einziger aktiver Einsatz
                        $aktiveIds = array_map('intval', array_column($einsaetzeFuerFormular, 'id'));
                        $vorbelegteEinsatzId = null;
                        if (isset($_POST['einsatz_id'])) {
                            $vorbelegteEinsatzId = (int) $_POST['einsatz_id'];
                        } elseif (in_array((int) ($_SESSION['letzter_einsatz_id'] ?? 0), $aktiveIds, true)) {
                            $vorbelegteEinsatzId = (int) $_SESSION['letzter_einsatz_id'];
                        } elseif (count($aktiveIds) === 1) {
                            $vorbelegteEinsatzId = $aktiveIds[0];
                        }
                        ?>
                        <?php if ($vorbelegteEinsatzId === null): ?>
                            <option value="">– auswählen –</option>
                        <?php endif; ?>
                        <?php foreach ($einsaetzeFuerFormular as $ef): ?>
                            <?php $vorbelegt = $vorbelegteEinsatzId === (int) $ef['id']; ?>
                            <option value="<?= $ef['id'] ?>" <?= $vorbelegt ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ef['kuerzel'] . ' – ' . $ef['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="flex:1; min-width:180px;">
                    <label class="sub">Wann (taktische Zeit)</label>
                    <input type="datetime-local" name="zeitstempel" required
                           value="<?= htmlspecialchars($_POST['zeitstempel'] ?? date('Y-m-d\TH:i')) ?>"
                           style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                </div>
            </div>

            <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
                <div style="flex:1; min-width:180px;">
                    <label class="sub">Von<?= htmlspecialchars(vonAnHinweis($pdo)) ?></label>
                    <input type="text" name="von" <?= vonAnPflicht($pdo) === 'beide' ? 'required' : '' ?>
                           value="<?= htmlspecialchars($_POST['von'] ?? '') ?>"
                           style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                </div>
                <div style="flex:1; min-width:180px;">
                    <label class="sub">An<?= htmlspecialchars(vonAnHinweis($pdo)) ?></label>
                    <input type="text" name="an" <?= vonAnPflicht($pdo) === 'beide' ? 'required' : '' ?>
                           value="<?= htmlspecialchars($_POST['an'] ?? '') ?>"
                           style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                </div>
            </div>

            <div style="margin-bottom:12px;">
                <label class="sub">Text</label>
                <textarea name="inhalt" required rows="4"
                          style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px; font-family:inherit;"><?= htmlspecialchars($_POST['inhalt'] ?? '') ?></textarea>
            </div>

            </div>
            <div class="tagebuch-form-side">

            <div style="margin-bottom:12px;">
                <label class="sub">Flags</label>
                <div style="border:1px solid #ccc; border-radius:4px; padding:10px; display:flex; flex-wrap:wrap; gap:4px 16px;">
                    <?php foreach ($flagsFuerFormular as $f): ?>
                        <label style="white-space:nowrap;">
                            <input type="checkbox" name="flag_ids[]" value="<?= $f['id'] ?>">
                            <?= htmlspecialchars($f['name']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (darfAufgabeNachtraeglichErstellen()): ?>
            <div style="margin-bottom:12px; border-top:1px solid #eee; padding-top:12px;">
                <label>
                    <input type="checkbox" name="aufgabe_generieren" id="dashAufgabeCheckbox"
                           <?= isset($_POST['aufgabe_generieren']) ? 'checked' : '' ?>>
                    Aufgabe aus diesem Eintrag generieren
                </label>
            </div>

            <div id="dashAufgabeFelder" style="display:none; margin-bottom:16px; padding:12px; background:#f9f9f9; border-radius:4px;">
                <div style="margin-bottom:12px;">
                    <label class="sub">Aufgabentext (optional – wird im Tagebuch an den Eintrag angehängt)</label>
                    <textarea name="aufgabe_beschreibung" rows="2"
                              style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px; font-family:inherit;"><?= htmlspecialchars($_POST['aufgabe_beschreibung'] ?? '') ?></textarea>
                </div>
                <div style="display:flex; gap:12px; flex-wrap:wrap;">
                    <div style="flex:1; min-width:160px;">
                        <label class="sub">Zuständiges Sachgebiet</label>
                        <select name="aufgabe_stabsfunktion_id" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                            <option value="">– keines –</option>
                            <?php foreach ($stabsfunktionenFuerFormular as $sf): ?>
                                <option value="<?= $sf['id'] ?>"><?= htmlspecialchars($sf['kuerzel'] . ' – ' . $sf['bezeichnung']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="flex:1; min-width:140px;">
                        <label class="sub">Priorität</label>
                        <select name="aufgabe_prioritaet" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                            <option value="niedrig">niedrig</option>
                            <option value="normal" selected>normal</option>
                            <option value="hoch">hoch</option>
                            <option value="sofort">sofort</option>
                        </select>
                    </div>
                    <div style="flex:1; min-width:160px;">
                        <label class="sub">Frist (optional)</label>
                        <input type="datetime-local" name="aufgabe_frist"
                               style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                    </div>
                </div>
            </div>
            <?php endif; ?>

            </div>
            </div>

            <button type="submit" style="padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
                Eintragen
            </button>
        </form>
    <?php endif; ?>
</div>

<script>
(function () {
    var checkbox = document.getElementById('dashAufgabeCheckbox');
    var felder = document.getElementById('dashAufgabeFelder');
    if (!checkbox || !felder) { return; }
    function toggleFelder() {
        felder.style.display = checkbox.checked ? 'block' : 'none';
    }
    checkbox.addEventListener('change', toggleFelder);
    toggleFelder();
})();
</script>

<div class="card-full">
    <h2>Letzte Tagebucheinträge</h2>
    <div style="overflow-x:auto;">
    <table id="letzteEintraegeTabelle" style="width:100%; border-collapse: collapse; font-size:14px;">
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
        <?php renderLetzteEintraegeZeilen($letzteEintraege, $eintragIdsMitOffenerAufgabe, $aufgabenJeEintrag, $laufendeNummerJeId); ?>
        </tbody>
    </table>
    </div>
    <p class="sub" style="margin-top:12px;"><a href="tagebucheintraege.php">Alle Tagebucheinträge ansehen →</a></p>
</div>

<script>
(function () {
    var tabelle = document.getElementById('letzteEintraegeTabelle');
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

    // Filter je Spalte (Text enthält, Groß-/Kleinschreibung egal; Dropdown = exakt)
    var filterEingaben = tabelle.querySelectorAll('.tabellen-filter');
    function filternAnwenden() {
        var filter = {};
        var exakt = {};
        var statusFilter = null;
        filterEingaben.forEach(function (input) {
            var wert = input.value.trim();
            if (input.classList.contains('einsatz-status-filter') && wert.indexOf('__') === 0) {
                statusFilter = wert.replace(/__/g, '');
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

    // Automatische Teilaktualisierung: nur die Tabellenzeilen neu laden,
    // der Rest der Seite (z.B. offene Formulare) bleibt unberührt.
    function aktualisieren() {
        fetch('dashboard.php?partial=letzte_eintraege', { cache: 'no-store' })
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
