<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$einsatzId = (int) ($_GET['einsatz_id'] ?? $_POST['einsatz_id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM einsatz WHERE id = ?");
$stmt->execute([$einsatzId]);
$einsatz = $stmt->fetch();

if (!$einsatz) {
    require __DIR__ . '/includes/header.php';
    echo '<div class="card-full"><p class="error">Einsatz nicht gefunden.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Zugriffsprüfung wie bei einsatz_bearbeiten.php
$einsatzIds = zugreifbareEinsatzIds();
$hatZugriff = ($einsatzIds === 'ALLE') || in_array($einsatzId, $einsatzIds, true);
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

$stabsfunktionen = $pdo->query("SELECT id, kuerzel, bezeichnung FROM stabsfunktion ORDER BY kuerzel")->fetchAll();
$flags = $pdo->query("SELECT id, name FROM tagebuch_flag ORDER BY name")->fetchAll();

$erfolg = '';
$fehler = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $zeitstempel = $_POST['zeitstempel'] ?? '';
    $von         = trim($_POST['von'] ?? '');
    $an          = trim($_POST['an'] ?? '');
    $inhalt      = trim($_POST['inhalt'] ?? '');
    $flagIds     = array_map('intval', $_POST['flag_ids'] ?? []);

    // Aufgabe direkt beim Eintragen generieren: nur Admin/Chef des Stabes (serverseitig, nicht nur ausgeblendet)
    $aufgabeGenerieren     = darfAufgabeNachtraeglichErstellen() && isset($_POST['aufgabe_generieren']);
    $aufgabeBeschreibung   = trim($_POST['aufgabe_beschreibung'] ?? '');
    $aufgabeStabsfunktion  = ($_POST['aufgabe_stabsfunktion_id'] ?? '') !== '' ? (int) $_POST['aufgabe_stabsfunktion_id'] : null;
    $aufgabePrioritaet     = $_POST['aufgabe_prioritaet'] ?? 'normal';
    $aufgabeFrist          = ($_POST['aufgabe_frist'] ?? '') !== '' ? $_POST['aufgabe_frist'] : null;

    if ($zeitstempel === '' || $von === '' || $an === '' || $inhalt === '') {
        $fehler = 'Wann, Von, An und der Text sind erforderlich.';
    } elseif ($aufgabeGenerieren && $aufgabeBeschreibung === '') {
        $fehler = 'Für die Aufgabe wird eine Beschreibung benötigt.';
    } else {
        $pdo->prepare(
            "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
             VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([$einsatzId, $zeitstempel, $_SESSION['benutzer_id'], $von, $an, $inhalt]);
        $eintragId = (int) $pdo->lastInsertId();

        foreach ($flagIds as $flagId) {
            $pdo->prepare("INSERT INTO tagebucheintrag_flag (tagebucheintrag_id, flag_id) VALUES (?, ?)")
                ->execute([$eintragId, $flagId]);
        }

        if ($aufgabeGenerieren) {
            $pdo->prepare(
                "INSERT INTO aufgabe (einsatz_id, ursprung_eintrag_id, beschreibung, stabsfunktion_id, prioritaet, frist)
                 VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([$einsatzId, $eintragId, $aufgabeBeschreibung, $aufgabeStabsfunktion, $aufgabePrioritaet, $aufgabeFrist]);

            // Dokumentations-Eintrag im Tagebuch: Von CdS, An = zuständiges Sachgebiet
            $sachgebietKuerzel = '–';
            foreach ($stabsfunktionen as $sf) {
                if ((int) $sf['id'] === $aufgabeStabsfunktion) {
                    $sachgebietKuerzel = $sf['kuerzel'];
                    break;
                }
            }
            $ursprungNummer = laufendeNummerTagebucheintrag($pdo, $einsatzId, $zeitstempel, $eintragId);
            $pdo->prepare(
                "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt)
                 VALUES (?, NOW(), ?, 'ETB', ?, ?)"
            )->execute([$einsatzId, $_SESSION['benutzer_id'], $sachgebietKuerzel, "Aufgabe zum Eintrag #{$ursprungNummer}: {$aufgabeBeschreibung}"]);
        }

        $erfolg = 'Eintrag wurde gespeichert.' . ($aufgabeGenerieren ? ' Aufgabe wurde angelegt.' : '');
    }
}

$eintraege = $pdo->prepare(
    "SELECT te.*, b.benutzername,
            GROUP_CONCAT(tf.name ORDER BY tf.name SEPARATOR ', ') AS flag_namen
     FROM tagebucheintrag te
     LEFT JOIN benutzer b ON b.id = te.ersteller_id
     LEFT JOIN tagebucheintrag_flag tef ON tef.tagebucheintrag_id = te.id
     LEFT JOIN tagebuch_flag tf ON tf.id = tef.flag_id
     WHERE te.einsatz_id = ?
     GROUP BY te.id
     ORDER BY te.id DESC"
);
$eintraege->execute([$einsatzId]);
$eintraege = $eintraege->fetchAll();

// Laufende Nummer nach Eingabereihenfolge vergeben (zuerst eingegeben = 1),
// nicht nach taktischer Uhrzeit - so verschiebt ein nachträglich mit
// früherer taktischer Zeit eingetragener Eintrag nicht die Nummerierung der
// bereits bestehenden Einträge. Die Tabelle selbst zeigt ebenfalls zuerst
// den zuletzt eingegebenen Eintrag; nach Uhrzeit sortieren geht per Klick
// auf die Spaltenüberschrift.
$gesamtAnzahl = count($eintraege);
foreach ($eintraege as $index => &$eintragRef) {
    $eintragRef['laufende_nummer'] = $gesamtAnzahl - $index;
}
unset($eintragRef);

$eintragIdsMitOffenerAufgabe = [];
$stmtOffen = $pdo->prepare(
    "SELECT DISTINCT ursprung_eintrag_id FROM aufgabe
     WHERE einsatz_id = ? AND ursprung_eintrag_id IS NOT NULL AND status IN ('offen', 'in_bearbeitung')"
);
$stmtOffen->execute([$einsatzId]);
$eintragIdsMitOffenerAufgabe = array_map('intval', array_column($stmtOffen->fetchAll(), 'ursprung_eintrag_id'));

// Zu jedem Eintrag die daraus erzeugten Aufgaben (für den Aufklapp-Pfeil, wie im Dashboard)
$aufgabenJeEintrag = [];
$stmtAufg = $pdo->prepare(
    "SELECT a.id, a.ursprung_eintrag_id, a.beschreibung, a.status, a.prioritaet, a.frist, a.erstellt_am,
            sf.kuerzel AS stabsfunktion_kuerzel
     FROM aufgabe a
     LEFT JOIN stabsfunktion sf ON sf.id = a.stabsfunktion_id
     WHERE a.einsatz_id = ? AND a.ursprung_eintrag_id IS NOT NULL
     ORDER BY a.erstellt_am DESC"
);
$stmtAufg->execute([$einsatzId]);
foreach ($stmtAufg->fetchAll() as $row) {
    $aufgabenJeEintrag[$row['ursprung_eintrag_id']][] = $row;
}


// --- Wiederverwendbarer Zeilen-Renderer (auch fuer AJAX-Teilaktualisierung) ---
function renderTagebuchZeilen($eintraege, $eintragIdsMitOffenerAufgabe, $aufgabenJeEintrag) {
?>
        <?php $zeilenzaehler = 0; ?>
        <?php foreach ($eintraege as $e): ?>
            <?php
            $hatOffeneAufgabe = in_array((int) $e['id'], $eintragIdsMitOffenerAufgabe, true);
            $aufgabenDesEintrags = $aufgabenJeEintrag[$e['id']] ?? [];
            $eintragDatum = substr($e['zeitstempel'], 0, 10);
            $eintragUhrzeit = substr($e['zeitstempel'], 11, 5);
            $zeitAnzeige = ($eintragDatum === date('Y-m-d'))
                ? $eintragUhrzeit
                : str_replace('-', '.', $eintragDatum) . ' ' . $eintragUhrzeit;
            $zebraKlasse = (!$hatOffeneAufgabe && $zeilenzaehler % 2 === 0) ? ' row-even' : '';
            $zeilenzaehler++;
            ?>
            <tr id="eintrag-<?= $e['id'] ?>" class="<?= trim($zebraKlasse) ?>" style="border-bottom:1px solid #f0f0f0; vertical-align:top;<?= $hatOffeneAufgabe ? ' background:#fdecea;' : '' ?>">
                <td style="padding:8px;">
                    <?php if (!empty($aufgabenDesEintrags)): ?>
                        <button type="button" class="aufgaben-toggle" data-target="aufg-<?= $e['id'] ?>" title="Zugehörige Aufgaben ein-/ausklappen"
                                style="background:none; border:1px solid #ccc; border-radius:4px; width:24px; height:24px; cursor:pointer; line-height:1;">▸</button>
                    <?php endif; ?>
                </td>
                <td style="padding:8px; white-space:nowrap;"><?= $e['laufende_nummer'] ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($zeitAnzeige) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($e['von']) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($e['an']) ?></td>
                <td style="padding:8px;"><?= nl2br(htmlspecialchars($e['inhalt'])) ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($e['flag_namen'] ?? '–') ?></td>
                <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars($e['benutzername'] ?? '–') ?></td>
                <td style="padding:8px; white-space:nowrap;">
                    <a href="eintrag_bearbeiten.php?id=<?= $e['id'] ?>" class="icon-btn" title="Flags bearbeiten">✏️</a>
                    <?php if (darfAufgabeNachtraeglichErstellen()): ?>
                        <a href="aufgabe_aus_eintrag.php?eintrag_id=<?= $e['id'] ?>" class="icon-btn" title="Aufgabe aus diesem Eintrag erstellen">➡️</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php if (!empty($aufgabenDesEintrags)): ?>
                <tr id="aufg-<?= $e['id'] ?>" class="aufgaben-zeile" style="display:none;">
                    <td></td>
                    <td colspan="8" style="padding:4px 8px 16px;">
                        <div style="background:#f9f9f9; border-radius:4px; padding:10px;">
                            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                                <?php $innererZaehler = 0; ?>
                                <?php foreach ($aufgabenDesEintrags as $a): ?>
                                    <?php $innereZebra = ($innererZaehler++ % 2 === 0) ? ' row-even' : ''; ?>
                                    <tr class="klickbare-zeile<?= $innereZebra ?>" data-href="aufgabe_bearbeiten.php?id=<?= $a['id'] ?>" style="border-bottom:1px solid #eee; cursor:pointer;">
                                        <td style="padding:4px 8px 4px 0; white-space:nowrap; color:#6b6b6b;"><?= htmlspecialchars(str_replace('-', '.', substr($a['erstellt_am'], 0, 10)) . ' ' . substr($a['erstellt_am'], 11, 5)) ?></td>
                                        <td style="padding:4px 8px;"><?= htmlspecialchars($a['beschreibung']) ?></td>
                                        <td style="padding:4px 8px; white-space:nowrap;"><?= htmlspecialchars($a['stabsfunktion_kuerzel'] ?? '–') ?></td>
                                        <td style="padding:4px 8px; white-space:nowrap;<?= $a['prioritaet'] === 'hoch' ? ' color:#8b0000; font-weight:bold;' : '' ?>"><?= htmlspecialchars($a['prioritaet']) ?></td>
                                        <td style="padding:4px 8px; white-space:nowrap;"><?= htmlspecialchars($a['status']) ?></td>
                                        <td style="padding:4px 0; white-space:nowrap;">
                                            <?= $a['frist'] ? htmlspecialchars(str_replace('T', ' ', substr($a['frist'], 0, 16))) : '–' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (empty($eintraege)): ?>
            <tr><td colspan="9" style="padding:8px;" class="sub">Noch keine Einträge vorhanden.</td></tr>
        <?php endif; ?>
<?php
}

// --- AJAX-Teilaktualisierung: nur die Tabellenzeilen liefern ---
if (($_GET['partial'] ?? '') === 'eintraege') {
    renderTagebuchZeilen($eintraege, $eintragIdsMitOffenerAufgabe, $aufgabenJeEintrag);
    exit;
}

require __DIR__ . '/includes/header.php';
?>

<p><a href="einsaetze.php">&larr; zurück zur Übersicht</a></p>
<h1 style="font-size:18px; margin-bottom:16px;">
    Einsatztagebuch – <?= htmlspecialchars($einsatz['name']) ?>
    <span style="color:#6b6b6b; font-weight:normal;">(<?= htmlspecialchars($einsatz['kuerzel']) ?>)</span>
</h1>

<div class="card-full">
    <h2>Neuer Eintrag</h2>

    <?php if ($erfolg): ?>
        <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
    <?php endif; ?>
    <?php if ($fehler): ?>
        <p class="error"><?= htmlspecialchars($fehler) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="einsatz_id" value="<?= $einsatzId ?>">

        <div class="tagebuch-form-grid">
        <div class="tagebuch-form-main">

        <div style="margin-bottom:12px;">
            <label class="sub">Wann (taktische Zeit)</label>
            <input type="datetime-local" name="zeitstempel" required
                   value="<?= htmlspecialchars($_POST['zeitstempel'] ?? date('Y-m-d\TH:i')) ?>"
                   style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
        </div>

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <div style="flex:1; min-width:180px;">
                <label class="sub">Von</label>
                <input type="text" name="von" required
                       value="<?= htmlspecialchars($_POST['von'] ?? '') ?>"
                       style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
            </div>
            <div style="flex:1; min-width:180px;">
                <label class="sub">An</label>
                <input type="text" name="an" required
                       value="<?= htmlspecialchars($_POST['an'] ?? '') ?>"
                       style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
            </div>
        </div>

        <div style="margin-bottom:12px;">
            <label class="sub">Text</label>
            <textarea name="inhalt" required rows="6"
                      style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px; font-family:inherit;"><?= htmlspecialchars($_POST['inhalt'] ?? '') ?></textarea>
        </div>

        </div>
        <div class="tagebuch-form-side">

        <div style="margin-bottom:12px;">
            <label class="sub">Flags</label>
            <div style="border:1px solid #ccc; border-radius:4px; padding:10px; display:flex; flex-wrap:wrap; gap:4px 16px;">
                <?php foreach ($flags as $f): ?>
                    <label style="white-space:nowrap;">
                        <input type="checkbox" name="flag_ids[]" value="<?= $f['id'] ?>">
                        <?= htmlspecialchars($f['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (darfAufgabeNachtraeglichErstellen()): ?>
        <div style="margin-bottom:12px; border-top:1px solid #eee; padding-top:12px;">
            <label>
                <input type="checkbox" name="aufgabe_generieren" id="aufgabeCheckbox"
                       <?= isset($_POST['aufgabe_generieren']) ? 'checked' : '' ?>>
                Aufgabe aus diesem Eintrag generieren
            </label>
        </div>

        <div id="aufgabeFelder" style="display:none; margin-bottom:16px; padding:12px; background:#f9f9f9; border-radius:4px;">
            <div style="margin-bottom:12px;">
                <label class="sub">Aufgabenbeschreibung</label>
                <textarea name="aufgabe_beschreibung" rows="2"
                          style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px; font-family:inherit;"><?= htmlspecialchars($_POST['aufgabe_beschreibung'] ?? '') ?></textarea>
            </div>
            <div style="display:flex; gap:12px; flex-wrap:wrap;">
                <div style="flex:1; min-width:160px;">
                    <label class="sub">Zuständiges Sachgebiet</label>
                    <select name="aufgabe_stabsfunktion_id" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                        <option value="">– keines –</option>
                        <?php foreach ($stabsfunktionen as $sf): ?>
                            <option value="<?= $sf['id'] ?>"><?= htmlspecialchars($sf['kuerzel'] . ' – ' . $sf['bezeichnung']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="flex:1; min-width:140px;">
                    <label class="sub">Priorität</label>
                    <select name="aufgabe_prioritaet" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                        <option value="niedrig">niedrig</option>
                        <option value="normal" selected>normal</option>
                        <option value="hoch">hoch</option>
                        <option value="sofort">sofort</option>
                    </select>
                </div>
                <div style="flex:1; min-width:160px;">
                    <label class="sub">Frist (optional)</label>
                    <input type="datetime-local" name="aufgabe_frist"
                           style="width:100%; padding:10px; border:1px solid #ccc; border-radius:4px;">
                </div>
            </div>
        </div>
        <?php endif; ?>

        </div>
        </div>

        <button type="submit" style="padding:10px 20px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Eintragen
        </button>
    </form>
</div>

<div class="card-full">
    <h2>Bisherige Einträge</h2>
    <div style="overflow-x:auto;">
    <table id="tagebuchEintraegeTabelle" style="width:100%; border-collapse: collapse; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                <th style="padding:8px; width:1%; white-space:nowrap;"></th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Nr.</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Wann</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Von</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">An</th>
                <th style="padding:8px; width:auto;">Text</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Flags</th>
                <th style="padding:8px; width:1%; white-space:nowrap;">Erfasst von</th>
                <th style="padding:8px; width:1%; white-space:nowrap;"></th>
            </tr>
        </thead>
        <tbody>
        <?php renderTagebuchZeilen($eintraege, $eintragIdsMitOffenerAufgabe, $aufgabenJeEintrag); ?>
        </tbody>
    </table>
    </div>
</div>

<script>
    var checkbox = document.getElementById('aufgabeCheckbox');
    var felder = document.getElementById('aufgabeFelder');
    function toggleAufgabeFelder() {
        felder.style.display = checkbox.checked ? 'block' : 'none';
    }
    // Checkbox gibt es nur für Admin/Chef des Stabes
    if (checkbox && felder) {
        checkbox.addEventListener('change', toggleAufgabeFelder);
        toggleAufgabeFelder();
    }

    // Kommt man über einen Link mit #eintrag-<id> hierher (z.B. vom Dashboard),
    // zu dieser Zeile scrollen und kurz hervorheben.
    if (window.location.hash.indexOf('#eintrag-') === 0) {
        var ziel = document.querySelector(window.location.hash);
        if (ziel) {
            ziel.scrollIntoView({ behavior: 'smooth', block: 'center' });
            ziel.style.transition = 'background-color 0.4s ease';
            ziel.style.backgroundColor = '#fff3cd';
            setTimeout(function () {
                ziel.style.backgroundColor = '';
            }, 2500);
        }
    }

    // Automatische Teilaktualisierung: nur die Tabellenzeilen neu laden,
    // das Formular oben (falls gerade ein Eintrag getippt wird) bleibt unberührt.
    (function () {
        var tabelle = document.getElementById('tagebuchEintraegeTabelle');
        if (!tabelle) { return; }
        var tbody = tabelle.querySelector('tbody');
        var einsatzId = <?= (int) $einsatzId ?>;

        // Pfeil: zugehörige Aufgaben zu einem Eintrag ein-/ausklappen, Klick auf eine Aufgabe öffnet sie.
        // Delegiert am tbody, damit es auch nach der Teilaktualisierung weiter funktioniert.
        tbody.addEventListener('click', function (ereignis) {
            var knopf = ereignis.target.closest('.aufgaben-toggle');
            if (knopf) {
                var zeile = document.getElementById(knopf.dataset.target);
                if (zeile) {
                    var offen = zeile.style.display !== 'none';
                    zeile.style.display = offen ? 'none' : 'table-row';
                    knopf.textContent = offen ? '▸' : '▾';
                }
                return;
            }
            var aufgabe = ereignis.target.closest('.klickbare-zeile');
            if (aufgabe && aufgabe.dataset.href) {
                window.location.href = aufgabe.dataset.href;
            }
        });

        function aktualisieren() {
            fetch('tagebuch.php?einsatz_id=' + einsatzId + '&partial=eintraege', { cache: 'no-store' })
                .then(function (r) { return r.text(); })
                .then(function (html) {
                    // Bereits aufgeklappte Einträge nach dem Neuladen wieder aufgeklappt lassen
                    var offeneIds = Array.prototype.slice.call(tbody.querySelectorAll('.aufgaben-zeile'))
                        .filter(function (z) { return z.style.display !== 'none'; })
                        .map(function (z) { return z.id; });
                    tbody.innerHTML = html;
                    offeneIds.forEach(function (id) {
                        var zeile = document.getElementById(id);
                        var knopf = tbody.querySelector('.aufgaben-toggle[data-target="' + id + '"]');
                        if (zeile && knopf) {
                            zeile.style.display = 'table-row';
                            knopf.textContent = '▾';
                        }
                    });
                })
                .catch(function () {});
        }
        setInterval(aktualisieren, 20000);
    })();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
