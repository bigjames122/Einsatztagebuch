<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();

$pdo = getDB();
$fehler = '';
$erfolg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'status') {
    $id = (int) ($_POST['id'] ?? 0);
    $neuerStatus = $_POST['neuer_status'] ?? '';
    if (in_array($neuerStatus, ['angerueckt', 'abgerueckt'], true)) {
        if ($neuerStatus === 'abgerueckt') {
            $pdo->prepare("UPDATE einsatz_fahrzeug SET status = 'abgerueckt', abgerueckt_am = NOW() WHERE id = ?")
                ->execute([$id]);
        } else {
            $pdo->prepare("UPDATE einsatz_fahrzeug SET status = 'angerueckt', abgerueckt_am = NULL WHERE id = ?")
                ->execute([$id]);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'verschieben') {
    $id = (int) ($_POST['id'] ?? 0);
    $neuerZielId = (int) ($_POST['neues_ziel_id'] ?? 0);
    if ($neuerZielId) {
        $pdo->prepare("UPDATE einsatz_fahrzeug SET einsatz_id = ? WHERE id = ?")
            ->execute([$neuerZielId, $id]);
        $erfolg = 'Einheit verschoben.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'loeschen' && isAdmin()) {
    $id = (int) ($_POST['id'] ?? 0);

    $stmt = $pdo->prepare("SELECT kuerzel FROM einsatz WHERE id = ? AND ist_bereitstellungsraum = 1");
    $stmt->execute([$id]);
    $raum = $stmt->fetch();

    if (!$raum) {
        $fehler = 'Bereitstellungsraum nicht gefunden.';
    } else {
        // Wie viele Einheiten waren noch aktiv gebucht? (fürs Feedback)
        $stmtAnzahl = $pdo->prepare(
            "SELECT COUNT(*) FROM einsatz_fahrzeug WHERE einsatz_id = ? AND status = 'angerueckt'"
        );
        $stmtAnzahl->execute([$id]);
        $anzahlBefreit = (int) $stmtAnzahl->fetchColumn();

        // Zuweisungs-Historie zu diesem Raum entfernen (nicht die Einheiten selbst) -
        // damit sie sofort wieder frei fuer eine neue Zuweisung sind, und damit sich
        // der Bereitstellungsraum (Fremdschluessel) ueberhaupt loeschen laesst.
        $stmtIds = $pdo->prepare("SELECT id FROM einsatz_fahrzeug WHERE einsatz_id = ?");
        $stmtIds->execute([$id]);
        $zuweisungIds = array_column($stmtIds->fetchAll(), 'id');

        if (!empty($zuweisungIds)) {
            $ph = implode(',', array_fill(0, count($zuweisungIds), '?'));
            $pdo->prepare("DELETE FROM einsatz_fahrzeug_eigenschaft_wert WHERE einsatz_fahrzeug_id IN ($ph)")
                ->execute($zuweisungIds);
            $pdo->prepare("DELETE FROM einsatz_fahrzeug WHERE einsatz_id = ?")->execute([$id]);
        }

        $pdo->prepare("DELETE FROM einsatz WHERE id = ?")->execute([$id]);

        $erfolg = "Bereitstellungsraum „{$raum['kuerzel']}“ wurde gelöscht."
            . ($anzahlBefreit > 0 ? " {$anzahlBefreit} Einheit(en) sind jetzt wieder frei für eine neue Zuweisung." : '');
    }
}

$raeumeListe = $pdo->query(
    "SELECT id, kuerzel, name FROM einsatz WHERE ist_bereitstellungsraum = 1 ORDER BY kuerzel"
)->fetchAll();

// Ziele fürs Verschieben: aktive echte Einsätze + alle Bereitstellungsräume
$einsaetzeFuerZiel = $pdo->query(
    "SELECT id, kuerzel, name FROM einsatz WHERE status = 'aktiv' AND ist_bereitstellungsraum = 0 ORDER BY kuerzel"
)->fetchAll();
$zieleListe = array_merge($einsaetzeFuerZiel, $raeumeListe);

$zuweisungenJeRaum = [];
$eigenschaftenListe = $pdo->query("SELECT * FROM fahrzeug_eigenschaft_definition ORDER BY reihenfolge, name")->fetchAll();
$werteJeZuweisung = [];

if (!empty($raeumeListe)) {
    $raumIds = array_column($raeumeListe, 'id');
    $ph = implode(',', array_fill(0, count($raumIds), '?'));
    $stmtZ = $pdo->prepare(
        "SELECT ef.id, ef.einsatz_id, ef.status, ef.angerueckt_am, ef.abgerueckt_am, ef.gesamtmannschaft, fe.kuerzel
         FROM einsatz_fahrzeug ef
         JOIN fahrzeug_einheit fe ON fe.id = ef.fahrzeug_einheit_id
         WHERE ef.einsatz_id IN ($ph)
         ORDER BY ef.angerueckt_am DESC"
    );
    $stmtZ->execute($raumIds);
    foreach ($stmtZ->fetchAll() as $z) {
        $zuweisungenJeRaum[$z['einsatz_id']][] = $z;
    }

    $alleZuweisungIds = [];
    foreach ($zuweisungenJeRaum as $liste) {
        foreach ($liste as $z) {
            $alleZuweisungIds[] = $z['id'];
        }
    }
    if (!empty($alleZuweisungIds)) {
        $ph2 = implode(',', array_fill(0, count($alleZuweisungIds), '?'));
        $stmtW = $pdo->prepare("SELECT einsatz_fahrzeug_id, eigenschaft_id, wert FROM einsatz_fahrzeug_eigenschaft_wert WHERE einsatz_fahrzeug_id IN ($ph2)");
        $stmtW->execute($alleZuweisungIds);
        foreach ($stmtW->fetchAll() as $w) {
            $werteJeZuweisung[$w['einsatz_fahrzeug_id']][$w['eigenschaft_id']] = $w['wert'];
        }
    }
}

require __DIR__ . '/includes/header.php';

function formatZeitBr($ts) {
    if (!$ts) { return '–'; }
    return str_replace('-', '.', substr($ts, 0, 10)) . ' ' . substr($ts, 11, 5);
}
?>

<h1 style="font-size:18px; margin-bottom:16px;">Bereitstellungsräume</h1>

<?php if ($erfolg): ?>
    <p style="color:#1fa855;"><?= htmlspecialchars($erfolg) ?></p>
<?php endif; ?>
<?php if ($fehler): ?>
    <p class="error"><?= htmlspecialchars($fehler) ?></p>
<?php endif; ?>

<?php if (empty($raeumeListe)): ?>
    <div class="card-full">
        <p class="sub">Noch keine Bereitstellungsräume angelegt. Das geht bei <a href="fahrzeuge.php">Fahrzeuge &amp; Einheiten</a>.</p>
    </div>
<?php endif; ?>

<?php foreach ($raeumeListe as $raum): ?>
    <?php
    $zuweisungen = $zuweisungenJeRaum[$raum['id']] ?? [];
    $aktive = array_filter($zuweisungen, function ($z) { return $z['status'] === 'angerueckt'; });
    ?>
    <div class="card-full">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px; margin-bottom:12px;">
            <h2 style="margin:0;">
                <?= htmlspecialchars($raum['kuerzel']) ?>
                <?php if ($raum['name'] !== $raum['kuerzel']): ?>
                    <span style="color:#6b6b6b; font-weight:normal;">(<?= htmlspecialchars($raum['name']) ?>)</span>
                <?php endif; ?>
            </h2>
            <?php if (isAdmin()): ?>
                <div style="display:flex; gap:10px; align-items:center;">
                    <form method="post" onsubmit="return confirm('Bereitstellungsraum „<?= htmlspecialchars(addslashes($raum['kuerzel'])) ?>“ wirklich löschen?<?= count($aktive) > 0 ? ' ' . count($aktive) . ' aktuell gebuchte Einheit(en) werden dadurch wieder frei.' : '' ?>');">
                        <input type="hidden" name="aktion" value="loeschen">
                        <input type="hidden" name="id" value="<?= $raum['id'] ?>">
                        <button type="submit" style="padding:6px 12px; background:#b6242a; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                            löschen
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>

        <div style="overflow-x:auto;">
        <table class="raum-tabelle" style="width:100%; border-collapse: collapse; font-size:14px;">
            <thead>
                <tr style="text-align:left; border-bottom:1px solid #e5e5e5;">
                    <th style="padding:8px;">Einheit</th>
                    <th style="padding:8px;">Mannschaftsstand</th>
                    <th style="padding:8px;">Ausstattung</th>
                    <th style="padding:8px;">Status</th>
                    <th style="padding:8px;">Eingetroffen</th>
                    <th style="padding:8px;">Eingerückt</th>
                    <th style="padding:8px;"></th>
                </tr>
                <tr class="filter-zeile">
                    <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="0" placeholder="Filter…"></td>
                    <td></td>
                    <td style="padding:4px 8px;"><input type="text" class="tabellen-filter" data-index="2" placeholder="Filter…"></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            </thead>
            <tbody>
            <?php $zeilenzaehler = 0; ?>
            <?php foreach ($zuweisungen as $z): ?>
                <?php $andereZiele = array_filter($zieleListe, function ($ei) use ($raum) { return (int) $ei['id'] !== (int) $raum['id']; }); ?>
                <tr class="zuweisung-zeile <?= $zeilenzaehler++ % 2 === 0 ? 'row-even' : '' ?>" style="border-bottom:1px solid #f0f0f0;">
                    <td style="padding:8px;"><?= htmlspecialchars($z['kuerzel']) ?></td>
                    <td style="padding:8px;"><?= $z['gesamtmannschaft'] !== null ? (int) $z['gesamtmannschaft'] : '–' ?></td>
                    <td style="padding:8px; font-size:12px;">
                        <?php
                        $teile = [];
                        foreach ($eigenschaftenListe as $eig) {
                            $wert = $werteJeZuweisung[$z['id']][$eig['id']] ?? null;
                            if ($wert === null || $wert === '') { continue; }
                            if ($eig['typ'] === 'ja_nein') {
                                if ($wert === '1') { $teile[] = htmlspecialchars($eig['name']); }
                            } else {
                                $teile[] = htmlspecialchars($eig['name']) . ': ' . htmlspecialchars($wert)
                                    . (!empty($eig['einheit']) ? ' ' . htmlspecialchars($eig['einheit']) : '');
                            }
                        }
                        echo $teile ? implode(', ', $teile) : '–';
                        ?>
                    </td>
                    <td style="padding:8px;"><?= $z['status'] === 'angerueckt' ? 'eingetroffen' : 'eingerückt' ?></td>
                    <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars(formatZeitBr($z['angerueckt_am'])) ?></td>
                    <td style="padding:8px; white-space:nowrap;"><?= htmlspecialchars(formatZeitBr($z['abgerueckt_am'])) ?></td>
                    <td style="padding:8px; white-space:nowrap;">
                        <form method="post" style="display:inline-block; margin-right:6px;">
                            <input type="hidden" name="aktion" value="status">
                            <input type="hidden" name="id" value="<?= $z['id'] ?>">
                            <input type="hidden" name="neuer_status" value="<?= $z['status'] === 'angerueckt' ? 'abgerueckt' : 'angerueckt' ?>">
                            <button type="submit" style="padding:6px 12px; background:<?= $z['status'] === 'angerueckt' ? '#666' : '#1fa855' ?>; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                                <?= $z['status'] === 'angerueckt' ? 'einrücken' : 'wieder zuweisen' ?>
                            </button>
                        </form>
                        <?php if (!empty($andereZiele)): ?>
                            <form method="post" style="display:inline-flex; gap:4px;">
                                <input type="hidden" name="aktion" value="verschieben">
                                <input type="hidden" name="id" value="<?= $z['id'] ?>">
                                <select name="neues_ziel_id" style="padding:6px; border:1px solid #ccc; border-radius:4px; font-size:12px;">
                                    <?php foreach ($andereZiele as $ziel): ?>
                                        <option value="<?= $ziel['id'] ?>"><?= htmlspecialchars($ziel['kuerzel']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" style="padding:6px 12px; background:#444; color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:12px;">
                                    verschieben
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($zuweisungen)): ?>
                <tr><td colspan="7" style="padding:8px;" class="sub">Keine Einheiten hier zugewiesen.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
<?php endforeach; ?>

<script>
document.querySelectorAll('table.raum-tabelle').forEach(function (tabelle) {
    var tbody = tabelle.querySelector('tbody');
    var filterEingaben = tabelle.querySelectorAll('.tabellen-filter');

    function filternAnwenden() {
        var filter = {};
        filterEingaben.forEach(function (input) {
            var wert = input.value.trim().toLowerCase();
            if (wert !== '') { filter[input.dataset.index] = wert; }
        });

        Array.prototype.slice.call(tbody.querySelectorAll('tr.zuweisung-zeile')).forEach(function (zeile) {
            var sichtbar = true;
            for (var index in filter) {
                var text = zeile.children[index].textContent.toLowerCase();
                if (text.indexOf(filter[index]) === -1) {
                    sichtbar = false;
                    break;
                }
            }
            zeile.style.display = sichtbar ? '' : 'none';
        });
    }
    filterEingaben.forEach(function (input) {
        input.addEventListener('input', filternAnwenden);
    });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
