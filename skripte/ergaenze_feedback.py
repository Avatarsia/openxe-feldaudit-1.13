"""Uebernimmt die Nachpruefung nach Forum-Feedback (2026-12-03) ins Feldaudit 1.13.

Aufruf: python -X utf8 skripte/ergaenze_feedback.py audit
Aendert audit.json, felder.jsonl und die rows-Daten in index.html konsistent. Idempotent.
"""
import json
import re
import sys
from collections import Counter
from pathlib import Path

base = Path(sys.argv[1])
PRE = "Nachpruefung nach Feedback 2026-12-03 (git grep auf 7835fcbaa): "
J = dict(ensure_ascii=False, separators=(",", ":"))
BEH, ENT, REP, FACH, OFFEN = ("Behalten (Funktion belegt)", "Entfernungskandidat", "Reparaturkandidat",
                              "Fachentscheidung offen", "Codepruefung offen")
OBERFLAECHE = {BEH: "Sichtbar mit belegter Funktion", ENT: "Sichtbar – Entfernung prüfen",
               REP: "Sichtbar – Wirkung prüfen", FACH: "Sichtbar – Wirkung prüfen"}

updates = {}


def setze(ids, entscheid, text, belege, ergaenzen=False):
    for i in ids:
        updates[i] = (entscheid, text, belege, ergaenzen)


# 1. False Positives
setze(["F04948"], BEH,
      PRE + "Korrektur: Das Formular postet nicht an produktion_edit, sondern an "
      "index.php?module=produktion_position&action=edit&produktion=[PRODUKTION_ID] (produktion_edit.tpl:247). "
      "produktion_position_edit verarbeitet jedes nicht-leere submit, liest artikel/menge per GetInput, prueft gegen "
      "die Planmenge und schreibt in produktion_position (produktion_position.php:161-212). Ohne das Feld lassen sich "
      "keine Produktionspositionen anlegen.",
      ["www/pages/content/produktion_edit.tpl:247", "www/pages/produktion_position.php:161",
       "www/pages/produktion_position.php:201"])
setze(["F02477"], BEH,
      PRE + "Korrektur: Der Button wechselt per JS zurueck auf Tab 0 (datei_neudirekt.tpl:86). Das ist eine bewusste "
      "Navigationshilfe und damit eine Wirkung im Sinne der Auditregel, kein totes Feld.",
      ["www/pages/content/datei_neudirekt.tpl:86"])
setze(["F05552"], ENT,
      " Hinweis fuer die Umsetzung: Nur den Legacy-Navigationsteil entfernen (shopexport_navigation.tpl, "
      "class.navigation_edit.php, Button in shopexport_export.tpl:29). Der Name schritt1 ist im selben Modul der "
      "aktive Submit 'Verbindung pruefen' (shopexport_export.tpl:62, gelesen in shopexport.php:320).",
      ["www/pages/content/shopexport_export.tpl:62", "www/pages/shopexport.php:320"], ergaenzen=True)

# 2. Fachentscheidung: REST-API liefert gespeicherte Werte aus
API = (" Der Wert wird gespeichert und ueber die REST-API ausgeliefert ({stelle}). Entfernen aus der Maske kann "
       "bestehende API-Integrationen betreffen; vorher klaeren.")
setze(["F01507", "F01508"], FACH,
      PRE + "Keine fachliche Wirkung in OpenXE selbst." + API.format(stelle="AddressResource.php:260-261"),
      ["classes/Modules/Api/Resource/AddressResource.php:260"])
setze(["F01739"], FACH,
      PRE + "Keine fachliche Wirkung in OpenXE selbst (Schneller Wareneingang fehlt in 1.13)."
      + API.format(stelle="ArticleResource.php:341"),
      ["classes/Modules/Api/Resource/ArticleResource.php:341"])

# 2. Fachentscheidung: unfertige UI-Elemente
UNFERTIG = (" Technisch wirkungslos, aber ein unfertiges Element statt einer Xentral-Altlast: Fertigbauen oder "
            "Entfernen ist eine Produktentscheidung.")
for i in ["F01501", "F01502", "F01503", "F01504", "F04300", "F04301", "F04927", "F06477", "F04275"]:
    setze([i], FACH, UNFERTIG, [], ergaenzen=True)

# 2. Reparaturkandidaten
setze(["F06606"], REP,
      PRE + "zahlungsweisen.automatischbezahlt wird gespeichert (setAutoPayed) und per REST-API ausgeliefert "
      "(PaymentMethodResource.php:44, 75), aber kein Geschaeftscode setzt Rechnungen auf bezahlt, obwohl Label und "
      "Tooltip das versprechen. Reparieren statt entfernen; Entfernen wuerde zudem API-Integrationen betreffen.",
      ["classes/Modules/Api/Resource/PaymentMethodResource.php:44", "classes/Modules/Api/Resource/PaymentMethodResource.php:75"])
