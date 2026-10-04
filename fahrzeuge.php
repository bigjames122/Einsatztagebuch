<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$einsatzIds = zugreifbareEinsatzIds();
$einsatzIdExplizit = isset($_GET['einsatz_id']) || isset($_POST['einsatz_id']);
$einsatzId = (int) ($_GET['einsatz_id'] ?? $_POST['einsatz_id'] ?? 0);

$fehler = '';
$erfolg = '';

function darfEinsatz(PDO $pdo, $einsatzIds, int $id): bool {
    if (!$id) { return false; }
    $stmt = $pdo->prepare("SELECT status FROM einsatz WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) { return false; }
    $hatZugriff = ($einsatzIds === 'ALLE') || in_array($id, $einsatzIds, true);
    if ($row['status'] === 'archiviert' && empty($_SESSION['zugriff_archiv'])) {
        $hatZugriff = false;
    }
    return $hatZugriff;
}

// --- Aktionen verarbeiten --------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = $_POST['aktion'] ?? '';

    if ($aktion === 'bereitstellungsraum_anlegen' && isAdmin()) {
        $kuerzel = trim($_POST['br_kuerzel'] ?? '');
        $name = trim($_POST['br_name'] ?? '');
        if ($kuerzel === '') {
            $fehler = 'Bitte ein Kürzel für den Bereitstellungsraum angeben.';
        } else {
            $stmt = $pdo->prepare("SELECT id FROM einsatz WHERE kuerzel = ?");
            $stmt->execute([$kuerzel]);
            if ($stmt->fetch()) {
                $fehler = 'Dieses Kürzel existiert bereits (Einsatz oder Bereitstellungsraum).';
            } else {
                $pdo->prepare(
                    "INSERT INTO einsatz (name, kuerzel, beginn, status, ist_bereitstellungsraum)
                     VALUES (?, ?, NOW(), 'aktiv', 1)"
                )->execute([$name !== '' ? $name : $kuerzel, $kuerzel]);
                $erfolg = "Bereitstellungsraum „{$kuerzel}“ wurde angelegt.";
            }
        }
    }

    if ($aktion === 'zuweisen') {
        $zielEinsatzId = (int) ($_POST['einsatz_id'] ?? 0);
        $fahrzeugEinheitId = (int) ($_POST['fahrzeug_einheit_id'] ?? 0);
        $neueEinheitName = trim($_POST['neue_einheit_name'] ?? '');
        $gesamtmannschaft = ($_POST['gesamtmannschaft'] ?? '') !== '' ? (int) $_POST['gesamtmannschaft'] : null;

        if (!darfEinsatz($pdo, $einsatzIds, $zielEinsatzId)) {
            $fehler = 'Bitte einen gültigen Einsatz auswählen.';
        } else {
            if ($neueEinheitName !== '') {
                $stmt = $pdo->prepare("SELECT id FROM fahrzeug_einheit WHERE kuerzel = ?");
                $stmt->execute([$neueEinheitName]);
                $bestehend = $stmt->fetch();
                if ($bestehend) {
                    $fahrzeugEinheitId = (int) $bestehend['id'];
                } else {
                    $pdo->prepare("INSERT INTO fahrzeug_einheit (kuerzel, aktiv) VALUES (?, 1)")->execute([$neueEinheitName]);
                    $fahrzeugEinheitId = (int) $pdo->lastInsertId();
                }
            }

            if (!$fahrzeugEinheitId) {
                $fehler = 'Bitte eine Einheit auswählen oder eine neue eintragen.';
            } else {
                $stmtAktiv = $pdo->prepare(
                    "SELECT ef.einsatz_id, e.kuerzel AS einsatz_kuerzel
                     FROM einsatz_fahrzeug ef
                     JOIN einsatz e ON e.id = ef.einsatz_id
                     WHERE ef.fahrzeug_einheit_id = ? AND ef.status = 'angerueckt'"
                );
                $stmtAktiv->execute([$fahrzeugEinheitId]);
                $bereitsAktiv = $stmtAktiv->fetch();

                if ($bereitsAktiv) {
                    $fehler = 'Diese Einheit ist aktuell schon bei Einsatz ' . $bereitsAktiv['einsatz_kuerzel']
                        . ' eingetroffen - eine Einheit kann nur bei einem Einsatz gleichzeitig aktiv sein. '
                        . 'Nutze dort "verschieben" oder "einrücken", bevor du sie hier neu zuweist.';
                } else {
                $pdo->prepare(
                    "INSERT INTO einsatz_fahrzeug (einsatz_id, fahrzeug_einheit_id, gesamtmannschaft, status, angerueckt_am)
                     VALUES (?, ?, ?, 'angerueckt', NOW())"
                )->execute([$zielEinsatzId, $fahrzeugEinheitId, $gesamtmannschaft]);
                $neueZuweisungId = (int) $pdo->lastInsertId();

                $eigenschaften = $pdo->query("SELECT id, typ FROM fahrzeug_eigenschaft_definition")->fetchAll();
                foreach ($eigenschaften as $eig) {
                    $feldName = 'eig_' . $eig['id'];
                    if ($eig['typ'] === 'ja_nein') {
                        $wert = isset($_POST[$feldName]) ? '1' : '0';
                    } else {
                        $wert = trim($_POST[$feldName] ?? '');
                    }
                    if ($wert !== '') {
                        $pdo->prepare(
                            "INSERT INTO einsatz_fahrzeug_eigenschaft_wert (einsatz_fahrzeug_id, eigenschaft_id, wert) VALUES (?, ?, ?)"
                        )->execute([$neueZuweisungId, $eig['id'], $wert]);
                    }
                }

                $stmtKuerzel = $pdo->prepare("SELECT kuerzel FROM fahrzeug_einheit WHERE id = ?");
                $stmtKuerzel->execute([$fahrzeugEinheitId]);
                $zugewieseneEinheitKuerzel = $stmtKuerzel->fetchColumn();

                $stmtZielBr = $pdo->prepare("SELECT ist_bereitstellungsraum FROM einsatz WHERE id = ?");
                $stmtZielBr->execute([$zielEinsatzId]);
                $zielIstBereitstellung = (bool) $stmtZielBr->fetchColumn();

                if (!$zielIstBereitstellung) {
                    $mannschaftText = $gesamtmannschaft !== null ? " mit {$gesamtmannschaft} Mann" : '';
                    $pdo->prepare(
                        "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
                         VALUES (?, NOW(), ?, 'ETB', 'S3', ?)"
                    )->execute([$zielEinsatzId, $_SESSION['benutzer_id'], "Einheit {$zugewieseneEinheitKuerzel}{$mannschaftText} eingetroffen"]);
                }

                header('Location: fahrzeuge.php?einsatz_id=' . $zielEinsatzId);
                exit;
                }
            }
        }
    }

    if ($aktion === 'status') {
        $id = (int) ($_POST['id'] ?? 0);
        $neuerStatus = $_POST['neuer_status'] ?? '';
        if (darfEinsatz($pdo, $einsatzIds, $einsatzId) && in_array($neuerStatus, ['angerueckt', 'abgerueckt'], true)) {
            if ($neuerStatus === 'abgerueckt') {
                $pdo->prepare("UPDATE einsatz_fahrzeug SET status = 'abgerueckt', abgerueckt_am = NOW() WHERE id = ? AND einsatz_id = ?")
                    ->execute([$id, $einsatzId]);

                $stmtZielBr = $pdo->prepare("SELECT ist_bereitstellungsraum FROM einsatz WHERE id = ?");
                $stmtZielBr->execute([$einsatzId]);
                $istBereitstellung = (bool) $stmtZielBr->fetchColumn();

                if (!$istBereitstellung) {
                    $stmtEinheit = $pdo->prepare(
                        "SELECT fe.kuerzel, ef.gesamtmannschaft
                         FROM einsatz_fahrzeug ef
                         JOIN fahrzeug_einheit fe ON fe.id = ef.fahrzeug_einheit_id
                         WHERE ef.id = ?"
                    );
                    $stmtEinheit->execute([$id]);
                    $einheit = $stmtEinheit->fetch();
                    if ($einheit) {
                        $mannschaftText = $einheit['gesamtmannschaft'] !== null ? " mit {$einheit['gesamtmannschaft']} Mann" : '';
                        $pdo->prepare(
                            "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
                             VALUES (?, NOW(), ?, 'ETB', 'S3', ?)"
                        )->execute([$einsatzId, $_SESSION['benutzer_id'], "Einheit {$einheit['kuerzel']}{$mannschaftText} eingerückt"]);
                    }
                }
            } else {
                $pdo->prepare("UPDATE einsatz_fahrzeug SET status = 'angerueckt', abgerueckt_am = NULL WHERE id = ? AND einsatz_id = ?")
                    ->execute([$id, $einsatzId]);
            }
        }
    }

    if ($aktion === 'verschieben') {
        $id = (int) ($_POST['id'] ?? 0);
        $neuerEinsatzId = (int) ($_POST['neuer_einsatz_id'] ?? 0);
        if (darfEinsatz($pdo, $einsatzIds, $einsatzId) && darfEinsatz($pdo, $einsatzIds, $neuerEinsatzId)) {
            $pdo->prepare("UPDATE einsatz_fahrzeug SET einsatz_id = ? WHERE id = ? AND einsatz_id = ?")
                ->execute([$neuerEinsatzId, $id, $einsatzId]);
            header('Location: fahrzeuge.php?einsatz_id=' . $neuerEinsatzId);
            exit;
        } else {
            $fehler = 'Verschieben nicht möglich - bitte Ziel-Einsatz prüfen.';
        }
    }

    if ($aktion === 'etb_eintragen') {
        $stmtCheckBr = $pdo->prepare("SELECT ist_bereitstellungsraum FROM einsatz WHERE id = ?");
        $stmtCheckBr->execute([$einsatzId]);
        $istBr = (bool) $stmtCheckBr->fetchColumn();

        if (!$istBr && darfEinsatz($pdo, $einsatzIds, $einsatzId)) {
            $stmtSumme = $pdo->prepare(
                "SELECT COUNT(*) AS anzahl, COALESCE(SUM(gesamtmannschaft), 0) AS mannschaft
                 FROM einsatz_fahrzeug WHERE einsatz_id = ? AND status = 'angerueckt'"
            );
            $stmtSumme->execute([$einsatzId]);
            $summeRow = $stmtSumme->fetch();

            $text = "Mannschaftsstand aktuell: {$summeRow['mannschaft']} ({$summeRow['anzahl']} Einheiten eingetroffen).";

            $pdo->prepare(
                "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
                 VALUES (?, NOW(), ?, 'ETB', 'S1', ?)"
            )->execute([$einsatzId, $_SESSION['benutzer_id'], $text]);
            $neuerEintragId = (int) $pdo->lastInsertId();

            $stmtFlag = $pdo->prepare("SELECT id FROM tagebuch_flag WHERE name = 'Personal'");
            $stmtFlag->execute();
            $flagId = $stmtFlag->fetchColumn();
            if ($flagId) {
                $pdo->prepare("INSERT INTO tagebucheintrag_flag (tagebucheintrag_id, flag_id) VALUES (?, ?)")
                    ->execute([$neuerEintragId, (int) $flagId]);
            }

            $erfolg = 'Mannschaftsstand ins Einsatztagebuch eingetragen.';
        }
    }
}

