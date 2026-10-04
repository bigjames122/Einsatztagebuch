<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

if (!darfAufgabeNachtraeglichErstellen()) {
    http_response_code(403);
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Kein Zugriff – dafür wird die Rolle "Chef des Stabes" oder "Admin" benötigt.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$pdo = getDB();
$eintragId = (int) ($_GET['eintrag_id'] ?? $_POST['eintrag_id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT te.*, e.id AS einsatz_id, e.kuerzel AS einsatz_kuerzel, e.name AS einsatz_name, e.status AS einsatz_status
     FROM tagebucheintrag te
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

$stabsfunktionen = $pdo->query("SELECT id, kuerzel, bezeichnung FROM stabsfunktion ORDER BY kuerzel")->fetchAll();

$stmtVorhanden = $pdo->prepare(
    "SELECT a.beschreibung, a.status, a.prioritaet, a.frist, sf.kuerzel AS stabsfunktion_kuerzel
     FROM aufgabe a
     LEFT JOIN stabsfunktion sf ON sf.id = a.stabsfunktion_id
     WHERE a.ursprung_eintrag_id = ?
     ORDER BY a.erstellt_am DESC"
);
$stmtVorhanden->execute([$eintragId]);
$vorhandeneAufgaben = $stmtVorhanden->fetchAll();

$fehler = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Der Tagebucheintrag selbst wird hier an keiner Stelle verändert -
    // nur eine neue Zeile in "aufgabe" wird angelegt.
    $beschreibung  = trim($_POST['beschreibung'] ?? '');
    $stabsfunktion = $_POST['stabsfunktion_id'] !== '' ? (int) $_POST['stabsfunktion_id'] : null;
    $prioritaet    = $_POST['prioritaet'] ?? 'normal';
    $frist         = ($_POST['frist'] ?? '') !== '' ? $_POST['frist'] : null;

    if ($beschreibung === '') {
        $fehler = 'Bitte eine Beschreibung für die Aufgabe angeben.';
    } else {
        $pdo->prepare(
            "INSERT INTO aufgabe (einsatz_id, ursprung_eintrag_id, beschreibung, stabsfunktion_id, prioritaet, frist)
             VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([$eintrag['einsatz_id'], $eintragId, $beschreibung, $stabsfunktion, $prioritaet, $frist]);

        // Dokumentations-Eintrag im Tagebuch: Von CdS, An = zuständiges Sachgebiet
        $sachgebietKuerzel = '–';
        foreach ($stabsfunktionen as $sf) {
            if ((int) $sf['id'] === $stabsfunktion) {
                $sachgebietKuerzel = $sf['kuerzel'];
                break;
            }
        }
        $ursprungNummer = laufendeNummerTagebucheintrag($pdo, $eintrag['einsatz_id'], $eintrag['zeitstempel'], $eintragId);
        $pdo->prepare(
            "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
             VALUES (?, NOW(), ?, 'ETB', ?, ?)"
        )->execute([$eintrag['einsatz_id'], $_SESSION['benutzer_id'], $sachgebietKuerzel, "Aufgabe zum Eintrag #{$ursprungNummer}: {$beschreibung}"]);

        header('Location: tagebuch.php?einsatz_id=' . $eintrag['einsatz_id'] . '#eintrag-' . $eintragId);
        exit;
    }
}

require __DIR__ . '/includes/header.php';
?>

<p><a href="tagebuch.php?einsatz_id=<?= $eintrag['einsatz_id'] ?>#eintrag-<?= $eintragId ?>">&larr; zurück zum Tagebuch</a></p>

<div class="card-full" style="max-width: 520px;">
    <h2>Aufgabe aus Tagebucheintrag erstellen</h2>

    <div style="background:#f9f9f9; border-radius:4px; padding:12px; margin-bottom:16px; font-size:14px;">
        <div class="sub"><?= htmlspecialchars($eintrag['einsatz_kuerzel']) ?> – <?= htmlspecialchars($eintrag['einsatz_name']) ?></div>
        <div class="sub"><?= htmlspecialchars(str_replace('T', ' ', substr($eintrag['zeitstempel'], 0, 16))) ?> · <?= htmlspecialchars($eintrag['von']) ?> → <?= htmlspecialchars($eintrag['an']) ?></div>
        <p style="margin:8px 0 0;"><?= nl2br(htmlspecialchars($eintrag['inhalt'])) ?></p>
    </div>

    <?php if ($fehler): ?>
        <p class="error"><?= htmlspecialchars($fehler) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="eintrag_id" value="<?= $eintragId ?>">

        <div style="margin-bottom:12px;">
            <label class="sub">Aufgabenbeschreibung</label>
            <textarea name="beschreibung" required rows="3"
                      style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px; font-family:inherit;"><?= htmlspecialchars($_POST['beschreibung'] ?? $eintrag['inhalt']) ?></textarea>
        </div>

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:16px;">
            <div style="flex:1; min-width:160px;">
                <label class="sub">Zuständiges Sachgebiet</label>
                <select name="stabsfunktion_id" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                    <option value="">– keines –</option>
                    <?php foreach ($stabsfunktionen as $sf): ?>
                        <option value="<?= $sf['id'] ?>"><?= htmlspecialchars($sf['kuerzel'] . ' – ' . $sf['bezeichnung']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex:1; min-width:140px;">
                <label class="sub">Priorität</label>
                <select name="prioritaet" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                    <option value="niedrig">niedrig</option>
                    <option value="normal" selected>normal</option>
                    <option value="hoch">hoch</option>
                    <option value="sofort">sofort</option>
                </select>
            </div>
            <div style="flex:1; min-width:160px;">
                <label class="sub">Frist (optional)</label>
                <input type="datetime-local" name="frist"
                       style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
            </div>
        </div>

        <button type="submit" style="padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Aufgabe erstellen
        </button>
    </form>

    <?php if (!empty($vorhandeneAufgaben)): ?>
        <div style="margin-top:24px; padding-top:16px; border-top:1px solid #eee;">
            <p class="sub" style="margin-bottom:8px;">Aus diesem Eintrag bereits erstellte Aufgaben:</p>
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <?php foreach ($vorhandeneAufgaben as $a): ?>
                    <tr style="border-bottom:1px solid #f0f0f0; vertical-align:top;">
                        <td style="padding:6px 8px 6px 0;"><?= htmlspecialchars($a['beschreibung']) ?></td>
                        <td style="padding:6px 8px; white-space:nowrap;"><?= htmlspecialchars($a['stabsfunktion_kuerzel'] ?? '–') ?></td>
                        <td style="padding:6px 8px; white-space:nowrap;<?= $a['prioritaet'] === 'hoch' ? ' color:#8b0000; font-weight:bold;' : '' ?>"><?= htmlspecialchars($a['prioritaet']) ?></td>
                        <td style="padding:6px 8px; white-space:nowrap;"><?= htmlspecialchars($a['status']) ?></td>
                        <td style="padding:6px 0; white-space:nowrap;">
                            <?= $a['frist'] ? htmlspecialchars(str_replace('T', ' ', substr($a['frist'], 0, 16))) : '–' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
