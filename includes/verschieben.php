<?php
// includes/verschieben.php
// Tagebucheintrag, der im falschen Einsatz steht, in einen anderen offenen Einsatz verschieben.
//
// Die laufende Nummer ergibt sich aus der Datensatz-ID (Eingabereihenfolge). Würde nur einsatz_id
// geändert, verschöben sich in beiden Einsätzen die Nummern aller späteren Einträge - und damit
// Verweise wie "aus Tagebucheintrag #14". Daher:
//   - Im Ziel entsteht ein neuer Datensatz (nächste freie Nummer) mit unveränderten Daten und Kommentarzeile.
//   - Der alte Datensatz behält seine Nummer und wird zum Verweis auf den neuen Ort.
//   - bezug_eintrag_id des neuen Datensatzes zeigt auf seinen zeitlichen Nachbarn im Ziel. So steht er in
//     den Listen (sonst Eingabereihenfolge) dort, wo er nach der Zeit "Wann" hingehört.

/**
 * SQL-Ausdruck für die Reihenfolge der Einträge: eigene ID, bei verschobenen die des zeitlichen Nachbarn.
 * Danach immer nach zeitstempel und id sortieren, damit ein verschobener richtig vor oder nach ihm steht.
 */
function eintragPositionSql(string $alias = 'te'): string {
    return "COALESCE({$alias}.bezug_eintrag_id, {$alias}.id)";
}

/** Ist das der Verweis, der nach dem Verschieben am alten Platz bleibt? */
function istVerschiebeVerweis(?string $inhalt): bool {
    return (bool) preg_match('/^Eintrag verschoben am \d{2}\.\d{2}\.\d{4} \d{2}:\d{2} durch .+: in den Einsatz „/u', (string) $inhalt);
}

/** Text eines Eintrags ohne die angehängten Verschiebe-Kommentare, z. B. als Aufgabentext. */
function eintragTextOhneKommentar(?string $inhalt): string {
    return trim((string) preg_replace('/(\r?\n' . VERSCHIEBE_KOMMENTAR_MUSTER . '[^\n]*)+$/u', '', (string) $inhalt));
}

/**
 * Offene Einsätze, in die ein Eintrag aus $vonEinsatzId verschoben werden darf (id, kuerzel, name).
 * Leer, wenn der Einsatz selbst nicht offen ist oder der Benutzer keinen weiteren offenen Einsatz sieht.
 */
function verschiebeZiele(PDO $pdo, int $vonEinsatzId): array {
    $einsatzIds = zugreifbareEinsatzIds();
    $offene = $pdo->query(
        "SELECT id, kuerzel, name FROM einsatz WHERE status = 'aktiv' AND ist_bereitstellungsraum = 0 ORDER BY kuerzel"
    )->fetchAll();
    if ($einsatzIds !== 'ALLE') {
        $offene = array_filter($offene, fn($e) => in_array((int) $e['id'], $einsatzIds, true));
    }
    if (!in_array($vonEinsatzId, array_map('intval', array_column($offene, 'id')), true)) {
        return [];
    }
    return array_values(array_filter($offene, fn($e) => (int) $e['id'] !== $vonEinsatzId));
}

/**
 * Warum sich ein Eintrag nicht verschieben lässt, oder null. Automatische Einträge (Von: ETB) gehören
 * zu einem Vorgang in ihrem Einsatz (z. B. Aufgabe, Einheit, Personal).
 */
function verschiebeHindernis(array $eintrag): ?string {
    if (istVerschiebeVerweis($eintrag['inhalt'])) {
        return 'Dieser Eintrag wurde bereits verschoben.';
    }
    if ($eintrag['von'] === 'ETB') {
        return 'Automatische Einträge (Von: ETB) können nicht verschoben werden, weil sie zu einem Vorgang in diesem Einsatz gehören.';
    }
    return null;
}

/** Soll bei diesem Eintrag das Symbol zum Verschieben erscheinen? Braucht einsatz_id, von, inhalt. */
function verschiebenMoeglich(PDO $pdo, array $eintrag): bool {
    static $zieleVorhanden = [];
    $einsatzId = (int) $eintrag['einsatz_id'];
    $zieleVorhanden[$einsatzId] ??= (bool) verschiebeZiele($pdo, $einsatzId);
    return $zieleVorhanden[$einsatzId] && verschiebeHindernis($eintrag) === null;
}

