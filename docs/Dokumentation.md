# Einsatztagebuch – Projektdokumentation

*Stand: September 2026 – Grundlage für die weitere Ausarbeitung*

## 1. Zweck und Einordnung

Das Einsatztagebuch ist eine webbasierte Anwendung zur elektronischen Führung des Einsatztagebuchs (ETB) für Feuerwehr-/BOS-Einsätze nach dem SKKM-Stabsschema (Sachgebiete S1–S6). Sie ersetzt das Papierformular "Einsatztagebuch" des Niederösterreichischen Landesfeuerwehrverbands durch eine digitale, mehrbenutzerfähige Lösung mit Aufgabenverfolgung, Fahrzeug-/Personalübersicht und automatischer Dokumentation.

Kerngedanke: Jede relevante Aktion im System (eine Aufgabe wird erstellt oder erledigt, ein Fahrzeug trifft ein, ein Einsatz wird beendet) erzeugt automatisch einen nachvollziehbaren Tagebucheintrag – das Tagebuch bleibt damit lückenlos, ohne dass Anwender das manuell nachtragen müssen.

## 2. Technischer Stack

| Bereich | Technologie |
|---|---|
| Sprache/Backend | PHP, prozedural, kein Framework |
| Datenbank | MySQL (world4you Shared Hosting) |
| Zugriff auf DB | PDO mit Prepared Statements |
| Frontend | Eigenes CSS (`assets/style.css`), serverseitig gerendertes HTML, punktuell Vanilla-JavaScript |
| Karten/Geocoding | Leaflet.js, OpenStreetMap/Nominatim |
| Installation | `setup.php` – idempotentes Schema-Skript (Tabellen anlegen *und* nachträglich migrieren) |

Es gibt kein Build-System und keine Abhängigkeitsverwaltung – alle Dateien werden 1:1 per (Web-)FTP auf den Server hochgeladen.

## 3. Grundkonzepte

**SKKM-Stabsschema:** Die Organisation eines Einsatzes folgt den sechs Sachgebieten, ergänzt um Verbindungsoffizier, Bereichsalarmzentrale und Meldesammelstelle:

- S1 – Personal
- S2 – Lage
- S3 – Einsatz
- S4 – Versorgung
- S5 – Öffentlichkeitsarbeit
- S6 – Kommunikation
- VO – Verbindungsoffizier
- BAZ – Bereichsalarmzentrale
- MSSt – Meldesammelstelle

**Personen vs. Benutzer:** `person` sind reale Menschen (mit oder ohne Systemzugang), `benutzer` sind Login-Konten, die optional mit einer `person` verknüpft sind. Das erlaubt es, z. B. Personal in der Bestandsaufnahme zu erfassen, ohne dass diese Person einen eigenen Zugang braucht.

**Rollen:** Admin (globaler Zugriff + Archivzugriff), Chef des Stabes (CdS – zugewiesene Einsätze), Benutzer (Standardrolle). Rollen steuern, was sichtbar/bearbeitbar ist (siehe Abschnitt 5).

**ETB als Absender:** Automatisch vom System erzeugte Tagebucheinträge (z. B. bei Aufgaben-Erledigung, Fahrzeug-/Personal-Bewegungen) tragen einheitlich `Von: ETB`, um sie optisch von manuell durch eine Person verfassten Einträgen (`Von: <Name/Kürzel>`) zu unterscheiden.

## 4. Datenmodell (Kerntabellen)

```
person ──< person_stabsfunktion >── stabsfunktion
  │
  └──1:1── benutzer ──< benutzer_rolle >── rolle

einsatz ──< einsatz_zuweisung >── benutzer        (aktuell deaktiviert, siehe 8.1)
  │
  ├──< tagebucheintrag ──< tagebucheintrag_flag >── tagebuch_flag
  │
  ├──< aufgabe ──< aufgabe_statusverlauf
  │      (aufgabe.ursprung_eintrag_id → tagebucheintrag.id)
  │
  ├──< einsatz_fahrzeug >── fahrzeug_einheit
  │      └──< einsatz_fahrzeug_eigenschaft_wert >── fahrzeug_eigenschaft_definition
  │
  └──< einsatz_person >── person
```

