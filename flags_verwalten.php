<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

$pdo = getDB();
$fehler = '';
$erfolg = '';
$erweitert = flagsErweitert($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $erweitert) {
    $aktion = $_POST['aktion'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($aktion === 'anlegen') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '' || mb_strlen($name) > 50) {
            $fehler = 'Bitte einen Namen mit höchstens 50 Zeichen angeben.';
        } else {
            $stmt = $pdo->prepare("SELECT id FROM tagebuch_flag WHERE name = ?");
            $stmt->execute([$name]);
            if ($stmt->fetch()) {
                $fehler = 'Ein Flag mit diesem Namen existiert bereits.';
            } else {
                $naechste = (int) $pdo->query("SELECT COALESCE(MAX(reihenfolge), 0) FROM tagebuch_flag")->fetchColumn() + 1;
                $pdo->prepare("INSERT INTO tagebuch_flag (name, aktiv, reihenfolge) VALUES (?, 1, ?)")
                    ->execute([$name, $naechste]);
                $erfolg = "Flag „{$name}“ wurde angelegt.";
            }
        }
    }

    if ($aktion === 'umbenennen') {
        $neuerName = trim($_POST['neuer_name'] ?? '');
        if ($neuerName === '' || mb_strlen($neuerName) > 50) {
            $fehler = 'Bitte einen Namen mit höchstens 50 Zeichen angeben.';
        } else {
            $stmt = $pdo->prepare("SELECT id FROM tagebuch_flag WHERE name = ? AND id <> ?");
            $stmt->execute([$neuerName, $id]);
            if ($stmt->fetch()) {
                $fehler = 'Dieser Name wird bereits verwendet.';
            } else {
                $pdo->prepare("UPDATE tagebuch_flag SET name = ? WHERE id = ?")->execute([$neuerName, $id]);
                $erfolg = 'Gespeichert.';
            }
        }
    }

    if ($aktion === 'aktiv') {
        $neu = ($_POST['aktiv'] ?? '') === '1' ? 1 : 0;
        $pdo->prepare("UPDATE tagebuch_flag SET aktiv = ? WHERE id = ?")->execute([$neu, $id]);
        $erfolg = $neu ? 'Flag wurde aktiviert.' : 'Flag wurde deaktiviert – bei neuen Einträgen nicht mehr wählbar, bestehende Einträge behalten es.';
    }

    if ($aktion === 'loeschen') {
        $stmt = $pdo->prepare(
            "SELECT f.systemschluessel, (SELECT COUNT(*) FROM tagebucheintrag_flag tef WHERE tef.flag_id = f.id) AS anzahl
             FROM tagebuch_flag f WHERE f.id = ?"
        );
        $stmt->execute([$id]);
        $flag = $stmt->fetch();
        if (!$flag) {
            $fehler = 'Flag nicht gefunden.';
        } elseif ($flag['systemschluessel'] !== null) {
            $fehler = 'Dieses Flag wird vom Programm automatisch gesetzt und kann nicht gelöscht werden.';
        } elseif ((int) $flag['anzahl'] > 0) {
            $fehler = 'Das Flag ist bei ' . (int) $flag['anzahl'] . ' Tagebucheintrag/-einträgen gesetzt und kann daher nicht gelöscht werden. Stattdessen deaktivieren.';
        } else {
            $pdo->prepare("DELETE FROM tagebuch_flag WHERE id = ?")->execute([$id]);
            $erfolg = 'Flag gelöscht.';
        }
    }

    if ($aktion === 'verschieben') {
        $richtung = $_POST['richtung'] ?? '';
        $stmt = $pdo->prepare("SELECT id, reihenfolge FROM tagebuch_flag WHERE id = ?");
        $stmt->execute([$id]);
        $aktuell = $stmt->fetch();
        if ($aktuell) {
            $stmtNachbar = $pdo->prepare($richtung === 'hoch'
                ? "SELECT id, reihenfolge FROM tagebuch_flag WHERE reihenfolge < ? ORDER BY reihenfolge DESC LIMIT 1"
                : "SELECT id, reihenfolge FROM tagebuch_flag WHERE reihenfolge > ? ORDER BY reihenfolge ASC LIMIT 1");
            $stmtNachbar->execute([$aktuell['reihenfolge']]);
            $nachbar = $stmtNachbar->fetch();
            if ($nachbar) {
                $stmtR = $pdo->prepare("UPDATE tagebuch_flag SET reihenfolge = ? WHERE id = ?");
                $stmtR->execute([$nachbar['reihenfolge'], $aktuell['id']]);
                $stmtR->execute([$aktuell['reihenfolge'], $nachbar['id']]);
            }
        }
    }
}

$flagsListe = [];
if ($erweitert) {
    $flagsListe = $pdo->query(
        "SELECT f.id, f.name, f.aktiv, f.systemschluessel,
                (SELECT COUNT(*) FROM tagebucheintrag_flag tef WHERE tef.flag_id = f.id) AS anzahl
         FROM tagebuch_flag f
         ORDER BY f.reihenfolge, f.name"
    )->fetchAll();
}

require __DIR__ . '/includes/header.php';
?>

