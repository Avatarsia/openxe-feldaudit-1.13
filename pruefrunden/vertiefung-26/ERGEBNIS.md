# Nachprüfung der 26 Entfernungskandidaten

| Ergebnis | Anzahl | Felder und Entscheidung |
|---|---:|---|
| Im geprüften Ablauf ohne beobachtete Wirkung | 12 | **F02926** Schriftgröße des Brieftexts. **F03020, F03026** globale Briefpapier-Schalter für Arbeitsnachweis und Reisekosten, dort steuert das einzelne Dokument den Hintergrund. **F03175, F03180** Standard-Aufwandskonto und Kundennummernpräfix im DATEV-Export. **F03261, F03262** Unterproduktionen abschließen und Produktionskorrektur. **F03268, F03273** Scanmodus im Wareneingang und Etikettendrucker für Paketbelege. **F03283, F03284** Mitarbeiterauswahl bei der Wiedervorlage und Artikelbild in der Packmaske. **F04885** Placetel Shared Secret beim ausgehenden Anruf und beim Abruf des Kontos. Diese zwölf bleiben Kandidaten für das Entfernen aus der Standardoberfläche. |
| Verwendung nachgewiesen | 11 | **F09788–F09793** sind über die Legacy-Projekt-API lesbar und schreibbar. Beim Speichern ohne die sechs Eingabefelder wurden alle sechs auf null gesetzt. **F03018, F03019, F03021, F03022** werden von „Standardtexte laden“ gesetzt und verändern die Druckausgabe mit passenden Altdaten bzw. ergänztem Schema. **F03336** steuert die Lagerbezeichnung im Retourenformular bei vorhandenem Zusatzmodul. Die Folgen für bestehende Nutzer und Anbindungen sprechen gegen eine pauschale Entfernung. |
| Der vollständige Arbeitsablauf ist offen | 3 | **F03260, F03263** betreffen den Übergang vom Auftrag zur Produktion. Die sichtbare Stapelaktion ruft eine fehlende Methode auf. **F03287** betrifft die automatische Proformarechnung für Exportaufträge. Die erforderliche Modulfunktion fehlt im geprüften Standard. Ein belastbarer Vergleich bis zum fertigen Beleg steht aus. |

Die Prüfungen beziehen sich auf OpenXE 1.13 bei `7835fcbaa`. Die Aussage zu den zwölf Kandidaten gilt für die untersuchten Standardabläufe. Bei Placetel wurden die beiden ausgehenden Anfragen lokal abgefangen. Ein externer Dienst, ein individuelles Modul oder ein direkt zugreifendes Auswertungssystem kann zusätzliche Verwendungen haben.

Für die Druck- und Kassenfelder wurden 20 Dokumentvarianten sowie pro POS-Feld die Zustände 0, 1 und erneut 0 verglichen. Für die betrieblichen Felder wurden 28 Konfigurationsvarianten ausgeführt. Die Prüfroutinen für beide Gruppen wurden unabhängig wiederholt. Die Berichte dokumentieren je Feld den Umfang, die kontrollierten Gegenproben und die verwendeten Test-Doubles. [Druck und Kasse](dokumente-kasse/ERGEBNIS.md) · [Produktion, Buchhaltung, Lager und Telefonie](betrieb/ERGEBNIS.md)

Die Reparaturkandidaten aus dem ursprünglichen Audit werden mit ihrem jeweiligen Pull Request im Upstream geführt. [Sammel-Issue #336](https://github.com/OpenXE-org/OpenXE/issues/336)


## Verifikation der Reparaturen

17 getrennte Fork-Branches stehen 17 Upstream-PRs gegenüber. 16 enthalten Reparaturen, ein Draft dokumentiert die offene Entscheidung zur Verbindlichkeit. Auf dem kombinierten Stand der Reparaturen bestanden alle 46 Tests der Playwright-Originalsuite, ohne übersprungene Tests. Zusätzlich wurden die konkreten Fehler mit gezielten Prüfungen verglichen. [PR-Stände und Testliste](pr-verifikation.json) · [Zahlungsstatus und Abnahme](zahlungsstatus/ERGEBNIS.md)
