# Idee: Lagekarte

*Stand: 11.10.2026 – Machbarkeitseinschätzung, noch nicht umgesetzt*

Wunsch: Eine Karte für die Lageführung, auf der die Fahrzeuge der Einsätze erscheinen und verschoben werden können. Dazu Flächen markieren, Texte hinzufügen und vordefinierte Symbole setzen.

## Einschätzung

Gut machbar. Die Grundlage ist vorhanden: Das Einsatztagebuch verwendet bereits **Leaflet + OpenStreetMap** (Einsatzort setzen). Kein Technologiewechsel nötig, Shared Hosting (world4you) reicht.

| Funktion | Umsetzung | Aufwand |
|---|---|---|
| Fahrzeuge auf der Karte | Zugewiesene Einheiten eines Einsatzes als Symbole; Position je Zuweisung speichern (wie Mannschaft/Ausstattung) | gering |
| Fahrzeuge verschieben | Leaflet-Marker sind ziehbar; Position speichern, optional Tagebucheintrag („TLF Musterdorf verlegt nach …“) | gering |
| Flächen markieren | Zusatzmodul **Leaflet-Geoman** (frei): Polygone, Rechtecke, Kreise, Linien zeichnen/bearbeiten, mit Farbe und Beschriftung, auch per Touch | mittel |
| Texte hinzufügen | Textfeld als eigener Kartenobjekt-Typ, frei platzierbar | gering |
| Vordefinierte Symbole | Taktische Zeichen als Bildsymbole (Einsatzleitung, Wasserentnahme, Gefahrenstelle, Absperrung …) | mittel (Zeichenauswahl) |

Grobe Schätzung: zwei bis drei Arbeitsrunden – zuerst Fahrzeuge auf die Karte und verschieben, dann Zeichnen/Texte/Symbole.

## Vorher zu entscheiden

1. **Mehrere Benutzer gleichzeitig:** Echte Live-Übertragung ist auf Shared Hosting schwierig; bewährt ist Neuladen alle paar Sekunden (wie Dashboard/Aufgaben). Regel nötig, was bei gleichzeitiger Änderung desselben Objekts passiert.
2. **Dokumentation / Revisionssicherheit:** Jede Kartenänderung ins Tagebuch (vollständig, aber ggf. unübersichtlich)? Oder nur wichtige Aktionen? Oder eigener Lagekarten-Verlauf mit Ansicht „Stand zu Zeitpunkt X“?
3. **Taktische Zeichen:** Welche Zeichen in NÖ verwendet werden, muss vorgegeben werden. Frei lizenzierte SVG-Sammlungen gibt es (meist nach deutscher DV 102) – prüfen, ob passend, sonst eigener Satz. Lizenz muss zur EUPL passen.
4. **Kartengrundlage:** Für Österreich **basemap.at** (amtlich, frei, auch Orthofoto/Luftbild). Öffentliche OSM-Server sind für intensiven Einsatzbetrieb nur eingeschränkt gedacht. Ohne Internet keine Karte; Offline-Karte wäre deutlich mehr Aufwand.
5. **Ausdruck:** Lagekarte als PDF/Bild für den Bericht möglich, eher Feinschliff; anfangs Browser-Druck.

## Empfehlung

In Stufen bauen: zuerst **Fahrzeuge auf die Karte + verschieben** (sofortiger Nutzen im Einsatz, klärt Mehrbenutzer- und Dokumentationsfrage in der Praxis), danach Flächen, Texte und Symbole.

## Technische Skizze (für die Umsetzung)

- Neue Spalten `einsatz_fahrzeug.breitengrad` / `laengengrad` (Position der Einheit im Einsatz).
- Neue Tabelle `lage_objekt` (einsatz_id, typ = flaeche/linie/text/symbol, GeoJSON, Text, Farbe, Symbol, erstellt/geändert von/am).
- Neue Seite `lagekarte.php` je Einsatz; Speichern per AJAX, Abgleich per Neuladen alle paar Sekunden.
- Schemaänderungen wie üblich idempotent in `setup.php`.
