<?php
// includes/auth.php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/format.php';
require_once __DIR__ . '/flags.php';
require_once __DIR__ . '/aufgaben.php';
require_once __DIR__ . '/fahrzeuge.php';
require_once __DIR__ . '/verschieben.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Leitet zur Login-Seite um, wenn kein Benutzer eingeloggt ist. */
function checkLogin(): void {
    if (empty($_SESSION['benutzer_id'])) {
        header('Location: index.php');
        exit;
    }
}

/** Prüft Login und meldet den Benutzer per E-Mail/Benutzername + Passwort an. */
function login(string $benutzername, string $passwort): bool {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        "SELECT b.id, b.passwort_hash, b.aktiv, b.person_id, p.name
         FROM benutzer b
         LEFT JOIN person p ON p.id = b.person_id
         WHERE b.benutzername = ?"
    );
    $stmt->execute([$benutzername]);
    $benutzer = $stmt->fetch();

    if (!$benutzer || !$benutzer['aktiv']) {
        return false;
    }
    if (!password_verify($passwort, $benutzer['passwort_hash'])) {
        return false;
    }

    $_SESSION['benutzer_id']   = $benutzer['id'];
    $_SESSION['benutzername']  = $benutzername;
    $_SESSION['person_id']     = $benutzer['person_id'];
    $_SESSION['name']          = $benutzer['name'] ?: $benutzername;
    $_SESSION['rollen']        = ladeRollen($benutzer['id']);
    // PDO liefert BOOLEAN-Spalten aus MySQL als "1"/"0" (String), nicht als
    // echtes true/false - daher hier mit boolval() vergleichen statt strikt.
    $_SESSION['globaler_zugriff'] = in_array(true, array_map('boolval', array_column($_SESSION['rollen'], 'globaler_zugriff')), true);
    $_SESSION['zugriff_archiv']   = in_array(true, array_map('boolval', array_column($_SESSION['rollen'], 'zugriff_archiv')), true);

    $stmtSg = $pdo->prepare(
        "SELECT sf.kuerzel FROM person_stabsfunktion ps
         JOIN stabsfunktion sf ON sf.id = ps.stabsfunktion_id
         WHERE ps.person_id = ?
         ORDER BY sf.kuerzel"
    );
    $stmtSg->execute([$benutzer['person_id']]);
    $_SESSION['sachgebiete'] = array_column($stmtSg->fetchAll(), 'kuerzel');

    $pdo->prepare("UPDATE benutzer SET letzter_login = NOW() WHERE id = ?")
        ->execute([$benutzer['id']]);

    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $pdo->prepare(
        "INSERT INTO login_log (benutzer_id, benutzername, zeitpunkt, ip_adresse, user_agent)
         VALUES (?, ?, NOW(), ?, ?)"
    )->execute([$benutzer['id'], $benutzername, $ip, $userAgent]);

    return true;
}

/**
 * Liefert aus einem User-Agent-String eine grob vereinfachte, lesbare
 * Einordnung "Browser (Handy/Gerät)" - kein vollständiger UA-Parser, aber
 * für ein Anmeldeprotokoll ausreichend. Der volle User-Agent bleibt ohnehin
 * gespeichert und kann bei Bedarf eingesehen werden.
 */
function browserGeraetAusUserAgent(?string $userAgent): string {
    if (!$userAgent) {
        return 'Unbekannt';
    }
    $istHandy = (bool) preg_match('/Mobile|Android|iPhone/i', $userAgent);

    if (stripos($userAgent, 'Edg') !== false) {
        $browser = 'Edge';
    } elseif (stripos($userAgent, 'Chrome') !== false) {
        $browser = 'Chrome';
    } elseif (stripos($userAgent, 'Firefox') !== false) {
        $browser = 'Firefox';
    } elseif (stripos($userAgent, 'Safari') !== false) {
        $browser = 'Safari';
    } else {
        $browser = 'Unbekannt';
    }

    return $browser . ' (' . ($istHandy ? 'Handy' : 'Gerät') . ')';
}