**`einsatz`** ist die zentrale Tabelle. Ein Sonderfall: Zeilen mit `ist_bereitstellungsraum = 1` sind keine echten Einsätze, sondern dauerhafte "Fahrzeug-Vorhalteorte" (siehe 6.6) – technisch ein normaler Einsatz-Datensatz, aber aus allen Einsatz-Listen/-Auswahllisten der übrigen Module ausgefiltert.

**`tagebucheintrag`**: `zeitstempel` ist die *taktische* Uhrzeit (vom Anwender frei wählbar, z. B. für Nachträge), nicht der technische Erstellungszeitpunkt. Die pro Einsatz laufende Nummer eines Eintrags wird **nicht gespeichert**, sondern aus der Datensatz-ID abgeleitet (Eingabereihenfolge, siehe 7.2).

**`aufgabe`**: `ursprung_eintrag_id` verweist auf den Tagebucheintrag, aus dem die Aufgabe entstanden ist. `aufgabe_statusverlauf` protokolliert jede Statusänderung mit Kommentar; `geaendert_von` ist die **Benutzer-ID** (Fremdschlüssel auf `benutzer`, ältere Installationen werden von `setup.php` umgestellt).

**`einsatz_fahrzeug`** / **`einsatz_person`**: Zuweisungstabellen mit Zeiterfassung (`angerueckt_am`/`abgerueckt_am`, Statuswerte intern weiterhin `angerueckt`/`abgerueckt` – die Anzeige nennt sich "eingetroffen"/"eingerückt"). Mannschaftsstand und Ausstattung werden **pro Zuweisung** neu erfasst, nicht fix am Fahrzeugtyp gespeichert, weil sich Besatzung und Beladung von Einsatz zu Einsatz unterscheiden.

**`fahrzeug_eigenschaft_definition`** / **`*_wert`**: Frei erweiterbares Eigenschaften-System (Entity-Attribute-Value). Neue Ausstattungsmerkmale (z. B. "Schaummittel") lassen sich ohne Schemaänderung ergänzen, mit Typ "Zahl" oder "Ja/Nein" und eigener Sortierreihenfolge. Zahl-Eigenschaften haben optional eine Einheit (`einheit`, z. B. "L" für Wasser/Schaum, "Träger" für ATS), die bei Eingabe, Liste und Summenzeile angezeigt wird. In der Summenzeile werden bei Zahl-Eigenschaften die Werte addiert, bei Ja/Nein-Eigenschaften die Einheiten gezählt.

## 5. Zugriffsrechte

| Rolle | Sichtbare Einsätze | Archiv | Aufgabe nachträglich erstellen | Admin-Bereiche |
|---|---|---|---|---|
| Admin | alle | ja | ja | ja |
| Chef des Stabes | zugewiesene* | nein | ja | nein |
| Benutzer | zugewiesene* | nein | nein | nein |

*\* Die Einschränkung auf zugewiesene Einsätze ist aktuell **bewusst deaktiviert** (siehe 8.1) – alle Rollen sehen derzeit alle aktiven Einsätze.*

Zusätzlich admin-only: Benutzerverwaltung, Fahrzeug-/Einheiten-Stammdaten anlegen/bearbeiten, Bereitstellungsräume löschen, Einsatz auf "beendet" setzen, Personal-Bestand. Nur Admin und Chef des Stabes (Ansehen und Ändern): Fahrzeugeigenschaften.

## 6. Module im Überblick

### 6.1 Anmeldung & Benutzerverwaltung
`index.php` (Login), `profil.php` (eigenes Profil/Passwort), `benutzer.php` + `benutzer_bearbeiten.php` (Admin: Benutzer, Rollen, Sachgebiete verwalten). Sachgebiete werden beim Login in die Session geladen und im Header neben dem Namen angezeigt.

