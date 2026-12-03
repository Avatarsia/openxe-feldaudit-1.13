"""Ergaenzt das Feldaudit 1.13 um die statische Codepruefung vom 2026-12-03.

Aufruf: python -X utf8 ergaenze_codepruefung.py <Audit-Verzeichnis>
Aendert audit.json, felder.jsonl und die rows-Daten in index.html konsistent.
"""
import json
import re
import sys
from collections import Counter
from pathlib import Path

base = Path(sys.argv[1])
DATUM = "2026-12-03"
PRE = "Codepruefung " + DATUM + " (git grep auf 7835fcbaa): "
J = dict(ensure_ascii=False, separators=(",", ":"))

FIRMA = "www/pages/firmendaten.php:2203"
LISTE = "www/lib/class.erpapi.php:26893"

updates = {}


def setze(ids, entscheid, text, belege, extra=None):
    for i in ids:
        updates[i] = (entscheid, text, belege, extra or {})


# Produktion (4)
setze(["F03260", "F03261", "F03262", "F03263"], "Entfernungskandidat",
      PRE + "Kein Leser ausserhalb von Feldregistrierung (class.erpapi.php:8723-8726), Feldliste "
      "GetFirmaFieldsCheckbox (class.erpapi.php:26915-26916), Formular (firmendaten.tpl:1272-1275) und Tooltip. "
      "Das Produktionsmodul (www/pages/produktion.php) und auftrag.php action=produktion lesen den Wert nicht. "
      "Das Zuruecksetzen beim Speichern ohne Feld ist daher wirkungslos.",
      ["www/lib/class.erpapi.php:8724", "www/lib/class.erpapi.php:26915", "www/pages/content/firmendaten.tpl:1272"])

# Weitere Systemeinstellungen (6)
sys_belege = {
    "F03268": ["www/pages/firmendaten.php:1546", "www/lib/class.erpapi.php:26969", "www/lib/class.erpapi.php:8469"],
    "F03273": ["www/lib/class.erpapi.php:26914", "www/lib/class.erpapi.php:8286", "languages/german/tooltip.php:694"],
    "F03283": ["www/lib/class.erpapi.php:26895", "www/lib/class.erpapi.php:8536", "languages/german/tooltip.php:777"],
    "F03284": ["www/lib/class.erpapi.php:26919", "www/lib/class.erpapi.php:8734"],
    "F03287": ["www/lib/class.erpapi.php:26919", "www/lib/class.erpapi.php:8735"],
    "F03435": ["www/lib/class.erpapi.php:26915", "www/lib/class.erpapi.php:8707", "languages/german/tooltip.php:819"],
}
sys_text = {
    "F03268": "Einziger Leser baut nur die Select-Vorauswahl (firmendaten.php:1546-1556); der Wareneingang wertet die Optionen nirgends aus. Nebenbefund: Default 'Shopbild' (class.erpapi.php:8469) ist keine gueltige Option.",
    "F03273": "Kein Leser ausserhalb von Formular, Feldliste, Registrierung und Tooltip; Etikettendruck im Wareneingang haengt nicht vom Wert ab.",
    "F03283": "Kein Leser; projekt.php:516 betrifft nur den Benutzerparameter table_wiedervorlage_mitarbeiter, nicht diese Firmeneinstellung.",
    "F03284": "Kein Leser (kein Firmendaten()-Aufruf, kein SQL, kein JS/Template ausser dem Formular).",
    "F03287": "Kein Leser, auch nicht unter Teilnamen; die Proformarechnung fragt den Wert nicht ab.",
    "F03435": "Kein Leser in Paketmarken- oder Carrier-Code; die Einstellung bewirkt in 1.13 nichts, Entfernen nimmt keinen Schutz weg.",
}
for i, b in sys_belege.items():
    setze([i], "Entfernungskandidat", PRE + sys_text[i] + " Das Zuruecksetzen beim Speichern ohne Feld ist daher wirkungslos.", b)

# Projektfreifeld-Sortierung (10)
setze(["F03571", "F03577", "F03583", "F03589", "F03595", "F03601", "F03607", "F03613", "F03619", "F03625"],
      "Entfernungskandidat",
      PRE + "Einziger Leser ist ProjektUebersicht (projekt.php:1963-1971); die Sortierung array_multisort ist in "
      "projekt.php:1975 auskommentiert, $sort wird danach nicht mehr gelesen. Artikel- und Adressfreifelder sortieren "
      "dagegen aktiv (widget.artikel.php:320, widget.adresse.php:342). Laufzeitbefund (unveraenderte Projektansicht) bestaetigt.",
      ["www/pages/projekt.php:1975", "www/pages/projekt.php:1963", "www/pages/firmendaten.php:850"])

