# NOT-TO-DO

| Datum | Tags | Fehler | Vermeidung |
|---|---|---|---|
| 2026-12-03 | audit,php,leser | F04948 als tot eingestuft, weil nur der Controller der Seite (produktion_edit) geprueft wurde; das Formular postet an produktion_position | Beim Leser-Check immer das `action`-Ziel des umgebenden `<form>` (module/action) aufloesen und dort suchen, nicht im Modul der anzeigenden Seite |
| 2026-12-03 | audit,api | Gespeicherte Felder mit REST-API-Ausgabe als entfernbar eingestuft | API-Resource-Treffer (classes/Modules/Api) nie als "reines Durchreichen" abtun: Kategorie "Fachentscheidung offen" |
| 2026-12-03 | audit | Felder mit gelesenem Wert und nur auskommentierter Verarbeitung (array_multisort) oder UI-Versprechen (Tooltip DSGVO) als entfernbar eingestuft | Gelesen + Verarbeitung auskommentiert/fehlend + Label verspricht Funktion = Reparaturkandidat; JS-Navigation zaehlt als Wirkung |
