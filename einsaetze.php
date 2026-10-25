<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uebergabe.php';
checkLogin();

$pdo = getDB();
$fehler = '';
$erfolg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name        = trim($_POST['name'] ?? '');
    $kuerzel     = trim($_POST['kuerzel'] ?? '');
    $ort         = trim($_POST['ort'] ?? '');
    $beginn      = $_POST['beginn'] ?? '';
    $breitengrad = ($_POST['breitengrad'] ?? '') !== '' ? (float) $_POST['breitengrad'] : null;
    $laengengrad = ($_POST['laengengrad'] ?? '') !== '' ? (float) $_POST['laengengrad'] : null;

    if ($name === '' || $kuerzel === '' || $beginn === '') {
        $fehler = 'Name, Kürzel und Beginn sind erforderlich.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM einsatz WHERE kuerzel = ?");
        $stmt->execute([$kuerzel]);
        if ($stmt->fetch()) {
            $fehler = 'Dieses Kürzel wird bereits verwendet.';
        } else {
            $pdo->prepare(
                "INSERT INTO einsatz (name, kuerzel, ort, beginn, status, breitengrad, laengengrad)
                 VALUES (?, ?, ?, ?, 'aktiv', ?, ?)"
            )->execute([$name, $kuerzel, $ort !== '' ? $ort : null, $beginn, $breitengrad, $laengengrad]);
            // Neuer Einsatz ist ab jetzt im Tagebuch-Formular vorbelegt
            $_SESSION['letzter_einsatz_id'] = (int) $pdo->lastInsertId();
            $erfolg = "Einsatz „{$name}“ wurde angelegt.";
        }
    }
}

$einsatzIds = zugreifbareEinsatzIds(); // 'ALLE' oder Array erlaubter IDs

// Aufruf vom Dashboard aus: ?status=aktiv zeigt nur aktive Einsätze,
// ?nurliste=1 blendet die Eingabemaske zum Anlegen aus.
$erlaubteStatusFilter = ['aktiv', 'beendet', 'archiviert'];
$statusFilter = in_array($_GET['status'] ?? '', $erlaubteStatusFilter, true) ? $_GET['status'] : null;
$nurListe = isset($_GET['nurliste']);

$uebertragungSpalten = einsatzHatUebertragungsSpalten($pdo) ? ', uebertragen_am, uebertragen_art' : '';
$sql = "SELECT id, name, kuerzel, ort, status, beginn{$uebertragungSpalten} FROM einsatz WHERE ist_bereitstellungsraum = 0";
$params = [];

if ($einsatzIds !== 'ALLE') {
    if (empty($einsatzIds)) {
        $einsaetze = [];
    } else {
        $platzhalter = implode(',', array_fill(0, count($einsatzIds), '?'));
        $sql .= " AND id IN ($platzhalter)";
        $params = $einsatzIds;
    }
}

if ($statusFilter !== null) {
    $sql .= " AND status = ?";
    $params[] = $statusFilter;
} elseif (empty($_SESSION['zugriff_archiv'])) {
    $sql .= " AND status != 'archiviert'";
}

if (!isset($einsaetze)) {
    $sql .= " ORDER BY beginn DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $einsaetze = $stmt->fetchAll();
}

// Letzte 20 Tagebucheinträge je angezeigtem Einsatz vorbereiten (für die Aufklapp-Ansicht)
$letzteEintraege = [];
if (!empty($einsaetze)) {
    $stmtEintraege = $pdo->prepare(
        "SELECT te.zeitstempel, te.von, te.an, te.inhalt
         FROM tagebucheintrag te
         WHERE te.einsatz_id = ?
         ORDER BY te.zeitstempel DESC, te.id DESC
         LIMIT 20"
    );
    foreach ($einsaetze as $e) {
        $stmtEintraege->execute([$e['id']]);
        $letzteEintraege[$e['id']] = $stmtEintraege->fetchAll();
    }
}

require __DIR__ . '/includes/header.php';
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">

