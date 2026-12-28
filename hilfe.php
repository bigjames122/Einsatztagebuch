<?php
require_once __DIR__ . '/includes/auth.php';
checkLogin();
require __DIR__ . '/includes/header.php';
?>

<h1 style="font-size:18px; margin-bottom:16px;">Hilfe</h1>

<div class="card-full">
    <h2>Übersicht</h2>
    <p><a href="#dashboard">Dashboard</a></p>
    <p><a href="#tagebuch">Tagebuch &amp; Tagebucheinträge</a></p>
    <p><a href="#aufgaben">Aufgaben</a></p>
    <p><a href="#einsaetze">Einsätze</a></p>
    <p><a href="#fahrzeuge">Fahrzeuge &amp; Einheiten</a></p>
    <p><a href="#personal">Personal-Bestand</a></p>
    <p><a href="#auswertungen">Auswertung Flags</a></p>
    <p><a href="#bericht">Einsatzbericht</a></p>
    <p><a href="#benutzer">Benutzer &amp; Rollen</a></p>
    <p><a href="#einstellungen">Einstellungen &amp; Einsatz-Zugriff</a></p>
</div>

<div class="card-full" id="dashboard">
    <h2>Dashboard</h2>
    <p>Deine Startseite nach dem Anmelden. Oben siehst du, je nach Rolle, entweder Zähler-Karten (aktive Einsätze, offene Aufgaben) oder – als normaler Benutzer – gleich deine eigenen offenen Aufgaben.</p>
    <p>In der Mitte kannst du direkt einen <strong>neuen Tagebucheintrag</strong> erfassen, ohne vorher auf einen bestimmten Einsatz wechseln zu müssen – dafür wählst du den Einsatz im Formular selbst aus. Gibt es nur einen aktiven Einsatz, ist er automatisch vorausgewählt.</p>
    <p>Darunter findest du die letzten Tagebucheinträge über alle für dich sichtbaren Einsätze. Diese Liste aktualisiert sich von selbst alle 20 Sekunden, ohne dass ein offenes Formular dabei verloren geht.</p>
</div>

<div class="card-full" id="tagebuch">
    <h2>Tagebuch &amp; Tagebucheinträge</h2>
    <p><strong>Von / An:</strong> Standardmäßig muss mindestens eines der beiden Felder ausgefüllt sein. Ein Admin kann unter „Einstellungen“ festlegen, dass beide Pflicht oder beide optional sind. Am Dashboard bleibt der zuletzt verwendete (bzw. zuletzt angelegte) Einsatz vorausgewählt.</p>
    <p><strong>Einen Eintrag anlegen:</strong> entweder direkt beim Einsatz (Tagebuch-Ansicht) oder über das Formular am Dashboard. Pflichtfelder sind Wann (taktische Uhrzeit), Von, An und der Text. Zusätzlich kannst du Flags setzen (z. B. "Presse", "Lage") und optional gleich eine Aufgabe daraus erzeugen.</p>
    <p><strong>Nachträglich ändern:</strong> Der Text eines Eintrags ist nach dem Speichern bewusst nicht mehr änderbar (Nachvollziehbarkeit). Nur die Flags lassen sich über das ✏️-Icon bzw. durch Anklicken der Zeile nachträglich anpassen.</p>
    <p><strong>Eintrag im falschen Einsatz:</strong> Sind mehrere Einsätze offen, lässt sich ein Eintrag über ↪️ in einen anderen verschieben (im Tagebuch neben dem Eintrag, sonst nach Anklicken der Zeile). Zeit, Von, An, Text, Ersteller, Flags und Aufgaben bleiben gleich. Der Eintrag steht im richtigen Einsatz an der Stelle, an die er nach seiner Zeit („Wann“) gehört, und bekommt einen Kommentar, wann, von wem und woher er verschoben wurde. Im bisherigen Einsatz bleibt unter derselben Nummer ein Verweis. Automatische Einträge (Von: ETB) lassen sich nicht verschieben.</p>
    <p><strong>Laufende Nummer:</strong> Die Nummer eines Eintrags richtet sich nach der Eingabereihenfolge, nicht nach der taktischen Uhrzeit – ein nachträglich mit früherer Zeit erfasster Eintrag verschiebt dadurch keine bestehenden Nummern.</p>
    <p><strong>Tagebucheinträge (Übersicht):</strong> zeigt alle Einträge einsatzübergreifend, mit Filtermöglichkeit je Spalte und nach Einsatz (aktiv/beendet/archiviert, je nach Berechtigung).</p>
