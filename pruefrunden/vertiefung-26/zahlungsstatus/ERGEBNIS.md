# Zahlungsstatus bei der Belegfreigabe

Auf OpenXE 1.13, Commit `c450f8d07`, blieben im Vergleich beide Belegarten bei aktiver und inaktiver Einstellung unbezahlt. Geprüft wurden der jeweilige Original-Freigabehandler und der gespeicherte Beleg in zwei getrennten MariaDB-Demodatenbanken. Die Zahlungsweise war innerhalb jedes Vergleichs identisch. Nur das Flag für die betreffende Belegart wurde umgeschaltet. PHP 8.5.13 und MariaDB 10.11.19 kamen zum Einsatz.

| Feld | Freigabe mit Flag aus | Freigabe mit Flag an | Manuelle Positivkontrolle |
|---|---|---|---|
| F06606 · Rechnung, 100 EUR | Rechnung 400001 offen, Ist 0 | Rechnung 400002 offen, Ist 0 | „Manuell als bezahlt“ setzte Zahlungsstatus, Bezahldatum und Mahnwesenfestsetzung. Ist blieb 0. Eine Neuberechnung erhielt den bezahlten Status. |
| F06607 · Verbindlichkeit, 100 EUR | Beleg 10000, bezahlt = 0 | Beleg 10001, bezahlt = 0 | Die manuelle Aktion setzte bezahlt = 1. Status blieb freigegeben, Waren- und Rechnungsfreigabe blieben 0. Ein Abschlussversuch ohne Belegdatei und ausstehende Freigaben änderte daran nichts. |

Für F06606 wurde eine weitere bereits freigegebene Rechnung nach dem Aktivieren der Einstellung neu berechnet. Sie blieb offen. Bei F06607 blieb die vorhandene freigegebene Verbindlichkeit nach der Konfigurationsänderung unbezahlt. Das Protokoll enthält in beiden Positivkontrollen die manuelle Markierung. [Messwerte Rechnung](F06606/messwerte.json) · [Messwerte Verbindlichkeit](F06607/messwerte.json)

## F06606 · Reparatur und Regressionen

Die entschiedene Fachregel markiert eine Rechnung bei ihrer ersten Freigabe mit aktivierter Zahlungsweise wie bei der manuellen Markierung als bezahlt. Es entsteht keine Fibu-Buchung. Die automatische Aktion erhält einen eigenen Protokolleintrag. Der Patch bestimmt die wirksame Zahlungsweise aus Typ und Rechnungsprojekt, bevorzugt einen aktiven projektspezifischen Eintrag und berücksichtigt nur einen offenen oder leeren Zahlungsstatus. Bei zusammengesetzter Beleganlage wird die Prüfung nach Übernahme der endgültigen Daten ausgeführt. [Patch mit Regressionstest](F06606/fix.patch)

| Testfall | Beobachtung mit Patch |
|---|---|
| Belegfreigabe, Schnellfreigabe und Legacy-API-Freigabe | Derselbe Typ war global aus und im Projekt an. Alle drei Wege ergaben global offen und im Projekt bezahlt. Eine im Entwurf bereits reservierte Nummer blieb bei der ersten Schnellfreigabe erhalten. |
| Auftrag bzw. Lieferschein in Rechnung weiterführen | Je 119 EUR Soll und Status bezahlt mit der Zahlungsweise des Auftrags. Im Ausgangsstand hatten die freigegebenen Rechnungen einen leeren Zahlungsstatus. |
| Weiterführen in eine bestehende Rechnung | Eine bereits freigegebene sowie eine versendete offene Rechnung behielten jeweils Belegstatus und Zahlungsstatus. |
| Legacy-API-Neuanlage | Die endgültig übermittelte Zahlungsweise markierte die Rechnung mit 119 EUR Soll bezahlt. |
| Bereits bezahlt oder abgebucht | Beide Ausgangsstatus und das vorhandene Bezahldatum blieben bei Freigabe erhalten. |
| Wiederholte Freigabe und Bestandsbelege | Die automatisch markierte Rechnung hatte nach Wiederholung genau einen automatischen Protokolleintrag. Eine schon vor dem Aktivieren freigegebene Rechnung blieb nach erneuter Freigabe und Neuberechnung offen. Die Anzahl zugehöriger Fibu-Buchungen betrug null. |
| PHP-Custom-Erweiterungen | Subklassen mit den drei bisherigen öffentlichen Signaturen für Rechnungserzeugung und Schnellfreigabe ließen sich laden. Der neue verzögerte Einstieg rief die überschriebene ERP-Erzeugungsmethode auf. |