<?php if (!$nurListe): ?>
<div class="card-full">
    <h2>Neuen Einsatz anlegen</h2>

    <?php if ($erfolg): ?>
        <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
    <?php endif; ?>
    <?php if ($fehler): ?>
        <p class="error"><?= htmlspecialchars($fehler) ?></p>
    <?php endif; ?>

    <form method="post" id="einsatzForm">
        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <input type="text" name="name" id="einsatzName" placeholder="Einsatzname" required
                   style="flex:2; min-width:200px; padding:10px; border:1px solid #ccc; border-radius:4px;">
            <input type="text" name="kuerzel" id="einsatzKuerzel" placeholder="Kürzel (z.B. HW2026-03)" required
                   value="<?= htmlspecialchars($_POST['kuerzel'] ?? date('Ymd')) ?>"
                   style="flex:1; min-width:140px; padding:10px; border:1px solid #ccc; border-radius:4px;">
        </div>

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <input type="text" id="ort" name="ort" placeholder="Adresse / Ortsbeschreibung"
                   style="flex:2; min-width:200px; padding:10px; border:1px solid #ccc; border-radius:4px;">
            <button type="button" id="adresseSuchenBtn" style="padding:10px 14px; border:1px solid #ccc; border-radius:4px; background:#fff; cursor:pointer;">
                Auf Karte anzeigen
            </button>
            <button type="button" id="standortBtn" title="Aktuellen Standort verwenden"
                    style="padding:10px 14px; border:1px solid #ccc; border-radius:4px; background:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="#b6242a"><path d="M12 8c-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4-1.79-4-4-4zm8.94 3c-.46-4.17-3.77-7.48-7.94-7.94V1h-2v2.06C6.83 3.52 3.52 6.83 3.06 11H1v2h2.06c.46 4.17 3.77 7.48 7.94 7.94V23h2v-2.06c4.17-.46 7.48-3.77 7.94-7.94H23v-2h-2.06zM12 19c-3.87 0-7-3.13-7-7s3.13-7 7-7 7 3.13 7 7-3.13 7-7 7z"/></svg>
            </button>
        </div>

        <div style="margin-bottom:12px;">
            <input type="datetime-local" name="beginn" required
                   value="<?= htmlspecialchars($_POST['beginn'] ?? date('Y-m-d\TH:i')) ?>"
                   style="padding:10px; border:1px solid #ccc; border-radius:4px;">
        </div>

        <!-- Karte: nur eine Erweiterung. Ohne Internet bleiben die Felder darunter normale Texteingaben. -->
        <div id="karte" style="height:280px; border:1px solid #ccc; border-radius:4px; margin-bottom:12px; background:#f4f5f7;"></div>
        <p id="keineKarteHinweis" class="sub" style="display:none;">
            Karte nicht verfügbar (kein Internet) – Koordinaten können unten manuell eingegeben werden.
        </p>
        <p class="sub" style="margin-top:-6px; margin-bottom:12px;">
            Klicke auf die Karte, um den Einsatzort direkt zu setzen, oder nutze "Auf Karte anzeigen" nach Eingabe der Adresse.
        </p>

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:16px;">
            <input type="number" step="0.0000001" id="breitengrad" name="breitengrad" placeholder="Breitengrad"
                   style="flex:1; min-width:140px; padding:10px; border:1px solid #ccc; border-radius:4px;">
            <input type="number" step="0.0000001" id="laengengrad" name="laengengrad" placeholder="Längengrad"
                   style="flex:1; min-width:140px; padding:10px; border:1px solid #ccc; border-radius:4px;">
        </div>

        <button type="submit" style="padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Einsatz anlegen
        </button>
    </form>
</div>
<?php endif; ?>

