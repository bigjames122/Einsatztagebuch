<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

$pdo = getDB();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM fahrzeug_einheit WHERE id = ?");
$stmt->execute([$id]);
$fahrzeug = $stmt->fetch();

if (!$fahrzeug) {
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Fahrzeug/Einheit nicht gefunden.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$fehler = '';
$erfolg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kuerzel = trim($_POST['kuerzel'] ?? '');

    if ($kuerzel === '') {
        $fehler = 'Bitte ein Kürzel angeben.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM fahrzeug_einheit WHERE kuerzel = ? AND id != ?");
        $stmt->execute([$kuerzel, $id]);
        if ($stmt->fetch()) {
            $fehler = 'Dieses Kürzel wird bereits von einem anderen Fahrzeug/einer anderen Einheit verwendet.';
        } else {
            $pdo->prepare("UPDATE fahrzeug_einheit SET kuerzel = ? WHERE id = ?")->execute([$kuerzel, $id]);
            $fahrzeug['kuerzel'] = $kuerzel;
            $erfolg = 'Gespeichert.';
        }
    }
}

require __DIR__ . '/includes/header.php';
?>

<p><a href="fahrzeuge.php">&larr; zurück zur Übersicht</a></p>

<div class="card-full" style="max-width: 420px;">
    <h2>Fahrzeug/Einheit bearbeiten</h2>
    <p class="sub" style="margin-bottom:12px;">
        Mannschaftsstand und Ausstattung werden bei jeder Zuweisung neu erfasst, nicht hier –
        siehe <a href="fahrzeuge.php">Einheit einem Einsatz zuweisen</a>.
    </p>

    <?php if ($erfolg): ?>
        <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
    <?php endif; ?>
    <?php if ($fehler): ?>
        <p class="error"><?= htmlspecialchars($fehler) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="text" name="kuerzel" placeholder="Fahrzeug/Einheit" required
               value="<?= htmlspecialchars($fahrzeug['kuerzel']) ?>"
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <button type="submit" style="width:100%; padding:10px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Speichern
        </button>
    </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
