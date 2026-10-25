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

$fehler = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'von_an_pflicht') {
    $neuerWert = $_POST['von_an_pflicht'] ?? '';
    if (array_key_exists($neuerWert, VON_AN_PFLICHT_OPTIONEN)) {
        setzeEinstellung($pdo, 'von_an_pflicht', $neuerWert, $_SESSION['benutzer_id']);
        $erfolg = 'Einstellung „Von/An“ wurde gespeichert.';
    }
}
$vonAnPflicht = vonAnPflicht($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'infoscreen_freigabe_ips') {
    $eintraege = preg_split('/[\s,;]+/', trim($_POST['infoscreen_freigabe_ips'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    $ungueltig = [];
    foreach ($eintraege as $eintrag) {
        $teile = explode('/', $eintrag, 2);
        $gueltig = filter_var($teile[0], FILTER_VALIDATE_IP) !== false;
        if ($gueltig && isset($teile[1])) {
            // CIDR nur für IPv4, Maske 8-32 (kleinere Masken würden halbe Internet-Netze freigeben)
            $gueltig = filter_var($teile[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
                && ctype_digit($teile[1]) && (int) $teile[1] >= 8 && (int) $teile[1] <= 32;
        }
        if (!$gueltig) {
            $ungueltig[] = $eintrag;
        }
    }
    $neuerWert = implode("\n", $eintraege);
    if ($ungueltig) {
        $fehler = 'Ungültige Einträge: ' . implode(', ', $ungueltig) . '. Nichts gespeichert.';
    } elseif (strlen($neuerWert) > 255) {
        $fehler = 'Zu viele Einträge (max. 255 Zeichen). Nichts gespeichert.';
    } else {
        setzeEinstellung($pdo, 'infoscreen_freigabe_ips', $neuerWert, $_SESSION['benutzer_id']);
        $erfolg = 'Freigegebene IP-Adressen wurden gespeichert.';
    }
}
$freigabeIps = holeEinstellung($pdo, 'infoscreen_freigabe_ips', '');
$eigeneIp = $_SERVER['REMOTE_ADDR'] ?? '';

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

<h1 style="font-size:18px; margin-bottom:16px;">Einstellungen</h1>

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
            Zuletzt geändert am <?= htmlspecialchars(formatDatumZeit($info['geaendert_am'])) ?>
            von <?= htmlspecialchars($info['geaendert_von']) ?>.
        </p>
    <?php endif; ?>
</div>

<div class="card-full" style="max-width: 480px;">
    <h2>Tagebucheintrag: Von / An</h2>
    <p class="sub" style="margin-bottom:12px;">
        Legt fest, ob beim Erfassen eines Tagebucheintrags „Von“ und „An“ ausgefüllt werden müssen.
        Automatische Einträge des Programms (Von: ETB) sind davon nicht betroffen.
    </p>
    <form method="post">
        <input type="hidden" name="aktion" value="von_an_pflicht">
        <?php foreach (VON_AN_PFLICHT_OPTIONEN as $wert => $text): ?>
            <label style="display:block; margin-bottom:6px;">
                <input type="radio" name="von_an_pflicht" value="<?= $wert ?>" <?= $vonAnPflicht === $wert ? 'checked' : '' ?>>
                <?= htmlspecialchars($text) ?><?= $wert === 'eines' ? ' <span class="sub">(Standard)</span>' : '' ?>
            </label>
        <?php endforeach; ?>
        <button type="submit" style="display:block; margin-top:12px; padding:10px 16px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Speichern
        </button>
    </form>
</div>

<?php if ($fehler): ?>
    <p class="error"><?= htmlspecialchars($fehler) ?></p>
<?php endif; ?>

<?php if (sachgebietBazVorhanden($pdo)): ?>
<div class="card-full" style="max-width: 480px;">
    <h2>Infoscreen ohne Anmeldung</h2>
    <p class="sub" style="margin-bottom:12px;">
        Von diesen IP-Adressen kann der <strong>Infoscreen BAZ</strong> ohne Anmeldung aufgerufen werden,
        z. B. vom Infoscreen-PC in der BAZ. Alle anderen Ansichten verlangen weiterhin die Anmeldung. Eine Adresse pro Zeile,
        z. B. <code>192.168.1.50</code>; Bereiche als <code>192.168.1.0/24</code>. Leer = Funktion aus.
    </p>
    <p class="sub" style="margin-bottom:12px;">
        Interne Adressen (192.168.…, 10.…) funktionieren nur, wenn dieser Server im selben internen Netz steht.
        Der Infoscreen-PC sollte eine feste interne IP-Adresse haben (im Router reservieren),
        sonst kann sie sich ändern und hier muss nachgetragen werden.
    </p>
    <p style="margin-bottom:12px;">Deine aktuelle IP-Adresse: <code><?= htmlspecialchars($eigeneIp) ?></code></p>
    <form method="post">
        <input type="hidden" name="aktion" value="infoscreen_freigabe_ips">
        <textarea name="infoscreen_freigabe_ips" rows="4"
                  style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px; font-family:monospace;"><?= htmlspecialchars($freigabeIps) ?></textarea>
        <button type="submit" style="display:block; margin-top:12px; padding:10px 16px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Speichern
        </button>
    </form>
    <?php if ($freigabeIps !== ''): ?>
        <p class="sub" style="margin-top:12px;">
            Direktaufruf: <code>infoscreen_aufgaben.php?sachgebiet=BAZ</code>
        </p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
