<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

$pdo = getDB();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT b.id, b.benutzername, b.email, b.aktiv, b.globaler_einsatzzugriff, p.id AS person_id, p.name AS person_name
     FROM benutzer b
     LEFT JOIN person p ON p.id = b.person_id
     WHERE b.id = ?"
);
$stmt->execute([$id]);
$benutzer = $stmt->fetch();

if (!$benutzer) {
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Benutzer nicht gefunden.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$stabsfunktionen = $pdo->query("SELECT id, kuerzel, bezeichnung FROM stabsfunktion ORDER BY kuerzel")->fetchAll();
$rollen = $pdo->query("SELECT id, name FROM rolle ORDER BY name")->fetchAll();

$stmtR = $pdo->prepare("SELECT rolle_id FROM benutzer_rolle WHERE benutzer_id = ?");
$stmtR->execute([$id]);
$zugewieseneRollenIds = array_map('intval', array_column($stmtR->fetchAll(), 'rolle_id'));

$stmtS = $pdo->prepare("SELECT stabsfunktion_id FROM person_stabsfunktion WHERE person_id = ?");
$stmtS->execute([$benutzer['person_id']]);
$zugewieseneStabsfunktionIds = array_map('intval', array_column($stmtS->fetchAll(), 'stabsfunktion_id'));

$erfolg = '';
$fehler = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = $_POST['aktion'] ?? '';

    if ($aktion === 'stabsfunktionen') {
        $neueIds = array_map('intval', $_POST['stabsfunktion_ids'] ?? []);
        if ($benutzer['person_id']) {
            $pdo->prepare("DELETE FROM person_stabsfunktion WHERE person_id = ?")
                ->execute([$benutzer['person_id']]);
            foreach ($neueIds as $sfId) {
                $pdo->prepare("INSERT INTO person_stabsfunktion (person_id, stabsfunktion_id) VALUES (?, ?)")
                    ->execute([$benutzer['person_id'], $sfId]);
            }
        }
        $zugewieseneStabsfunktionIds = $neueIds;
        $erfolg = 'Sachgebiete wurden aktualisiert.';
    }

    if ($aktion === 'rollen') {
        $neueRollen = array_map('intval', $_POST['rolle_ids'] ?? []);
        $pdo->prepare("DELETE FROM benutzer_rolle WHERE benutzer_id = ?")->execute([$id]);
        foreach ($neueRollen as $rId) {
            $pdo->prepare("INSERT INTO benutzer_rolle (benutzer_id, rolle_id) VALUES (?, ?)")
                ->execute([$id, $rId]);
        }
        $zugewieseneRollenIds = $neueRollen;
        $erfolg = 'Rollen wurden aktualisiert.';
    }

    if ($aktion === 'passwort') {
        $neu = $_POST['neues_passwort'] ?? '';
        if (strlen($neu) < 5) {
            $fehler = 'Das neue Passwort muss mindestens 5 Zeichen lang sein.';
        } else {
            $hash = password_hash($neu, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE benutzer SET passwort_hash = ? WHERE id = ?")
                ->execute([$hash, $id]);
            $erfolg = 'Passwort wurde gesetzt.';
        }
    }

    if ($aktion === 'einsatzzugriff') {
        $neuerWert = isset($_POST['globaler_einsatzzugriff']) ? 1 : 0;
        $pdo->prepare("UPDATE benutzer SET globaler_einsatzzugriff = ? WHERE id = ?")->execute([$neuerWert, $id]);
        $benutzer['globaler_einsatzzugriff'] = $neuerWert;
        $erfolg = 'Einsatz-Zugriff wurde aktualisiert.';
    }

    if ($aktion === 'status') {
        $neuAktiv = $benutzer['aktiv'] ? 0 : 1;
        $pdo->prepare("UPDATE benutzer SET aktiv = ? WHERE id = ?")->execute([$neuAktiv, $id]);
        $benutzer['aktiv'] = $neuAktiv;
        $erfolg = $neuAktiv ? 'Benutzer wurde aktiviert.' : 'Benutzer wurde deaktiviert.';
    }
}

require __DIR__ . '/includes/header.php';
?>

<p><a href="benutzer.php">&larr; zurück zur Übersicht</a></p>
<h1 style="font-size:18px; margin-bottom:16px;">
    <?= htmlspecialchars($benutzer['person_name'] ?? $benutzer['benutzername']) ?>
    <span style="color:#6b6b6b; font-weight:normal;">(<?= htmlspecialchars($benutzer['benutzername']) ?>)</span>
</h1>

<?php if ($erfolg): ?>
    <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
<?php endif; ?>
<?php if ($fehler): ?>
    <p class="error"><?= htmlspecialchars($fehler) ?></p>
<?php endif; ?>

<div class="card-full" style="max-width: 420px;">
    <h2>Sachgebiete (Stabsfunktionen)</h2>
    <form method="post">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="aktion" value="stabsfunktionen">
        <?php foreach ($stabsfunktionen as $sf): ?>
            <label style="display:block; margin-bottom:8px;">
                <input type="checkbox" name="stabsfunktion_ids[]" value="<?= $sf['id'] ?>"
                    <?= in_array((int) $sf['id'], $zugewieseneStabsfunktionIds, true) ? 'checked' : '' ?>>
                <?= htmlspecialchars($sf['kuerzel'] . ' – ' . $sf['bezeichnung']) ?>
            </label>
        <?php endforeach; ?>
        <button type="submit" style="padding:10px 16px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer; margin-top:8px;">
            Speichern
        </button>
    </form>
</div>

<div class="card-full" style="max-width: 420px;">
    <h2>Rollen</h2>
    <form method="post">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="aktion" value="rollen">
        <?php foreach ($rollen as $r): ?>
            <label style="display:block; margin-bottom:8px;">
                <input type="checkbox" name="rolle_ids[]" value="<?= $r['id'] ?>"
                    <?= in_array((int) $r['id'], $zugewieseneRollenIds, true) ? 'checked' : '' ?>>
                <?= htmlspecialchars($r['name']) ?>
            </label>
        <?php endforeach; ?>
        <button type="submit" style="padding:10px 16px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer; margin-top:8px;">
            Speichern
        </button>
    </form>
</div>

<div class="card-full" style="max-width: 420px;">
    <h2>Einsatz-Zugriff</h2>
    <p class="sub" style="margin-bottom:12px;">
        Gilt für gesperrte Einsätze (siehe "Diesen Einsatz sperren" bei den einzelnen Einsätzen) sowie den globalen
        Sperr-Schalter: mit diesem Haken sieht/bearbeitet dieser Benutzer trotzdem immer alles, unabhängig von einer
        einzelnen Zuweisung.
    </p>
    <form method="post">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="aktion" value="einsatzzugriff">
        <label>
            <input type="checkbox" name="globaler_einsatzzugriff" <?= $benutzer['globaler_einsatzzugriff'] ? 'checked' : '' ?>>
            Globaler Zugriff auf alle Einsätze (auch gesperrte)
        </label>
        <button type="submit" style="display:block; margin-top:12px; padding:10px 16px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Speichern
        </button>
    </form>
</div>

<div class="card-full" style="max-width: 420px;">
    <h2>Passwort setzen</h2>
    <form method="post">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="aktion" value="passwort">
        <input type="password" name="neues_passwort" placeholder="Neues Passwort (mind. 5 Zeichen)" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <button type="submit" style="padding:10px 16px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Passwort setzen
        </button>
    </form>
</div>

<div class="card-full" style="max-width: 420px;">
    <h2>Status</h2>
    <p class="sub">Aktuell: <strong><?= $benutzer['aktiv'] ? 'aktiv' : 'deaktiviert' ?></strong></p>
    <form method="post">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="aktion" value="status">
        <button type="submit" style="padding:10px 16px; background:<?= $benutzer['aktiv'] ? '#666' : '#1fa855' ?>; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            <?= $benutzer['aktiv'] ? 'Benutzer deaktivieren' : 'Benutzer aktivieren' ?>
        </button>
    </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