setze(["F06607"], REP,
      PRE + "zahlungsweisen.automatischbezahltverbindlichkeit wird gespeichert (setAutoPayedLiability) und per "
      "REST-API ausgeliefert (PaymentMethodResource.php:45, 76), aber Verbindlichkeiten werden nie auf bezahlt gesetzt. "
      "Reparieren statt entfernen.",
      ["classes/Modules/Api/Resource/PaymentMethodResource.php:45", "classes/Modules/Api/Resource/PaymentMethodResource.php:76"])
setze(["F01193"], REP,
      PRE + "beschreibungersetzten wird gespeichert und per REST-API ausgeliefert (ArticleSubscriptionResource.php:18, "
      "187), der Abolauf uebernimmt aber immer nur aa.beschreibung und liest das Flag nicht. Die gemeinte Funktion "
      "(Beschreibungstext im Abo ersetzen) fehlt in der Verarbeitung; reparieren statt entfernen.",
      ["classes/Modules/Api/Resource/ArticleSubscriptionResource.php:18",
       "classes/Modules/Api/Resource/ArticleSubscriptionResource.php:187"])
setze(["F03435"], REP,
      PRE + "dsgvoversandunternehmen wird von keinem Paketmarken- oder Carrier-Code gelesen. Label und Tooltip "
      "(tooltip.php:819) versprechen aber, E-Mail und Telefon nicht an Versanddienstleister zu uebergeben. "
      "Ein stilles Entfernen waere datenschutzrelevant: entweder in den Carrier-Modulen umsetzen oder bei Entfernung "
      "deutlich in den Release Notes kommunizieren.",
      ["languages/german/tooltip.php:819"])
SORT = ["F03571", "F03577", "F03583", "F03589", "F03595", "F03601", "F03607", "F03613", "F03619", "F03625"]
setze(SORT, REP,
      PRE + "ProjektUebersicht liest projektfreifeldNsort vollstaendig ein und baut das Sortierarray auf "
      "(projekt.php:1963-1971); nur der eigentliche Sortieraufruf array_multisort ist auskommentiert (projekt.php:1975). "
      "Artikel- und Adressfreifelder sortieren aktiv. Reparatur: Sortierung wieder aktivieren. Die Felder "
      "projektfreifeldNtabelle und projektfreifeldNbreite bleiben Entfernungskandidaten.",
      ["www/pages/projekt.php:1963", "www/pages/projekt.php:1975"])

# 3. Offene Punkte ergaenzen
setze(["F03455"], OFFEN,
      " Ergaenzung: firmendaten.php:1348-1349 liest lizenz noch, um den Button 'Update starten' einzublenden. Er "
      "verlinkt update.php, das in 1.13 unter www/ fehlt; der Button fuehrt ins Leere und sollte mit aufgeraeumt werden.",
      ["www/pages/firmendaten.php:1348"], ergaenzen=True)

NEBEN_ERSATZ = {
    "Abolauf-Cron ruft GetRechnungsArray auf":
        "Abolauf-Cron (SubscriptionCycleFullTask) und SubscriptionCycle/Bootstrap.php:99 instanziieren die Klasse "
        "Aboabrechnung, die in 1.13 nirgends definiert ist (nicht nur GetRechnungsArray fehlt). Auch "
        "widget.abrechnungsartikel.php:21 ruft new Aboabrechnung auf.",
    "adresse.php:4993 und korrespondenz":
        "adresse.php:4993: MailSend mit nie gesetzter Projekt-Variable. korrespondenz.php:146: ConvertFromDB setzt "
        "$data['an'], MailSend liest das undefinierte $data['to']; im Fehlerfall meldet Zeile 150 trotzdem "
        "'Die E-Mail wurde erfolgreich versendet.' (als error-div).",
    "PCI:":
        "PCI: kreditkarte_nummer und kreditkarte_pruefnummer (CVV) sind in auftrag, angebot, gutschrift echte Spalten "
        "(database/struktur.sql, object.gen.*). In DocumentOffer-/DocumentSalesOrder-/DocumentCreditNoteResource ist "
        "die CVV-Spalte bereits auskommentiert, im DB-Schema, in Widgets und im Docuvita-Mapping "
        "(database_mapping.php:815, 931, 1333) aber noch vorhanden. CVV-Speicherung ist nach PCI-DSS unzulaessig. "
        "Gesondert pruefen.",
}


