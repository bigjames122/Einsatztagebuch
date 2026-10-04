<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

/**
 * Erzeugt einen Tagebucheintrag (Von: CdS, An: S1 - Sachgebiet Personal) und
 * hängt, falls vorhanden, das Flag "Personal" daran an.
 */
function dokumentierePersonalImTagebuch(PDO $pdo, int $einsatzId, int $benutzerId, string $text): void {
    $pdo->prepare(
        "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
         VALUES (?, NOW(), ?, 'ETB', 'S1', ?)"
    )->execute([$einsatzId, $benutzerId, $text]);
    $eintragId = (int) $pdo->lastInsertId();

    $stmtFlag = $pdo->prepare("SELECT id FROM tagebuch_flag WHERE name = 'Personal'");
    $stmtFlag->execute();
    $flagId = $stmtFlag->fetchColumn();
    if ($flagId) {
        $pdo->prepare("INSERT INTO tagebucheintrag_flag (tagebucheintrag_id, flag_id) VALUES (?, ?)")
            ->execute([$eintragId, (int) $flagId]);
    }
}

$pdo = getDB();
$einsatzId = (int) ($_GET['einsatz_id'] ?? $_POST['einsatz_id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM einsatz WHERE id = ?");
$stmt->execute([$einsatzId]);
$einsatz = $stmt->fetch();

if (!$einsatz) {
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Einsatz nicht gefunden.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$einsatzIds = zugreifbareEinsatzIds();
$hatZugriff = ($einsatzIds === 'ALLE') || in_array($einsatzId, $einsatzIds, true);
if ($einsatz['status'] === 'archiviert' && empty($_SESSION['zugriff_archiv'])) {
    $hatZugriff = false;
}
if (!$hatZugriff) {
    http_response_code(403);
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Kein Zugriff auf diesen Einsatz.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$fehler = '';
$erfolg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = $_POST['aktion'] ?? '';

    if ($aktion === 'person_hinzufuegen') {
        $personId = (int) ($_POST['person_id'] ?? 0);
        $neuePersonName = trim($_POST['neue_person_name'] ?? '');

        if ($neuePersonName !== '') {
            $pdo->prepare("INSERT INTO person (name) VALUES (?)")->execute([$neuePersonName]);
            $personId = (int) $pdo->lastInsertId();
        }

        if ($personId) {
            $pdo->prepare(
                "INSERT INTO einsatz_person (einsatz_id, person_id, status, angerueckt_am)
                 VALUES (?, ?, 'angerueckt', NOW())"
            )->execute([$einsatzId, $personId]);

            $stmtName = $pdo->prepare("SELECT name FROM person WHERE id = ?");
            $stmtName->execute([$personId]);
            $personName = $stmtName->fetchColumn();

            dokumentierePersonalImTagebuch($pdo, $einsatzId, $_SESSION['benutzer_id'], "Personal eingetroffen: {$personName}");

            $erfolg = 'Person hinzugefügt.';
        }
    }

    if ($aktion === 'person_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $neuerStatus = $_POST['neuer_status'] ?? '';
        if (in_array($neuerStatus, ['angerueckt', 'abgerueckt'], true)) {
            $stmtName = $pdo->prepare(
                "SELECT p.name FROM einsatz_person ep JOIN person p ON p.id = ep.person_id WHERE ep.id = ? AND ep.einsatz_id = ?"
            );
            $stmtName->execute([$id, $einsatzId]);
            $personName = $stmtName->fetchColumn();

            if ($neuerStatus === 'abgerueckt') {
                $pdo->prepare("UPDATE einsatz_person SET status = 'abgerueckt', abgerueckt_am = NOW() WHERE id = ? AND einsatz_id = ?")
                    ->execute([$id, $einsatzId]);
                dokumentierePersonalImTagebuch($pdo, $einsatzId, $_SESSION['benutzer_id'], "Personal eingerückt: {$personName}");
            } else {
                $pdo->prepare("UPDATE einsatz_person SET status = 'angerueckt', abgerueckt_am = NULL WHERE id = ? AND einsatz_id = ?")
                    ->execute([$id, $einsatzId]);
                dokumentierePersonalImTagebuch($pdo, $einsatzId, $_SESSION['benutzer_id'], "Personal wieder eingetroffen: {$personName}");
            }
        }
    }
}

// Personen fürs Dropdown (alle bekannten Personen)
$personenVerfuegbar = $pdo->query("SELECT id, name FROM person ORDER BY name")->fetchAll();

// Aktuelle Personen-Zuweisungen (chronologisch)
$personenListe = $pdo->prepare(
    "SELECT ep.id, ep.status, ep.angerueckt_am, ep.abgerueckt_am, p.name
     FROM einsatz_person ep
     JOIN person p ON p.id = ep.person_id
     WHERE ep.einsatz_id = ?
     ORDER BY ep.angerueckt_am DESC"
);
$personenListe->execute([$einsatzId]);
$personenListe = $personenListe->fetchAll();

require __DIR__ . '/includes/header.php';

function formatZeit($ts) {
    if (!$ts) { return '–'; }
    return str_replace('-', '.', substr($ts, 0, 10)) . ' ' . substr($ts, 11, 5);
}
?>

<p>
    <a href="einsaetze.php">&larr; zurück zur Übersicht</a>
    &nbsp;|&nbsp;
    <a href="fahrzeuge.php?einsatz_id=<?= $einsatzId ?>">Fahrzeuge/Einheiten zuweisen →</a>
</p>
<h1 style="font-size:18px; margin-bottom:16px;">
    Personal-Bestand – <?= htmlspecialchars($einsatz['kuerzel']) ?>
    <span style="color:#6b6b6b; font-weight:normal;">(<?= htmlspecialchars($einsatz['name']) ?>)</span>
</h1>

<?php if ($erfolg): ?>
    <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
<?php endif; ?>
<?php if ($fehler): ?>
    <p class="error"><?= htmlspecialchars($fehler) ?></p>
<?php endif; ?>

<div class="card-full">
    <h2>Personen</h2>

    <form method="post" style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; margin-bottom:16px;">
        <input type="hidden" name="einsatz_id" value="<?= $einsatzId ?>">
        <input type="hidden" name="aktion" value="person_hinzufuegen">
        <div style="flex:1; min-width:200px;">
            <label class="sub">Bekannte Person</label>
            <select name="person_id" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                <option value="">– auswählen –</option>
                <?php foreach ($personenVerfuegbar as $p): ?>
                    <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex:1; min-width:200px;">
            <label class="sub">Oder neue Person (Name)</label>
            <input type="text" name="neue_person_name" placeholder="Name eingeben, falls nicht in der Liste"
                   style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
        </div>
        <button type="submit" style="padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Hinzufügen
        </button>
    </form>

    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px;">Name</th>
                <th style="padding:8px;">Status</th>
                <th style="padding:8px;">Eingetroffen</th>
                <th style="padding:8px;">Abgerückt</th>
                <th style="padding:8px;"></th>
            </tr>
        </thead>
        <tbody>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($personenListe as $p): ?>
            <tr class="<?= $zeilenzaehler++ % 2 === 0 ? 'row-even' : '' ?>" style="border-bottom:1px solid #f0f0f0;">
                <td style="padding:8px;"><?= htmlspecialchars($p['name']) ?></td>
                <td style="padding:8px;"><?= $p['status'] === 'angerueckt' ? 'eingetroffen' : 'eingerückt' ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars(formatZeit($p['angerueckt_am'])) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars(formatZeit($p['abgerueckt_am'])) ?></td>
                <td style="padding:8px;">
                    <form method="post">
                        <input type="hidden" name="einsatz_id" value="<?= $einsatzId ?>">
                        <input type="hidden" name="aktion" value="person_status">
                        <input type="hidden" name="id" value="<?= $p['id'] ?>">
                        <input type="hidden" name="neuer_status" value="<?= $p['status'] === 'angerueckt' ? 'abgerueckt' : 'angerueckt' ?>">
                        <button type="submit" style="padding:6px 12px; background:<?= $p['status'] === 'angerueckt' ? '#666' : '#1fa855' ?>; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                            <?= $p['status'] === 'angerueckt' ? 'einrücken' : 'wieder zuweisen' ?>
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($personenListe)): ?>
            <tr><td colspan="5" style="padding:8px;" class="sub">Noch keine Personen erfasst.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
