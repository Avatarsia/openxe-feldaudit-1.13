# OpenXE 1.13 – Feldaudit der Oberfläche

Welche sichtbaren Eingabefelder, Schalter und Buttons in OpenXE 1.13 bewirken nichts mehr und könnten aus der Oberfläche entfernt werden, ohne dass etwas kaputtgeht oder fehlt?

OpenXE stammt aus Xentral/WaWision. Viele Masken enthalten noch Einstellungen für Kaufmodule, die es nicht mehr gibt, Felder ohne Speicherpfad oder Funktionen, die im Code auskommentiert sind. Dieses Audit erfasst solche Elemente systematisch und belegt jedes mit Code-Stellen.

**Stand:** Upstream-Commit [`7835fcbaa`](https://github.com/openxe-org/openxe/commit/7835fcbaa99115d6a429e2f9d917e6e084bdbef0) (OpenXE 1.13), Prüfung vom 03.12.2026. Ohne Fork-Änderungen.

**Interaktive Liste:** [`audit/index.html`](audit/index.html). Lokal im Browser öffnen oder über GitHub Pages ansehen, falls aktiviert.
**Kurzfassung als Tabelle:** [`ERGEBNIS.md`](ERGEBNIS.md)

## Ergebnis

| Urteil | Anzahl | Bedeutung |
|---|---|---|
| Behalten | 375 | Wirkung im Code belegt, z. B. Speichern mit Leser, Filter, Export, PDF, Mail, oder reines Anzeigefeld |
| **Entfernungskandidat** | **87** | Kein erreichbarer Code nutzt Wert oder Aktion |
| **Reparaturkandidat** | **26** | Funktion ist gemeint, die Verarbeitung ist aber defekt, z. B. falsche Element-ID, Tippfehler oder fehlender Speicherpfad |
| Fachentscheidung offen | 12 | Technisch ohne Wirkung, aber Wert geht über die REST-API hinaus oder Element ist unfertig: vor Entfernung klären |
| Offen | 2 | Wirkung hängt nur von einem externen Xentral-Dienst ab |

Diese 502 Zeilen sind die sichtbar belegten Bedienelemente; Mehrfachvorkommen desselben Felds sind zusammengefasst. Das Feldverzeichnis umfasst insgesamt 10.984 Quellvorkommen.

Beispiele:
- **Entfernbar:**
  - POS-Einstellungen im Projekt: Das POS-Modul fehlt in 1.13.
  - Produktions-Schalter in den Grundeinstellungen: Kein Code liest sie.
  - Kreditkartenfelder in Rechnung und Bestellung: Die Tabellen haben dafür keine Spalten.
- **Reparieren:**
  - Nummernkreis Lieferantengutschrift im Projekt: Das Feld fehlt in `object.gen.projekt.php`, Eingaben gehen verloren.
  - Artikel kopieren: Verkaufspreise werden wegen eines Tippfehlers nicht kopiert (`artikel.php:5234`).
  - Filter „Ausgeführte“ im Zahlungsverkehr: falsche Element-ID.
  - Sortierung der Projekt-Freifelder: Werte werden gelesen, nur `array_multisort` ist auskommentiert (`projekt.php:1975`).
- **Nebenbefunde**, nicht Teil der Fragestellung:
  - Speicherung der Kreditkarten-Prüfnummer in Auftrag, Angebot und Gutschrift (PCI-DSS)
  - weitere Punkte in [`ERGEBNIS.md`](ERGEBNIS.md#nebenbefunde)

## Nachprüfung nach Feedback (03.12.2026)

Eine Rückmeldung aus dem Forum wurde Punkt für Punkt im Code nachgeprüft (`skripte/ergaenze_feedback.py`, Änderungsliste in `audit.json` → `entfernungspruefung.feedback_nachpruefung`):
- 2 False Positives korrigiert: F04948 (Produktionsposition `menge`, Formular postet an `produktion_position`) und F02477 (Abbrechen-Button als Navigationshilfe).
- 14 Felder von Entfernung zu Reparatur: Zahlungsweise „automatisch bezahlt“ (F06606, F06607), Abo-Beschreibung ersetzen (F01193), DSGVO-Versandschalter (F03435) und die 10 Sortierfelder der Projekt-Freifelder.
- 12 Felder in die neue Kategorie „Fachentscheidung offen“: REST-API-Felder (F01507, F01508, F01739) und unfertige UI-Elemente.
- Nebenbefunde ergänzt: fehlende Klasse `Aboabrechnung`, Fehlermeldung in `korrespondenz.php:150`, CVV-Stand in API/Docuvita.

## Methode

1. **Inventar:** Alle Formularfelder und Bedienelemente im Quelltext, also Templates, Widgets, PHP und JS (`vorstufen/feldinventar.json`).
2. **Sichtbarkeit:** isolierte Demo-Instanz (OSS-Demodaten, PHP 8.1) mit Browser-Durchlauf über die Menüpfade. Erfasst wird, welche Elemente tatsächlich angezeigt werden, auch in Tabs und Dialogen. Nur sichtbare Elemente sind für die Frage „Was kann raus?“ relevant.
3. **Laufzeittests** für die ersten 37 Fälle: dasselbe Formular mit und ohne Feld absenden und den Datenbankzustand vergleichen (`audit/laufzeit.json`).
4. **Codeprüfung** aller sichtbaren Elemente: Für jedes Element werden Verarbeitung und Leser per `git grep`/`git show` auf dem Upstream-Commit gesucht, mit Urteil, Begründung und `pfad:zeile`. Der Prüfauftrag steht in `pruefrunden/wirkung/AUFTRAG.md`.

**Regel:** Ein Feld ist nur entfernbar, wenn kein erreichbarer Code seinen Wert liest oder seine Aktion ausführt. Gespeicherte Werte, die nie gelesen werden, sind kein Hindernis.

## Grenzen – hier ist Mithilfe gefragt

- Die Codeprüfung ist **statisch**. Zur Laufzeit zusammengesetzte Feldnamen und Aufrufe aus Cronjobs oder Hooks können übersehen worden sein.
- Ein Teil der Prüfung lief LLM-gestützt (Claude). Die Urteile haben Code-Belege; einige Stichproben habe ich nachgeprüft. Eine fachliche Gegenprüfung durch Menschen fehlt.
- Bei **7.228** Vorkommen ist die Sichtbarkeit nicht belegt, bei 26 fehlt der Menüeinstieg. Darunter können weitere sichtbare Felder sein.
- „Entfernbar“ heißt: In 1.13 ohne Wirkung. Ob eine Funktion stattdessen wieder eingebaut werden sollte, ist eine Produktentscheidung. Beispiel: „Rechnungen automatisch als bezahlt markieren“, wie es der Tooltip verspricht.

## Rückmeldung

Bitte ein **Issue** pro Feld oder Gruppe mit der Feld-ID (z. B. `F03260`):
- Kandidat ist falsch: Wo wirkt das Feld? Code-Stelle oder Arbeitsablauf angeben.
- Reparaturkandidat bestätigt oder widerlegt.
- Felder, die fehlen oder falsch eingeordnet sind.

## Dateien

| Pfad | Inhalt |
|---|---|
| `audit/index.html` | Interaktive Liste: Entfernungs- und Reparaturkandidaten, sichtbare Prüffälle, Feldverzeichnis (~24 MB, Daten eingebettet) |
| `audit/audit.json` | Gesamtdaten: Feldverzeichnis, Prüfrunden, Zusammenfassung (`entfernungspruefung`) |
| `audit/felder.jsonl` | Feldverzeichnis, eine Zeile pro Vorkommen |
| `audit/laufzeit.json` | Laufzeitprotokoll der Demo-Instanz: DOM-Tests, Formular-POSTs, Vergleichstests |
| `ERGEBNIS.md` | Tabellen der Entfernungs- und Reparaturkandidaten mit GitHub-Links zum Code |
| `pruefrunden/wirkung/` | Prüfauftrag, Eingabepakete (`batch_*.json`) und Rohergebnisse (`result_*.json`) der Codeprüfung |
| `vorstufen/` | Ältere Zwischenstände: Quellinventar, Navigation, Modul- und Validitätsprüfung, Routen-CSV |
| `skripte/` | Skripte, die die Prüfergebnisse in die Audit-Dateien übernehmen und `ERGEBNIS.md` erzeugen |

`ERGEBNIS.md` neu erzeugen: `python -X utf8 skripte/erzeuge_ergebnis_md.py .`

Die Daten enthalten nur OpenXE-Quellcodebezüge und Demodaten, keine Produktivdaten.
