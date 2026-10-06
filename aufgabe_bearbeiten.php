<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$aufgabeId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT a.*, e.id AS einsatz_id, e.kuerzel AS einsatz_kuerzel, e.name AS einsatz_name, e.status AS einsatz_status,
            sf.kuerzel AS stabsfunktion_kuerzel, sf.bezeichnung AS stabsfunktion_bezeichnung
     FROM aufgabe a
     JOIN einsatz e ON e.id = a.einsatz_id
     LEFT JOIN stabsfunktion sf ON sf.id = a.stabsfunktion_id
     WHERE a.id = ?"
);
$stmt->execute([$aufgabeId]);
$aufgabe = $stmt->fetch();

if (!$aufgabe) {
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Aufgabe nicht gefunden.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Zugriffsprüfung wie überall: nur zugewiesene bzw. globaler Zugriff, Archiv nur mit Berechtigung
$einsatzIds = zugreifbareEinsatzIds();
$hatZugriff = ($einsatzIds === 'ALLE') || in_array($aufgabe['einsatz_id'], $einsatzIds, true);
if ($aufgabe['einsatz_status'] === 'archiviert' && empty($_SESSION['zugriff_archiv'])) {
    $hatZugriff = false;
}
if (!$hatZugriff) {
    http_response_code(403);
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Kein Zugriff auf diese Aufgabe.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$erlaubteStatus = ['offen', 'in_bearbeitung', 'erledigt', 'abgebrochen'];

$ursprungseintrag = null;
if ($aufgabe['ursprung_eintrag_id']) {
    $stmtEintrag = $pdo->prepare(
        "SELECT te.zeitstempel, te.von, te.an, te.inhalt, b.benutzername
         FROM tagebucheintrag te
         LEFT JOIN benutzer b ON b.id = te.ersteller_id
         WHERE te.id = ?"
    );
    $stmtEintrag->execute([$aufgabe['ursprung_eintrag_id']]);
    $ursprungseintrag = $stmtEintrag->fetch();
}
$fehler = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kommentar = trim($_POST['kommentar'] ?? '');
    $neuerStatus = $_POST['status'] ?? $aufgabe['status'];

    if ($kommentar === '' && $neuerStatus !== 'erledigt') {
        $fehler = 'Bitte einen Text für den Eintrag angeben.';
    } elseif (!in_array($neuerStatus, $erlaubteStatus, true)) {
        $fehler = 'Ungültiger Status.';
    } else {
        // Beim Erledigen wird immer ein Tagebucheintrag erzeugt (auch mit eigenem Text):
        // Ursprungseintrag, Aufgabe und Erledigt-Text (ohne eigenen Text steht dort "erledigt").
        // Ist die Aufgabe schon erledigt und kommt nur ein weiterer Kommentar dazu, bleibt es beim Verlauf.
        if ($neuerStatus === 'erledigt' && ($aufgabe['status'] !== 'erledigt' || $kommentar === '')) {
            $pdo->prepare(
                "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
                 VALUES (?, NOW(), ?, 'ETB', ?, ?)"
            )->execute([
                $aufgabe['einsatz_id'],
                $_SESSION['benutzer_id'],
                $aufgabe['stabsfunktion_kuerzel'] ?: '–',
                erledigtEintragText(
                    $pdo,
                    $aufgabe['ursprung_eintrag_id'] ? (int) $aufgabe['ursprung_eintrag_id'] : null,
                    (string) $aufgabe['beschreibung'],
                    $kommentar
                ),
            ]);
        }
        // Verlaufseintrag braucht einen Text; ohne eigenen Text genügt "erledigt".
        if ($kommentar === '' && $neuerStatus === 'erledigt') {
            $kommentar = 'erledigt';
        }

        // Statusänderung an der Aufgabe selbst - nur wenn sich der Status wirklich ändert
        if ($neuerStatus !== $aufgabe['status']) {
            if ($neuerStatus === 'erledigt') {
                $pdo->prepare(
                    "UPDATE aufgabe
                     SET status = ?, erledigt_am = NOW(), erledigt_von = ?, erledigt_protokolliert_am = NOW()
                     WHERE id = ?"
                )->execute([$neuerStatus, $_SESSION['benutzer_id'], $aufgabeId]);
            } else {
                $pdo->prepare(
                    "UPDATE aufgabe
                     SET status = ?, erledigt_am = NULL, erledigt_von = NULL, erledigt_protokolliert_am = NULL
                     WHERE id = ?"
                )->execute([$neuerStatus, $aufgabeId]);
            }
        }

        // Eintrag im Verlauf - immer, unabhängig davon ob sich der Status geändert hat
        $pdo->prepare(
            "INSERT INTO aufgabe_statusverlauf (aufgabe_id, status, zeitstempel, kommentar, geaendert_von)
             VALUES (?, ?, NOW(), ?, ?)"
        )->execute([$aufgabeId, $neuerStatus, $kommentar, $_SESSION['benutzer_id']]);

        header('Location: aufgabe_bearbeiten.php?id=' . $aufgabeId);
        exit;
    }

    // Bei Fehler: Anzeige-Status für das Formular nicht verlieren
    $aufgabe['status'] = $aufgabe['status']; // unverändert, da Update nur bei Erfolg passiert
}

$verlauf = $pdo->prepare(
    "SELECT v.status, v.zeitstempel, v.kommentar, b.benutzername
     FROM aufgabe_statusverlauf v
     LEFT JOIN benutzer b ON b.id = v.geaendert_von
     WHERE v.aufgabe_id = ?
     ORDER BY v.zeitstempel DESC, v.id DESC"
);
$verlauf->execute([$aufgabeId]);
$verlauf = $verlauf->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<p><a href="aufgaben.php">&larr; zurück zur Aufgabenübersicht</a></p>

<div class="card-full" style="max-width: 640px;">
    <h2>Aufgabe</h2>

    <div style="background:#f9f9f9; border-radius:4px; padding:12px; font-size:14px;">
        <div class="sub"><?= htmlspecialchars($aufgabe['einsatz_kuerzel']) ?> – <?= htmlspecialchars($aufgabe['einsatz_name']) ?></div>
        <p style="margin:8px 0;"><?= nl2br(htmlspecialchars($aufgabe['beschreibung'])) ?></p>
        <div style="display:flex; gap:20px; flex-wrap:wrap; font-size:13px; color:#666;">
            <div><strong>Sachgebiet:</strong> <?= htmlspecialchars($aufgabe['stabsfunktion_kuerzel'] ?? '–') ?></div>
            <div><strong>Priorität:</strong>
                <span style="<?= $aufgabe['prioritaet'] === 'hoch' ? 'color:#8b0000; font-weight:bold;' : '' ?>">
                    <?= htmlspecialchars($aufgabe['prioritaet']) ?>
                </span>
            </div>
            <div><strong>Frist:</strong> <?= $aufgabe['frist'] ? htmlspecialchars(str_replace('T', ' ', substr($aufgabe['frist'], 0, 16))) : '–' ?></div>
            <div><strong>Status:</strong> <?= htmlspecialchars($aufgabe['status']) ?></div>
            <div><strong>Erstellt:</strong> <?= htmlspecialchars(str_replace('T', ' ', substr($aufgabe['erstellt_am'], 0, 16))) ?></div>
        </div>
        <?php if ($aufgabe['ursprung_eintrag_id']): ?>
            <p style="margin:8px 0 0;">
                <a href="tagebuch.php?einsatz_id=<?= $aufgabe['einsatz_id'] ?>#eintrag-<?= $aufgabe['ursprung_eintrag_id'] ?>">Ursprungseintrag im Tagebuch ansehen →</a>
            </p>
        <?php endif; ?>
    </div>

    <?php if ($ursprungseintrag): ?>
        <div style="background:#fff; border:1px solid #e5e5e5; border-radius:4px; padding:12px; margin-top:12px; font-size:14px;">
            <div class="sub" style="margin-bottom:4px;">Tagebucheintrag</div>
            <div class="sub">
                <?= htmlspecialchars(str_replace('T', ' ', substr($ursprungseintrag['zeitstempel'], 0, 16))) ?>
                · <?= htmlspecialchars($ursprungseintrag['von']) ?> → <?= htmlspecialchars($ursprungseintrag['an']) ?>
                · erfasst von <?= htmlspecialchars($ursprungseintrag['benutzername'] ?? '–') ?>
            </div>
            <p style="margin:8px 0 0;"><?= nl2br(htmlspecialchars($ursprungseintrag['inhalt'])) ?></p>
        </div>
    <?php endif; ?>

    <?php if ($fehler): ?>
        <p class="error" style="margin-top:12px;"><?= htmlspecialchars($fehler) ?></p>
    <?php endif; ?>

    <form method="post" style="margin-top:16px;">
        <input type="hidden" name="id" value="<?= $aufgabeId ?>">

        <div style="margin-bottom:12px;">
            <label class="sub">Neuer Eintrag</label>
            <textarea name="kommentar" rows="3"
                      placeholder="Optional, außer bei Status „erledigt" – dann wird automatisch ein Tagebucheintrag erzeugt."
                      style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px; font-family:inherit;"><?= htmlspecialchars($_POST['kommentar'] ?? '') ?></textarea>
        </div>

        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; margin-bottom:12px;">
            <div style="flex:1; min-width:180px;">
                <label class="sub">Status</label>
                <select name="status" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                    <?php foreach ($erlaubteStatus as $s): ?>
                        <option value="<?= $s ?>" <?= ($_POST['status'] ?? $aufgabe['status']) === $s ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" style="padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
                Eintrag speichern
            </button>
        </div>
    </form>

    <?php if (!empty($verlauf)): ?>
        <div style="margin-top:20px; padding-top:16px; border-top:1px solid #eee;">
            <?php foreach ($verlauf as $v): ?>
                <div style="margin-bottom:14px;">
                    <div class="sub">
                        <?= htmlspecialchars(str_replace('T', ' ', substr($v['zeitstempel'], 0, 16))) ?>
                        · <?= htmlspecialchars($v['benutzername'] ?? '–') ?>
                        · <?= htmlspecialchars($v['status']) ?>
                    </div>
                    <div><?= nl2br(htmlspecialchars($v['kommentar'])) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