// --- Daten fürs Formular laden ---------------------------------------------
$sqlEinsaetze = "SELECT id, kuerzel, name FROM einsatz WHERE status = 'aktiv' AND ist_bereitstellungsraum = 0";
$paramsEinsaetze = [];
if ($einsatzIds !== 'ALLE') {
    if (empty($einsatzIds)) {
        $einsaetzeListe = [];
    } else {
        $ph = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sqlEinsaetze .= " AND id IN ($ph)";
        $paramsEinsaetze = $einsatzIds;
    }
}
if (!isset($einsaetzeListe)) {
    $sqlEinsaetze .= " ORDER BY kuerzel";
    $stmtE = $pdo->prepare($sqlEinsaetze);
    $stmtE->execute($paramsEinsaetze);
    $einsaetzeListe = $stmtE->fetchAll();
}

// Bereitstellungsräume: eigene, dauerhafte "Fake-Einsätze" - immer sichtbar,
// unabhängig von der Einsatz-Zugriffsbeschränkung, da es sich um gemeinsam
// genutzte Fahrzeug-Vorhalteorte handelt statt um echte Einsätze.
$bereitstellungsraeumeListe = $pdo->query(
    "SELECT id, kuerzel, name FROM einsatz WHERE ist_bereitstellungsraum = 1 ORDER BY kuerzel"
)->fetchAll();