### 6.2 Dashboard (`dashboard.php`)
Rollenspezifisch:
- Admin/CdS: Zähler-Karten (aktive Einsätze, offene Aufgaben mit Liste der letzten Aufgaben inkl. Alter in Stunden)
- Alle Benutzer: Formular "Neuer Tagebucheintrag" (mit Einsatzauswahl, da hier kein Einsatz aus der URL feststeht) und darunter die letzten Tagebucheinträge
- Normale Benutzer sehen zusätzlich "Meine offenen Aufgaben" (gefiltert auf eigene Sachgebiete)

Tabellen mit Aufgaben-Bezug aktualisieren sich automatisch alle 20 Sekunden per AJAX (nur die Tabellenzeilen, offene Formulare bleiben unberührt).

Unter dem Menüpunkt Dashboard gibt es Infoscreens für große Bildschirme (Vollbild, Neuladen alle 20 Sekunden): Tagebuch, offene Aufgaben und offene Aufgaben BAZ. Der BAZ-Infoscreen ist `infoscreen_aufgaben.php?sachgebiet=BAZ`; über den Parameter `sachgebiet` lässt sich der Aufgaben-Infoscreen auf jedes Sachgebiets-Kürzel filtern.

Ausschließlich der BAZ-Infoscreen (`infoscreen_aufgaben.php?sachgebiet=BAZ`) kann ohne Anmeldung direkt aufgerufen werden – alle anderen Ansichten, auch der allgemeine Aufgaben-Infoscreen, verlangen die Anmeldung. Voraussetzung ist, dass die IP-Adresse des Aufrufers unter Einstellungen → „Infoscreen ohne Anmeldung“ freigegeben ist (Einstellung `infoscreen_freigabe_ips`; einzelne IPv4/IPv6-Adressen oder IPv4-CIDR /8–/32). Geprüft wird nur `REMOTE_ADDR`, also die Adresse, die der Server vom Aufrufer sieht: Steht der Server im selben internen Netz, ist das die interne IP des Infoscreen-PCs (z. B. 192.168.1.50, im Router fest reservieren); bei einem Server im Internet nur die öffentliche Adresse des ganzen Anschlusses. Ohne Anmeldung zeigt er nur nicht gesperrte, nicht archivierte Einsätze und nichts, solange „Alle Einsätze sperren“ aktiv ist.

### 6.3 Einsätze (`einsaetze.php`, `einsatz_bearbeiten.php`)
Anlegen/Bearbeiten mit Leaflet-Karte: Adresssuche, Klick auf Karte oder Marker-Verschieben setzt Koordinaten *und* schreibt die Adresse per Rückwärts-Geocoding zurück ins Ortsfeld. Kürzel wird beim Tippen des Namens live vorbelegt (`JJJJMMDD-Name`). Status aktiv/beendet/archiviert; das Setzen auf "beendet" ist Admin/CdS vorbehalten und schließt automatisch alle offenen Aufgaben des Einsatzes (mit Tagebuch-Dokumentation und Statusverlauf-Eintrag).

### 6.4 Tagebuch (`tagebuch.php`, `eintrag_bearbeiten.php`, `tagebucheintraege.php`)
`tagebuch.php` zeigt/erfasst Einträge zu einem konkreten Einsatz. Ein Pfeil in der ersten Spalte klappt (wie im Dashboard) die aus dem Eintrag erzeugten Aufgaben auf; aufgeklappte Einträge bleiben bei der automatischen Aktualisierung offen. Erfasst werden (Wann, Von, An, Text, Flags, optional direkte Aufgabengenerierung – nur für Admin und Chef des Stabes, serverseitig geprüft). `tagebucheintraege.php` ist die einsatzübergreifende Übersicht mit Sortierung, Spaltenfiltern und Flag-Filterung. Einträge selbst sind nach dem Erfassen inhaltlich nicht mehr änderbar – nur die Flags lassen sich über `eintrag_bearbeiten.php` nachträglich anpassen.

