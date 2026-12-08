# OpenXE 1.13 – Feldaudit der Oberfläche

Welche sichtbaren Eingabefelder, Schalter und Buttons in OpenXE 1.13 bewirken nichts mehr und könnten aus der Oberfläche entfernt werden, ohne dass etwas kaputtgeht oder fehlt?

OpenXE stammt aus Xentral/WaWision. Viele Masken enthalten noch Einstellungen für Kaufmodule, die es nicht mehr gibt, Felder ohne Speicherpfad oder Funktionen, die im Code auskommentiert sind. Dieses Audit erfasst solche Elemente systematisch und belegt jedes mit Code-Stellen.

**Stand:** Upstream-Commit [`7835fcbaa`](https://github.com/openxe-org/openxe/commit/7835fcbaa99115d6a429e2f9d917e6e084bdbef0) (OpenXE 1.13), Erstprüfung vom 03.12.2026, ergänzt um die lokalen Nachprüfungen vom 7. und 8. Dezember. Ohne Fork-Änderungen.

**Interaktive Liste:** [`audit/index.html`](audit/index.html). Lokal im Browser öffnen oder über GitHub Pages ansehen, falls aktiviert.
**Kurzfassung als Tabelle:** [`ERGEBNIS.md`](ERGEBNIS.md)

## Ergebnis

| Urteil | Anzahl | Bedeutung |
|---|---|---|
| Behalten | 380 | Wirkung belegt, bei fünf Feldern in älteren Dokumenten oder mit Zusatzmodul |
| Entfernungskandidat | 73 | Für die Standardoberfläche zur Entfernung vorgeschlagen. Die Reichweite der Nachweise steht beim jeweiligen Feld. |
| Reparaturkandidat | 26 | Fehler bei der Verarbeitung oder ein ungeklärtes Funktionsversprechen |
| Fachentscheidung offen | 18 | Bestehende Anbindungen oder eine ausstehende Produktentscheidung sind betroffen |
| Prüfung offen | 5 | Drei unvollständige Geschäftsabläufe und zwei Fälle mit externer Abhängigkeit |

Die 502 sichtbaren Bedienelemente stammen aus 10.984 Quellvorkommen.

## Was die Nachprüfung ergeben hat

- Von den 26 vertieft geprüften Entfernungskandidaten bleiben zwölf Kandidaten. Bei sechs POS-Feldern liest und schreibt die alte Projekt-API mit. Vier Dokumententexte beeinflussen unter den geprüften Voraussetzungen die Druckausgabe. Eine Einstellung ändert mit Zusatzmodul die Lagerbezeichnung. Bei drei Feldern ließ sich der Ablauf bis zur Produktion oder Proformarechnung nicht abschließen. [Bericht und Einzelnachweise](pruefrunden/vertiefung-26/ERGEBNIS.md)
- Die fünf separat geprüften Felder zu Google Analytics, Xentral, HubSpot und der Importwarteschlange bleiben Kandidaten. Die Prüfung belegt ihre Speicherung. Die HubSpot-CRM-Anbindung verwendet eine eigene Konfiguration. Der geprüfte Auftragsimport verhielt sich in allen vier Varianten gleich. [Gegenproben](pruefrunden/playwright-2026-12-07/NACHPRUEFUNG-FUENF-FELDER.md)
- Für die 26 Reparaturkandidaten gibt es 17 Pull Requests. Zehn Sortierfelder haben denselben Fehler und einen gemeinsamen Fix. 16 PRs enthalten Reparaturen. Beim Draft für Verbindlichkeiten ist die Entscheidung zu Zahlung und Archivierung offen. Auf dem kombinierten Prüfstand bestanden alle 46 Tests der Playwright-Suite. [Sammel-Issue #336](https://github.com/OpenXE-org/OpenXE/issues/336) · [Teststand und PRs](pruefrunden/vertiefung-26/pr-verifikation.json)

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
- „Entfernbar“ heißt: In 1.13 ohne Wirkung. Ob eine Funktion stattdessen wieder eingebaut werden sollte, ist eine Produktentscheidung. Für neue Ausgangsrechnungen setzt PR #353 die Entscheidung zur ersten Freigabe um.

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
