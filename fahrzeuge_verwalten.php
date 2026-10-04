<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$fehler = '';
$erfolg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isAdmin()) {
    $aktion = $_POST['aktion'] ?? '';

    if ($aktion === 'einheit_anlegen') {
        $kuerzel = trim($_POST['kuerzel'] ?? '');
        if ($kuerzel === '') {
            $fehler = 'Bitte ein Kürzel angeben.';
        } else {
            $stmt = $pdo->prepare("SELECT id FROM fahrzeug_einheit WHERE kuerzel = ?");
            $stmt->execute([$kuerzel]);
            if ($stmt->fetch()) {
                $fehler = 'Dieses Kürzel existiert bereits.';
            } else {
                $pdo->prepare("INSERT INTO fahrzeug_einheit (kuerzel, aktiv) VALUES (?, 1)")->execute([$kuerzel]);
                $erfolg = "„{$kuerzel}“ wurde angelegt.";
            }
        }
    }

    if ($aktion === 'einheit_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT aktiv FROM fahrzeug_einheit WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row) {
            $neu = $row['aktiv'] ? 0 : 1;
            $pdo->prepare("UPDATE fahrzeug_einheit SET aktiv = ? WHERE id = ?")->execute([$neu, $id]);
            $erfolg = $neu ? 'Wieder aktiviert.' : 'Deaktiviert.';
        }
    }
}

$alleEinheiten = $pdo->query("SELECT id, kuerzel, aktiv FROM fahrzeug_einheit ORDER BY kuerzel")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<h1 style="font-size:18px; margin-bottom:16px;">Einheiten verwalten</h1>

<?php if ($erfolg): ?>
    <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
<?php endif; ?>
<?php if ($fehler): ?>
    <p class="error"><?= htmlspecialchars($fehler) ?></p>
<?php endif; ?>

<?php if (isAdmin()): ?>
<div class="card-full" style="max-width: 420px;">
    <h2>Neue Einheit anlegen</h2>
    <form method="post">
        <input type="hidden" name="aktion" value="einheit_anlegen">
        <input type="text" name="kuerzel" placeholder="Kürzel (z.B. RTW 1, LFB 2)" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <button type="submit" style="width:100%; padding:10px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Anlegen
        </button>
    </form>
</div>
<?php endif; ?>

<div class="card-full">
    <h2>Fahrzeuge / Einheiten verwalten (Stammdaten)</h2>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px;">Kürzel</th>
                <th style="padding:8px;">Status</th>
                <?php if (isAdmin()): ?><th style="padding:8px;"></th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($alleEinheiten as $eh): ?>
            <tr class="<?= $zeilenzaehler++ % 2 === 0 ? 'row-even' : '' ?>" style="border-bottom:1px solid #f0f0f0;">
                <td style="padding:8px;"><?= htmlspecialchars($eh['kuerzel']) ?></td>
                <td style="padding:8px;"><?= $eh['aktiv'] ? 'aktiv' : 'deaktiviert' ?></td>
                <?php if (isAdmin()): ?>
                <td style="padding:8px; white-space:nowrap;">
                    <a href="fahrzeug_bearbeiten.php?id=<?= $eh['id'] ?>" class="icon-btn" title="Bearbeiten">✏️</a>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="aktion" value="einheit_status">
                        <input type="hidden" name="id" value="<?= $eh['id'] ?>">
                        <button type="submit" style="padding:6px 12px; background:<?= $eh['aktiv'] ? '#666' : '#1fa855' ?>; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                            <?= $eh['aktiv'] ? 'deaktivieren' : 'aktivieren' ?>
                        </button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($alleEinheiten)): ?>
            <tr><td colspan="3" style="padding:8px;" class="sub">Noch keine Fahrzeuge/Einheiten angelegt.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