# POS (6)
setze(["F09788", "F09789", "F09790", "F09791", "F09792", "F09793"], "Entfernungskandidat",
      PRE + "Kein Leser ausser Widget, ObjectAPI (Getter ungenutzt) und Docuvita-Mapping; der Docuvita-Service ist nirgends "
      "erreichbar. Das POS-Modul fehlt in 1.13 (keine www/pages/pos.php, pos_kassierer.php, kasse.php; LoadModul('pos') "
      "in class.erpapi.php:9947 laeuft ins Leere). Zuruecksetzen beim Speichern ohne Feld ist wirkungslos.",
      ["www/widgets/_gen/widget.gen.projekt.php:594", "www/widgets/templates/_gen/projekt.tpl:484", "www/lib/class.erpapi.php:9947"])

# Nummernkreis Lieferantengutschrift (2 Vorkommen)
setze(["F09735", "F10907"], "Reparaturkandidat",
      PRE + "Wirksam: GetNextNummer liest projekt.next_lieferantengutschrift bei eigenem Nummernkreis "
      "(class.erpapi.php:27628-27632). Fehler: object.gen.projekt.php enthaelt das Feld nicht (keine Property, kein "
      "Select/Update, kein Get/Set), FormHandler::Edit ruft Set/Get nur per method_exists auf. Das Feld zeigt daher "
      "immer leer und verwirft Eingaben. Fix: Feld nach Muster next_verbindlichkeit in object.gen.projekt.php ergaenzen. "
      "Nicht entfernen.",
      ["www/lib/class.erpapi.php:27628", "www/objectapi/mysql/_gen/object.gen.projekt.php:249", "phpwf/plugins/class.formhandler.php:309"])

# sprachebevorzugen
setze(["F03277"], "Entfernungskandidat",
      PRE + "savePreferredLanguage() ist vollstaendig auskommentiert (firmendaten.php:2559-2569); firmendaten hat keine "
      "Spalte sprachebevorzugen (nur user, db_schema.json). Anzeige liest preferredLanguage (firmendaten.php:1536), "
      "das Feld schreibt diesen Wert aber nie. Benutzersprache wird in benutzer.php/welcome.php gepflegt.",
      ["www/pages/firmendaten.php:2559", "www/pages/firmendaten.php:1536", "www/pages/firmendaten.php:968"])

kk_text = (PRE + "Attrappe: Tabelle {t} hat keine kreditkarte_*-Spalten (nur angebot, auftrag, gutschrift, produktion), "
           "object.gen.{t}.php enthaelt 0 Treffer, FormHandler setzt/liest nur per method_exists. Kein Leser in PDF, "
           "Kopieren/Weiterfuehren, Zahlungsverkehr oder API. Das Feld speichert nie etwas; Entfernen verliert nichts.")
kk_rechnung = ["F09915", "F09916", "F09917", "F09918", "F09919", "F09920", "F10924", "F10925"]
setze(kk_rechnung, "Entfernungskandidat", kk_text.format(t="rechnung"),
      ["www/objectapi/mysql/_gen/object.gen.rechnung.php:1", "phpwf/plugins/class.formhandler.php:309", "www/pages/rechnung.php:1954"])
setze(["F10791", "F10792", "F10793"], "Entfernungskandidat", kk_text.format(t="bestellung"),
      ["www/objectapi/mysql/_gen/object.gen.bestellung.php:1", "phpwf/plugins/class.formhandler.php:309", "www/pages/bestellung.php:1650"])

# Neu: weitere Bestellungs-Attrappen im selben Fieldset
neu_bestellung = {"F08667": 300, "F08668": 302, "F08669": 304}
for i, zeile in neu_bestellung.items():
    setze([i], "Entfernungskandidat",
          kk_text.format(t="bestellung") + " Neu aufgenommen: steht im selben Kreditkarten-Fieldset "
          "(_gen/bestellung.tpl:296-309), das bei Zahlungsweise Kreditkarte eingeblendet wird (bestellung.php:1650). "
          "Sichtbarkeit aus Template abgeleitet, nicht im Laufzeittest.",
          ["www/widgets/templates/_gen/bestellung.tpl:%d" % zeile, "www/pages/bestellung.php:1650",
           "www/objectapi/mysql/_gen/object.gen.bestellung.php:1"],
          {"oberflaechenpruefung": "Sichtbar – Entfernung prüfen",
           "sichtbarkeitsnachweis": {"route": "?module=bestellung&action=edit&id=1",
                                     "bedienzustand": "Zahlungsweise Kreditkarte (aus Template abgeleitet)"}})


def anwenden(r):
    u = updates.get(r.get("id"))
    if not u or r.get("gruppe") != "Feldverzeichnis":
        return False
    entscheid, text, belege, extra = u
    if r.get("entfernungsentscheid") and r["entfernungsentscheid"] != entscheid:
        r["entfernungsentscheid_laufzeit"] = r["entfernungsentscheid"]
    r["entfernungsentscheid"] = entscheid
    r["codepruefung"] = text
    r["belege"] = list(dict.fromkeys(list(r.get("belege") or []) + belege))
    r.setdefault("gleiche_sichtbare_eingabe", [r["id"]])
    r.update(extra)
    return True