def anwenden(r):
    u = updates.get(r.get("id"))
    if not u or r.get("gruppe") != "Feldverzeichnis":
        return False
    entscheid, text, belege, ergaenzen = u
    if r.get("entfernungsentscheid") != entscheid:
        r.setdefault("entfernungsentscheid_vor_feedback", r.get("entfernungsentscheid"))
    if ergaenzen:
        if text not in r.get("codepruefung", ""):
            r["codepruefung"] = r.get("codepruefung", "") + text
    elif r.get("codepruefung") != text:
        r.setdefault("codepruefung_vor_feedback", r.get("codepruefung", ""))
        r["codepruefung"] = text
    r["entfernungsentscheid"] = entscheid
    if entscheid in OBERFLAECHE:
        r["oberflaechenpruefung"] = OBERFLAECHE[entscheid]
    r["belege"] = list(dict.fromkeys(list(r.get("belege") or []) + belege))
    return True


audit_p = base / "audit.json"
audit = json.loads(audit_p.read_text(encoding="utf-8"))
fv = audit["feldverzeichnis"]
n = sum(anwenden(r) for r in fv)
assert n == len(updates), (n, len(updates))
ep = audit["entfernungspruefung"]
erste = [r for r in fv if r.get("entfernungsentscheid") in (BEH, ENT, REP, FACH, OFFEN)
         and r["gleiche_sichtbare_eingabe"][0] == r["id"]]
ep["sichtbare_bedienelemente"] = len(erste)
ep["ergebnis"] = dict(Counter(r["entfernungsentscheid"] for r in erste))
ep["kandidaten"] = sorted(r["id"] for r in erste if r["entfernungsentscheid"] == ENT)
ep["reparaturkandidaten"] = sorted(r["id"] for r in erste if r["entfernungsentscheid"] == REP)
ep["fachentscheidungen"] = sorted(r["id"] for r in erste if r["entfernungsentscheid"] == FACH)
ep["feedback_nachpruefung"] = {
    "datum": "2026-12-03",
    "quelle": "Rueckmeldung zum Forumspost, jeder Punkt per git grep/git show auf 7835fcbaa nachgeprueft",
    "aenderungen": {i: u[0] for i, u in sorted(updates.items())},
}
for liste in (ep["codepruefung"]["nebenbefunde"], ep["wirkungspruefung"]["nebenbefunde"]):
    for k, s in enumerate(liste):
        for anfang, neu in NEBEN_ERSATZ.items():
            if s.startswith(anfang):
                liste[k] = neu
ob = audit.get("oberflaechenpruefung", {})
if "anzahl" in ob:
    ob["anzahl"] = dict(Counter(r.get("oberflaechenpruefung") for r in fv if r.get("oberflaechenpruefung")))
audit_p.write_text(json.dumps(audit, **J), encoding="utf-8", newline="")

fl_p = base / "felder.jsonl"
out, m = [], 0
for ln in fl_p.read_text(encoding="utf-8").splitlines():
    r = json.loads(ln)
    m += anwenden(r)
    out.append(json.dumps(r, **J))
assert m == len(updates), m
fl_p.write_text("\n".join(out) + "\n", encoding="utf-8", newline="")

ix_p = base / "index.html"
with open(ix_p, encoding="utf-8", newline="") as f:
    h = f.read()
mt = re.search(r"const rows=(\[.*?\]);(\r?\n)const el=", h, re.S)
rows = json.loads(mt.group(1))
k = sum(anwenden(r) for r in rows)
assert k == len(updates), k
h = h[:mt.start(1)] + json.dumps(rows, **J) + h[mt.end(1):]
ersetzungen = [
    ('<button id="repair">Reparaturkandidaten</button>',
     '<button id="repair">Reparaturkandidaten</button><button id="fach">Fachentscheidung offen</button>'),
    ("function inGroup(x,v){if(v==='Reparatur')",
     "function inGroup(x,v){if(v==='Fach')return x.entfernungsentscheid==='Fachentscheidung offen'&&x.gleiche_sichtbare_eingabe[0]===x.id;if(v==='Reparatur')"),
    ("el('repair').setAttribute('aria-pressed',group==='Reparatur');",
     "el('repair').setAttribute('aria-pressed',group==='Reparatur');el('fach').setAttribute('aria-pressed',group==='Fach');"),
    ("el('repair').onclick=()=>{el('q').value='';el('st').value='';tabs('Reparatur')};",
     "el('repair').onclick=()=>{el('q').value='';el('st').value='';tabs('Reparatur')};el('fach').onclick=()=>{el('q').value='';el('st').value='';tabs('Fach')};"),
]
for alt, neu in ersetzungen:
    if neu in h:
        continue
    assert h.count(alt) == 1, alt
    h = h.replace(alt, neu)
with open(ix_p, "w", encoding="utf-8", newline="") as f:
    f.write(h)

print("aktualisiert:", n, "Felder;", ep["sichtbare_bedienelemente"], "sichtbar;", ep["ergebnis"])