<h1 style="font-size:18px; margin-bottom:16px;">Flags verwalten</h1>

<?php if (!$erweitert): ?>
    <div class="card-full">
        <p class="error">Die Flag-Verwaltung braucht eine Datenbank-Erweiterung. Bitte zuerst <code>setup.php</code> erneut ausführen.</p>
    </div>
    <?php require __DIR__ . '/includes/footer.php'; exit; ?>
<?php endif; ?>

<?php if ($erfolg): ?>
    <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
<?php endif; ?>
<?php if ($fehler): ?>
    <p class="error"><?= htmlspecialchars($fehler) ?></p>
<?php endif; ?>

<div class="card-full" style="max-width: 420px;">
    <h2>Neues Flag anlegen</h2>
    <p class="sub" style="margin-bottom:12px;">
        Flags kennzeichnen Tagebucheinträge (z. B. „Presse“) und werden unter „Auswertung Flags“ ausgewertet.
    </p>
    <form method="post">
        <input type="hidden" name="aktion" value="anlegen">
        <input type="text" name="name" maxlength="50" placeholder="Name des Flags" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <button type="submit" style="width:100%; padding:10px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Anlegen
        </button>
    </form>
</div>

<div class="card-full">
    <h2>Bestehende Flags</h2>
    <p class="sub" style="margin-bottom:12px;">
        Die Reihenfolge gilt für die Auswahl bei neuen Einträgen und für die Auswertung.
        <strong>Deaktivierte</strong> Flags sind bei neuen Einträgen nicht mehr wählbar, bleiben aber bei bestehenden Einträgen erhalten.
        Löschen geht nur bei Flags, die noch nie verwendet wurden.
    </p>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px; width:1%;"></th>
                <th style="padding:8px;">Name</th>
                <th style="padding:8px; white-space:nowrap;">Verwendet</th>
                <th style="padding:8px;">Status</th>
                <th style="padding:8px;"></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($flagsListe as $index => $f): ?>
            <?php $istSystem = $f['systemschluessel'] !== null; ?>
            <tr class="<?= $index % 2 === 0 ? 'row-even' : '' ?>" style="border-bottom:1px solid #f0f0f0;<?= $f['aktiv'] ? '' : ' color:#999;' ?>">
                <td style="padding:8px; white-space:nowrap;">
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="aktion" value="verschieben">
                        <input type="hidden" name="id" value="<?= $f['id'] ?>">
                        <input type="hidden" name="richtung" value="hoch">
                        <button type="submit" <?= $index === 0 ? 'disabled' : '' ?> class="icon-btn" title="Nach oben" style="opacity:<?= $index === 0 ? '0.3' : '1' ?>;">▲</button>
                    </form>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="aktion" value="verschieben">
                        <input type="hidden" name="id" value="<?= $f['id'] ?>">
                        <input type="hidden" name="richtung" value="runter">
                        <button type="submit" <?= $index === count($flagsListe) - 1 ? 'disabled' : '' ?> class="icon-btn" title="Nach unten" style="opacity:<?= $index === count($flagsListe) - 1 ? '0.3' : '1' ?>;">▼</button>
                    </form>
                </td>
                <td style="padding:8px;">
                    <form method="post" style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                        <input type="hidden" name="aktion" value="umbenennen">
                        <input type="hidden" name="id" value="<?= $f['id'] ?>">
                        <input type="text" name="neuer_name" maxlength="50" value="<?= htmlspecialchars($f['name']) ?>"
                               style="padding:6px 8px; border:1px solid #ccc; border-radius:4px; font-size:13px; width:180px;">
                        <button type="submit" style="padding:6px 10px; background:#444; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                            speichern
                        </button>
                        <?php if ($istSystem): ?>
                            <span class="sub" title="Wird vom Programm automatisch gesetzt (z. B. bei Personal-Bewegungen) – umbenennen ja, löschen nein.">⚙️ System</span>
                        <?php endif; ?>
                    </form>
                </td>
                <td style="padding:8px; white-space:nowrap;"><?= (int) $f['anzahl'] ?>×</td>
                <td style="padding:8px;">
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="aktion" value="aktiv">
                        <input type="hidden" name="id" value="<?= $f['id'] ?>">
                        <input type="hidden" name="aktiv" value="<?= $f['aktiv'] ? '0' : '1' ?>">
                        <button type="submit" style="padding:6px 12px; background:<?= $f['aktiv'] ? '#666' : '#1fa855' ?>; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                            <?= $f['aktiv'] ? 'deaktivieren' : 'aktivieren' ?>
                        </button>
                    </form>
                </td>
                <td style="padding:8px;">
                    <?php if (!$istSystem && (int) $f['anzahl'] === 0): ?>
                        <form method="post" onsubmit="return confirm('Flag „<?= htmlspecialchars(addslashes($f['name'])) ?>“ wirklich löschen?');">
                            <input type="hidden" name="aktion" value="loeschen">
                            <input type="hidden" name="id" value="<?= $f['id'] ?>">
                            <button type="submit" style="padding:6px 12px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                                löschen
                            </button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($flagsListe)): ?>
            <tr><td colspan="5" style="padding:8px;" class="sub">Noch keine Flags angelegt.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
