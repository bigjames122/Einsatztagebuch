<?php
// Datenübergabe: Einsätze als Datei exportieren und auf einem anderen Server importieren.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uebergabe.php';
checkLogin();

if (!darfDatenuebergabe()) {
    http_response_code(403);
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Kein Zugriff – die Datenübergabe ist nur für die Rolle "Chef des Stabes" oder "Admin" verfügbar.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$pdo = getDB();
$fehler = '';
$bericht = null;
$vorschau = null;
$vorschauMeta = null;

if (empty($_SESSION['uebergabe_csrf'])) {
    $_SESSION['uebergabe_csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['uebergabe_csrf'];

/** Pfad der zwischengespeicherten Upload-Datei (nur gültige Hex-Token zulassen). */
function uebergabeTempPfad(string $token): ?string {
    return preg_match('/^[a-f0-9]{32}$/', $token) ? sys_get_temp_dir() . '/etb_uebergabe_' . $token . '.json' : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = $_POST['aktion'] ?? '';
    if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        $fehler = 'Ungültige Anfrage (Sicherheits-Token). Bitte die Seite neu laden und noch einmal versuchen.';
    } elseif ($aktion === 'export') {
        $ids = array_values(array_unique(array_map('intval', $_POST['einsatz_ids'] ?? [])));
        if (empty($ids)) {
            $fehler = 'Bitte mindestens einen Einsatz oder Bereitstellungsraum auswählen.';
        } else {
            try {
                $export = uebergabeExportiere($pdo, $ids);
                if (count($export['einsaetze']) !== count($ids)) {
                    throw new RuntimeException('Mindestens ein ausgewählter Einsatz existiert nicht mehr. Bitte die Seite neu laden und die Auswahl wiederholen.');
                }
                $json = json_encode($export, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            } catch (Throwable $e) {
                $json = null;
                $fehler = 'Export fehlgeschlagen: ' . $e->getMessage();
            }
            if ($json !== null) {
                // Übertragung am Einsatz vermerken (Anzeige in der Einsatzliste)
                foreach ($export['einsaetze'] as $ex) {
                    einsatzMarkiereUebertragen($pdo, (int) $ex['ref'], 'export');
                }
                // Quelle sperren: erst nach erfolgreichem Aufbau der Datei. Admin/Chef des Stabes sehen
                // gesperrte Einsätze weiterhin, normale Benutzer ohne Einzelzuweisung nicht mehr.
                if (!empty($_POST['quelle_sperren'])) {
                    foreach ($export['einsaetze'] as $ex) {
                        if (empty($ex['ist_bereitstellungsraum'])) {
                            $pdo->prepare("UPDATE einsatz SET gesperrt = 1 WHERE id = ?")->execute([(int) $ex['ref']]);
                            $pdo->prepare(
                                "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
                                 VALUES (?, NOW(), ?, 'ETB', '–', ?)"
                            )->execute([(int) $ex['ref'], $_SESSION['benutzer_id'], 'Einsatz per Datenübergabe exportiert und gesperrt (' . ($_SESSION['name'] ?? '') . ').']);
                        }
                    }
                }
                $dateiname = 'etb-uebergabe-' . date('Ymd-His') . '.json';
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $dateiname . '"');
                header('Content-Length: ' . strlen($json));
                echo $json;
                exit;
            }
        }
    } elseif ($aktion === 'upload') {
        $datei = $_FILES['datei'] ?? null;
        if (!$datei || $datei['error'] !== UPLOAD_ERR_OK) {
            $fehler = 'Die Datei konnte nicht hochgeladen werden (Fehlercode ' . (int) ($datei['error'] ?? -1) . ').';
        } else {
            try {
                $daten = uebergabeLese((string) file_get_contents($datei['tmp_name']));
                // Alte Zwischendatei dieser Sitzung entfernen, neue ablegen
                if (!empty($_SESSION['uebergabe_token']) && ($alt = uebergabeTempPfad($_SESSION['uebergabe_token'])) && is_file($alt)) {
                    @unlink($alt);
                }
                $token = bin2hex(random_bytes(16));
                file_put_contents(uebergabeTempPfad($token), json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $_SESSION['uebergabe_token'] = $token;
                $vorschau = uebergabeVorschau($pdo, $daten);
                $vorschauMeta = ['token' => $token, 'exportiert_am' => $daten['exportiert_am'] ?? '', 'exportiert_von' => $daten['exportiert_von'] ?? '', 'organisation' => $daten['organisation'] ?? ''];
            } catch (Throwable $e) {
                $fehler = $e->getMessage();
            }
        }
    } elseif ($aktion === 'import') {
        $token = (string) ($_POST['token'] ?? '');
        $pfad = uebergabeTempPfad($token);
        if ($pfad === null || !hash_equals((string) ($_SESSION['uebergabe_token'] ?? ''), $token) || !is_file($pfad)) {
            $fehler = 'Die hochgeladene Datei ist nicht mehr verfügbar. Bitte die Datei erneut hochladen.';
        } else {
            try {
                $daten = uebergabeLese((string) file_get_contents($pfad));
                $aktionen = [];
                $ersetzenGewaehlt = false;
                foreach ($_POST['uebernehmen'] ?? [] as $ref => $an) {
                    $modus = ($_POST['konflikt'][$ref] ?? 'ueberspringen') === 'ersetzen' ? 'ersetzen' : 'neu';
                    $aktionen[(int) $ref] = $modus;
                    $ersetzenGewaehlt = $ersetzenGewaehlt || $modus === 'ersetzen';
                }
                if (empty($aktionen)) {
                    $fehler = 'Bitte mindestens einen Eintrag zum Übernehmen auswählen.';
                    $vorschau = uebergabeVorschau($pdo, $daten);
                    $vorschauMeta = ['token' => $token, 'exportiert_am' => $daten['exportiert_am'] ?? '', 'exportiert_von' => $daten['exportiert_von'] ?? '', 'organisation' => $daten['organisation'] ?? ''];
                } elseif ($ersetzenGewaehlt && empty($_POST['ersetzen_bestaetigt'])) {
                    $fehler = 'Zum Ersetzen bitte die Bestätigung ankreuzen – bestehende Daten dieser Einsätze werden dabei gelöscht.';
                    $vorschau = uebergabeVorschau($pdo, $daten);
                    $vorschauMeta = ['token' => $token, 'exportiert_am' => $daten['exportiert_am'] ?? '', 'exportiert_von' => $daten['exportiert_von'] ?? '', 'organisation' => $daten['organisation'] ?? ''];
                } else {
                    $bericht = uebergabeImportiere($pdo, $daten, $aktionen, (int) $_SESSION['benutzer_id'], (string) ($_SESSION['name'] ?? $_SESSION['benutzername'] ?? ''));
                    @unlink($pfad);
                    unset($_SESSION['uebergabe_token']);
                }
            } catch (Throwable $e) {
                $fehler = $e->getMessage();
            }
        }
    }
}

// Auswahl für den Export: echte Einsätze + aktive Bereitstellungsräume
$exportListe = $pdo->query(
    "SELECT e.id, e.kuerzel, e.name, e.status, e.beginn, e.ist_bereitstellungsraum, e.gesperrt"
    . (einsatzHatUebertragungsSpalten($pdo) ? ', e.uebertragen_am, e.uebertragen_art' : '') . ",
            (SELECT COUNT(*) FROM tagebucheintrag t WHERE t.einsatz_id = e.id) AS n_tagebuch,
            (SELECT COUNT(*) FROM aufgabe a WHERE a.einsatz_id = e.id) AS n_aufgaben,
            (SELECT COUNT(*) FROM einsatz_fahrzeug f WHERE f.einsatz_id = e.id) AS n_fahrzeuge
     FROM einsatz e
     WHERE e.ist_bereitstellungsraum = 0 OR e.status = 'aktiv'
     ORDER BY e.ist_bereitstellungsraum, e.beginn DESC"
)->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="card-full">
    <h2>Datenübergabe</h2>
    <p class="sub">
        Einsätze samt Tagebuch, Aufgaben, Einheiten und Personal als Datei exportieren und auf einem anderen Server importieren
        (z. B. Notfallbetrieb auf einem Notebook). Passwörter werden nie übertragen. Verfügbar für Admin und Chef des Stabes.
    </p>
</div>

<?php if ($fehler): ?>
    <div class="card-full"><p class="error"><?= htmlspecialchars($fehler) ?></p></div>
<?php endif; ?>

<?php if ($bericht): ?>
    <div class="card-full">
        <h2>Import abgeschlossen</h2>
        <table style="width:100%; border-collapse:collapse; font-size:14px;">
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px;">Kürzel</th><th style="padding:8px;">Name</th><th style="padding:8px;">Ergebnis</th><th style="padding:8px;">Inhalt</th>
            </tr>
            <?php foreach ($bericht['einsaetze'] as $z): ?>
                <tr style="border-bottom:1px solid #f0f0f0;">
                    <td style="padding:8px;"><?= htmlspecialchars($z['kuerzel']) ?></td>
                    <td style="padding:8px;"><?= htmlspecialchars($z['name']) ?></td>
                    <td style="padding:8px;"><?= htmlspecialchars($z['ergebnis']) ?></td>
                    <td style="padding:8px;"><?= htmlspecialchars($z['text']) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if (!empty($bericht['neu'])): ?>
            <p class="sub" style="margin-top:12px;"><strong>Neu angelegt:</strong></p>
            <ul style="margin:4px 0 0 18px; font-size:14px;">
                <?php foreach ($bericht['neu'] as $n): ?><li><?= htmlspecialchars($n) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (!empty($bericht['warnungen'])): ?>
            <p class="error" style="margin-top:12px;"><strong>Hinweise:</strong></p>
            <ul style="margin:4px 0 0 18px; font-size:14px;">
                <?php foreach ($bericht['warnungen'] as $w): ?><li><?= htmlspecialchars($w) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($vorschau !== null): ?>
    <div class="card-full">
        <h2>Import: Auswahl</h2>
        <p class="sub">
            Datei von <?= htmlspecialchars($vorschauMeta['organisation'] ?: 'unbekannt') ?>,
            exportiert am <?= htmlspecialchars($vorschauMeta['exportiert_am']) ?>
            <?= $vorschauMeta['exportiert_von'] ? 'von ' . htmlspecialchars($vorschauMeta['exportiert_von']) : '' ?>.
            Neue Benutzer werden <strong>inaktiv</strong> mit ihren bisherigen Rollen angelegt; ein Admin muss sie freischalten.
        </p>
        <form method="post">
            <input type="hidden" name="aktion" value="import">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="token" value="<?= htmlspecialchars($vorschauMeta['token']) ?>">
            <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse; font-size:14px;">
                <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                    <th style="padding:8px;">Übernehmen</th><th style="padding:8px;">Kürzel</th><th style="padding:8px;">Name</th>
                    <th style="padding:8px;">Art / Status</th><th style="padding:8px;">In der Datei</th><th style="padding:8px;">Hier bereits vorhanden?</th>
                </tr>
                <?php foreach ($vorschau as $z): $e = $z['einsatz']; ?>
                    <tr style="border-bottom:1px solid #f0f0f0; vertical-align:top;">
                        <td style="padding:8px;">
                            <input type="checkbox" name="uebernehmen[<?= $z['ref'] ?>]" value="1" <?= $z['lokal'] ? '' : 'checked' ?>>
                        </td>
                        <td style="padding:8px;"><?= htmlspecialchars($e['kuerzel']) ?></td>
                        <td style="padding:8px;"><?= htmlspecialchars($e['name']) ?></td>
                        <td style="padding:8px;"><?= !empty($e['ist_bereitstellungsraum']) ? 'Bereitstellungsraum' : 'Einsatz' ?> · <?= htmlspecialchars((string) ($e['status'] ?? '')) ?></td>
                        <td style="padding:8px;"><?= $z['mengen']['tagebuch'] ?> Einträge, <?= $z['mengen']['aufgaben'] ?> Aufgaben, <?= $z['mengen']['fahrzeuge'] ?> Einheiten, <?= $z['mengen']['personen'] ?> Personen</td>
                        <td style="padding:8px;">
                            <?php if ($z['lokal']): ?>
                                <span style="color:#8b0000;">Ja</span>
                                (<?= $z['lokalMengen']['tagebuch'] ?> Einträge, <?= $z['lokalMengen']['aufgaben'] ?> Aufgaben, <?= $z['lokalMengen']['fahrzeuge'] ?> Einheiten)<br>
                                <select name="konflikt[<?= $z['ref'] ?>]" style="padding:6px; margin-top:4px;">
                                    <option value="ueberspringen">überspringen</option>
                                    <option value="ersetzen">ersetzen (lokale Daten werden gelöscht)</option>
                                </select>
                            <?php else: ?>
                                Nein – wird neu angelegt
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <div style="margin-top:12px;">
                <label>
                    <input type="checkbox" name="ersetzen_bestaetigt" value="1">
                    Ich bestätige: Bei „ersetzen“ werden die bestehenden Daten des jeweiligen Einsatzes hier endgültig gelöscht.
                </label>
            </div>
            <button type="submit" style="margin-top:14px; padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
                Auswahl importieren
            </button>
        </form>
    </div>
<?php endif; ?>

<div class="card-full">
    <h2>Export</h2>
    <form method="post">
        <input type="hidden" name="aktion" value="export">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
        <div style="overflow-x:auto;">
        <table style="width:100%; border-collapse:collapse; font-size:14px;">
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px;">Mitnehmen</th><th style="padding:8px;">Kürzel</th><th style="padding:8px;">Name</th>
                <th style="padding:8px;">Art / Status</th><th style="padding:8px;">Inhalt</th>
            </tr>
            <?php foreach ($exportListe as $e): $istRaum = (int) $e['ist_bereitstellungsraum'] === 1; ?>
                <tr style="border-bottom:1px solid #f0f0f0;">
                    <td style="padding:8px;">
                        <input type="checkbox" name="einsatz_ids[]" value="<?= $e['id'] ?>" <?= $istRaum ? 'checked' : '' ?>>
                    </td>
                    <td style="padding:8px;"><?= htmlspecialchars($e['kuerzel']) ?></td>
                    <td style="padding:8px;"><?= htmlspecialchars($e['name']) ?></td>
                    <td style="padding:8px;">
                        <?= $istRaum ? 'Bereitstellungsraum' : 'Einsatz' ?> · <?= htmlspecialchars($e['status']) ?><?= $e['gesperrt'] ? ' · gesperrt' : '' ?>
                        <?php $uebertragenText = einsatzUebertragenText($e['uebertragen_am'] ?? null, $e['uebertragen_art'] ?? null); ?>
                        <?php if ($uebertragenText): ?>
                            <div class="sub" style="font-size:12px;">übertragen am <?= htmlspecialchars($uebertragenText) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="padding:8px;"><?= $e['n_tagebuch'] ?> Einträge, <?= $e['n_aufgaben'] ?> Aufgaben, <?= $e['n_fahrzeuge'] ?> Einheiten</td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($exportListe)): ?>
                <tr><td colspan="5" style="padding:8px;" class="sub">Keine Einsätze vorhanden.</td></tr>
            <?php endif; ?>
        </table>
        </div>
        <div style="margin-top:12px;">
            <label>
                <input type="checkbox" name="quelle_sperren" value="1">
                Exportierte Einsätze hier sperren (verhindert, dass normale Benutzer parallel weiterarbeiten – Admin und Chef des Stabes sehen sie weiterhin)
            </label>
            <p class="sub">Aktive Bereitstellungsräume sind vorausgewählt; sie werden nicht gesperrt.</p>
        </div>
        <button type="submit" style="margin-top:8px; padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Übergabedatei herunterladen
        </button>
    </form>
</div>

<div class="card-full">
    <h2>Import</h2>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="aktion" value="upload">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
        <input type="file" name="datei" accept=".json,application/json" required>
        <button type="submit" style="margin-left:8px; padding:8px 16px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Datei prüfen
        </button>
        <p class="sub">Im nächsten Schritt wählst du aus, welche Einsätze übernommen werden. Es wird erst importiert, wenn du dort bestätigst.</p>
    </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
