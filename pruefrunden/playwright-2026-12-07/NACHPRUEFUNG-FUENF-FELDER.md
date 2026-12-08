# Nachprüfung der fünf Feldbegründungen

**Audit-Urteil für OpenXE 1.13 auf `7835fcbaa`: Alle fünf bleiben Entfernungskandidaten für die Oberfläche.** Die Fundstellen belegen Anzeige, Persistenz und Migration. Die lokale Prüfung fand keinen durch die Schalter aktivierten Tracker, Telemetrieversand oder Freigabeschritt im geprüften Auftragsimport. Beim Entfernen der Controls müssen die Speicherhandler angepasst werden, wenn vorhandene Werte erhalten bleiben sollen.

| Feld-ID | Belegte Wirkung | Ergebnis der Gegenprobe |
|---|---|---|
| F02432 · Google Analytics | `DataServices()` liest `dataprotection/googleanalytics` für die Checkbox. Bei fehlendem Wert initialisiert der Getter ihn mit 1. | Aktivieren änderte den angezeigten Zustand. Auf den vier geprüften Seiten blieben die eingebundenen Skriptpfade gleich. Kein externer Browserrequest wurde versucht. |
| F02433 · Xentral-Verbesserungsprogramm | Gleicher Ablauf für `dataprotection/improvement`, ebenfalls mit Initialwert 1. | Auch bei einzeln aktivierter Teilnahme kein zusätzlicher Browserrequest. Die Suche im Audit-Commit ergab keinen Telemetrie-Sender, der diesen Schlüssel auswertet. |
| F02434 · HubSpot | `DataServices()` zeigt einen vorhandenen Wert an und deaktiviert die Checkbox. Ein gewöhnlicher Speichervorgang setzt einen zuvor gesetzten Wert auf 0, weil der Browser das deaktivierte Feld auslässt. | Die separate CRM-Integration nutzt ihre eigene HubSpot-Konfiguration und ihren eigenen API-Client. Der Datenschutzhaken wird dort nicht abgefragt. Ein externer CRM-Sync war nicht Bestandteil des Tests. |
| F01662 · Warteschlangenname | Die Account-Maske liest und speichert den Namen. Auch `ApiAccountService` nutzt den DTO-Getter bei INSERT und UPDATE. Die Migration übernimmt den alten Firmenwert. | Mit beiden Namen entstand der Testauftrag unmittelbar. Im geprüften Code ließ sich keine Auswahl einer Zielqueue anhand dieses Namens nachweisen. |
| F01663 · Import-Warteschlange | Die gleichen Pfade verarbeiten das Aktivierungsflag. | Bei ein- und ausgeschaltetem Flag meldete `AuftragCreate` Erfolg. Alle vier Aufträge waren unmittelbar in der DB freigegeben und hatten jeweils eine Position. |

### Lokaler A/B-Test am 7. Dezember 2026

Frische Demo-DB, Source-Modus auf `7835fcbaa99115d6a429e2f9d917e6e084bdbef0`, PHP 8.5.13. Die drei Datenschutzwerte wurden in der Reihenfolge Google Analytics, Xentral, HubSpot als `000`, `100`, `010`, `001` und `111` gespeichert. Jeder Durchlauf verwendete einen frischen Browserkontext und prüfte Dienste, Datenschutzerklärung, Startseite und Adressliste. In allen 20 Seitenaufrufen stimmten die Skriptpfade je Seite überein. Kein externer HTTP(S)-Request erreichte die Browser-Interception. Die Messung erfasst ausschließlich Browsertraffic; Aussagen zu serverseitigen Verbrauchern beruhen auf der Quellprüfung. Die Datenschutzerklärung enthält statischen Xentral-Text über Analytics und HubSpot.

| Queue aktiv | Gespeicherter Name | API-Belegnummer | DB-Status | Positionen |
|---|---|---|---|---:|
| 0 | Eingang-A | 200005 | freigegeben | 1 |
| 1 | Eingang-A | 200006 | freigegeben | 1 |
| 1 | Eingang-B | 200007 | freigegeben | 1 |
| 0 | Eingang-B | 200008 | freigegeben | 1 |

Derselbe lokale API-Account sendete vier authentifizierte `AuftragCreate`-Requests mit identischem Beleginhalt. Vor jedem Request wurden beide Accountwerte in der DB kontrolliert. Alle Antworten hatten HTTP 200 und OpenXE-Erfolgscode 1. Der Test belegt den Legacy-Auftragsimport im unveränderten Upstream. Externe Erweiterungen und weitere Importarten waren nicht Teil des Laufzeittests.

**Weglassprobe.** Nach Entfernen der drei Datenschutz-Controls aus dem gerenderten Formular und regulärem Speichern wechselten die Werte von `1/1/1` auf `0/0/0`. Beim Aktualisieren eines API-Accounts ohne die beiden Queue-Parameter wechselten `1 / Eingang-Alt` auf `0 / leer`. Die UI kann deshalb nur dann ohne diese Nebenwirkung bereinigt werden, wenn ein fehlender Parameter im jeweiligen Speicherpfad den bestehenden Wert erhält.

### Codebelege

- [Datenschutz-Controller mit Initialwerten, Speicherung und Anzeige](https://github.com/OpenXE-org/OpenXE/blob/7835fcbaa99115d6a429e2f9d917e6e084bdbef0/www/pages/dataprotection.php#L57-L164) und [statischer Erklärungstext](https://github.com/OpenXE-org/OpenXE/blob/7835fcbaa99115d6a429e2f9d917e6e084bdbef0/www/pages/content/dataprotection_list.tpl#L78-L107)
- [HubSpot-API-Client](https://github.com/OpenXE-org/OpenXE/blob/7835fcbaa99115d6a429e2f9d917e6e084bdbef0/classes/Modules/Hubspot/HubspotClientService.php#L68-L95) und [Konfigurationsprüfung im Kontaktsync](https://github.com/OpenXE-org/OpenXE/blob/7835fcbaa99115d6a429e2f9d917e6e084bdbef0/classes/Modules/Hubspot/Scheduler/HubspotPullContactsTask.php#L612-L625)
- [AJAX-Speicherpfad](https://github.com/OpenXE-org/OpenXE/blob/7835fcbaa99115d6a429e2f9d917e6e084bdbef0/www/pages/api_account.php#L165-L243), [DTO-Getter beim Schreiben](https://github.com/OpenXE-org/OpenXE/blob/7835fcbaa99115d6a429e2f9d917e6e084bdbef0/classes/Modules/ApiAccount/Service/ApiAccountService.php#L36-L103), [Migration](https://github.com/OpenXE-org/OpenXE/blob/7835fcbaa99115d6a429e2f9d917e6e084bdbef0/www/pages/api.php#L290-L362) und [Beleganlage](https://github.com/OpenXE-org/OpenXE/blob/7835fcbaa99115d6a429e2f9d917e6e084bdbef0/www/pages/api.php#L8885-L8972)