// Alle wählbaren Ziele (fürs Zuweisen-Formular und "verschieben"-Dropdown):
// echte aktive Einsätze + Bereitstellungsräume zusammen.
$zieleListe = array_merge($einsaetzeListe, $bereitstellungsraeumeListe);

// Ohne explizite Auswahl: bei genau einem aktiven Einsatz diesen vorbelegen,
// sonst den zuletzt begonnenen (Bereitstellungsräume zählen dabei nicht mit).
if (!$einsatzIdExplizit && !empty($einsaetzeListe)) {
    if (count($einsaetzeListe) === 1) {
        $einsatzId = (int) $einsaetzeListe[0]['id'];
    } else {
        $sqlLetzter = "SELECT id FROM einsatz WHERE status = 'aktiv' AND ist_bereitstellungsraum = 0";
        $paramsLetzter = [];
        if ($einsatzIds !== 'ALLE') {
            $ph = implode(',', array_fill(0, count($einsatzIds), '?'));
            $sqlLetzter .= " AND id IN ($ph)";
            $paramsLetzter = $einsatzIds;
        }
        $sqlLetzter .= " ORDER BY beginn DESC LIMIT 1";
        $stmtLetzter = $pdo->prepare($sqlLetzter);
        $stmtLetzter->execute($paramsLetzter);
        $letzterEinsatzId = $stmtLetzter->fetchColumn();
        if ($letzterEinsatzId) {
            $einsatzId = (int) $letzterEinsatzId;
        }
    }
}