<div class="card-full">
    <h2>
        <?php
        $ueberschrift = 'Bestehende Einsätze';
        if ($statusFilter === 'aktiv') { $ueberschrift = 'Aktive Einsätze'; }
        elseif ($statusFilter === 'beendet') { $ueberschrift = 'Beendete Einsätze'; }
        elseif ($statusFilter === 'archiviert') { $ueberschrift = 'Archivierte Einsätze'; }
        echo htmlspecialchars($ueberschrift);
        ?>
    </h2>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px; width:28px;"></th>
                <th style="padding:8px;">Kürzel</th>
                <th style="padding:8px;">Name</th>
                <th style="padding:8px;">Ort</th>
                <th style="padding:8px;">Beginn</th>
                <th style="padding:8px;">Status</th>
                <th style="padding:8px;"></th>
            </tr>
        </thead>
        <tbody>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($einsaetze as $e): ?>
            <tr class="<?= $zeilenzaehler % 2 === 0 ? 'row-even' : '' ?>" style="border-bottom:1px solid #f0f0f0;">
                <td style="padding:8px;">
                    <button type="button" class="tagebuch-toggle" data-target="tb-<?= $e['id'] ?>"
                            aria-expanded="false"
                            style="background:none; border:1px solid #ccc; border-radius:4px; width:24px; height:24px; cursor:pointer; line-height:1;">▸</button>
                </td>
                <td style="padding:8px; white-space:nowrap;"<?= einsatzKuerzelAttribute($e['kuerzel']) ?>><?= einsatzKuerzelHtml($e['kuerzel']) ?></td>
                <td style="padding:8px;"><?= htmlspecialchars($e['name']) ?></td>
                <td style="padding:8px;"><?= htmlspecialchars($e['ort'] ?? '–') ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= datumZeitHtml($e['beginn']) ?></td>
                <td style="padding:8px;">
                    <?= htmlspecialchars($e['status']) ?>
                    <?php $uebertragenText = einsatzUebertragenText($e['uebertragen_am'] ?? null, $e['uebertragen_art'] ?? null); ?>
                    <?php if ($uebertragenText): ?>
                        <div class="sub" style="font-size:12px;">übertragen am <?= htmlspecialchars($uebertragenText) ?></div>
                    <?php endif; ?>
                </td>
                <td style="padding:8px;">
                    <a href="tagebuch.php?einsatz_id=<?= $e['id'] ?>">Tagebuch</a>
                    &nbsp;|&nbsp;
                    <a href="einsatz_bearbeiten.php?id=<?= $e['id'] ?>" class="icon-btn" title="Bearbeiten">✏️</a>
                    <?php if (isAdmin()): ?>
                    <a href="einsatz_bestand.php?einsatz_id=<?= $e['id'] ?>" class="icon-btn" title="Personal-Bestand">🧑‍🚒</a>
                    <?php endif; ?>
                    <a href="fahrzeuge.php?einsatz_id=<?= $e['id'] ?>" class="icon-btn" title="Fahrzeuge/Einheiten zuweisen">🚒</a>
                    <a href="einsatzbericht.php?id=<?= $e['id'] ?>" class="icon-btn" title="Einsatzbericht" target="_blank">📄</a>
                </td>
            </tr>
            <tr id="tb-<?= $e['id'] ?>" style="display:none;">
                <td></td>
                <td colspan="6" style="padding:8px 8px 16px;">
                    <div style="background:#f9f9f9; border-radius:4px; padding:12px;">
                        <strong style="font-size:13px;">Letzte Tagebucheinträge</strong>
                        <?php if (empty($letzteEintraege[$e['id']])): ?>
                            <p class="sub" style="margin:8px 0 0;">Noch keine Einträge vorhanden.</p>
                        <?php else: ?>
                            <table style="width:100%; border-collapse:collapse; font-size:13px; margin-top:8px;">
                                <?php foreach ($letzteEintraege[$e['id']] as $eintrag): ?>
                                    <tr style="border-bottom:1px solid #eee; vertical-align:top;">
                                        <td style="padding:4px 8px 4px 0; white-space:nowrap; color:#6b6b6b;"><?= datumZeitHtml($eintrag['zeitstempel']) ?></td>
                                        <td style="padding:4px 8px; white-space:nowrap;">
                                            <?= htmlspecialchars($eintrag['von']) ?> → <?= htmlspecialchars($eintrag['an']) ?>
                                        </td>
                                        <td style="padding:4px 0;"><?= tagebuchInhaltHtml($eintrag['inhalt']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php $zeilenzaehler++; ?>
        <?php endforeach; ?>
        <?php if (empty($einsaetze)): ?>
            <tr><td colspan="7" style="padding:8px;" class="sub">Keine Einsätze vorhanden.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<script>
document.querySelectorAll('.tagebuch-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var zeile = document.getElementById(btn.dataset.target);
        var offen = zeile.style.display !== 'none';
        zeile.style.display = offen ? 'none' : 'table-row';
        btn.textContent = offen ? '▸' : '▾';
        btn.setAttribute('aria-expanded', offen ? 'false' : 'true');
    });
});
</script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
(function () {
    var nameFeld = document.getElementById('einsatzName');
    var kuerzelFeld = document.getElementById('einsatzKuerzel');
    if (!nameFeld || !kuerzelFeld) { return; }

    var datumsPraefix = <?= json_encode(date('Ymd')) ?>;
    var kuerzelManuellGeaendert = kuerzelFeld.value !== datumsPraefix;

    // Sobald der Nutzer das Kürzel selbst anfasst, nicht mehr automatisch überschreiben.
    kuerzelFeld.addEventListener('input', function () {
        if (kuerzelFeld.value !== (datumsPraefix + '-' + nameFeld.value) && kuerzelFeld.value !== datumsPraefix) {
            kuerzelManuellGeaendert = true;
        }
    });

    nameFeld.addEventListener('input', function () {
        if (kuerzelManuellGeaendert) { return; }
        var name = nameFeld.value.trim();
        kuerzelFeld.value = name !== '' ? (datumsPraefix + '-' + name) : datumsPraefix;
    });
})();
</script>