/** Stelle für einen Eintrag mit der Zeit $zeitstempel im Einsatz: Wert für bezug_eintrag_id (null = noch keine Einträge). */
function verschiebePosition(PDO $pdo, int $einsatzId, string $zeitstempel): ?int {
    $position = eintragPositionSql('te');
    // Nach dem zeitlich letzten Eintrag davor ...
    $stmt = $pdo->prepare(
        "SELECT {$position} FROM tagebucheintrag te WHERE te.einsatz_id = ? AND te.zeitstempel <= ?
         ORDER BY te.zeitstempel DESC, {$position} DESC, te.id DESC LIMIT 1"
    );
    $stmt->execute([$einsatzId, $zeitstempel]);
    $wert = $stmt->fetchColumn();
    if ($wert === false) {
        // ... oder, wenn alle später sind, vor dem ersten
        $stmt = $pdo->prepare("SELECT MIN({$position}) FROM tagebucheintrag te WHERE te.einsatz_id = ?");
        $stmt->execute([$einsatzId]);
        $wert = $stmt->fetchColumn();
    }
    return $wert ? (int) $wert : null;
}

/**
 * Verschiebt einen Eintrag samt Flags und daraus entstandenen Aufgaben in den Einsatz $zielId.
 * Liefert die ID des Eintrags im Ziel. Wirft InvalidArgumentException mit einer Meldung für den Benutzer.
 */
function eintragVerschieben(PDO $pdo, int $eintragId, int $zielId, int $benutzerId, string $benutzerName): int {
    $pdo->beginTransaction();
    try {
        // Sperren, damit ein doppeltes Absenden den Eintrag nicht zweimal anlegt
        $stmt = $pdo->prepare("SELECT * FROM tagebucheintrag WHERE id = ? FOR UPDATE");
        $stmt->execute([$eintragId]);
        $alt = $stmt->fetch();
        if (!$alt) {
            throw new InvalidArgumentException('Eintrag nicht gefunden.');
        }
        if (($hindernis = verschiebeHindernis($alt)) !== null) {
            throw new InvalidArgumentException($hindernis);
        }
        $vonId = (int) $alt['einsatz_id'];
        $ziel = array_column(verschiebeZiele($pdo, $vonId), null, 'id')[$zielId] ?? null;
        if ($ziel === null) {
            throw new InvalidArgumentException('Bitte einen anderen offenen Einsatz auswählen.');
        }
        $stmt = $pdo->prepare("SELECT kuerzel FROM einsatz WHERE id = ?");
        $stmt->execute([$vonId]);
        $vonKuerzel = (string) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT id, status FROM aufgabe WHERE ursprung_eintrag_id = ? ORDER BY id");
        $stmt->execute([$eintragId]);
        $aufgaben = $stmt->fetchAll();
        $samt = $aufgaben
            ? ' (samt Aufgabe ' . implode(', ', array_map(fn($a) => '#' . $a['id'], $aufgaben)) . ')'
            : '';

        $wannWer = 'am ' . formatDatumZeit((string) $pdo->query("SELECT NOW()")->fetchColumn()) . ' durch ' . $benutzerName;
        $alteNummer = laufendeNummerTagebucheintrag($pdo, $vonId, (string) $alt['zeitstempel'], $eintragId);

        $pdo->prepare(
            "INSERT INTO tagebucheintrag (einsatz_id, zeitstempel, ersteller_id, von, an, inhalt, bezug_eintrag_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $zielId, $alt['zeitstempel'], $alt['ersteller_id'], $alt['von'], $alt['an'],
            $alt['inhalt'] . "\nVerschoben {$wannWer}: aus Einsatz „{$vonKuerzel}“, dort Nr. {$alteNummer}{$samt}",
            verschiebePosition($pdo, $zielId, (string) $alt['zeitstempel']),
        ]);
        $neuId = (int) $pdo->lastInsertId();
        $neueNummer = laufendeNummerTagebucheintrag($pdo, $zielId, (string) $alt['zeitstempel'], $neuId);

        $pdo->prepare("UPDATE tagebucheintrag_flag SET tagebucheintrag_id = ? WHERE tagebucheintrag_id = ?")
            ->execute([$neuId, $eintragId]);

        $pdo->prepare("UPDATE aufgabe SET einsatz_id = ?, ursprung_eintrag_id = ? WHERE ursprung_eintrag_id = ?")
            ->execute([$zielId, $neuId, $eintragId]);
        foreach ($aufgaben as $a) {
            $pdo->prepare(
                "INSERT INTO aufgabe_statusverlauf (aufgabe_id, status, zeitstempel, kommentar, geaendert_von)
                 VALUES (?, ?, NOW(), ?, ?)"
            )->execute([
                $a['id'], $a['status'],
                "Mit dem Tagebucheintrag verschoben: von Einsatz „{$vonKuerzel}“ nach „{$ziel['kuerzel']}“.", $benutzerId,
            ]);
        }

        $pdo->prepare("UPDATE tagebucheintrag SET inhalt = ? WHERE id = ?")->execute([
            "Eintrag verschoben {$wannWer}: in den Einsatz „{$ziel['kuerzel']}“, dort Nr. {$neueNummer}{$samt}", $eintragId,
        ]);

        $pdo->commit();
        return $neuId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