</div>

<div class="card-full" id="aufgaben">
    <h2>Aufgaben</h2>
    <p><strong>Erstellen:</strong> Aufgaben entstehen entweder direkt beim Anlegen eines Tagebucheintrags ("Aufgabe generieren") oder nachträglich aus einem bestehenden Eintrag heraus (➡️-Icon, nur Admin/Chef des Stabes). Beides erzeugt automatisch einen dokumentierenden Tagebucheintrag, z. B. „Aufgabe #13: „Aufgabentext““ und darunter „aus Tagebucheintrag #14 „Originaleintrag““. Der Aufgabentext ist optional – ohne ihn übernimmt die Aufgabe den Text des Eintrags und der Tagebucheintrag wird einzeilig. Auch jeder weitere Eintrag zur Aufgabe wird ins Tagebuch geschrieben – „Aufgabe #13 in Bearbeitung“, „… abgebrochen“, „… wieder offen“, „… erledigt“ bzw. „Aufgabe #13 Notiz“, wenn sich der Status nicht ändert; ein eingegebener Text erscheint in Klammern als Kommentar. In allen Listen sind diese Einträge mit einem farbigen Etikett markiert: blau 📋 = neu/in Bearbeitung/wieder offen, blau ✎ = Notiz, grün ✔ = erledigt, grau ✖ = abgebrochen.</p>
    <p><strong>Bearbeiten:</strong> Auf der Aufgaben-Detailseite trägst du einen Verlaufskommentar ein und kannst den Status ändern. Setzt du den Status auf "erledigt" ohne eigenen Kommentar, wird automatisch ein Standardtext samt Tagebucheintrag erzeugt.</p>
    <p><strong>Ansichten:</strong> "Mir zugewiesen" zeigt Aufgaben deiner eigenen Sachgebiete, "Offene" alle noch offenen, "Alle" wirklich alle. Aufgaben mit hoher Priorität oder überfälliger Frist sind farblich hervorgehoben.</p>
</div>

<div class="card-full" id="einsaetze">
    <h2>Einsätze</h2>
    <p><strong>Anlegen:</strong> Name, Kürzel (wird beim Tippen des Namens automatisch mit Datum vorbefüllt), Ort (über Karte, Adresssuche oder Standort-Button setzbar) und Beginn sind Pflicht. Ein Klick auf die Karte trägt die Adresse automatisch ins Ortsfeld ein.</p>
    <p><strong>Status:</strong> aktiv → beendet → archiviert. Auf "beendet" setzen dürfen nur Admin/Chef des Stabes; dabei werden automatisch alle noch offenen Aufgaben des Einsatzes geschlossen und dokumentiert. Archivierte Einsätze bleiben in der Datenbank, sind aber nur mit Archiv-Berechtigung sichtbar.</p>
    <p><strong>Sperren:</strong> Admin/Chef des Stabes können einen einzelnen Einsatz sperren und gezielt Benutzer dafür freigeben – siehe Abschnitt "Einstellungen".</p>
</div>

<div class="card-full" id="fahrzeuge">
    <h2>Fahrzeuge &amp; Einheiten</h2>
    <p><strong>Einheit zuweisen:</strong> Einsatz und Einheit (bestehend wählen oder mit neuem Kürzel gleich anlegen) sowie Mannschaftsstand und Ausstattung für diesen Einsatz eintragen – wird jedes Mal neu erfasst, da sich Besatzung/Beladung ändern kann. Beim Zuweisen und beim Einrücken entsteht automatisch ein Tagebucheintrag.</p>
    <p><strong>Verschieben:</strong> Eine bereits zugewiesene Einheit lässt sich direkt zu einem anderen Einsatz oder Bereitstellungsraum umhängen, ohne sie zuerst einrücken zu müssen.</p>
    <p><strong>Bereitstellungsräume:</strong> dauerhafte, einsatzunabhängige Vorhalteorte – praktisch, wenn ein Fahrzeug eintrifft, aber noch keinem konkreten Einsatz zugeteilt ist. Von dort lässt sich jederzeit zu einem Einsatz weiterverschieben.</p>
    <p><strong>Einheiten verwalten:</strong> Unterpunkt im Menü für die Stammdaten der Einheiten – Ansehen für alle, Ändern nur für Admin.</p>
    <p><strong>Fahrzeugeigenschaften</strong> (im Menü unter „Einstellungen“, nur Admin und Chef des Stabes): die frei erweiterbaren Ausstattungsmerkmale (z. B. "ATS", "Wasser", "Starke Pumpe") anlegen, umbenennen, mit Einheit versehen, sortieren und löschen.</p>
