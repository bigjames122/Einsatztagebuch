<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

$pdo = getDB();
$erfolg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'alle_einsaetze_gesperrt') {
    $neuerWert = isset($_POST['alle_einsaetze_gesperrt']) ? '1' : '0';
    setzeEinstellung($pdo, 'alle_einsaetze_gesperrt', $neuerWert, $_SESSION['benutzer_id']);
    $erfolg = 'Einstellung wurde gespeichert.';
}

$alleGesperrt = holeEinstellung($pdo, 'alle_einsaetze_gesperrt', '0') === '1';

$stmtInfo = $pdo->prepare(
    "SELECT e.wert, e.geaendert_am, COALESCE(p.name, b.benutzername) AS geaendert_von
     FROM einstellung e
     LEFT JOIN benutzer b ON b.id = e.geaendert_von
     LEFT JOIN person p ON p.id = b.person_id
     WHERE e.schluessel = 'alle_einsaetze_gesperrt'"
);
$stmtInfo->execute();
$info = $stmtInfo->fetch();

require __DIR__ . '/includes/header.php';
?>

<h1 style="font-size:18px; margin-bottom:16px;">Grundeinstellungen</h1>

<?php if ($erfolg): ?>
    <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
<?php endif; ?>

<div class="card-full" style="max-width: 480px;">
    <h2>Zugriff auf Einsätze</h2>
    <p class="sub" style="margin-bottom:12px;">
        Ist dieser Schalter aktiv, gilt das wie ein "gesperrt" auf <strong>jedem</strong> Einsatz gleichzeitig -
        unabhängig davon, ob der einzelne Einsatz selbst als gesperrt markiert ist. Zugriff haben dann nur noch
        Admin, Chef des Stabes, Benutzer mit globalem Einsatz-Zugriff (siehe Benutzerverwaltung) sowie einzeln
        zugewiesene Benutzer je Einsatz.
    </p>
    <form method="post">
        <input type="hidden" name="aktion" value="alle_einsaetze_gesperrt">
        <label>
            <input type="checkbox" name="alle_einsaetze_gesperrt" <?= $alleGesperrt ? 'checked' : '' ?>>
            Alle Einsätze sperren
        </label>
        <button type="submit" style="display:block; margin-top:12px; padding:10px 16px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Speichern
        </button>
    </form>
    <?php if ($info && $info['geaendert_von']): ?>
        <p class="sub" style="margin-top:12px;">
            Zuletzt geändert am <?= htmlspecialchars(str_replace('-', '.', substr($info['geaendert_am'], 0, 10)) . ' ' . substr($info['geaendert_am'], 11, 5)) ?>
            von <?= htmlspecialchars($info['geaendert_von']) ?>.
        </p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
