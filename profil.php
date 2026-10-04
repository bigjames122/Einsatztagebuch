<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$erfolgDaten = '';
$fehlerDaten = '';
$erfolgPasswort = '';
$fehlerPasswort = '';

// Aktuelle Daten laden (Name über person, E-Mail über benutzer)
$stmt = $pdo->prepare(
    "SELECT b.email, p.name
     FROM benutzer b
     LEFT JOIN person p ON p.id = b.person_id
     WHERE b.id = ?"
);
$stmt->execute([$_SESSION['benutzer_id']]);
$profil = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['formular'] ?? '') === 'daten') {
    $name  = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');

    if ($name === '') {
        $fehlerDaten = 'Der Name darf nicht leer sein.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $fehlerDaten = 'Die E-Mail-Adresse ist ungültig.';
    } else {
        $pdo->prepare("UPDATE benutzer SET email = ? WHERE id = ?")
            ->execute([$email, $_SESSION['benutzer_id']]);

        $stmtP = $pdo->prepare(
            "SELECT person_id FROM benutzer WHERE id = ?"
        );
        $stmtP->execute([$_SESSION['benutzer_id']]);
        $personId = $stmtP->fetchColumn();

        if ($personId) {
            $pdo->prepare("UPDATE person SET name = ? WHERE id = ?")
                ->execute([$name, $personId]);
            $_SESSION['name'] = $name;
        }

        $erfolgDaten = 'Daten wurden gespeichert.';
        $profil['name']  = $name;
        $profil['email'] = $email;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['formular'] ?? '') === 'passwort') {
    $aktuell = $_POST['aktuelles_passwort'] ?? '';
    $neu     = $_POST['neues_passwort'] ?? '';
    $neu2    = $_POST['neues_passwort_wdh'] ?? '';

    $stmt = $pdo->prepare("SELECT passwort_hash FROM benutzer WHERE id = ?");
    $stmt->execute([$_SESSION['benutzer_id']]);
    $benutzer = $stmt->fetch();

    if (!$benutzer || !password_verify($aktuell, $benutzer['passwort_hash'])) {
        $fehlerPasswort = 'Das aktuelle Passwort ist falsch.';
    } elseif (strlen($neu) < 5) {
        $fehlerPasswort = 'Das neue Passwort muss mindestens 5 Zeichen lang sein.';
    } elseif ($neu !== $neu2) {
        $fehlerPasswort = 'Die Passwort-Wiederholung stimmt nicht überein.';
    } else {
        $neuerHash = password_hash($neu, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE benutzer SET passwort_hash = ? WHERE id = ?")
            ->execute([$neuerHash, $_SESSION['benutzer_id']]);
        $erfolgPasswort = 'Passwort wurde erfolgreich geändert.';
    }
}

require __DIR__ . '/includes/header.php';
?>

<div class="card-full" style="max-width: 420px;">
    <h2>Mein Profil</h2>

    <?php if ($erfolgDaten): ?>
        <p style="color:#1fa855;"><?= htmlspecialchars($erfolgDaten) ?></p>
    <?php endif; ?>
    <?php if ($fehlerDaten): ?>
        <p class="error"><?= htmlspecialchars($fehlerDaten) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="formular" value="daten">
        <input type="text" name="name" placeholder="Name" required
               value="<?= htmlspecialchars($profil['name'] ?? '') ?>"
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <input type="email" name="email" placeholder="E-Mail"
               value="<?= htmlspecialchars($profil['email'] ?? '') ?>"
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <button type="submit" style="width:100%; padding:10px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Speichern
        </button>
    </form>
</div>

<div class="card-full" style="max-width: 420px;">
    <h2>Passwort ändern</h2>

    <?php if ($erfolgPasswort): ?>
        <p style="color:#1fa855;"><?= htmlspecialchars($erfolgPasswort) ?></p>
    <?php endif; ?>
    <?php if ($fehlerPasswort): ?>
        <p class="error"><?= htmlspecialchars($fehlerPasswort) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="formular" value="passwort">
        <input type="password" name="aktuelles_passwort" placeholder="Aktuelles Passwort" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <input type="password" name="neues_passwort" placeholder="Neues Passwort" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <input type="password" name="neues_passwort_wdh" placeholder="Neues Passwort wiederholen" required
               style="width:100%; padding:10px; margin-bottom:12px; border:1px solid #ccc; border-radius:4px;">
        <button type="submit" style="width:100%; padding:10px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Passwort ändern
        </button>
    </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