$einheitenListe = $pdo->query("SELECT id, kuerzel FROM fahrzeug_einheit WHERE aktiv = 1 ORDER BY kuerzel")->fetchAll();

// Zähler: wie viele Einheiten stehen aktuell (eingetroffen) in einem Bereitstellungsraum?
$anzahlInBereitstellung = (int) $pdo->query(
    "SELECT COUNT(*) FROM einsatz_fahrzeug ef
     JOIN einsatz e ON e.id = ef.einsatz_id
     WHERE e.ist_bereitstellungsraum = 1 AND ef.status = 'angerueckt'"
)->fetchColumn();
// SELECT *, damit die Seite auch vor dem Setup-Lauf (ohne Spalte "einheit") funktioniert
$eigenschaftenListe = $pdo->query("SELECT * FROM fahrzeug_eigenschaft_definition ORDER BY reihenfolge, name")->fetchAll();

// Zugriff auf den aktuell gewählten Einsatz (oder Bereitstellungsraum) prüfen
$einsatz = null;
$zuweisungenListe = [];
if ($einsatzId && darfEinsatz($pdo, $einsatzIds, $einsatzId)) {
    $stmt = $pdo->prepare("SELECT * FROM einsatz WHERE id = ?");
    $stmt->execute([$einsatzId]);
    $einsatz = $stmt->fetch();
}