</div>

<div class="card-full" id="personal">
    <h2>Personal-Bestand</h2>
    <p>Nur für Admin. Personen (bestehend auswählen oder mit Namen neu anlegen) einem Einsatz zuweisen, mit Status "eingetroffen"/"eingerückt" und Zeiterfassung. Jede Aktion erzeugt automatisch einen Tagebucheintrag mit Flag "Personal".</p>
</div>

<div class="card-full" id="auswertungen">
    <h2>Auswertung Flags</h2>
    <p>Zeigt alle Tagebucheinträge über sämtliche Einsätze, filterbar nach den gesetzten Flags. Mehrere Flags gleichzeitig ausgewählt zeigen alle Einträge, die <strong>mindestens eines</strong> davon haben. Export als CSV oder als druckoptimierte Ansicht (über den Browser-Druckdialog als PDF speicherbar).</p>
    <p><strong>Flags verwalten</strong> (im Menü unter „Einstellungen“, nur Admin): Flags anlegen, umbenennen, sortieren und deaktivieren. Deaktivierte Flags sind bei neuen Einträgen nicht mehr wählbar, bleiben aber bei bestehenden Einträgen und in der Auswertung erhalten. Löschen geht nur bei Flags, die noch nie verwendet wurden. Das Flag „Personal“ (⚙️ System) setzt das Programm automatisch – es kann umbenannt, aber nicht gelöscht werden.</p>
</div>

<div class="card-full" id="sachgebiete">
    <h2>Sachgebiete</h2>
    <p><strong>Sachgebiete</strong> (im Menü unter „Einstellungen“, nur Admin und Chef des Stabes): Kürzel und Bezeichnung der Sachgebiete anlegen und ändern, damit das Programm zur jeweiligen Organisation passt. Gelöscht werden können nur Sachgebiete, die keinem Benutzer und keiner Aufgabe zugeordnet sind. S1 bis S6 sind geschützt (Kürzel fest, nicht löschbar, Bezeichnung änderbar). Das Sachgebiet „BAZ“ schaltet den Infoscreen BAZ frei – gibt es dieses nicht, stehen diese Funktionen nicht zur Verfügung. Die Zuordnung zu Benutzern erfolgt unter „Benutzer &amp; Rollen“.</p>
</div>

<div class="card-full" id="bericht">
    <h2>Einsatzbericht</h2>
    <p>Über das 📄-Icon bei einem Einsatz aufrufbar. Zeigt alle Tagebucheinträge dieses einen Einsatzes chronologisch nach taktischer Uhrzeit (bewusst anders als die übrigen Listen, die nach Eingabereihenfolge sortieren), inklusive der jeweils ausgelösten Aufgaben direkt beim betreffenden Eintrag. Über den Browser-Druckdialog als PDF speicherbar.</p>
</div>

<div class="card-full" id="benutzer">
    <h2>Benutzer &amp; Rollen</h2>
    <p>Nur für Admin. Neue Benutzer anlegen, Sachgebiete und Rollen zuweisen, Passwort zurücksetzen, Benutzer (de)aktivieren. Die eigenen Zugangsdaten ändert jeder selbst über den eigenen Namen oben rechts ("Profil").</p>
</div>

<div class="card-full" id="einstellungen">
    <h2>Einstellungen &amp; Einsatz-Zugriff</h2>
    <p>Standardmäßig sieht und bearbeitet jeder Benutzer alle aktiven Einsätze. Für Ausnahmefälle (z. B. besonders sensible Einsätze) gibt es drei Stellschrauben, die sich ergänzen:</p>
    <p><strong>1. Einzelnen Einsatz sperren</strong> (in "Einsatz bearbeiten", nur Admin/Chef des Stabes): Danach haben nur noch Admin, Chef des Stabes und dort einzeln ausgewählte Benutzer Zugriff.</p>
    <p><strong>2. Globaler Einsatz-Zugriff</strong> (in der Benutzerverwaltung, je Benutzer): Dieser Benutzer sieht/bearbeitet dann immer alle Einsätze, auch gesperrte – unabhängig von einer einzelnen Zuweisung.</p>
    <p><strong>3. Globaler Master-Schalter</strong> ("Einstellungen" im Menü, nur Admin): Sperrt auf einen Schlag <strong>alle</strong> Einsätze gleichzeitig, so als wäre bei jedem einzeln der Schalter aktiviert worden.</p>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
