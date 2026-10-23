# Idee: Ableger für Behörden

*Stand: 11.10.2026 – Empfehlung zur Umsetzung, noch nicht umgesetzt. Offene Punkte werden mit den Entscheidungsträgern geklärt.*

Das Einsatztagebuch ist auf die Feuerwehr ausgerichtet. Gewünscht ist eine Variante für Behörden – möglichst einfach zu pflegen, auch in Git, ohne viele Dateien zu verdoppeln.

## Empfehlung

**Kein eigener Branch, kein zweites Repository, sondern eine gemeinsame Codebasis mit einem „Profil“, das beim Setup gewählt wird.**

| Weg | Vorteil | Nachteil |
|---|---|---|
| Eigener Branch „behoerde“ | schnell angelegt | Jede Verbesserung und Fehlerbehebung muss in beide Zweige übernommen werden; die Zweige laufen auseinander, Zusammenführen wird zunehmend mühsam. Für dauerhafte Varianten nicht gedacht. |
| Zweites Repository (Kopie) | völlig unabhängig | Alles doppelt – genau das, was vermieden werden soll. |
| **Ein Code, Profil beim Setup** | Fehlerbehebungen und neue Funktionen kommen automatisch beiden zugute. Ein Repo, ein Branch, eine ZIP. | Die Unterschiede müssen einmal sauber „schaltbar“ gemacht werden. |

## Wie das Profil funktionieren würde

- **Setup:** Auswahl „Feuerwehr“ oder „Behörde“. Die Wahl wird in der Datenbank gespeichert (wie die bestehenden Einstellungen) und ist später unter „Einstellungen“ änderbar.
- **Je Profil eine kleine Datei**, z. B. `profile/feuerwehr.php` und `profile/behoerde.php`, die nur festlegt, **was anders ist**:
  - **Startdaten:** Sachgebiete, Flags und Fahrzeug-Eigenschaften, die bei der Installation angelegt werden
  - **Begriffe:** z. B. „Fahrzeuge & Einheiten“ → „Kräfte & Mittel“, „Einsatz“ → „Ereignis“
  - **Module ein/aus:** z. B. Bereitstellungsräume oder Fahrzeugausstattung bei Behörden ausblenden
- **Datenbank bleibt gleich** – keine doppelten Tabellen oder Dateien. Jede Organisation hat ihre eigene Installation mit eigener Datenbank, die Daten sind also ohnehin getrennt.
- Vieles ist schon vorbereitet: Flags, Fahrzeug-Eigenschaften und Organisationsname sind bereits pro Installation anpassbar.

## Git

- Nur `main`, keine weiteren Branches.
- Fertige Stände als **Release** markieren (z. B. „v1.1“). Feuerwehr und Behörde bekommen dieselbe Version und wählen ihr Profil beim Setup.

## Mit den Entscheidungsträgern zu klären

1. **Begriffe:** Welche Wörter ändern sich (Einsatz, Einheit, Fahrzeug, Mannschaft …)?
2. **Sachgebiete:** Auch Behördenstäbe arbeiten nach SKKM mit S1–S6. Zusätzliche Funktionen (Fachberater, Verbindungspersonen anderer Organisationen …)?
3. **Module:** Was braucht eine Behörde nicht – und was fehlt (Kontaktlisten, Lagemeldungen an übergeordnete Stellen, Bürgeranfragen …)?
4. **Rollen und Rechte:** Gelten Admin / Chef des Stabes / Benutzer auch dort?
5. **Ausdrucke:** Andere Kopfzeile, Logo oder Formular als beim NÖ Landesfeuerwehrverband?

## Aufwand

- **Nur Begriffe, Startdaten und ausgeblendete Module:** überschaubar, etwa ein bis zwei Arbeitsrunden.
- **Eigene neue Funktionen für Behörden:** kommen als normale Erweiterung dazu und sind per Schalter im Profil nur dort sichtbar.