if ($einsatz) {
    $stmtZ = $pdo->prepare(
        "SELECT ef.id, ef.status, ef.angerueckt_am, ef.abgerueckt_am, ef.gesamtmannschaft, fe.kuerzel
         FROM einsatz_fahrzeug ef
         JOIN fahrzeug_einheit fe ON fe.id = ef.fahrzeug_einheit_id
         WHERE ef.einsatz_id = ?
         ORDER BY ef.angerueckt_am DESC"
    );
    $stmtZ->execute([$einsatzId]);
    $zuweisungenListe = $stmtZ->fetchAll();

    // Eigenschaftswerte je Zuweisung (nicht je Einheit - pro Einsatz neu erfasst)
    $werteJeZuweisung = [];
    if (!empty($zuweisungenListe)) {
        $ids = array_column($zuweisungenListe, 'id');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmtW = $pdo->prepare("SELECT einsatz_fahrzeug_id, eigenschaft_id, wert FROM einsatz_fahrzeug_eigenschaft_wert WHERE einsatz_fahrzeug_id IN ($ph)");
        $stmtW->execute($ids);
        foreach ($stmtW->fetchAll() as $w) {
            $werteJeZuweisung[$w['einsatz_fahrzeug_id']][$w['eigenschaft_id']] = $w['wert'];
        }
    }

    // Summen ausschließlich über aktuell eingetroffene (nicht eingerückte) Einheiten
    $summeMannschaft = 0;
    $summeAnzahlEinheiten = 0;
    $summeEigenschaftZahl = [];
    $summeEigenschaftJaNein = [];
    foreach ($zuweisungenListe as $z) {
        if ($z['status'] !== 'angerueckt') {
            continue;
        }
        $summeAnzahlEinheiten++;
        $summeMannschaft += (int) ($z['gesamtmannschaft'] ?? 0);
        foreach ($eigenschaftenListe as $eig) {
            $wert = $werteJeZuweisung[$z['id']][$eig['id']] ?? null;
            if ($wert === null || $wert === '') {
                continue;
            }
            if ($eig['typ'] === 'ja_nein') {
                if ($wert === '1') {
                    $summeEigenschaftJaNein[$eig['id']] = ($summeEigenschaftJaNein[$eig['id']] ?? 0) + 1;
                }
            } else {
                $summeEigenschaftZahl[$eig['id']] = ($summeEigenschaftZahl[$eig['id']] ?? 0) + (int) $wert;
            }
        }
    }

    // Andere Ziele fürs Verschieben-Dropdown (Einsätze + Bereitstellungsräume, außer dem aktuellen)
    $andereEinsaetzeListe = array_filter($zieleListe, function ($ei) use ($einsatzId) {
        return (int) $ei['id'] !== $einsatzId;
    });
}

require __DIR__ . '/includes/header.php';

function formatZeitFz($ts) {
    if (!$ts) { return '–'; }
    return str_replace('-', '.', substr($ts, 0, 10)) . ' ' . substr($ts, 11, 5);
}
?>

<h1 style="font-size:18px; margin-bottom:16px;">Fahrzeuge / Einheiten</h1>

