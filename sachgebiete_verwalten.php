<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

// Sachgebiete pflegen: ausschließlich Admin und Chef des Stabes
if (!darfSachgebieteVerwalten()) {
    http_response_code(403);
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Kein Zugriff – Sachgebiete dürfen nur Admin und Chef des Stabes verwalten.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$pdo = getDB();
$fehler = '';
$erfolg = '';

const SACHGEBIET_KUERZEL_MAX = 10;
const SACHGEBIET_BEZEICHNUNG_MAX = 100;

/** Prüft Kürzel und Bezeichnung, liefert eine Fehlermeldung oder '' bei gültigen Werten. */
function pruefeSachgebiet(PDO $pdo, string $kuerzel, string $bezeichnung, int $eigeneId): string {
    if ($kuerzel === '' || $bezeichnung === '') {
        return 'Bitte Kürzel und Bezeichnung angeben.';
    }
    if (mb_strlen($kuerzel) > SACHGEBIET_KUERZEL_MAX) {
        return 'Das Kürzel darf höchstens ' . SACHGEBIET_KUERZEL_MAX . ' Zeichen haben.';
    }
    if (preg_match('/\s/u', $kuerzel)) {
        return 'Das Kürzel darf keine Leerzeichen enthalten.';
    }
    if (mb_strlen($bezeichnung) > SACHGEBIET_BEZEICHNUNG_MAX) {
        return 'Die Bezeichnung darf höchstens ' . SACHGEBIET_BEZEICHNUNG_MAX . ' Zeichen haben.';
    }
    $stmt = $pdo->prepare("SELECT id FROM stabsfunktion WHERE kuerzel = ? AND id <> ?");
    $stmt->execute([$kuerzel, $eigeneId]);
    if ($stmt->fetch()) {
        return 'Dieses Kürzel wird bereits verwendet.';
    }
    return '';
}

/** Wie oft wird ein Sachgebiet verwendet (Benutzerzuordnung, Aufgaben, Personen)? */
function sachgebietVerwendung(PDO $pdo, int $id): int {
    $summe = 0;
    foreach ([
        "SELECT COUNT(*) FROM person_stabsfunktion WHERE stabsfunktion_id = ?",
        "SELECT COUNT(*) FROM aufgabe WHERE stabsfunktion_id = ?",
        "SELECT COUNT(*) FROM person WHERE stabsfunktion_id = ?",
    ] as $sql) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id]);
        $summe += (int) $stmt->fetchColumn();
    }
    return $summe;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = $_POST['aktion'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($aktion === 'anlegen') {
        $kuerzel = trim($_POST['kuerzel'] ?? '');
        $bezeichnung = trim($_POST['bezeichnung'] ?? '');
        $fehler = pruefeSachgebiet($pdo, $kuerzel, $bezeichnung, 0);
        if ($fehler === '') {
            $pdo->prepare("INSERT INTO stabsfunktion (kuerzel, bezeichnung) VALUES (?, ?)")
                ->execute([$kuerzel, $bezeichnung]);
            $erfolg = "Sachgebiet „{$kuerzel}“ wurde angelegt.";
        }
    }

    if ($aktion === 'speichern') {
        $kuerzel = trim($_POST['kuerzel'] ?? '');
        $bezeichnung = trim($_POST['bezeichnung'] ?? '');
        // Geschützte Sachgebiete (S1-S6): das Kürzel bleibt immer unverändert, nur die Bezeichnung ist änderbar
        $stmtSg = $pdo->prepare("SELECT kuerzel, geschuetzt FROM stabsfunktion WHERE id = ?");
        $stmtSg->execute([$id]);
        $bestehend = $stmtSg->fetch();
        if ($bestehend && $bestehend['geschuetzt']) {
            $kuerzel = $bestehend['kuerzel'];
        }
        $fehler = pruefeSachgebiet($pdo, $kuerzel, $bezeichnung, $id);
        if ($fehler === '') {
            $pdo->prepare("UPDATE stabsfunktion SET kuerzel = ?, bezeichnung = ? WHERE id = ?")
                ->execute([$kuerzel, $bezeichnung, $id]);
            $erfolg = 'Gespeichert.';
        }
    }

    if ($aktion === 'loeschen') {
        $stmtSg = $pdo->prepare("SELECT geschuetzt FROM stabsfunktion WHERE id = ?");
        $stmtSg->execute([$id]);
        if ($stmtSg->fetchColumn()) {
            $fehler = 'Dieses Sachgebiet ist geschützt und kann nicht gelöscht werden.';
        } elseif (sachgebietVerwendung($pdo, $id) > 0) {
            $fehler = 'Dieses Sachgebiet wird noch verwendet und kann nicht gelöscht werden.';
        } else {
            $pdo->prepare("DELETE FROM stabsfunktion WHERE id = ?")->execute([$id]);
            $erfolg = 'Sachgebiet gelöscht.';
        }
    }
}

