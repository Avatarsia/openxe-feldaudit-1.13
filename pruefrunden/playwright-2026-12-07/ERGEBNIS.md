# Lokale Nachprüfung des OpenXE-Feldaudits · 7. Dezember 2026

**46 von 46 Originaltests bestanden. Für 77 der 113 Entfernungs- und Reparaturkandidaten wurde das beschriebene Verhalten im jeweiligen Testfall reproduziert. Für 36 reicht der neue Nachweis bis zur Speicherung oder Anzeige.**

| Audit-Urteil | Verhalten im Testfall reproduziert | Nur Speicherung oder Anzeige geprüft | Gesamt |
|---|---:|---:|---:|
| Entfernungskandidat | 56 | 31 | 87 |
| Reparaturkandidat | 21 | 5 | 26 |

Die Zahlen zählen Feld-IDs. Gleichartige Felder wurden teilweise gemeinsam geprüft, etwa die zehn Sortierwerte. Ein wirkungsloser Vergleich auf einer Maske belegt keine globale Entfernbarkeit. Die ursprünglichen Audit-Urteile wurden beibehalten. Die Einzelmessungen enthalten für alle 502 Audit-Zeilen Feld-ID, Route und DOM-Ergebnis sowie für alle 113 Kandidaten die zugehörige Feldprobe. [Messdaten](befunde.json)

## Befunde mit Geschäftswirkung

| Feld | Lokale Beobachtung |
|---|---|
| F04948 · Menge einer Produktionsposition | Die Originalsuite fügte Artikel 700011 mit Menge 2 hinzu und erzeugte das Produktions-PDF. Die zusätzliche DB-Abfrage fand die geplante Position 7 mit Menge 4 und die neu hinzugefügte Position 8 mit Menge 2. Die bestehende Entscheidung „Behalten“ ist bestätigt. |
| F02850 · Buchungswährung | Die DB enthielt USD. Das Bearbeitungsformular zeigte EUR. Nach Speichern ohne Währungsänderung stand EUR in der DB. |
| F01952 · Artikel kopieren | Der Ausgangsartikel hatte einen Verkaufspreis. Bei ausschließlich aktivierten Verkaufspreisen hatte die Kopie null Preise. Mit zusätzlich aktivierten Einkaufspreisen hatte sie einen. |
| F09735 · Nummernkreis Lieferantengutschrift | Der DB-Wert 71301 erschien leer. Nach Eingabe von 71303 blieb 71301 gespeichert. Im selben POST wechselte der Kontrollwert für Verbindlichkeiten von 71302 auf 71304. |
| F02081 · Vorkommissionieren ohne Etiketten | Beide Buttons erreichten beim bereits kommissionierten Demoauftrag dieselbe Druckmethode. Ein Test-Doppel am Methodeneingang protokollierte die Aufrufe. |
| F03170 · EU-Aufwandskonto | Die originale PHP-Methode forderte beim Aufwand mit USt-ID den Schlüssel für den ermäßigten EU-Satz an. Im Kontrollfall für Erlöse forderte sie den innergemeinschaftlichen Schlüssel an. DB-Zugriff und Konfigurationswerte waren für diese Methodenprobe simuliert. |
| F08667–F08669, F10791–F10793, F09915–F09920 · Kreditkarte | Bei Bestellung gingen alle sechs eingegebenen Werte verloren. Bei Rechnung gingen fünf verloren, das Auswahlfeld für den Kartentyp bot bereits keine Optionen. Die interne Bezeichnung wurde in beiden Kontrollfällen gespeichert. |
| F03571–F03625 · zehn Sortierfelder | In der Projektübersicht erschienen zehn beschriftete Freifelder in derselben Reihenfolge, sowohl bei aufsteigender als auch bei umgekehrter Sortierkonfiguration. |

## Fünf Begründungen präzisieren

