# Auftrag: Wirkungspruefung sichtbarer OpenXE-Felder (statisch)

Repo: lokaler Clone von https://github.com/openxe-org/openxe (Git). Analysiere AUSSCHLIESSLICH Commit 7835fcbaa (OpenXE 1.13 upstream)
per `git grep <muster> 7835fcbaa -- <pfade>` und `git show 7835fcbaa:<pfad>`.
NUR LESEN im Repo: kein checkout, keine Datei-Edits im Repo, kein commit. Einzige Schreibaktion: deine Ergebnisdatei (s. u.).

Ziel des Audits: herausfinden, welche SICHTBAREN Bedienelemente aus der Oberflaeche entfernt werden koennen, ohne dass etwas
kaputtgeht oder vermisst wird. Gespeicherte Werte, die kein Code liest, sind irrelevant.

Eingabe: Batch-Datei (JSON-Liste). Pro Feld: id, pfad (Menue), beschriftung, schluessel (name/id), typ, belege (Quellstellen,
erste = Render-Stelle), befund (bisherige Analyse), laufzeit (Laufzeitbeobachtung, z. B. ausgeloester Request).

Pro Feld pruefen:
1. Wie wird es verarbeitet? (Form-POST -> Handler, JS-Event/AJAX -> Handler, Filter fuer DataTable/SQL, Button-Aktion, Speicher-
   Pfad in DB/Konfiguration, Widget-Gen).
2. Wird der Wert/die Aktion von erreichbarem Code mit Wirkung verwendet? (Datensatz aendert sich, Filter greift, Export/PDF/Mail,
   Konfigurationswert wird an anderer Stelle gelesen). Bei Konfigurationswerten: Leser des Schluessels suchen.
3. Urteil:
   - BEHALTEN: erreichbare Wirkung belegt (Wirkung in 1 Satz).
   - ENTFERNBAR: keine erreichbare Wirkung (Handler fehlt/auskommentiert/Modul fehlt, Wert wird nie gelesen, Attrappe).
   - REPARIEREN: Feld ist fachlich gemeint und hat einen Leser, aber die Verarbeitung ist kaputt (Fehler benennen).
   - UNKLAR: nur wenn nach angemessener Suche keine Entscheidung moeglich; benennen, was fehlt.
   Felder mit gleicher Mechanik (z. B. Filter-Checkboxen derselben Tabelle) duerfen gemeinsam belegt werden, Urteil trotzdem pro id.
   Keine Behauptung ohne pfad:zeile aus 7835fcbaa. Effizient arbeiten: pro Template/Modul einmal den Handler lesen.

Ausgabe: Schreibe UTF-8-JSON nach <ERGEBNIS> (gleiches Verzeichnis wie die Batch-Datei, Name result_NN.json):
[{"id":"F01179","urteil":"BEHALTEN|ENTFERNBAR|REPARIEREN|UNKLAR","begruendung":"1-3 Saetze, Deutsch, ohne Umlaute ok","belege":["pfad:zeile", ...]}]
Genau ein Eintrag pro id der Batch-Datei. Danach JSON validieren (python -c "import json;json.load(open(...,encoding='utf-8'))").
Antwort an mich: nur Zaehlung pro Urteil, Liste ENTFERNBAR/REPARIEREN-ids mit 5-Wort-Grund, Auffaelligkeiten. Max 25 Zeilen.