/** Lädt alle Rollen eines Benutzers. */
function ladeRollen(int $benutzerId): array {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        "SELECT r.name, r.globaler_zugriff, r.zugriff_archiv
         FROM rolle r
         JOIN benutzer_rolle br ON br.rolle_id = r.id
         WHERE br.benutzer_id = ?"
    );
    $stmt->execute([$benutzerId]);
    return $stmt->fetchAll();
}

/**
 * Liest eine globale Einstellung aus der einstellung-Tabelle, oder den
 * Standardwert, falls noch keine Zeile dafür existiert.
 */
function holeEinstellung(PDO $pdo, string $schluessel, string $standardwert = ''): string {
    $stmt = $pdo->prepare("SELECT wert FROM einstellung WHERE schluessel = ?");
    $stmt->execute([$schluessel]);
    $wert = $stmt->fetchColumn();
    return $wert !== false ? $wert : $standardwert;
}

/** Schreibt/überschreibt eine globale Einstellung. */
function setzeEinstellung(PDO $pdo, string $schluessel, string $wert, ?int $benutzerId): void {
    $pdo->prepare(
        "INSERT INTO einstellung (schluessel, wert, geaendert_am, geaendert_von)
         VALUES (?, ?, NOW(), ?)
         ON DUPLICATE KEY UPDATE wert = VALUES(wert), geaendert_am = NOW(), geaendert_von = VALUES(geaendert_von)"
    )->execute([$schluessel, $wert, $benutzerId]);
}

/**
 * Pflicht für "Von" und "An" bei Tagebucheinträgen (Einstellung "von_an_pflicht"):
 * 'eines' (Standard) = mindestens eines der beiden, 'beide' = beide, 'keine' = beide optional.
 */
const VON_AN_PFLICHT_OPTIONEN = [
    'eines' => 'Mindestens eines von beiden (Von oder An)',
    'beide' => 'Von und An sind Pflicht',
    'keine' => 'Von und An sind optional',
];

function vonAnPflicht(PDO $pdo): string {
    $wert = holeEinstellung($pdo, 'von_an_pflicht', 'eines');
    return array_key_exists($wert, VON_AN_PFLICHT_OPTIONEN) ? $wert : 'eines';
}

/** Fehlermeldung, wenn Von/An die eingestellte Pflicht nicht erfüllen, sonst null. */
function vonAnFehler(PDO $pdo, string $von, string $an): ?string {
    $pflicht = vonAnPflicht($pdo);
    if ($pflicht === 'beide' && ($von === '' || $an === '')) {
        return 'Bitte „Von“ und „An“ angeben.';
    }
    if ($pflicht === 'eines' && $von === '' && $an === '') {
        return 'Bitte mindestens „Von“ oder „An“ angeben.';
    }
    return null;
}

/** Beschriftungs-Zusatz für die Von/An-Felder im Formular, z. B. " (Von oder An)". */
function vonAnHinweis(PDO $pdo): string {
    switch (vonAnPflicht($pdo)) {
        case 'beide': return '';
        case 'keine': return ' (optional)';
        default:      return ' (mind. Von oder An)';
    }
}

/**
 * Prüft, ob eine IP-Adresse in einer Liste vorkommt. Die Liste enthält einzelne
 * Adressen (IPv4 oder IPv6) oder IPv4-Bereiche in CIDR-Schreibweise
 * (z. B. 203.0.113.0/24), getrennt durch Komma, Leerzeichen oder Zeilenumbruch.
 */
