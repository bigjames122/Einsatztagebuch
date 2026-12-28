<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$eintragId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT te.*, b.benutzername, e.id AS einsatz_id, e.kuerzel AS einsatz_kuerzel,
            e.name AS einsatz_name, e.status AS einsatz_status
     FROM tagebucheintrag te
     LEFT JOIN benutzer b ON b.id = te.ersteller_id
     JOIN einsatz e ON e.id = te.einsatz_id
     WHERE te.id = ?"
);
$stmt->execute([$eintragId]);
$eintrag = $stmt->fetch();

if (!$eintrag) {
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Eintrag nicht gefunden.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Zugriffsprüfung wie überall: nur zugewiesene bzw. globaler Zugriff, Archiv nur mit Berechtigung
$einsatzIds = zugreifbareEinsatzIds();
$hatZugriff = ($einsatzIds === 'ALLE') || in_array($eintrag['einsatz_id'], $einsatzIds, true);
if ($eintrag['einsatz_status'] === 'archiviert' && empty($_SESSION['zugriff_archiv'])) {
    $hatZugriff = false;
}
if (!$hatZugriff) {
    http_response_code(403);
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Kein Zugriff auf diesen Einsatz.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$stmtF = $pdo->prepare("SELECT flag_id FROM tagebucheintrag_flag WHERE tagebucheintrag_id = ?");
$stmtF->execute([$eintragId]);
$zugewieseneFlagIds = array_map('intval', array_column($stmtF->fetchAll(), 'flag_id'));

// Aktive Flags plus die bereits zugewiesenen (auch wenn inzwischen deaktiviert)
$flags = ladeFlags($pdo, true, $zugewieseneFlagIds);

$erfolg = '';
$istVerweis = istVerschiebeVerweis($eintrag['inhalt']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$istVerweis) {
    // Bewusst: hier wird NUR die Flag-Zuordnung verändert.
    // zeitstempel, von, an, inhalt und ersteller_id von tagebucheintrag
    // werden nirgends in diesem Formular angefasst.
    $neueFlagIds = array_map('intval', $_POST['flag_ids'] ?? []);

    $pdo->prepare("DELETE FROM tagebucheintrag_flag WHERE tagebucheintrag_id = ?")
        ->execute([$eintragId]);
    foreach ($neueFlagIds as $flagId) {
        $pdo->prepare("INSERT INTO tagebucheintrag_flag (tagebucheintrag_id, flag_id) VALUES (?, ?)")
            ->execute([$eintragId, $flagId]);
    }

    $zugewieseneFlagIds = $neueFlagIds;
    $erfolg = 'Flags wurden aktualisiert.';
}

require __DIR__ . '/includes/header.php';
?>

<p><a href="tagebuch.php?einsatz_id=<?= $eintrag['einsatz_id'] ?>#eintrag-<?= $eintragId ?>">&larr; zurück zum Tagebuch</a></p>

<div class="card-full" style="max-width: 560px;">
    <h2>Tagebucheintrag – Flags bearbeiten</h2>

    <div style="background:#f9f9f9; border-radius:4px; padding:12px; margin-bottom:16px; font-size:14px;">
        <div class="sub"><strong>Einsatz:</strong> <?= htmlspecialchars($eintrag['einsatz_kuerzel']) ?> – <?= htmlspecialchars($eintrag['einsatz_name']) ?></div>
        <div class="sub">
            <strong>Zeit:</strong> <?= htmlspecialchars(formatDatumZeit($eintrag['zeitstempel'])) ?>
            · <strong>Von:</strong> <?= htmlspecialchars($eintrag['von']) ?>
            · <strong>An:</strong> <?= htmlspecialchars($eintrag['an']) ?>
            · <strong>Erfasst von:</strong> <?= htmlspecialchars($eintrag['benutzername'] ?? '–') ?>
        </div>
        <div class="sub" style="margin-top:8px;"><strong>Text:</strong></div>
        <p style="margin:2px 0 0;"><?= tagebuchInhaltHtml($eintrag['inhalt']) ?></p>
        <p class="sub" style="margin:8px 0 0;">Zeit, Von, An, Text und Ersteller sind nachträglich nicht änderbar.</p>
    </div>

    <?php if ($erfolg): ?>
        <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
    <?php endif; ?>

    <?php if (!$istVerweis): ?>
    <form method="post">
        <input type="hidden" name="id" value="<?= $eintragId ?>">

        <div style="margin-bottom:16px;">
            <label class="sub"><strong>Flags</strong></label>
            <div style="border:1px solid #ccc; border-radius:4px; padding:10px; display:flex; flex-wrap:wrap; gap:4px 16px;">
                <?php foreach ($flags as $f): ?>
                    <label style="white-space:nowrap;">
                        <input type="checkbox" name="flag_ids[]" value="<?= $f['id'] ?>"
                            <?= in_array((int) $f['id'], $zugewieseneFlagIds, true) ? 'checked' : '' ?>>
                        <?= htmlspecialchars($f['name']) ?><?= !$f['aktiv'] ? ' <span class="sub">(inaktiv)</span>' : '' ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <button type="submit" style="padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Speichern
        </button>
    </form>
    <?php endif; ?>

    <?php if (verschiebenMoeglich($pdo, $eintrag)): ?>
        <p style="margin:16px 0 0;"><a href="eintrag_verschieben.php?id=<?= $eintragId ?>"><span class="symbol-grau" style="display:inline-block;">↪️</span> Falscher Einsatz? Eintrag verschieben</a></p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
