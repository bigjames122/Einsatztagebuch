<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

$pdo = getDB();

$erlaubteAnzahlen = ['50', '100', '200', 'alle'];
$angefordert = $_GET['anzahl'] ?? '50';
$anzahl = in_array($angefordert, $erlaubteAnzahlen, true) ? $angefordert : '50';

$sql = "SELECT benutzername, zeitpunkt, ip_adresse, user_agent FROM login_log ORDER BY zeitpunkt DESC";
if ($anzahl !== 'alle') {
    $sql .= " LIMIT " . (int) $anzahl;
}
$eintraege = $pdo->query($sql)->fetchAll();

$gesamtAnzahl = (int) $pdo->query("SELECT COUNT(*) FROM login_log")->fetchColumn();

require __DIR__ . '/includes/header.php';

function formatZeitLog($ts) {
    return str_replace('-', '.', substr($ts, 0, 10)) . ' ' . substr($ts, 11, 8);
}
?>

<h1 style="font-size:18px; margin-bottom:16px;">Anmeldeprotokoll</h1>

<div class="card-full">
    <h2>Anmeldungen (<?= $gesamtAnzahl ?> gesamt)</h2>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px; width:1%; white-space:nowrap;">Datum/Uhrzeit</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Benutzer</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Browser/Gerät</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">IP-Adresse</th>
            </tr>
        </thead>
        <tbody>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($eintraege as $e): ?>
            <tr class="<?= $zeilenzaehler++ % 2 === 0 ? 'row-even' : '' ?>" style="border-bottom:1px solid #f0f0f0;">
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars(formatZeitLog($e['zeitpunkt'])) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($e['benutzername']) ?></td>
                <td style="padding:8px; white-space:nowrap;" title="<?= htmlspecialchars($e['user_agent'] ?? '') ?>">
                    <?= htmlspecialchars(browserGeraetAusUserAgent($e['user_agent'])) ?>
                </td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($e['ip_adresse'] ?? '–') ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($eintraege)): ?>
            <tr><td colspan="4" style="padding:8px;" class="sub">Noch keine Anmeldungen protokolliert.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>

    <div style="margin-top:16px; padding-top:16px; border-top:1px solid #eee;">
        <span class="sub">Anzeigen: </span>
        <?php foreach ($erlaubteAnzahlen as $option): ?>
            <?php if ($option === $anzahl): ?>
                <strong style="margin-right:10px;"><?= $option ?></strong>
            <?php else: ?>
                <a href="?anzahl=<?= $option ?>" style="margin-right:10px;"><?= $option ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