<script>
(function () {
    // Fällt die Karte weg (kein Internet, CDN nicht erreichbar), bleibt das Formular
    // trotzdem voll nutzbar - die Felder unten sind normale Texteingaben.
    if (typeof L === 'undefined') {
        document.getElementById('keineKarteHinweis').style.display = 'block';
        var karteDiv = document.getElementById('karte');
        if (karteDiv) { karteDiv.style.display = 'none'; }
        return;
    }

    var breitengradFeld = document.getElementById('breitengrad');
    var laengengradFeld = document.getElementById('laengengrad');
    var ortFeld = document.getElementById('ort');

    // Start: Österreich-Mitte, falls noch keine Koordinaten gesetzt sind
    var startLat = parseFloat(breitengradFeld.value) || 47.5162;
    var startLng = parseFloat(laengengradFeld.value) || 14.5501;
    var startZoom = (breitengradFeld.value && laengengradFeld.value) ? 15 : 7;

    var map = L.map('karte').setView([startLat, startLng], startZoom);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap-Mitwirkende',
        maxZoom: 19
    }).addTo(map);

    var marker = null;

    function setzeMarker(lat, lng, adresseZurückschreiben) {
        if (marker) {
            marker.setLatLng([lat, lng]);
        } else {
            marker = L.marker([lat, lng], { draggable: true }).addTo(map);
            marker.on('dragend', function () {
                var pos = marker.getLatLng();
                breitengradFeld.value = pos.lat.toFixed(7);
                laengengradFeld.value = pos.lng.toFixed(7);
                adresseAusKoordinatenHolen(pos.lat, pos.lng);
            });
        }
        breitengradFeld.value = lat.toFixed(7);
        laengengradFeld.value = lng.toFixed(7);
        if (adresseZurückschreiben) {
            adresseAusKoordinatenHolen(lat, lng);
        }
    }

    // Rückwärts-Geocoding: aus Koordinaten (Kartenklick/Marker verschieben) die
    // Adresse ermitteln und ins Ort-Feld zurückschreiben, falls eine gefunden wird.
    function adresseAusKoordinatenHolen(lat, lng) {
        fetch('https://nominatim.openstreetmap.org/reverse?format=json&lat=' + lat + '&lon=' + lng)
            .then(function (r) { return r.json(); })
            .then(function (ergebnis) {
                if (ergebnis && ergebnis.display_name) {
                    ortFeld.value = ergebnis.display_name;
                }
            })
            .catch(function () { /* still - Adresse bleibt dann leer/unverändert */ });
    }

    if (breitengradFeld.value && laengengradFeld.value) {
        setzeMarker(parseFloat(breitengradFeld.value), parseFloat(laengengradFeld.value));
    }

    // Klick auf die Karte setzt den Einsatzort direkt und schreibt die Adresse zurück
    map.on('click', function (e) {
        setzeMarker(e.latlng.lat, e.latlng.lng, true);
    });

    // Adresse -> Koordinaten (Geocoding über Nominatim/OpenStreetMap)
    document.getElementById('adresseSuchenBtn').addEventListener('click', function () {
        var adresse = ortFeld.value.trim();
        if (!adresse) {
            alert('Bitte zuerst eine Adresse eingeben.');
            return;
        }
        fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(adresse))
            .then(function (r) { return r.json(); })
            .then(function (ergebnisse) {
                if (!ergebnisse.length) {
                    alert('Adresse nicht gefunden. Bitte Koordinaten manuell setzen oder auf der Karte klicken.');
                    return;
                }
                var lat = parseFloat(ergebnisse[0].lat);
                var lng = parseFloat(ergebnisse[0].lon);
                map.setView([lat, lng], 16);
                setzeMarker(lat, lng);
            })
            .catch(function () {
                alert('Adresssuche momentan nicht möglich (kein Internet?). Koordinaten können manuell eingegeben werden.');
            });
    });

    // Zielscheibe: aktuellen Standort per Browser-Geolocation übernehmen
    document.getElementById('standortBtn').addEventListener('click', function () {
        if (!navigator.geolocation) {
            alert('Standortermittlung wird von diesem Browser nicht unterstützt.');
            return;
        }
        navigator.geolocation.getCurrentPosition(
            function (position) {
                var lat = position.coords.latitude;
                var lng = position.coords.longitude;
                map.setView([lat, lng], 16);
                setzeMarker(lat, lng);
            },
            function () {
                alert('Standort konnte nicht ermittelt werden. Bitte Standortzugriff im Browser erlauben, oder Adresse suchen / auf der Karte klicken.');
            },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    });
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