<div style="display:flex; flex-wrap:wrap; gap:20px;">
    <div class="card-full" style="flex:1; min-width:260px; max-width: 300px;">
        <h2>Einsatz wählen</h2>
        <form method="get">
            <select name="einsatz_id" onchange="this.form.submit()" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                <option value="">– Einsatz wählen –</option>
                <?php foreach ($einsaetzeListe as $ei): ?>
                    <option value="<?= $ei['id'] ?>" <?= $einsatzId === (int) $ei['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($ei['kuerzel'] . ' – ' . $ei['name']) ?>
                    </option>
                <?php endforeach; ?>
                <?php if (!empty($bereitstellungsraeumeListe)): ?>
                    <optgroup label="Bereitstellungsräume">
                        <?php foreach ($bereitstellungsraeumeListe as $br): ?>
                            <option value="<?= $br['id'] ?>" <?= $einsatzId === (int) $br['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($br['kuerzel'] . ' – ' . $br['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endif; ?>
            </select>
            <noscript><button type="submit" style="margin-top:8px; padding:8px 14px;">Anzeigen</button></noscript>
        </form>
    </div>

    <?php if (isAdmin()): ?>
        <div class="card-full" style="flex:1; min-width:260px; max-width: 300px;">
            <h2>Bereitstellungsraum anlegen</h2>
            <form method="post" style="display:flex; gap:8px;">
                <?php if ($einsatzId): ?><input type="hidden" name="einsatz_id" value="<?= $einsatzId ?>"><?php endif; ?>
                <input type="hidden" name="aktion" value="bereitstellungsraum_anlegen">
                <input type="text" name="br_kuerzel" placeholder="Kürzel" required
                       style="flex:1; padding:10px; border:1px solid #ccc; border-radius:4px;">
                <button type="submit" style="padding:10px 14px; background:#444; color:#fff; border:none; border-radius:4px; cursor:pointer;">
                    Anlegen
                </button>
            </form>
        </div>
    <?php endif; ?>

    <a href="bereitstellungsraeume.php" class="card-full" style="flex:1; min-width:200px; max-width: 220px; text-decoration:none; color:inherit; display:block;">
        <h2>In Bereitstellung</h2>
        <div style="font-size:32px; font-weight:bold; color:#1a1a1a;"><?= $anzahlInBereitstellung ?></div>
        <div class="sub">Einheiten verfügbar</div>
    </a>
</div>

<?php if ($erfolg): ?>
    <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
<?php endif; ?>
<?php if ($fehler): ?>
    <p class="error"><?= htmlspecialchars($fehler) ?></p>
<?php endif; ?>

<div class="card-full">
    <h2>Einheit zuweisen</h2>
    <p class="sub" style="margin-bottom:12px;">
        Einheit, Mannschaft und Ausstattung können unabhängig vom gewählten Einsatz ausgefüllt werden –
        die Zuweisung entsteht erst beim Absenden.
    </p>

    <form method="post">
        <input type="hidden" name="aktion" value="zuweisen">

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <div style="flex:1; min-width:180px;">
                <label class="sub">Einheit</label>
                <select name="fahrzeug_einheit_id" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                    <option value="">– auswählen –</option>
                    <?php foreach ($einheitenListe as $eh): ?>
                        <option value="<?= $eh['id'] ?>"><?= htmlspecialchars($eh['kuerzel']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex:1; min-width:180px;">
                <label class="sub">Oder neue Einheit (Kürzel)</label>
                <input type="text" name="neue_einheit_name" placeholder="z.B. RTW 3, falls nicht in der Liste"
                       style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
            </div>
            <div style="flex:1; min-width:160px;">
                <label class="sub">Mannschaftsstand (dieser Einsatz)</label>
                <input type="number" name="gesamtmannschaft" min="0"
                       style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
            </div>
            <div style="flex:1; min-width:180px;">
                <label class="sub">Einsatz / Bereitstellungsraum</label>
                <select name="einsatz_id" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                    <option value="">– auswählen –</option>
                    <?php foreach ($einsaetzeListe as $ei): ?>
                        <option value="<?= $ei['id'] ?>" <?= $einsatzId === (int) $ei['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($ei['kuerzel'] . ' – ' . $ei['name']) ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if (!empty($bereitstellungsraeumeListe)): ?>
                        <optgroup label="Bereitstellungsräume">
                            <?php foreach ($bereitstellungsraeumeListe as $br): ?>
                                <option value="<?= $br['id'] ?>" <?= $einsatzId === (int) $br['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($br['kuerzel'] . ' – ' . $br['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
            </div>
        </div>

        <?php if (!empty($eigenschaftenListe)): ?>
            <div style="border:1px solid #ccc; border-radius:4px; padding:12px; margin-bottom:16px;">
                <p class="sub" style="margin:0 0 8px;">Ausstattung bei diesem Einsatz:</p>
                <div style="display:flex; flex-wrap:wrap; gap:16px;">
                    <?php foreach ($eigenschaftenListe as $eig): ?>
                        <div>
                            <?php if ($eig['typ'] === 'ja_nein'): ?>
                                <label>
                                    <input type="checkbox" name="eig_<?= $eig['id'] ?>" value="1">
                                    <?= htmlspecialchars($eig['name']) ?>
                                </label>
                            <?php else: ?>
                                <label class="sub"><?= htmlspecialchars($eig['name']) ?><?= !empty($eig['einheit']) ? ' (' . htmlspecialchars($eig['einheit']) . ')' : '' ?></label><br>
                                <input type="number" name="eig_<?= $eig['id'] ?>" min="0" style="width:100px; padding:8px; border:1px solid #ccc; border-radius:4px;">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <button type="submit" style="padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Zuweisen (eingetroffen = jetzt)
        </button>
    </form>
</div>

<?php if ($einsatz): ?>
    <div class="card-full">
        <h2>Zugewiesene Einheiten – <?= htmlspecialchars($einsatz['kuerzel']) ?></h2>

        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:20px; padding:12px; background:#f9f9f9; border-radius:4px; margin-bottom:12px; font-size:14px;">
            <div><strong><?= $summeAnzahlEinheiten ?></strong> <span class="sub">Einheiten eingetroffen</span></div>
            <div><strong><?= $summeMannschaft ?></strong> <span class="sub">Gesamtmannschaftsstand</span></div>
            <?php foreach ($eigenschaftenListe as $eig): ?>
                <?php if ($eig['typ'] === 'ja_nein' && !empty($summeEigenschaftJaNein[$eig['id']])): ?>
                    <div><strong><?= $summeEigenschaftJaNein[$eig['id']] ?></strong> <span class="sub"><?= htmlspecialchars($eig['name']) ?></span></div>
                <?php elseif ($eig['typ'] === 'zahl' && !empty($summeEigenschaftZahl[$eig['id']])): ?>
                    <div><strong><?= number_format($summeEigenschaftZahl[$eig['id']], 0, ',', '.') ?><?= !empty($eig['einheit']) ? ' ' . htmlspecialchars($eig['einheit']) : '' ?></strong> <span class="sub"><?= htmlspecialchars($eig['name']) ?> gesamt</span></div>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if (empty($einsatz['ist_bereitstellungsraum'])): ?>
                <form method="post" style="margin-left:auto;">
                    <input type="hidden" name="einsatz_id" value="<?= $einsatzId ?>">
                    <input type="hidden" name="aktion" value="etb_eintragen">
                    <button type="submit" style="padding:8px 16px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:13px;" title="Aktuellen Mannschaftsstand als Tagebucheintrag festhalten">
                        in ETB eintragen
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <div style="overflow-x:auto;">
        <table id="zugewieseneEinheitenTabelle" style="width:100%; border-collapse: collapse; font-size:14px;">
            <thead>
                <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                    <th style="padding:8px;">Einheit</th>
                    <th style="padding:8px;">Mannschaftsstand</th>
                    <th style="padding:8px;">Ausstattung</th>
                    <th style="padding:8px;">Status</th>
                    <th style="padding:8px;">Eingetroffen</th>
                    <th style="padding:8px;">Eingerückt</th>
                    <th style="padding:8px;"></th>
                </tr>
                <tr class="filter-zeile">
                    <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="0" placeholder="Filter…"></td>
                    <td></td>
                    <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="2" placeholder="Filter…"></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            </thead>
            <tbody>
            <?php $zeilenzaehler = 0; ?>
            <?php foreach ($zuweisungenListe as $z): ?>
                <tr class="zuweisung-zeile <?= $zeilenzaehler++ % 2 === 0 ? 'row-even' : '' ?>" style="border-bottom:1px solid #f0f0f0;">
                    <td style="padding:8px;"><?= htmlspecialchars($z['kuerzel']) ?></td>
                    <td style="padding:8px;"><?= $z['gesamtmannschaft'] !== null ? (int) $z['gesamtmannschaft'] : '–' ?></td>
                    <td style="padding:8px; font-size:12px;">
                        <?php
                        $teile = [];
                        foreach ($eigenschaftenListe as $eig) {
                            $wert = $werteJeZuweisung[$z['id']][$eig['id']] ?? null;
                            if ($wert === null || $wert === '') { continue; }
                            if ($eig['typ'] === 'ja_nein') {
                                if ($wert === '1') { $teile[] = htmlspecialchars($eig['name']); }
                            } else {
                                $teile[] = htmlspecialchars($eig['name']) . ': ' . htmlspecialchars($wert)
                                    . (!empty($eig['einheit']) ? ' ' . htmlspecialchars($eig['einheit']) : '');
                            }
                        }
                        echo $teile ? implode(', ', $teile) : '–';
                        ?>
                    </td>
                    <td style="padding:8px;"><?= $z['status'] === 'angerueckt' ? 'eingetroffen' : 'eingerückt' ?></td>
                    <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars(formatZeitFz($z['angerueckt_am'])) ?></td>
                    <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars(formatZeitFz($z['abgerueckt_am'])) ?></td>
                    <td style="padding:8px; white-space:nowrap;">
                        <a href="einsatz_fahrzeug_bearbeiten.php?id=<?= $z['id'] ?>" class="icon-btn" title="Mannschaftsstand/Ausstattung bearbeiten">✏️</a>
                        <form method="post" style="display:inline-block; margin-right:6px;">
                            <input type="hidden" name="einsatz_id" value="<?= $einsatzId ?>">
                            <input type="hidden" name="aktion" value="status">
                            <input type="hidden" name="id" value="<?= $z['id'] ?>">
                            <input type="hidden" name="neuer_status" value="<?= $z['status'] === 'angerueckt' ? 'abgerueckt' : 'angerueckt' ?>">
                            <button type="submit" style="padding:6px 12px; background:<?= $z['status'] === 'angerueckt' ? '#666' : '#1fa855' ?>; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                                <?= $z['status'] === 'angerueckt' ? 'einrücken' : 'wieder zuweisen' ?>
                            </button>
                        </form>
                        <?php if (!empty($andereEinsaetzeListe)): ?>
                            <form method="post" style="display:inline-flex; gap:4px;">
                                <input type="hidden" name="einsatz_id" value="<?= $einsatzId ?>">
                                <input type="hidden" name="aktion" value="verschieben">
                                <input type="hidden" name="id" value="<?= $z['id'] ?>">
                                <select name="neuer_einsatz_id" style="padding:6px; border:1px solid #ccc; border-radius:4px; font-size:12px;">
                                    <?php foreach ($andereEinsaetzeListe as $ae): ?>
                                        <option value="<?= $ae['id'] ?>"><?= htmlspecialchars($ae['kuerzel']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" style="padding:6px 12px; background:#444; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                                    verschieben
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($zuweisungenListe)): ?>
                <tr><td colspan="7" style="padding:8px;" class="sub">Noch keine Einheiten zugewiesen.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
<?php endif; ?>

<script>
(function () {
    var tabelle = document.getElementById('zugewieseneEinheitenTabelle');
    if (!tabelle) { return; }
    var tbody = tabelle.querySelector('tbody');

    var filterEingaben = tabelle.querySelectorAll('.tabellen-filter');
    function filternAnwenden() {
        var filter = {};
        filterEingaben.forEach(function (input) {
            var wert = input.value.trim().toLowerCase();
            if (wert !== '') { filter[input.dataset.index] = wert; }
        });

        Array.prototype.slice.call(tbody.querySelectorAll('tr.zuweisung-zeile')).forEach(function (zeile) {
            var sichtbar = true;
            for (var index in filter) {
                var text = zeile.children[index].textContent.toLowerCase();
                if (text.indexOf(filter[index]) === -1) {
                    sichtbar = false;
                    break;
                }
            }
            zeile.style.display = sichtbar ? '' : 'none';
        });
    }
    filterEingaben.forEach(function (input) {
        input.addEventListener('input', filternAnwenden);
    });
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