function ipInListe(string $ip, string $liste): bool {
    $ipBin = @inet_pton($ip);
    if ($ipBin === false) {
        return false;
    }
    foreach (preg_split('/[\s,;]+/', $liste, -1, PREG_SPLIT_NO_EMPTY) as $eintrag) {
        if (strpos($eintrag, '/') === false) {
            if (@inet_pton($eintrag) === $ipBin) {
                return true;
            }
            continue;
        }
        [$netz, $maske] = explode('/', $eintrag, 2);
        $netzLong = ip2long($netz);
        $ipLong = ip2long($ip);
        $maske = (int) $maske;
        if ($netzLong === false || $ipLong === false || $maske < 0 || $maske > 32) {
            continue;
        }
        $maskeBits = $maske === 0 ? 0 : (~0 << (32 - $maske)) & 0xFFFFFFFF;
        if (($ipLong & $maskeBits) === ($netzLong & $maskeBits)) {
            return true;
        }
    }
    return false;
}

/**
 * Darf der aktuelle Aufrufer Infoscreens ohne Anmeldung sehen?
 * Maßgeblich ist ausschließlich REMOTE_ADDR (Header wie X-Forwarded-For sind fälschbar).
 */
function infoscreenOhneLoginErlaubt(PDO $pdo): bool {
    $liste = holeEinstellung($pdo, 'infoscreen_freigabe_ips', '');
    return $liste !== '' && ipInListe($_SERVER['REMOTE_ADDR'] ?? '', $liste);
}

/**
 * Einsätze, die ein Infoscreen ohne Anmeldung zeigen darf: wie bei einem normalen
 * Benutzer ohne Einzelzuweisung - keine gesperrten, keine archivierten Einsätze,
 * und gar keine, wenn der Master-Schalter "alle_einsaetze_gesperrt" aktiv ist.
 */
function infoscreenEinsatzIdsOhneLogin(PDO $pdo): array {
    if (holeEinstellung($pdo, 'alle_einsaetze_gesperrt', '0') === '1') {
        return [];
    }
    $stmt = $pdo->query("SELECT id FROM einsatz WHERE gesperrt = 0 AND status <> 'archiviert'");
    return array_map('intval', array_column($stmt->fetchAll(), 'id'));
}

/**
 * Liefert die IDs der Einsätze, auf die der aktuelle Benutzer Zugriff hat
 * (ohne Archiv), oder 'ALLE' als Sonderwert, wenn keine Einschränkung gilt.
 *
 * Zugriffsebenen (jede für sich ausreichend):
 *  1. Admin/Chef des Stabes (Rolle mit globaler_zugriff)      -> immer alles
 *  2. Benutzer mit globaler_einsatzzugriff                    -> immer alles
 *  3. Normale Benutzer: alle NICHT gesperrten Einsätze, plus
 *     die Einsätze, denen sie über einsatz_zuweisung einzeln
 *     zugewiesen wurden (auch wenn gesperrt)
 *
 * Der globale Master-Schalter "alle_einsaetze_gesperrt" wirkt dabei wie ein
 * gesperrt=1 auf jedem einzelnen Einsatz gleichzeitig.
 */
function zugreifbareEinsatzIds(): array|string {
    if (!empty($_SESSION['globaler_zugriff'])) {
        return 'ALLE';
    }

    $pdo = getDB();

    $stmt = $pdo->prepare("SELECT globaler_einsatzzugriff FROM benutzer WHERE id = ?");
    $stmt->execute([$_SESSION['benutzer_id']]);
    if ((bool) $stmt->fetchColumn()) {
        return 'ALLE';
    }

    $stmtZ = $pdo->prepare("SELECT einsatz_id FROM einsatz_zuweisung WHERE benutzer_id = ?");
    $stmtZ->execute([$_SESSION['benutzer_id']]);
    $zugewiesenIds = array_map('intval', array_column($stmtZ->fetchAll(), 'einsatz_id'));

    $alleGesperrt = holeEinstellung($pdo, 'alle_einsaetze_gesperrt', '0') === '1';

    if ($alleGesperrt) {
        // Master-Schalter aktiv: nur einzeln zugewiesene Einsätze sichtbar.
        return $zugewiesenIds;
    }

    $sql = "SELECT id FROM einsatz WHERE gesperrt = 0";
    $params = [];
    if (!empty($zugewiesenIds)) {
        $ph = implode(',', array_fill(0, count($zugewiesenIds), '?'));
        $sql .= " OR id IN ($ph)";
        $params = $zugewiesenIds;
    }
    $stmt2 = $pdo->prepare($sql);
    $stmt2->execute($params);
    return array_map('intval', array_column($stmt2->fetchAll(), 'id'));
}