**Eintrag verschieben** (`eintragVerschieben()` in `includes/verschieben.php`, Formular in `eintrag_verschieben.php`, Symbol ↪️ über `verschiebenMoeglich()`): nur wenn der Einsatz offen ist und der Benutzer mindestens einen weiteren offenen Einsatz sieht; erlaubt für alle mit Zugriff auf beide Einsätze. Weil die laufende Nummer aus der ID entsteht (7.2), wird nicht `einsatz_id` geändert: Im Ziel entsteht ein neuer Datensatz mit denselben Daten und einer Kommentarzeile „Verschoben am … durch …: aus Einsatz …, dort Nr. …“, der alte behält seine Nummer und wird zum Verweis „Eintrag verschoben am …“. So bleiben alle bestehenden Nummern (auch Verweise in Aufgabentexten) gültig. Flags und Aufgaben (auch deren `einsatz_id`, mit Vermerk im Statusverlauf) wandern mit. `bezug_eintrag_id` zeigt auf den zeitlichen Nachbarn im Zieleinsatz und bestimmt die Stelle in den Listen nach der Zeit „Wann“ (`verschiebePosition()`, `eintragPositionSql()`); die Nummer im Ziel ist die nächste freie und steht daher außer der Reihe. Automatische Einträge (`Von: ETB`) sind ausgenommen. `eintragTextOhneKommentar()` liefert den Text für Aufgaben ohne den Kommentar.

**Von / An** (Einstellung `von_an_pflicht`, `vonAnFehler()` in `includes/auth.php`): Standard „mindestens eines“, wahlweise „beide Pflicht“ oder „keine Pflicht“. **Einsatz-Vorbelegung** am Dashboard: Formularwert nach Fehler > zuletzt verwendeter bzw. zuletzt angelegter Einsatz der Sitzung (`$_SESSION['letzter_einsatz_id']`, falls noch aktiv) > einziger aktiver Einsatz.

### 6.5 Aufgaben (`aufgaben.php`, `aufgabe_bearbeiten.php`, `aufgabe_aus_eintrag.php`)
Aufgaben entstehen entweder direkt beim Anlegen eines Tagebucheintrags oder nachträglich aus einem bestehenden Eintrag – beides nur für Admin und Chef des Stabes (normale Benutzer sehen die Möglichkeit nicht; serverseitig geprüft). Jede Aufgabenerstellung und jede Erledigung erzeugt automatisch einen Tagebucheintrag (`Von: ETB`, `An:` zuständiges Sachgebiet), immer im selben Format (`aufgabeTagebuchText()` in `includes/aufgaben.php`):

```
Aufgabe #13: „Aufgabentext“
aus Tagebucheintrag #14 „Originaleintrag“

Aufgabe #13 aus Tagebucheintrag #14: „Originaleintrag“            (ohne eigenen Aufgabentext)

Aufgabe #13 erledigt (Kommentar): „Aufgabentext“
aus Tagebucheintrag #14 „Originaleintrag“
```

#13 ist die Aufgaben-ID, #14 die laufende Nummer des Ursprungseintrags im Einsatz. Jede Speicherung an einer Aufgabe wird so dokumentiert (`aufgabeVorgangDokumentieren()`); statt „erledigt“ steht je nach Vorgang „in Bearbeitung“, „abgebrochen“, „wieder offen“ bzw. „Notiz“, wenn sich der Status nicht ändert (`aufgabeVorgangWort()`). Erneut „erledigt“ ohne Text bei bereits erledigter Aufgabe erzeugt keinen Eintrag. Der Kommentar in Klammern erscheint nur, wenn Text eingegeben wurde; beim Beenden eines Einsatzes lautet er „automatisch, Einsatz beendet“. Der Aufgabentext ist beim Anlegen optional und nicht vorausgefüllt; ohne ihn übernimmt die Aufgabe als Beschreibung den Text des Ursprungseintrags. Alle Wege (Tagebuch, Dashboard, „Aufgabe aus Eintrag“, Aufgabe erledigen, Einsatz beenden) nutzen `aufgabeAusEintragAnlegen()` bzw. `aufgabeErledigtDokumentieren()`.

