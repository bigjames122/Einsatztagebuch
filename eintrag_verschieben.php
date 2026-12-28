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

$fehler = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $zielId = (int) ($_POST['ziel_einsatz_id'] ?? 0);
    try {
        $neueId = eintragVerschieben(
            $pdo, $eintragId, $zielId, (int) $_SESSION['benutzer_id'],
            (string) ($_SESSION['name'] ?? $_SESSION['benutzername'])
        );
        header('Location: tagebuch.php?einsatz_id=' . $zielId . '#eintrag-' . $neueId);
        exit;
    } catch (InvalidArgumentException $e) {
        $fehler = $e->getMessage();
    }
}

$ziele = verschiebeZiele($pdo, (int) $eintrag['einsatz_id']);
$hindernis = verschiebeHindernis($eintrag) ?? ($ziele ? null : 'Es gibt keinen anderen offenen Einsatz, in den dieser Eintrag verschoben werden kann.');

require __DIR__ . '/includes/header.php';
?>

<p><a href="tagebuch.php?einsatz_id=<?= $eintrag['einsatz_id'] ?>#eintrag-<?= $eintragId ?>">&larr; zurück zum Tagebuch</a></p>

<div class="card-full" style="max-width: 560px;">
    <h2>Tagebucheintrag in anderen Einsatz verschieben</h2>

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
    </div>

    <?php if ($fehler && $fehler !== $hindernis): ?>
        <p class="error"><?= htmlspecialchars($fehler) ?></p>
    <?php endif; ?>

    <?php if ($hindernis !== null): ?>
        <p class="error"><?= htmlspecialchars($hindernis) ?></p>
    <?php else: ?>
        <p class="sub">Zeit, Von, An, Text, Ersteller, Flags und Aufgaben bleiben gleich. Der Eintrag bekommt einen Kommentar mit Uhrzeit, hier bleibt unter derselben Nummer ein Verweis stehen.</p>
        <form method="post" onsubmit="return confirm('Eintrag wirklich in den gewählten Einsatz verschieben?');">
            <input type="hidden" name="id" value="<?= $eintragId ?>">
            <div style="margin-bottom:12px;">
                <label class="sub" for="zielEinsatz">Richtiger Einsatz</label>
                <select name="ziel_einsatz_id" id="zielEinsatz" required style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                    <option value="">– bitte wählen –</option>
                    <?php foreach ($ziele as $z): ?>
                        <option value="<?= $z['id'] ?>"><?= htmlspecialchars($z['kuerzel'] . ' – ' . $z['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" style="padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
                Verschieben
            </button>
        </form>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
