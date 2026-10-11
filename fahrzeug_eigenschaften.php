<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

// Fahrzeugeigenschaften (Ansehen und Ändern) nur für Admin und Chef des Stabes
if (!darfFahrzeugeigenschaftenVerwalten()) {
    http_response_code(403);
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Kein Zugriff – Fahrzeugeigenschaften dürfen nur Admin und Chef des Stabes verwalten.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$pdo = getDB();
$fehler = '';
$erfolg = '';

// Spalte "einheit" gibt es erst nach erneutem Aufruf von setup.php
$hatEinheitSpalte = (bool) $pdo->query("SHOW COLUMNS FROM fahrzeug_eigenschaft_definition LIKE 'einheit'")->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && darfFahrzeugeigenschaftenVerwalten()) {
    $aktion = $_POST['aktion'] ?? '';

    if ($aktion === 'anlegen') {
        $name = trim($_POST['eigenschaft_name'] ?? '');
        $typ = $_POST['eigenschaft_typ'] ?? '';
        $einheit = $typ === 'zahl' ? mb_substr(trim($_POST['eigenschaft_einheit'] ?? ''), 0, 20) : '';
        if ($name === '' || !in_array($typ, ['zahl', 'ja_nein'], true)) {
            $fehler = 'Bitte einen Namen und einen gültigen Typ angeben.';
        } else {
            $stmt = $pdo->prepare("SELECT id FROM fahrzeug_eigenschaft_definition WHERE name = ?");
            $stmt->execute([$name]);
            if ($stmt->fetch()) {
                $fehler = 'Diese Eigenschaft existiert bereits.';
            } else {
                $stmtMax = $pdo->query("SELECT COALESCE(MAX(reihenfolge), 0) AS m FROM fahrzeug_eigenschaft_definition");
                $naechsteReihenfolge = (int) $stmtMax->fetch()['m'] + 1;
                if ($hatEinheitSpalte) {
                    $pdo->prepare("INSERT INTO fahrzeug_eigenschaft_definition (name, typ, einheit, reihenfolge) VALUES (?, ?, ?, ?)")
                        ->execute([$name, $typ, $einheit !== '' ? $einheit : null, $naechsteReihenfolge]);
                } else {
                    $pdo->prepare("INSERT INTO fahrzeug_eigenschaft_definition (name, typ, reihenfolge) VALUES (?, ?, ?)")
                        ->execute([$name, $typ, $naechsteReihenfolge]);
                }
                $erfolg = "Eigenschaft „{$name}“ wurde angelegt.";
            }
        }
    }

    if ($aktion === 'umbenennen') {
        $id = (int) ($_POST['id'] ?? 0);
        $neuerName = trim($_POST['neuer_name'] ?? '');
        $neueEinheit = mb_substr(trim($_POST['neue_einheit'] ?? ''), 0, 20);
        if ($neuerName === '') {
            $fehler = 'Bitte einen Namen angeben.';
        } else {
            $stmt = $pdo->prepare("SELECT id FROM fahrzeug_eigenschaft_definition WHERE name = ? AND id != ?");
            $stmt->execute([$neuerName, $id]);
            if ($stmt->fetch()) {
                $fehler = 'Dieser Name wird bereits verwendet.';
            } else {
                $pdo->prepare("UPDATE fahrzeug_eigenschaft_definition SET name = ? WHERE id = ?")
                    ->execute([$neuerName, $id]);
                // Einheit nur bei Zahl-Eigenschaften
                if ($hatEinheitSpalte) {
                    $pdo->prepare("UPDATE fahrzeug_eigenschaft_definition SET einheit = ? WHERE id = ? AND typ = 'zahl'")
                        ->execute([$neueEinheit !== '' ? $neueEinheit : null, $id]);
                }
                $erfolg = 'Gespeichert.';
            }
        }
    }

    if ($aktion === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM fahrzeug_eigenschaft_wert WHERE eigenschaft_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM einsatz_fahrzeug_eigenschaft_wert WHERE eigenschaft_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM fahrzeug_eigenschaft_definition WHERE id = ?")->execute([$id]);
        $erfolg = 'Eigenschaft gelöscht (inklusive aller dazu erfassten Werte).';
    }

    if ($aktion === 'verschieben') {
        $id = (int) ($_POST['id'] ?? 0);
        $richtung = $_POST['richtung'] ?? '';

        $stmt = $pdo->prepare("SELECT id, reihenfolge FROM fahrzeug_eigenschaft_definition WHERE id = ?");
        $stmt->execute([$id]);
        $aktuell = $stmt->fetch();

        if ($aktuell) {
            if ($richtung === 'hoch') {
                $stmtNachbar = $pdo->prepare(
                    "SELECT id, reihenfolge FROM fahrzeug_eigenschaft_definition
                     WHERE reihenfolge < ? ORDER BY reihenfolge DESC LIMIT 1"
                );
            } else {
                $stmtNachbar = $pdo->prepare(
                    "SELECT id, reihenfolge FROM fahrzeug_eigenschaft_definition
                     WHERE reihenfolge > ? ORDER BY reihenfolge ASC LIMIT 1"
                );
            }
            $stmtNachbar->execute([$aktuell['reihenfolge']]);
            $nachbar = $stmtNachbar->fetch();

            if ($nachbar) {
                $pdo->prepare("UPDATE fahrzeug_eigenschaft_definition SET reihenfolge = ? WHERE id = ?")
                    ->execute([$nachbar['reihenfolge'], $aktuell['id']]);
                $pdo->prepare("UPDATE fahrzeug_eigenschaft_definition SET reihenfolge = ? WHERE id = ?")
                    ->execute([$aktuell['reihenfolge'], $nachbar['id']]);
            }
        }
    }
}

