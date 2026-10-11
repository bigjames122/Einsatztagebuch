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

<?php if ($fehler): ?>
    <p class="error"><?= htmlspecialchars($fehler) ?></p>
<?php endif; ?>

<div class="card-full" style="max-width: 480px;">
    <h2>Infoscreen ohne Anmeldung</h2>
    <p class="sub" style="margin-bottom:12px;">
        Von diesen IP-Adressen kann der Aufgaben-Infoscreen (auch die BAZ-Ansicht) ohne Anmeldung
        aufgerufen werden, z. B. auf einem Bildschirm in der BAZ. Einzutragen ist die
        <strong>öffentliche</strong> IP-Adresse des Internetanschlusses (nicht 192.168.…), eine pro Zeile.
        IPv4-Bereiche sind als z. B. <code>203.0.113.0/24</code> möglich. Leer = Funktion aus.
    </p>
    <p class="sub" style="margin-bottom:12px;">
        Achtung: Jedes Gerät hinter dieser Adresse (auch ein Gäste-WLAN am selben Anschluss) sieht dann die offenen Aufgaben.
        Hat der Anschluss keine feste IP-Adresse, ändert sie sich ggf. regelmäßig und muss hier angepasst werden.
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
            Direktaufruf: <code>infoscreen_aufgaben.php?sachgebiet=BAZ</code> (bzw. ohne <code>?sachgebiet=…</code> für alle Aufgaben).
        </p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
