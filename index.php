<?php
// Noch nicht installiert? Fehlt config.php oder enthält sie nur die mitgelieferten
// Platzhalter ("HIER_..."), direkt zur Installation weiterleiten.
$configPfad = __DIR__ . '/config.php';
$configInhalt = is_readable($configPfad) ? (string) file_get_contents($configPfad) : '';
if ($configInhalt === '' || strpos($configInhalt, "'HIER_") !== false || strpos($configInhalt, 'DB_HOST') === false) {
    if (is_file(__DIR__ . '/setup.php')) {
        header('Location: setup.php');
        exit;
    }
    http_response_code(503);
    exit('Das Einsatztagebuch ist noch nicht eingerichtet: config.php fehlt bzw. enthält nur Platzhalter, '
        . 'und setup.php ist nicht vorhanden. Bitte setup.php hochladen und im Browser aufrufen.');
}

require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['benutzer_id'])) {
    header('Location: dashboard.php');
    exit;
}

$fehler = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $benutzername = trim($_POST['benutzername'] ?? '');
    $passwort     = $_POST['passwort'] ?? '';

    if (login($benutzername, $passwort)) {
        header('Location: dashboard.php');
        exit;
    }
    $fehler = 'Benutzername oder Passwort ist falsch.';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anmeldung – Einsatztagebuch</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="login-wrap">
    <div class="login-box">
        <h1>Einsatztagebuch</h1>
        <?php if ($fehler): ?>
            <div class="error"><?= htmlspecialchars($fehler) ?></div>
        <?php endif; ?>
        <form method="post">
            <input type="text" name="benutzername" placeholder="Benutzername" required autofocus>
            <input type="password" name="passwort" placeholder="Passwort" required>
            <button type="submit">Anmelden</button>
        </form>
    </div>
</div>
</body>
</html>