Gespeichert wird reiner Text. Erst bei der Anzeige macht `tagebuchInhaltHtml()` (`includes/format.php`) daraus ein farbiges Etikett mit Symbol – blau 📋 für neue/in Bearbeitung/wieder offen, blau ✎ für Notizen, grün ✔ für erledigte, grau ✖ für abgebrochene Aufgaben – und stellt die Zeile „aus Tagebucheintrag …“ grau dar. CSV-Exporte enthalten den reinen Text. Drei Ansichten: Mir zugewiesen / Offene / Alle, mit Sachgebiets-, Prioritäts- und Fristanzeige.

### 6.6 Fahrzeuge & Einheiten (`fahrzeuge.php`, `fahrzeuge_verwalten.php`, `fahrzeug_eigenschaften.php`, `fahrzeug_bearbeiten.php`, `bereitstellungsraeume.php`, `einsatz_fahrzeug_bearbeiten.php`)
Ausklappbares Menü mit drei Teilen:
- **Fahrzeuge & Einheiten** – Einheit einem Einsatz zuweisen (bestehende wählen oder neu anlegen), Mannschaftsstand/Ausstattung erfassen, Liste der zugewiesenen Einheiten mit Summenzeile, "einrücken"/"verschieben" (Verschieben hängt dieselbe Zuweisung nur auf einen anderen Einsatz um), Button "ETB eintragen" für einen Snapshot der Summenzeile im Tagebuch (`Mannschaftsstand aktuell: 23 – 5 Einheiten (8 Fahrzeuge) eingetroffen` / `Ausstattung: 100 L Wasser, 2 Träger ATS, 1 Kran`, Flag „Personal“). Je Zuweisung wird „Anzahl Fahrzeuge (bei Einheiten)“ erfasst (`einsatz_fahrzeug.anzahl_fahrzeuge`, Standard 1; leer/0/ungültig = 1), da manche Einheiten aus mehreren Fahrzeugen bestehen; in Liste und Eintreffen/Einrücken-Einträgen steht sie bei mehr als einem Fahrzeug hinter dem Einheitsnamen. Summenzeile und Tagebuchtext kommen aus derselben Berechnung (`einsatzStaerke()` / `staerkeTagebuchText()` in `includes/fahrzeuge.php`): nur eingetroffene Einheiten, Zahl-Eigenschaften summiert mit Einheit, Ja/Nein-Eigenschaften als Anzahl, Werte 0 entfallen
- **Einheiten verwalten** – Stammdaten (Kürzel) anlegen/(de)aktivieren – Ansicht für alle, Bearbeiten admin-only
- **Fahrzeugeigenschaften** (im Menü unter „Einstellungen“, nur Admin und Chef des Stabes, `darfFahrzeugeigenschaftenVerwalten()`) – erweiterbare Ausstattungsmerkmale anlegen, umbenennen, Einheit festlegen, sortieren, löschen
- **Bereitstellungsräume** (eigener Menüpunkt) – dauerhafte, einsatzunabhängige Vorhalteorte für Fahrzeuge; Verwaltung inkl. Löschen (admin-only, macht gebuchte Einheiten automatisch wieder frei) für alle sichtbar

Eine Einheit kann immer nur an *einem* Ort (Einsatz oder Bereitstellungsraum) gleichzeitig "eingetroffen" sein.

### 6.7 Personal-Bestand (`einsatz_bestand.php`)
Admin-only. Personen (bestehend oder per Schnellanlage neu) einem Einsatz zuweisen, Status eingetroffen/eingerückt mit Zeiterfassung. Jede Aktion erzeugt automatisch einen Tagebucheintrag mit Flag "Personal".

### 6.8 Auswertung Flags (`auswertungen.php`, `auswertung_export.php`, `auswertung_export_pdf.php`)
Einsatzübergreifende Auswertung aller Tagebucheinträge nach Flags, mit additiver Mehrfachauswahl (mehrere Flags = Vereinigungsmenge). Export als CSV oder als druckoptimierte Querformat-Ansicht (Browser-Druckdialog → "Als PDF speichern", da eine serverseitige PDF-Bibliothek auf dem Hosting nicht ohne Weiteres verfügbar ist).