# audit.json
audit_p = base / "audit.json"
audit = json.loads(audit_p.read_text(encoding="utf-8"))
n = sum(anwenden(r) for r in audit["feldverzeichnis"])
assert n == len(updates), (n, len(updates))
fv = audit["feldverzeichnis"]
ep = audit["entfernungspruefung"]
vis = [r for r in fv if r.get("entfernungsentscheid") in ("Entfernungskandidat", "Entfernen überschreibt Bestandswert",
                                                           "Fachentscheidung offen", "Reparaturkandidat")]
erste = {r["gleiche_sichtbare_eingabe"][0] for r in vis}
ep["sichtbare_bedienelemente"] = len(erste)
ep["ergebnis"] = dict(Counter(r["entfernungsentscheid"] for r in vis if r["id"] in erste))
ep["kandidaten"] = sorted(r["id"] for r in vis if r["id"] in erste and r["entfernungsentscheid"] == "Entfernungskandidat")
ep["codepruefung"] = {
    "datum": DATUM,
    "methode": "Statische Leser-Suche per git grep/git show auf 7835fcbaa (Feldname, Teilnamen, dynamische Feldnamen). "
               "Entfernbar = kein erreichbarer Leser mit Verhaltenswirkung. Ein Zuruecksetzen ungelesener Werte gilt nicht als Hindernis.",
    "umfang": "Nur die sichtbar belegten Bedienelemente der Entfernungspruefung plus 3 Kreditkartenfelder der Bestellung. "
              "Nicht enthalten: 'Sichtbar – Wirkung prüfen' und 'Sichtbarer Einstieg offen'.",
    "umsetzungshinweis": "Grundeinstellungen: Namen aus GetFirmaFieldsCheckbox/GetFirmaFields (class.erpapi.php:26893/26926) "
                         "nehmen und Template-Zeile loeschen, Sortierfelder: 'sort' aus firmendaten.php:850. Projekt: "
                         "unset($this->form->HTMLList[...]) in widget.projekt.php ExtendsForm und Zeilen in _gen/projekt.tpl. "
                         "So bleiben Bestandswerte unveraendert.",
    "nebenbefunde": [
        "PCI: kreditkarte_nummer und kreditkarte_pruefnummer (CVV) sind in auftrag, angebot, gutschrift echte Spalten und "
        "gehen ueber API/Docuvita hinaus; CVV-Speicherung ist nach PCI-DSS unzulaessig. Gesondert pruefen.",
        "wareneingangscanverhalten: Default 'Shopbild' (class.erpapi.php:8469) ist keine gueltige Option.",
        "Tooltips tooltip.php:694, :777, :783, :819 beschreiben Verhalten, das 1.13 nicht umsetzt.",
    ],
}
ob = audit.get("oberflaechenpruefung", {})
if "anzahl" in ob:
    ob["anzahl"] = dict(Counter(r.get("oberflaechenpruefung") for r in fv if r.get("oberflaechenpruefung")))
audit_p.write_text(json.dumps(audit, **J), encoding="utf-8", newline="")

# felder.jsonl
fl_p = base / "felder.jsonl"
lines = fl_p.read_text(encoding="utf-8").splitlines()
out, m = [], 0
for ln in lines:
    r = json.loads(ln)
    m += anwenden(r)
    out.append(json.dumps(r, **J))
assert m == len(updates), m
fl_p.write_text("\n".join(out) + "\n", encoding="utf-8", newline="")

# index.html
ix_p = base / "index.html"
with open(ix_p, encoding="utf-8", newline="") as f:
    h = f.read()
mt = re.search(r"const rows=(\[.*?\]);(\r?\n)const el=", h, re.S)
rows = json.loads(mt.group(1))
k = sum(anwenden(r) for r in rows)
assert k == len(updates), k
h = h[:mt.start(1)] + json.dumps(rows, **J) + h[mt.end(1):]
alt = "if(x.entfernungstest)d.append(txt('p',x.entfernungsentscheid+' · '+x.entfernungstest));"
neu = ("if(x.entfernungstest)d.append(txt('p',(x.entfernungsentscheid_laufzeit||x.entfernungsentscheid)+' · '+x.entfernungstest));"
       "if(x.codepruefung)d.append(txt('p',x.entfernungsentscheid+' · '+x.codepruefung));")
if neu not in h:
    assert h.count(alt) == 1
    h = h.replace(alt, neu)
with open(ix_p, "w", encoding="utf-8", newline="") as f:
    f.write(h)

print("aktualisiert:", n, "Vorkommen")
print("ergebnis:", ep["ergebnis"], "sichtbar:", ep["sichtbare_bedienelemente"], "kandidaten:", len(ep["kandidaten"]))
