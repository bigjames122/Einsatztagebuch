<?php
// includes/flags.php
// Zugriff auf die erweiterbaren Tagebuch-Flags (Tabelle tagebuch_flag).
// Funktioniert auch vor dem Setup-Lauf, der die Spalten aktiv/reihenfolge/systemschluessel ergänzt.

/** Gibt es die erweiterten Spalten (aktiv, reihenfolge, systemschluessel) schon? */
function flagsErweitert(PDO $pdo): bool {
    static $erweitert = null;
    if ($erweitert === null) {
        $erweitert = (bool) $pdo->query("SHOW COLUMNS FROM tagebuch_flag LIKE 'systemschluessel'")->fetch();
    }
    return $erweitert;
}

/**
 * Lädt Flags sortiert nach Reihenfolge und Name.
 * $nurAktive: nur aktive Flags (für die Auswahl bei neuen Einträgen).
 * $immerDabeiIds: diese Flags trotzdem mitliefern (z. B. bereits zugewiesene, inzwischen deaktivierte).
 * Jedes Flag hat die Schlüssel id, name, aktiv (bool), systemschluessel.
 */
function ladeFlags(PDO $pdo, bool $nurAktive = true, array $immerDabeiIds = []): array {
    if (!flagsErweitert($pdo)) {
        $flags = $pdo->query("SELECT id, name FROM tagebuch_flag ORDER BY name")->fetchAll();
        foreach ($flags as &$f) {
            $f['aktiv'] = true;
            $f['systemschluessel'] = null;
        }
        return $flags;
    }

    $sql = "SELECT id, name, aktiv, systemschluessel, reihenfolge FROM tagebuch_flag";
    $params = [];
    if ($nurAktive) {
        $sql .= " WHERE aktiv = 1";
        $immerDabeiIds = array_values(array_unique(array_map('intval', $immerDabeiIds)));
        if ($immerDabeiIds) {
            $sql .= " OR id IN (" . implode(',', array_fill(0, count($immerDabeiIds), '?')) . ")";
            $params = $immerDabeiIds;
        }
    }
    $sql .= " ORDER BY reihenfolge, name";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $flags = $stmt->fetchAll();
    foreach ($flags as &$f) {
        $f['aktiv'] = (bool) $f['aktiv'];
    }
    return $flags;
}

/**
 * ID eines vom Programm verwendeten System-Flags (z. B. 'personal'), unabhängig davon,
 * wie der Admin es benannt hat. Vor dem Setup-Lauf Rückfall auf den ursprünglichen Namen.
 */
function systemFlagId(PDO $pdo, string $schluessel, string $urspruenglicherName): ?int {
    if (flagsErweitert($pdo)) {
        $stmt = $pdo->prepare("SELECT id FROM tagebuch_flag WHERE systemschluessel = ?");
        $stmt->execute([$schluessel]);
    } else {
        $stmt = $pdo->prepare("SELECT id FROM tagebuch_flag WHERE name = ?");
        $stmt->execute([$urspruenglicherName]);
    }
    $id = $stmt->fetchColumn();
    return $id !== false ? (int) $id : null;
}
