<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT ef.*, fe.kuerzel AS einheit_kuerzel, e.kuerzel AS einsatz_kuerzel, e.status AS einsatz_status
     FROM einsatz_fahrzeug ef
     JOIN fahrzeug_einheit fe ON fe.id = ef.fahrzeug_einheit_id
     JOIN einsatz e ON e.id = ef.einsatz_id
     WHERE ef.id = ?"
);
$stmt->execute([$id]);
$zuweisung = $stmt->fetch();

if (!$zuweisung) {
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Zuweisung nicht gefunden.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$einsatzIds = zugreifbareEinsatzIds();
$hatZugriff = ($einsatzIds === 'ALLE') || in_array((int) $zuweisung['einsatz_id'], $einsatzIds, true);
if ($zuweisung['einsatz_status'] === 'archiviert' && empty($_SESSION['zugriff_archiv'])) {
    $hatZugriff = false;
}
if (!$hatZugriff) {
    http_response_code(403);
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Kein Zugriff auf diese Zuweisung.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$eigenschaftenListe = $pdo->query("SELECT * FROM fahrzeug_eigenschaft_definition ORDER BY reihenfolge, name")->fetchAll();

$erfolg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $gesamtmannschaft = ($_POST['gesamtmannschaft'] ?? '') !== '' ? (int) $_POST['gesamtmannschaft'] : null;

    $pdo->prepare("UPDATE einsatz_fahrzeug SET gesamtmannschaft = ? WHERE id = ?")
        ->execute([$gesamtmannschaft, $id]);
    if (fahrzeugAnzahlVorhanden($pdo)) {
        $anzahlFahrzeuge = anzahlFahrzeugeAusEingabe($_POST['anzahl_fahrzeuge'] ?? '');
        $pdo->prepare("UPDATE einsatz_fahrzeug SET anzahl_fahrzeuge = ? WHERE id = ?")
            ->execute([$anzahlFahrzeuge, $id]);
        $zuweisung['anzahl_fahrzeuge'] = $anzahlFahrzeuge;
    }

    foreach ($eigenschaftenListe as $eig) {
        $feldName = 'eig_' . $eig['id'];
        if ($eig['typ'] === 'ja_nein') {
            $wert = isset($_POST[$feldName]) ? '1' : '0';
        } else {
            $wert = trim($_POST[$feldName] ?? '');
        }
        $pdo->prepare(
            "INSERT INTO einsatz_fahrzeug_eigenschaft_wert (einsatz_fahrzeug_id, eigenschaft_id, wert)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE wert = VALUES(wert)"
        )->execute([$id, $eig['id'], $wert]);
    }

    $zuweisung['gesamtmannschaft'] = $gesamtmannschaft;
    $erfolg = 'Gespeichert.';
}

$aktuelleWerte = [];
$stmtWerte = $pdo->prepare("SELECT eigenschaft_id, wert FROM einsatz_fahrzeug_eigenschaft_wert WHERE einsatz_fahrzeug_id = ?");
$stmtWerte->execute([$id]);
foreach ($stmtWerte->fetchAll() as $w) {
    $aktuelleWerte[$w['eigenschaft_id']] = $w['wert'];
}

require __DIR__ . '/includes/header.php';
?>

<p><a href="fahrzeuge.php?einsatz_id=<?= $zuweisung['einsatz_id'] ?>">&larr; zurück zur Übersicht</a></p>

<div class="card-full" style="max-width: 420px;">
    <h2>Zuweisung bearbeiten</h2>
    <p class="sub" style="margin-bottom:16px;">
        <?= htmlspecialchars($zuweisung['einheit_kuerzel']) ?> bei <?= htmlspecialchars($zuweisung['einsatz_kuerzel']) ?>
        · Status: <?= $zuweisung['status'] === 'angerueckt' ? 'eingetroffen' : 'eingerückt' ?>
    </p>

    <?php if ($erfolg): ?>
        <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="id" value="<?= $id ?>">

        <div style="margin-bottom:12px;">
            <label class="sub">Mannschaftsstand</label>
            <input type="number" name="gesamtmannschaft" min="0"
                   value="<?= $zuweisung['gesamtmannschaft'] !== null ? (int) $zuweisung['gesamtmannschaft'] : '' ?>"
                   style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
        </div>

        <?php if (fahrzeugAnzahlVorhanden($pdo)): ?>
        <div style="margin-bottom:12px;">
            <label class="sub">Anzahl Fahrzeuge (bei Einheiten)</label>
            <input type="number" name="anzahl_fahrzeuge" min="1"
                   value="<?= anzahlFahrzeugeAusEingabe($zuweisung['anzahl_fahrzeuge'] ?? 1) ?>"
                   style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
        </div>
        <?php endif; ?>

        <?php if (!empty($eigenschaftenListe)): ?>
            <div style="border:1px solid #ccc; border-radius:4px; padding:12px; margin-bottom:16px;">
                <?php foreach ($eigenschaftenListe as $eig): ?>
                    <?php $wert = $aktuelleWerte[$eig['id']] ?? null; ?>
                    <div style="margin-bottom:10px;">
                        <?php if ($eig['typ'] === 'ja_nein'): ?>
                            <label>
                                <input type="checkbox" name="eig_<?= $eig['id'] ?>" value="1" <?= $wert === '1' ? 'checked' : '' ?>>
                                <?= htmlspecialchars($eig['name']) ?>
                            </label>
                        <?php else: ?>
                            <label class="sub"><?= htmlspecialchars($eig['name']) ?><?= !empty($eig['einheit']) ? ' (' . htmlspecialchars($eig['einheit']) . ')' : '' ?></label>
                            <input type="number" name="eig_<?= $eig['id'] ?>" min="0"
                                   value="<?= htmlspecialchars($wert ?? '') ?>"
                                   style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;">
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <button type="submit" style="width:100%; padding:10px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Speichern
        </button>
    </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