**Flags verwalten** (`flags_verwalten.php`, admin-only, im Menü unter „Einstellungen“): Flags (`tagebuch_flag`) anlegen, umbenennen, sortieren (`reihenfolge`), aktivieren/deaktivieren (`aktiv`). Deaktivierte Flags sind bei neuen Einträgen nicht wählbar, bleiben aber bei bestehenden Einträgen, in `eintrag_bearbeiten.php` (als „inaktiv“) und in der Auswertung sichtbar. Löschen nur bei nie verwendeten Flags, damit das Tagebuch lückenlos bleibt. Flags, die das Programm selbst setzt, haben einen `systemschluessel` (derzeit `personal`) und werden darüber statt über den Namen gefunden (`systemFlagId()` in `includes/flags.php`) – umbenennbar, nicht löschbar. Flags werden zentral über `ladeFlags()` geladen. `setup.php` legt die Standard-Flags nur bei leerer Tabelle an.

### 6.9 Einsatzbericht (`einsatzbericht.php`)
Druckoptimiertes Einzeldokument je Einsatz (Kopfdaten, alle Tagebucheinträge **chronologisch nach taktischer Uhrzeit**, ausgelöste Aufgaben direkt beim jeweiligen Eintrag). Bewusst anders sortiert als die interaktiven Ansichten (siehe 7.2), da ein offizielles Dokument die taktische Zeitfolge abbilden soll.

### 6.10 Setup (`setup.php`)
Idempotentes Installationsskript. `index.php` leitet automatisch auf `setup.php` weiter, solange `config.php` fehlt oder nur die Platzhalter (`HIER_…`) enthält (ohne `setup.php` erscheint stattdessen ein Hinweis). Installationsskript: legt bei Erstinstallation Schema, Seeds (Sachgebiete S1–S6, VO, BAZ und MSSt, Rollen, Flags, Fahrzeug-Eigenschaften) und den ersten Admin an; bei erneutem Aufruf werden nur fehlende Tabellen/Spalten ergänzt (keine zerstörenden Änderungen). Liest bei erneutem Aufruf die bestehende `config.php` aus und befüllt das Formular vor. `.htaccess` sperrt `config.php`, `db.php`, `config_save.php` vor direktem Webzugriff; `setup.php` muss nach der Installation manuell zusätzlich gesperrt werden.

### 6.11 Datenübergabe (`datenuebergabe.php`, `includes/uebergabe.php`)
Für Admin und Chef des Stabes. Überträgt Einsätze zwischen zwei Servern, ohne den Webserver zu kopieren (z. B. Hosting ↔ Notfall-Notebook mit XAMPP):
- **Export:** Einsätze (und aktive Bereitstellungsräume, vorausgewählt) anhaken → eine JSON-Datei mit Einsatz, Tagebuch (inkl. Flags und Bezügen), Aufgaben (inkl. Statusverlauf), Einheiten-Zuweisungen (inkl. Mannschaft und Eigenschaftswerten), Personal und Einzelzuweisungen. Optional „Quelle sperren“: setzt `gesperrt` am Einsatz (Admin/CdS sehen ihn weiterhin) und schreibt einen `ETB`-Tagebucheintrag. Passwörter und Login-Protokolle werden nie exportiert.
- **Import:** Datei hochladen → Vorschau mit Auswahl je Einsatz → importieren. Existiert das Kürzel schon, wird standardmäßig übersprungen; „ersetzen“ löscht den lokalen Einsatz samt Daten (nur mit Bestätigung). Der Import läuft in einer Transaktion (alles oder nichts) und schreibt einen `ETB`-Eintrag ins Tagebuch.
- **Schlüssel statt IDs:** Verweise laufen über Benutzername, Kürzel (Einheit, Sachgebiet) und Name (Flag, Eigenschaft, Person); die IDs werden beim Import neu vergeben. Fehlende Einheiten, Flags, Eigenschaften und Sachgebiete werden angelegt. Unbekannte Benutzer werden **inaktiv** mit ihren bisherigen Rollen angelegt (ohne Passwort, ein Admin schaltet sie frei).
- **Vermerk „übertragen am“:** Jeder Export und Import setzt am Einsatz `uebertragen_am` und `uebertragen_art` (`export`/`import`). Die Einsatzliste zeigt unter dem Status „übertragen am TT.MM.JJJJ HH:MM (exportiert|importiert)“; es gilt jeweils die letzte Übertragung. Die Spalten kommen aus `setup.php`; fehlen sie noch (setup nicht erneut gelaufen), funktioniert alles ohne diese Anzeige.
- **Einheiten:** Eine bereits an anderer Stelle „eingetroffene“ Einheit wird nicht doppelt gebucht; die Zuweisung wird übersprungen und im Bericht aufgeführt.