/** Prüft, ob der aktuelle Benutzer eine bestimmte Rolle hat. */
function hatRolle(string $name): bool {
    foreach ($_SESSION['rollen'] ?? [] as $r) {
        if ($r['name'] === $name) {
            return true;
        }
    }
    return false;
}

/** Prüft, ob der aktuelle Benutzer die Rolle "Admin" hat. */
function isAdmin(): bool {
    return hatRolle('Admin');
}

/** Wer darf die Fahrzeugeigenschaften (Ausstattungsmerkmale) pflegen: Admin und Chef des Stabes. */
function darfFahrzeugeigenschaftenVerwalten(): bool {
    return isAdmin() || hatRolle('Chef des Stabes');
}

/** Wer darf die Sachgebiete (Stabsfunktionen) pflegen: ausschließlich Admin und Chef des Stabes. */
function darfSachgebieteVerwalten(): bool {
    return isAdmin() || hatRolle('Chef des Stabes');
}

/**
 * Gibt es ein Sachgebiet "BAZ"? Nur dann stehen die BAZ-Funktionen (Infoscreen BAZ,
 * Freigabe ohne Anmeldung) zur Verfügung - die Behördenversion hat dieses Sachgebiet nicht.
 */
function sachgebietBazVorhanden(PDO $pdo): bool {
    static $vorhanden = null;
    if ($vorhanden === null) {
        $stmt = $pdo->prepare("SELECT 1 FROM stabsfunktion WHERE kuerzel = 'BAZ'");
        $stmt->execute();
        $vorhanden = (bool) $stmt->fetchColumn();
    }
    return $vorhanden;
}

/** Wer darf nachträglich aus einem bestehenden Tagebucheintrag eine Aufgabe erstellen. */
function darfAufgabeNachtraeglichErstellen(): bool {
    return isAdmin() || hatRolle('Chef des Stabes');
}

/** Wer darf Einsätze exportieren/importieren (Datenübergabe zwischen Servern): Admin und Chef des Stabes. */
function darfDatenuebergabe(): bool {
    return isAdmin() || hatRolle('Chef des Stabes');
}

/**
 * Liefert die pro Einsatz laufende Nummer eines Tagebucheintrags (ältester = 1),
 * exakt dieselbe Zählung wie die "Nr."-Spalte in tagebuch.php/tagebucheintraege.php.
 * Braucht den Zeitstempel des Eintrags, um dieselbe Sortierung (zeitstempel, id) anzuwenden.
 */
/**
 * Liefert die pro Einsatz laufende Nummer eines Tagebucheintrags (zuerst
 * eingegeben = 1). Basiert bewusst auf der Eingabereihenfolge (ID), nicht auf
 * der taktischen Uhrzeit - so verschiebt ein nachträglich mit früherer
 * taktischer Zeit eingetragener Eintrag nicht die Nummerierung der bereits
 * bestehenden Einträge. Nach taktischer Uhrzeit lässt sich weiterhin über die
 * Spaltenüberschrift sortieren, das ändert nur die Anzeige-Reihenfolge.
 */
function laufendeNummerTagebucheintrag(PDO $pdo, int $einsatzId, string $zeitstempel, int $eintragId): int {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS n FROM tagebucheintrag WHERE einsatz_id = ? AND id <= ?"
    );
    $stmt->execute([$einsatzId, $eintragId]);
    return (int) $stmt->fetch()['n'];
}

/** Login + Admin-Rechte erzwingen, sonst 403. */
function requireAdmin(): void {
    checkLogin();
    if (!isAdmin()) {
        http_response_code(403);
        die('Kein Zugriff – diese Seite ist nur für Administratoren.');
    }
}

function logout(): void {
    $_SESSION = [];
    session_destroy();
}
