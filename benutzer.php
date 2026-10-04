<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

$pdo = getDB();
$fehler = '';
$erfolg = '';

$stabsfunktionen = $pdo->query("SELECT id, kuerzel, bezeichnung FROM stabsfunktion ORDER BY kuerzel")->fetchAll();
$rollen = $pdo->query("SELECT id, name FROM rolle ORDER BY name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $benutzername     = trim($_POST['benutzername'] ?? '');
    $passwort         = $_POST['passwort'] ?? '';
    $name             = trim($_POST['name'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $stabsfunktionIds = array_map('intval', $_POST['stabsfunktion_ids'] ?? []);
    $rolleId          = $_POST['rolle_id'] !== '' ? (int) $_POST['rolle_id'] : null;

    if ($benutzername === '' || $name === '' || strlen($passwort) < 5) {
        $fehler = 'Benutzername, Name und ein Passwort mit mindestens 5 Zeichen sind erforderlich.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM benutzer WHERE benutzername = ?");
        $stmt->execute([$benutzername]);
        if ($stmt->fetch()) {
            $fehler = 'Dieser Benutzername existiert bereits.';
        } else {
            $pdo->prepare("INSERT INTO person (name) VALUES (?)")->execute([$name]);
            $personId = (int) $pdo->lastInsertId();

            foreach ($stabsfunktionIds as $sfId) {
                $pdo->prepare("INSERT INTO person_stabsfunktion (person_id, stabsfunktion_id) VALUES (?, ?)")
                    ->execute([$personId, $sfId]);
            }

            $hash = password_hash($passwort, PASSWORD_DEFAULT);
            $pdo->prepare(
                "INSERT INTO benutzer (person_id, benutzername, email, passwort_hash, aktiv)
                 VALUES (?, ?, ?, ?, 1)"
            )->execute([$personId, $benutzername, $email !== '' ? $email : null, $hash]);
            $benutzerId = (int) $pdo->lastInsertId();

            if ($rolleId) {
                $pdo->prepare("INSERT INTO benutzer_rolle (benutzer_id, rolle_id) VALUES (?, ?)")
                    ->execute([$benutzerId, $rolleId]);
            }

            $erfolg = "Benutzer „{$benutzername}“ wurde angelegt.";
        }
    }
}

$benutzerListe = $pdo->query(
    "SELECT b.id, b.benutzername, b.email, b.aktiv, p.name AS person_name,
            GROUP_CONCAT(sf.kuerzel ORDER BY sf.kuerzel SEPARATOR ', ') AS stabsfunktionen
     FROM benutzer b
     LEFT JOIN person p ON p.id = b.person_id
     LEFT JOIN person_stabsfunktion ps ON ps.person_id = p.id
     LEFT JOIN stabsfunktion sf ON sf.id = ps.stabsfunktion_id
     GROUP BY b.id, b.benutzername, b.email, b.aktiv, p.name
     ORDER BY b.benutzername"
)->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="card-full" style="max-width: 480px;">
    <h2>Neuen Benutzer anlegen</h2>

    <?php if ($erfolg): ?>
        <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
    <?php endif; ?>
    <?php if ($fehler): ?>
        <p class="error"><?= htmlspecialchars($fehler) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="text" name="name" placeholder="Name" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <input type="text" name="benutzername" placeholder="Benutzername" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <input type="email" name="email" placeholder="E-Mail (optional)"
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <input type="password" name="passwort" placeholder="Passwort (mind. 5 Zeichen)" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">

        <div style="margin-bottom:12px;">
            <label class="sub">Sachgebiete (Stabsfunktionen)</label>
            <div style="border:1px solid #ccc; border-radius:4px; padding:10px;">
                <?php foreach ($stabsfunktionen as $sf): ?>
                    <label style="display:block; margin-bottom:6px;">
                        <input type="checkbox" name="stabsfunktion_ids[]" value="<?= $sf['id'] ?>">
                        <?= htmlspecialchars($sf['kuerzel'] . ' – ' . $sf['bezeichnung']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <select name="rolle_id"
                style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
            <option value="">– keine Rolle –</option>
            <?php
            $vorausgewaehlteRolleId = $_POST['rolle_id'] ?? null;
            if ($vorausgewaehlteRolleId === null) {
                foreach ($rollen as $r) {
                    if ($r['name'] === 'Benutzer') {
                        $vorausgewaehlteRolleId = (string) $r['id'];
                        break;
                    }
                }
            }
            ?>
            <?php foreach ($rollen as $r): ?>
                <option value="<?= $r['id'] ?>" <?= (string) $r['id'] === $vorausgewaehlteRolleId ? 'selected' : '' ?>><?= htmlspecialchars($r['name']) ?></option>
            <?php endforeach; ?>
        </select>

        <button type="submit" style="width:100%; padding:10px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Benutzer anlegen
        </button>
    </form>
</div>

<div class="card-full">
    <h2>Bestehende Benutzer</h2>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px;">Name</th>
                <th style="padding:8px;">Benutzername</th>
                <th style="padding:8px;">Sachgebiete</th>
                <th style="padding:8px;">Status</th>
                <th style="padding:8px;"></th>
            </tr>
        </thead>
        <tbody>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($benutzerListe as $b): ?>
            <tr class="<?= $zeilenzaehler++ % 2 === 0 ? 'row-even' : '' ?>" style="border-bottom:1px solid #f0f0f0;">
                <td style="padding:8px;"><?= htmlspecialchars($b['person_name'] ?? '–') ?></td>
                <td style="padding:8px;"><?= htmlspecialchars($b['benutzername']) ?></td>
                <td style="padding:8px;"><?= htmlspecialchars($b['stabsfunktionen'] ?? '–') ?></td>
                <td style="padding:8px;"><?= $b['aktiv'] ? 'aktiv' : 'deaktiviert' ?></td>
                <td style="padding:8px;">
                    <a href="benutzer_bearbeiten.php?id=<?= $b['id'] ?>" class="icon-btn" title="Bearbeiten">✏️</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