## 7. Wichtige Konventionen

### 7.1 Farbcodierung & UI-Muster
- Rot hinterlegt: Tagebucheintrag mit noch offener Aufgabe; Priorität "hoch" dunkelrot/fett
- Zebra-Streifen (`row-even`) in allen Listen, außer bei rot hervorgehobenen Zeilen
- ✏️ = Bearbeiten, ➡️ = Aufgabe aus Eintrag erstellen, ↪️ = Eintrag in anderen Einsatz verschieben, 📄 = Bericht, 🚒 = Fahrzeuge, 🧑‍🚒 = Personal
- Anklickbare Texte sind klassisch unterstrichen (auch bei JS-gesteuerten klickbaren Tabellenzeilen ohne echtes `<a>`-Tag)
- Datum/Uhrzeit immer im österreichischen Format `TT.MM.JJJJ HH:MM`, zentral über `includes/format.php`: in Tabellen zweizeilig (`datumZeitHtml()`, Datum oben, Uhrzeit darunter – schmal für kleine Bildschirme; Tagebuchlisten zeigen bei Einträgen von heute nur die Uhrzeit), im Fließtext und in CSV-Exporten einzeilig (`formatDatumZeit()`). Sortierbare/filterbare Datumsspalten bekommen per `datumZeitAttribute()` einen ISO-Sortierwert (`data-sort`) und einen einzeiligen Filtertext (`data-filtertext`), damit die Sortierung chronologisch bleibt. Eingabefelder (`datetime-local`) zeigt der Browser selbst im Format des Systems an.
- Einsatz-Kürzel, die mit einem gültigen Datum `JJJJMMTT` beginnen (Regelfall `20260919-Test1`), werden in Tabellen nach dem Datum umgebrochen und ein Trennzeichen (`-`, `_`, `.`, `/`) samt Leerzeichen entfernt: `20260919` / `Test1` (`einsatzKuerzelHtml()`), damit die Einsatz-Spalte schmal bleibt. Filter und Sortierung arbeiten über `einsatzKuerzelAttribute()` (`data-sort`/`data-filtertext`) weiterhin mit dem vollen Kürzel.

### 7.2 Laufende Nummer im Tagebuch
Die pro Einsatz laufende Nummer eines Tagebucheintrags basiert **auf der Eingabereihenfolge (Datenbank-ID)**, nicht auf der taktischen Uhrzeit. Grund: Ein nachträglich mit früherer taktischer Zeit erfasster Eintrag ("vergessen einzutragen") würde sonst alle folgenden Nummern rückwirkend verschieben. Die Standard-Anzeigereihenfolge in den interaktiven Listen folgt derselben Logik; nach taktischer Uhrzeit sortieren lässt sich weiterhin per Klick auf die Spaltenüberschrift. Der Einsatzbericht (6.9) ist die bewusste Ausnahme und bleibt chronologisch.

### 7.3 Automatische Tagebuch-Dokumentation
Folgende Aktionen erzeugen automatisch einen Tagebucheintrag mit `Von: ETB`:
- Aufgabe erstellt ("Aufgabe #N: …")
- Jeder Vorgang an einer Aufgabe ("Aufgabe #N erledigt|in Bearbeitung|abgebrochen|wieder offen|Notiz (Kommentar): …")
- Einsatz beendet → offene Aufgaben automatisch erledigt ("Aufgabe #N erledigt (automatisch, Einsatz beendet): …")
- Personal eingetroffen/eingerückt (Flag "Personal", `An: S1`)
- Mannschaftsstand und Ausstattung ("ETB eintragen"-Button bei Fahrzeugen)