Der Regressionstest fiel vor dem Fix bei eingeschaltetem Flag mit dem tatsächlichen Wert `offen` aus. Die Zusatzprobe für die erste Schnellfreigabe mit reservierter Nummer fiel vor der Korrektur dieses Zweigs ebenfalls aus. Die endgültige Fassung bestand auf einer regulär konfigurierten MariaDB mit Strict-Default. Der Test verwendet für die eigene PDO-Verbindung denselben Session-Modus wie OpenXE. Die Anwendung der Patchdatei gegen den Originalindex und der Whitespace-Check für die vorhandenen CRLF-Quelldateien waren erfolgreich. [Ausgangswerte der Freigabewege](F06606/freigaben.json) · [Werte mit Fix](F06606/nachher.json) · [API-Neuanlage](F06606/api-anlage.json)

## F06607 · Offene Entscheidung über Auslöser und Archivierung

Der Tooltip verspricht eine Markierung wie bei manueller Zahlung und zusätzlich die Verschiebung ins Archiv. Das mitgelieferte historische Handbuch beschreibt die Verwendung einer am Lieferanten hinterlegten Zahlungsweise. Der gegenwärtige manuelle Zahlungspfad setzt ausschließlich das Bezahlt-Flag und protokolliert die Aktion. Der Abschluss verlangt zusätzlich einen Dateianhang sowie Waren- und Rechnungsfreigabe. Die neutrale Diagnoseprobe zeichnet diese Zustände auf. Für die spätere Produktentscheidung sind der auslösende Freigabeschritt und der Zeitpunkt des Archivierens zu bestimmen. [Diagnosepatch](F06607/regression.patch) · [Tooltip](https://github.com/OpenXE-org/OpenXE/blob/c450f8d071e4c73243cdae4c1c523f10fea3827b/languages/german/tooltip.php#L1436-L1441) · [Manuelle Zahlung und Abschluss](https://github.com/OpenXE-org/OpenXE/blob/c450f8d071e4c73243cdae4c1c523f10fea3827b/www/pages/verbindlichkeit.php#L1481-L1532) · [Historisches Handbuch](https://github.com/OpenXE-org/OpenXE/blob/c450f8d071e4c73243cdae4c1c523f10fea3827b/userdata/wiki/XentralHandbuch/default/verbindlichkeit)

## Reproduktion

Die PHP-Dateien in den Feldordnern werden per CLI mit einer isolierten, aktualisierten OpenXE-Demoinstallation ausgeführt. Der gemeinsame Bootstrap liest die OpenXE-Konfiguration und erwartet die ausdrücklich benannte Testdatenbank `openxe_test_f06606` bzw. `openxe_test_f06607`. `OPENXE_TEST_ROOT` kann auf das Installationsverzeichnis gesetzt werden. Die Proben verwenden Testbelege, vergeben Belegnummern und sollten je Ausgangsvergleich gegen eine frische Demo-Datenbank laufen. Die beiden Patches enthalten eigenständig ausführbare Skripte und benötigen den Bootstrap dieses Auditordners nicht.

Im abschließenden kombinierten Test wurden drei weitere Wege mit eingeschaltetem und ausgeschaltetem Flag jeweils bis zum gespeicherten Rechnungsdatensatz ausgeführt: Belegerstellung aus der Adresse, Abo-Rechnung und Beleg-Stapelimport. Alle sechs Rechnungen wurden freigegeben. Bei eingeschaltetem Flag stand jeweils „bezahlt“ in der Datenbank, bei ausgeschaltetem Flag blieb der Zahlungsstatus leer. [Prüfprogramm](F06606/zusatzwege.php) · [Messdaten](F06606/zusatzwege.json)