$sachgebiete = $pdo->query(
    "SELECT sf.id, sf.kuerzel, sf.bezeichnung, sf.geschuetzt,
            (SELECT COUNT(*) FROM person_stabsfunktion ps WHERE ps.stabsfunktion_id = sf.id) AS anzahl_personen,
            (SELECT COUNT(*) FROM aufgabe a WHERE a.stabsfunktion_id = sf.id) AS anzahl_aufgaben,
            (SELECT COUNT(*) FROM person p WHERE p.stabsfunktion_id = sf.id) AS anzahl_personen_alt
     FROM stabsfunktion sf
     ORDER BY sf.kuerzel"
)->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<h1 style="font-size:18px; margin-bottom:16px;">Sachgebiete</h1>

<?php if ($erfolg): ?>
    <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
<?php endif; ?>
<?php if ($fehler): ?>
    <p class="error"><?= htmlspecialchars($fehler) ?></p>
<?php endif; ?>

<div class="card-full" style="max-width: 480px;">
    <h2>Neues Sachgebiet anlegen</h2>
    <p class="sub" style="margin-bottom:12px;">
        Sachgebiete sind die Zuständigkeiten im Stab. Sie lassen sich Benutzern zuordnen und bei Aufgaben auswählen.
    </p>
    <form method="post">
        <input type="hidden" name="aktion" value="anlegen">
        <input type="text" name="kuerzel" maxlength="<?= SACHGEBIET_KUERZEL_MAX ?>" placeholder="Kürzel (z. B. S7)" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <input type="text" name="bezeichnung" maxlength="<?= SACHGEBIET_BEZEICHNUNG_MAX ?>" placeholder="Bezeichnung (z. B. Sachgebiet 7 Recht)" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <button type="submit" style="width:100%; padding:10px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Anlegen
        </button>
    </form>
</div>

<div class="card-full">
    <h2>Bestehende Sachgebiete</h2>
    <p class="sub" style="margin-bottom:12px;">
        Löschen geht nur bei Sachgebieten, die keinem Benutzer und keiner Aufgabe zugeordnet sind.
        🔒 <strong>S1 bis S6</strong> sind geschützt: Das Kürzel ist fest und nicht löschbar (das Programm verweist darauf),
        die Bezeichnung lässt sich anpassen.
        Das Sachgebiet <strong>BAZ</strong> schaltet die BAZ-Funktionen frei (Infoscreen BAZ, Freigabe ohne Anmeldung) –
        ohne dieses Sachgebiet sind sie nicht verfügbar.
    </p>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px;">Kürzel</th>
                <th style="padding:8px;">Bezeichnung</th>
                <th style="padding:8px;">Verwendet</th>
                <th style="padding:8px;"></th>
            </tr>
        </thead>
        <tbody>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($sachgebiete as $sg):
            $verwendung = (int) $sg['anzahl_personen'] + (int) $sg['anzahl_aufgaben'] + (int) $sg['anzahl_personen_alt'];
            $formId = 'sg' . (int) $sg['id'];
        ?>
            <tr class="<?= $zeilenzaehler++ % 2 === 0 ? 'row-even' : '' ?>" style="border-bottom:1px solid #f0f0f0;">
                <td style="padding:8px;">
                    <input form="<?= $formId ?>" type="text" name="kuerzel" required maxlength="<?= SACHGEBIET_KUERZEL_MAX ?>"
                           value="<?= htmlspecialchars($sg['kuerzel']) ?>" <?= $sg['geschuetzt'] ? 'readonly title="Geschütztes Sachgebiet"' : '' ?>
                           style="padding:6px 8px; border:1px solid #ccc; border-radius:4px; font-size:13px; width:90px;<?= $sg['geschuetzt'] ? ' background:#f2f2f2;' : '' ?>">
                    <?= $sg['geschuetzt'] ? '🔒' : '' ?>
                </td>
                <td style="padding:8px;">
                    <input form="<?= $formId ?>" type="text" name="bezeichnung" required maxlength="<?= SACHGEBIET_BEZEICHNUNG_MAX ?>"
                           value="<?= htmlspecialchars($sg['bezeichnung']) ?>"
                           style="padding:6px 8px; border:1px solid #ccc; border-radius:4px; font-size:13px; width:100%; min-width:220px;">
                </td>
                <td style="padding:8px; white-space:nowrap;" class="sub">
                    <?= (int) $sg['anzahl_personen'] ?> Benutzer, <?= (int) $sg['anzahl_aufgaben'] ?> Aufgaben
                </td>
                <td style="padding:8px; white-space:nowrap;">
                    <form id="<?= $formId ?>" method="post" style="display:inline;">
                        <input type="hidden" name="aktion" value="speichern">
                        <input type="hidden" name="id" value="<?= (int) $sg['id'] ?>">
                        <button type="submit" style="padding:6px 10px; background:#444; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                            speichern
                        </button>
                    </form>
                    <?php if ($verwendung === 0 && !$sg['geschuetzt']): ?>
                    <form method="post" style="display:inline;"
                          onsubmit="return confirm('Sachgebiet „<?= htmlspecialchars(addslashes($sg['kuerzel'])) ?>“ wirklich löschen?');">
                        <input type="hidden" name="aktion" value="loeschen">
                        <input type="hidden" name="id" value="<?= (int) $sg['id'] ?>">
                        <button type="submit" style="padding:6px 12px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                            löschen
                        </button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($sachgebiete)): ?>
            <tr><td colspan="4" style="padding:8px;" class="sub">Noch keine Sachgebiete definiert.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