### 7.4 Zugriffsschutz
Seiten unterscheiden zwischen "für alle sichtbar, Mutation admin-only" (z. B. Bereitstellungsräume, Einheiten verwalten) und vollständig admin-only (z. B. Personal-Bestand, Benutzerverwaltung). Serverseitig wird das konsequent über `isAdmin()`-Prüfungen am jeweiligen POST-Handler abgesichert, nicht nur durch Ausblenden der Buttons im UI.

## 8. Bekannte Einschränkungen / offene Punkte

### 8.1 Einsatz-Zuweisung deaktiviert
Die Tabelle `einsatz_zuweisung` existiert, die Einschränkung "Benutzer sieht nur zugewiesene Einsätze" ist aber zentral in `zugreifbareEinsatzIds()` (`includes/auth.php`) über eine Variable `$einschraenkungAktiv = false` abgeschaltet. Bewusste, dauerhafte Entscheidung (Stand jetzt): Ein beendeter/archivierter Einsatz ist ohnehin nicht mehr für jeden sichtbar, eine feingranulare Zuweisungsoberfläche wurde daher als nicht nötig eingestuft. Bei Bedarf lässt sich die Einschränkung durch Ändern dieser einen Variable reaktivieren.

### 8.2 Kein serverseitiges PDF
Mangels verfügbarer PDF-Bibliothek auf dem Shared Hosting laufen alle "PDF"-Exporte über druckoptimierte HTML-Seiten und den Browser-Druckdialog ("Als PDF speichern"). Funktioniert zuverlässig, ist aber kein Klick-und-fertig-Download.

### 8.3 Archivierung
Es wurde bewusst **kein** Export-und-Löschen-Mechanismus für archivierte Einsätze umgesetzt (Performance-Analyse ergab: bei den zu erwartenden Datenmengen kein technischer Vorteil, nur zusätzliches Risiko). Archivierte Einsätze bleiben dauerhaft in der Datenbank, nur der Zugriff ist auf berechtigte Rollen beschränkt.

### 8.4 Fremdeinheiten
Als möglicher künftiger Ausbau notiert, aber nicht umgesetzt: ein eigener Eintragstyp für Einheiten anderer Organisationen (Nachbarwehren, Rettungsdienst etc.) bei der Bestandsaufnahme.

## 9. Navigationsstruktur (Sidebar)

```
Dashboard
Tagebucheinträge
Einsätze
Aufgaben
Auswertung Flags
Fahrzeuge & Einheiten  ▸
  ├─ Fahrzeuge & Einheiten
  ├─ Einheiten verwalten
  └─ Bereitstellungsräume
Management             ▸   (ganz am Ende; Gruppenkopf ohne eigene Seite)
  ├─ Benutzer & Rollen     (nur Admin)
  ├─ Einstellungen  ▸      (Admin; Chef des Stabes nur Fahrzeugeigenschaften und Sachgebiete)
  │    ├─ Fahrzeugeigenschaften
  │    ├─ Sachgebiete
  │    └─ Flags verwalten  (nur Admin)
  └─ Datenübergabe         (Admin und Chef des Stabes)
```
Die Gruppe „Management“ ist für normale Benutzer ausgeblendet. Auf einer der Seiten der Gruppe klappt sie (und ggf. „Einstellungen“) automatisch auf.

---

*Dieses Dokument beschreibt den technischen und fachlichen Ist-Zustand als Ausgangsbasis. Für eine offizielle/endgültige Dokumentation empfiehlt es sich, Abschnitt 8 zu überprüfen und ggf. um Screenshots, ein Glossar der Sachgebiets-Kürzel sowie eine Kurzanleitung für Endanwender zu ergänzen.*