- **F02432–F02434 · Google Analytics, Xentral, HubSpot.** `DataServices()` ruft alle drei Getter auf, um die Kontrollkästchen darzustellen. Ein gesetzter HubSpot-Wert erschien im deaktivierten Kästchen und wurde beim normalen Speichern zurückgesetzt. Die Aussage „kein Aufrufer“ ist für alle drei falsch. Eine Nutzung durch die externen Dienste wurde damit nicht belegt. [DataServices, Zeilen 83–105](https://github.com/OpenXE-org/OpenXE/blob/7835fcbaa99115d6a429e2f9d917e6e084bdbef0/www/pages/dataprotection.php#L83-L105)
- **F01662–F01663 · API-Importwarteschlange.** `ApiAccountService` ruft beide DTO-Getter bei Anlage und Änderung auf. Der separate AJAX-Speicherpfad der Maske persistierte im Test sowohl Namen als auch Aktivierung. Damit ist der Speicherpfad belegt. Ob ein Importjob die Werte auswertet, bleibt eine andere Frage. [ApiAccountService, Zeilen 36–103](https://github.com/OpenXE-org/OpenXE/blob/7835fcbaa99115d6a429e2f9d917e6e084bdbef0/classes/Modules/ApiAccount/Service/ApiAccountService.php#L36-L103)

## Aussagegrenzen

- Der DOM-Abgleich besuchte die dokumentierten Routen und suchte anhand von Feldname oder ID, ergänzt um Typ und gegebenenfalls Buttonwert. 403 Felder ergaben einen eindeutigen Treffer, davon 206 unmittelbar sichtbar. Bei 65 fehlte ein passender Treffer, 12 waren mehrdeutig und bei 22 ließ sich die erwartete Route oder Seite nicht bestätigen. Tabs, Dialoge und Sonderzustände wurden beim flächigen Scan nicht systematisch geöffnet. Die gezielten Feldproben arbeiteten unabhängig davon.
- Bei den 36 Teilnachweisen fehlen nachgelagerte fachliche Vergleichsläufe. Das betrifft insbesondere die fünf Reparaturkandidaten **F01193** (Text im fertigen Abo-Beleg), **F01539** (Zahlungsweise im importierten AmaInvoice-Auftrag), **F03435** (Kontaktfelder im Versanddienstleister-Payload) und **F06606/F06607** (automatisches Bezahlen von Rechnung und Verbindlichkeit).
- Die zwölf fachlich offenen und zwei extern abhängigen Entscheidungen bleiben offen. Für die 375 als „Behalten“ bewerteten Elemente war der flächige Durchlauf ein DOM-Abgleich. F04948 erhielt zusätzlich den Mengenbeleg aus der Datenbank.
- Beim alten Kontaktformular wurde nur die Übergabe an den Mailclient durch eine lokale Erfassung ersetzt. Sieben der acht Felder veränderten den Mailentwurf. Das E-Mail-Feld selbst hatte keinen Einfluss. Bei den sechs POS-Feldern wurde die Speicherfolge mit und ohne Controls geprüft. Die 20 Einstellungen für Tabellenanzeige und Breite wurden gemeinsam variiert und mit den Spaltenüberschriften der Projektliste sowie den Eingabefeldern der Projektübersicht verglichen.

## Teststand

OpenXE 1.13 `7835fcbaa`, lokaler Audit-Stand `ac7a59589`, Playwright-Suite `ef26e1a4a`. Die Originalsuite lief im Source-Modus mit neu gebauten Vite-Assets. Der Feldaudit lief separat mit den im Audit-Commit eingecheckten Assets und eigener Demo-DB. Beide Instanzen verwendeten PHP 8.5.13 und MariaDB 10.11.19. Der ursprüngliche Audit verwendete PHP 8.1. Playwright 1.65.2 meldete in der Originalsuite 46 bestandene Tests einschließlich Login-Setup, 0 Fehler und 0 übersprungene Tests in 15 Minuten 10 Sekunden. [Workflow](https://github.com/tsgoff/OpenXE/blob/ef26e1a4a06d00c7418dd4268021c6cfafa25910/.github/workflows/e2e.yml) · [Produktionspositions-Test](https://github.com/tsgoff/OpenXE/blob/ef26e1a4a06d00c7418dd4268021c6cfafa25910/tests/e2e/specs/08-production-and-projects.spec.js#L81-L102)
