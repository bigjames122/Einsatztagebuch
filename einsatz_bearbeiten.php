<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM einsatz WHERE id = ?");
$stmt->execute([$id]);
$einsatz = $stmt->fetch();

if (!$einsatz) {
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Einsatz nicht gefunden.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Zugriffsprüfung: nur zugewiesene Einsätze bzw. globaler Zugriff;
// archivierte Einsätze zusätzlich nur mit Archiv-Berechtigung.
$einsatzIds = zugreifbareEinsatzIds();
$hatZugriff = ($einsatzIds === 'ALLE') || in_array($id, $einsatzIds, true);
if ($einsatz['status'] === 'archiviert' && empty($_SESSION['zugriff_archiv'])) {
    $hatZugriff = false;
}
if (!$hatZugriff) {
    http_response_code(403);
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Kein Zugriff auf diesen Einsatz.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$erfolg = '';
$fehler = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name        = trim($_POST['name'] ?? '');
    $kuerzel     = trim($_POST['kuerzel'] ?? '');
    $ort         = trim($_POST['ort'] ?? '');
    $beginn      = $_POST['beginn'] ?? '';
    $ende        = ($_POST['ende'] ?? '') !== '' ? $_POST['ende'] : null;
    $status      = $_POST['status'] ?? 'aktiv';
    $breitengrad = ($_POST['breitengrad'] ?? '') !== '' ? (float) $_POST['breitengrad'] : null;
    $laengengrad = ($_POST['laengengrad'] ?? '') !== '' ? (float) $_POST['laengengrad'] : null;
    // Sperren + Benutzerzuweisung sind nur für Admin/CdS änderbar - ohne
    // Berechtigung bleibt der bisherige Wert unangetastet.
    $gesperrt = darfAufgabeNachtraeglichErstellen() ? (isset($_POST['gesperrt']) ? 1 : 0) : (int) $einsatz['gesperrt'];

    $erlaubteStatus = ['aktiv', 'beendet', 'archiviert'];

    if ($name === '' || $kuerzel === '' || $beginn === '' || !in_array($status, $erlaubteStatus, true)) {
        $fehler = 'Name, Kürzel, Beginn und ein gültiger Status sind erforderlich.';
    } elseif ($status === 'beendet' && $einsatz['status'] !== 'beendet' && !darfAufgabeNachtraeglichErstellen()) {
        $fehler = 'Nur Admin oder Chef des Stabes dürfen einen Einsatz beenden.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM einsatz WHERE kuerzel = ? AND id != ?");
        $stmt->execute([$kuerzel, $id]);
        if ($stmt->fetch()) {
            $fehler = 'Dieses Kürzel wird bereits von einem anderen Einsatz verwendet.';
        } else {
            $wirdNeuArchiviert = ($status === 'archiviert' && $einsatz['status'] !== 'archiviert');
            $wirdNeuBeendet = ($status === 'beendet' && $einsatz['status'] !== 'beendet');

            if ($wirdNeuArchiviert) {
                $pdo->prepare(
                    "UPDATE einsatz
                     SET name = ?, kuerzel = ?, ort = ?, beginn = ?, ende = ?, status = ?,
                         breitengrad = ?, laengengrad = ?, gesperrt = ?, archiviert_am = NOW(), archiviert_von = ?
                     WHERE id = ?"
                )->execute([
                    $name, $kuerzel, $ort !== '' ? $ort : null, $beginn, $ende, $status,
                    $breitengrad, $laengengrad, $gesperrt, $_SESSION['person_id'] ?? null, $id,
                ]);
            } else {
                $pdo->prepare(
                    "UPDATE einsatz
                     SET name = ?, kuerzel = ?, ort = ?, beginn = ?, ende = ?, status = ?,
                         breitengrad = ?, laengengrad = ?, gesperrt = ?
                     WHERE id = ?"
                )->execute([
                    $name, $kuerzel, $ort !== '' ? $ort : null, $beginn, $ende, $status,
                    $breitengrad, $laengengrad, $gesperrt, $id,
                ]);
            }

            // Benutzerzuweisung für diesen Einsatz aktualisieren (nur Admin/CdS)
            if (darfAufgabeNachtraeglichErstellen()) {
                $pdo->prepare("DELETE FROM einsatz_zuweisung WHERE einsatz_id = ?")->execute([$id]);
                $ausgewaehlteBenutzer = array_map('intval', $_POST['zugewiesene_benutzer'] ?? []);
                foreach ($ausgewaehlteBenutzer as $buId) {
                    $pdo->prepare("INSERT INTO einsatz_zuweisung (benutzer_id, einsatz_id) VALUES (?, ?)")
                        ->execute([$buId, $id]);
                }
            }

            // Wird der Einsatz gerade beendet: alle noch offenen Aufgaben automatisch
            // auf erledigt setzen, im Verlauf protokollieren und im Tagebuch dokumentieren.
            if ($wirdNeuBeendet) {
                $stmtOffeneAufgaben = $pdo->prepare(
                    "SELECT a.id, a.beschreibung, a.ursprung_eintrag_id, sf.kuerzel AS stabsfunktion_kuerzel
                     FROM aufgabe a
                     LEFT JOIN stabsfunktion sf ON sf.id = a.stabsfunktion_id
                     WHERE a.einsatz_id = ? AND a.status IN ('offen', 'in_bearbeitung')"
                );
                $stmtOffeneAufgaben->execute([$id]);
                $offeneAufgabenZumSchliessen = $stmtOffeneAufgaben->fetchAll();

                foreach ($offeneAufgabenZumSchliessen as $offeneAufgabe) {
                    $pdo->prepare(
                        "UPDATE aufgabe
                         SET status = 'erledigt', erledigt_am = NOW(), erledigt_von = ?, erledigt_protokolliert_am = NOW()
                         WHERE id = ?"
                    )->execute([$_SESSION['benutzer_id'], $offeneAufgabe['id']]);

                    $kommentarAuto = 'Automatisch erledigt, da der Einsatz beendet wurde.';
                    $pdo->prepare(
                        "INSERT INTO aufgabe_statusverlauf (aufgabe_id, status, zeitstempel, kommentar, geaendert_von)
                         VALUES (?, 'erledigt', NOW(), ?, ?)"
                    )->execute([$offeneAufgabe['id'], $kommentarAuto, $_SESSION['benutzer_id']]);

                    $pdo->prepare(
                        "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
                         VALUES (?, NOW(), ?, 'ETB', ?, ?)"
                    )->execute([
                        $id,
                        $_SESSION['benutzer_id'],
                        $offeneAufgabe['stabsfunktion_kuerzel'] ?: '–',
                        erledigtEintragText(
                            $pdo,
                            $offeneAufgabe['ursprung_eintrag_id'] ? (int) $offeneAufgabe['ursprung_eintrag_id'] : null,
                            (string) $offeneAufgabe['beschreibung'],
                            $kommentarAuto
                        ),
                    ]);
                }
            }

            // Aktuelle Daten neu laden, damit das Formular den gespeicherten Stand zeigt
            $stmt = $pdo->prepare("SELECT * FROM einsatz WHERE id = ?");
            $stmt->execute([$id]);
            $einsatz = $stmt->fetch();

            $erfolg = 'Einsatz wurde gespeichert.';

            // Nach Archivierung ohne Archiv-Berechtigung hat man keinen Zugriff mehr -> zurück zur Liste
            if ($einsatz['status'] === 'archiviert' && empty($_SESSION['zugriff_archiv'])) {
                header('Location: einsaetze.php');
                exit;
            }
        }
    }
}

// Daten für den Sperr-/Zuweisungsbereich (nur Admin/CdS)
$alleBenutzerFuerZuweisung = [];
$zugewieseneBenutzerIds = [];
if (darfAufgabeNachtraeglichErstellen()) {
    $alleBenutzerFuerZuweisung = $pdo->query(
        "SELECT b.id, COALESCE(p.name, b.benutzername) AS anzeigename
         FROM benutzer b
         LEFT JOIN person p ON p.id = b.person_id
         WHERE b.aktiv = 1
         ORDER BY anzeigename"
    )->fetchAll();

    $stmtZuweisung = $pdo->prepare("SELECT benutzer_id FROM einsatz_zuweisung WHERE einsatz_id = ?");
    $stmtZuweisung->execute([$id]);
    $zugewieseneBenutzerIds = array_map('intval', array_column($stmtZuweisung->fetchAll(), 'benutzer_id'));
}

require __DIR__ . '/includes/header.php';
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">

<p>
    <a href="einsaetze.php">&larr; zurück zur Übersicht</a>
    &nbsp;|&nbsp;
    <?php if (isAdmin()): ?>
    <a href="einsatz_bestand.php?einsatz_id=<?= $id ?>" class="icon-btn" title="Personal-Bestand">🧑‍🚒</a>
    Personal
    &nbsp;|&nbsp;
    <?php endif; ?>
    <a href="fahrzeuge.php?einsatz_id=<?= $id ?>" class="icon-btn" title="Fahrzeuge/Einheiten zuweisen">🚒</a>
    Fahrzeuge
    &nbsp;|&nbsp;
    <a href="einsatzbericht.php?id=<?= $id ?>" class="icon-btn" title="Einsatzbericht" target="_blank">📄</a>
    Einsatzbericht
</p>

<div class="card-full" style="max-width: 560px;">
    <h2>Einsatz bearbeiten</h2>

    <?php if ($erfolg): ?>
        <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
    <?php endif; ?>
    <?php if ($fehler): ?>
        <p class="error"><?= htmlspecialchars($fehler) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="id" value="<?= $id ?>">

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <input type="text" name="name" placeholder="Einsatzname" required
                   value="<?= htmlspecialchars($einsatz['name']) ?>"
                   style="flex:2; min-width:200px; padding:10px; border:1px solid #ccc; border-radius:4px;">
            <input type="text" name="kuerzel" placeholder="Kürzel" required
                   value="<?= htmlspecialchars($einsatz['kuerzel']) ?>"
                   style="flex:1; min-width:140px; padding:10px; border:1px solid #ccc; border-radius:4px;">
        </div>

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <input type="text" id="ort" name="ort" placeholder="Adresse / Ortsbeschreibung"
                   value="<?= htmlspecialchars($einsatz['ort'] ?? '') ?>"
                   style="flex:2; min-width:200px; padding:10px; border:1px solid #ccc; border-radius:4px;">
            <button type="button" id="adresseSuchenBtn" style="padding:10px 14px; border:1px solid #ccc; border-radius:4px; background:#fff; cursor:pointer;">
                Auf Karte anzeigen
            </button>
            <button type="button" id="standortBtn" title="Aktuellen Standort verwenden"
                    style="padding:10px 14px; border:1px solid #ccc; border-radius:4px; background:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="#b6242a"><path d="M12 8c-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4-1.79-4-4-4zm8.94 3c-.46-4.17-3.77-7.48-7.94-7.94V1h-2v2.06C6.83 3.52 3.52 6.83 3.06 11H1v2h2.06c.46 4.17 3.77 7.48 7.94 7.94V23h2v-2.06c4.17-.46 7.48-3.77 7.94-7.94H23v-2h-2.06zM12 19c-3.87 0-7-3.13-7-7s3.13-7 7-7 7 3.13 7 7-3.13 7-7 7z"/></svg>
            </button>
        </div>

        <!-- Karte: nur eine Erweiterung. Ohne Internet bleiben die Felder darunter normale Texteingaben. -->
        <div id="karte" style="height:280px; border:1px solid #ccc; border-radius:4px; margin-bottom:12px; background:#f4f5f7;"></div>
        <p id="keineKarteHinweis" class="sub" style="display:none;">
            Karte nicht verfügbar (kein Internet) – Koordinaten können unten manuell eingegeben werden.
        </p>
        <p class="sub" style="margin-top:-6px; margin-bottom:12px;">
            Klicke auf die Karte, um den Einsatzort direkt zu setzen, oder nutze "Auf Karte anzeigen" nach Eingabe der Adresse.
        </p>

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <input type="number" step="0.0000001" id="breitengrad" name="breitengrad" placeholder="Breitengrad"
                   value="<?= htmlspecialchars($einsatz['breitengrad'] ?? '') ?>"
                   style="flex:1; min-width:140px; padding:10px; border:1px solid #ccc; border-radius:4px;">
            <input type="number" step="0.0000001" id="laengengrad" name="laengengrad" placeholder="Längengrad"
                   value="<?= htmlspecialchars($einsatz['laengengrad'] ?? '') ?>"
                   style="flex:1; min-width:140px; padding:10px; border:1px solid #ccc; border-radius:4px;">
        </div>

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <div style="flex:1; min-width:200px;">
                <label class="sub">Beginn</label>
                <input type="datetime-local" name="beginn" required
                       value="<?= htmlspecialchars(str_replace(' ', 'T', substr($einsatz['beginn'], 0, 16))) ?>"
                       style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
            </div>
            <div style="flex:1; min-width:200px;">
                <label class="sub">Ende (optional)</label>
                <input type="datetime-local" name="ende"
                       value="<?= $einsatz['ende'] ? htmlspecialchars(str_replace(' ', 'T', substr($einsatz['ende'], 0, 16))) : '' ?>"
                       style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
            </div>
        </div>

        <div style="margin-bottom:16px;">
            <label class="sub">Status</label>
            <select name="status" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                <option value="aktiv" <?= $einsatz['status'] === 'aktiv' ? 'selected' : '' ?>>aktiv</option>
                <?php if (darfAufgabeNachtraeglichErstellen() || $einsatz['status'] === 'beendet'): ?>
                    <option value="beendet" <?= $einsatz['status'] === 'beendet' ? 'selected' : '' ?>>beendet</option>
                <?php endif; ?>
                <?php if (!empty($_SESSION['zugriff_archiv']) || $einsatz['status'] === 'archiviert'): ?>
                    <option value="archiviert" <?= $einsatz['status'] === 'archiviert' ? 'selected' : '' ?>>archiviert</option>
                <?php endif; ?>
            </select>
            <?php if (!darfAufgabeNachtraeglichErstellen() && $einsatz['status'] !== 'beendet'): ?>
                <p class="sub">Hinweis: Nur Admin oder Chef des Stabes dürfen einen Einsatz beenden.</p>
            <?php endif; ?>
            <?php if ($einsatz['status'] === 'archiviert' && $einsatz['archiviert_am']): ?>
                <p class="sub">Archiviert am <?= htmlspecialchars($einsatz['archiviert_am']) ?></p>
            <?php endif; ?>
            <?php if (empty($_SESSION['zugriff_archiv'])): ?>
                <p class="sub">Hinweis: Deine Rolle darf Einsätze archivieren, aber danach nicht mehr einsehen.</p>
            <?php endif; ?>
        </div>

        <?php if (darfAufgabeNachtraeglichErstellen()): ?>
            <div style="margin-bottom:16px; padding:12px; background:#f9f9f9; border-radius:4px;">
                <label>
                    <input type="checkbox" name="gesperrt" <?= $einsatz['gesperrt'] ? 'checked' : '' ?>>
                    Diesen Einsatz sperren (nur Admin, Chef des Stabes und unten ausgewählte Benutzer haben dann Zugriff)
                </label>

                <div style="margin-top:12px;">
                    <label class="sub">Zusätzlich zugriffsberechtigte Benutzer (wirkt nur, wenn oben gesperrt ist)</label>
                    <div style="max-height:180px; overflow-y:auto; border:1px solid #ccc; border-radius:4px; padding:10px; margin-top:6px; columns:2; column-gap:16px;">
                        <?php foreach ($alleBenutzerFuerZuweisung as $bu): ?>
                            <label style="display:block; break-inside:avoid; white-space:nowrap;">
                                <input type="checkbox" name="zugewiesene_benutzer[]" value="<?= $bu['id'] ?>"
                                       <?= in_array($bu['id'], $zugewieseneBenutzerIds, true) ? 'checked' : '' ?>>
                                <?= htmlspecialchars($bu['anzeigename']) ?>
                            </label>
                        <?php endforeach; ?>
                        <?php if (empty($alleBenutzerFuerZuweisung)): ?>
                            <span class="sub">Keine Benutzer vorhanden.</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <button type="submit" style="padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Speichern
        </button>
    </form>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
(function () {
    if (typeof L === 'undefined') {
        document.getElementById('keineKarteHinweis').style.display = 'block';
        var karteDiv = document.getElementById('karte');
        if (karteDiv) { karteDiv.style.display = 'none'; }
        return;
    }

    var breitengradFeld = document.getElementById('breitengrad');
    var laengengradFeld = document.getElementById('laengengrad');
    var ortFeld = document.getElementById('ort');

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

    map.on('click', function (e) {
        setzeMarker(e.latlng.lat, e.latlng.lng, true);
    });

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