$eigenschaftenListe = $pdo->query("SELECT * FROM fahrzeug_eigenschaft_definition ORDER BY reihenfolge, name")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<h1 style="font-size:18px; margin-bottom:16px;">Fahrzeugeigenschaften</h1>

<?php if ($erfolg): ?>
    <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
<?php endif; ?>
<?php if ($fehler): ?>
    <p class="error"><?= htmlspecialchars($fehler) ?></p>
<?php endif; ?>

<?php if (darfFahrzeugeigenschaftenVerwalten()): ?>
<div class="card-full" style="max-width: 420px;">
    <h2>Neue Eigenschaft anlegen</h2>
    <p class="sub" style="margin-bottom:12px;">
        Erweitert die Liste der abfragbaren Ausstattungsmerkmale, die bei jeder Zuweisung neu erfasst werden.
    </p>
    <form method="post">
        <input type="hidden" name="aktion" value="anlegen">
        <input type="text" name="eigenschaft_name" placeholder="Name der Eigenschaft" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <select name="eigenschaft_typ" required style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
            <option value="zahl">Zahl</option>
            <option value="ja_nein">Ja / Nein</option>
        </select>
        <?php if ($hatEinheitSpalte): ?>
        <input type="text" name="eigenschaft_einheit" maxlength="20" placeholder="Einheit, nur bei Zahl (z. B. L, Träger)"
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <?php endif; ?>
        <button type="submit" style="width:100%; padding:10px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Anlegen
        </button>
    </form>
</div>
<?php endif; ?>

<div class="card-full">
    <h2>Bestehende Eigenschaften</h2>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <?php if (darfFahrzeugeigenschaftenVerwalten()): ?><th style="padding:8px; width:1%;"></th><?php endif; ?>
                <th style="padding:8px;">Name</th>
                <th style="padding:8px;">Typ</th>
                <?php if (darfFahrzeugeigenschaftenVerwalten()): ?><th style="padding:8px;"></th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($eigenschaftenListe as $index => $eig): ?>
            <tr class="<?= $zeilenzaehler++ % 2 === 0 ? 'row-even' : '' ?>" style="border-bottom:1px solid #f0f0f0;">
                <?php if (darfFahrzeugeigenschaftenVerwalten()): ?>
                <td style="padding:8px; white-space:nowrap;">
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="aktion" value="verschieben">
                        <input type="hidden" name="id" value="<?= $eig['id'] ?>">
                        <input type="hidden" name="richtung" value="hoch">
                        <button type="submit" <?= $index === 0 ? 'disabled' : '' ?> class="icon-btn" title="Nach oben" style="opacity:<?= $index === 0 ? '0.3' : '1' ?>;">▲</button>
                    </form>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="aktion" value="verschieben">
                        <input type="hidden" name="id" value="<?= $eig['id'] ?>">
                        <input type="hidden" name="richtung" value="runter">
                        <button type="submit" <?= $index === count($eigenschaftenListe) - 1 ? 'disabled' : '' ?> class="icon-btn" title="Nach unten" style="opacity:<?= $index === count($eigenschaftenListe) - 1 ? '0.3' : '1' ?>;">▼</button>
                    </form>
                </td>
                <td style="padding:8px;">
                    <form method="post" style="display:flex; gap:6px; align-items:center;">
                        <input type="hidden" name="aktion" value="umbenennen">
                        <input type="hidden" name="id" value="<?= $eig['id'] ?>">
                        <input type="text" name="neuer_name" value="<?= htmlspecialchars($eig['name']) ?>"
                               style="padding:6px 8px; border:1px solid #ccc; border-radius:4px; font-size:13px; width:180px;">
                        <?php if ($hatEinheitSpalte && $eig['typ'] === 'zahl'): ?>
                            <input type="text" name="neue_einheit" maxlength="20" placeholder="Einheit"
                                   value="<?= htmlspecialchars($eig['einheit'] ?? '') ?>"
                                   style="padding:6px 8px; border:1px solid #ccc; border-radius:4px; font-size:13px; width:70px;">
                        <?php endif; ?>
                        <button type="submit" style="padding:6px 10px; background:#444; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                            speichern
                        </button>
                    </form>
                </td>
                <?php else: ?>
                <td style="padding:8px;"><?= htmlspecialchars($eig['name']) ?></td>
                <?php endif; ?>
                <td style="padding:8px;"><?= $eig['typ'] === 'ja_nein' ? 'Ja / Nein' : 'Zahl' . (!empty($eig['einheit']) ? ' (' . htmlspecialchars($eig['einheit']) . ')' : '') ?></td>
                <?php if (darfFahrzeugeigenschaftenVerwalten()): ?>
                <td style="padding:8px;">
                    <form method="post" onsubmit="return confirm('Eigenschaft „<?= htmlspecialchars(addslashes($eig['name'])) ?>“ wirklich löschen? Alle dazu bei Fahrzeugen erfassten Werte gehen dabei verloren.');">
                        <input type="hidden" name="aktion" value="loeschen">
                        <input type="hidden" name="id" value="<?= $eig['id'] ?>">
                        <button type="submit" style="padding:6px 12px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                            löschen
                        </button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($eigenschaftenListe)): ?>
            <tr><td colspan="4" style="padding:8px;" class="sub">Noch keine Eigenschaften definiert.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
