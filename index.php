<?php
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
