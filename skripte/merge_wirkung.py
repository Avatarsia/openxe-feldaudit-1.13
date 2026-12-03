"""Uebernimmt die statische Wirkungspruefung (462 sichtbare Felder) ins Feldaudit 1.13.

Aufruf: python -X utf8 merge_wirkung.py <Audit-Verzeichnis> <wirkung-Verzeichnis>
"""
import json
import re
import sys
from collections import Counter
from pathlib import Path

base, wdir = Path(sys.argv[1]), Path(sys.argv[2])
DATUM = "2026-12-03"
PRE = "Codepruefung " + DATUM + " (git grep auf 7835fcbaa): "
J = dict(ensure_ascii=False, separators=(",", ":"))

ENTSCHEID = {
    "BEHALTEN": "Behalten (Funktion belegt)",
    "ENTFERNBAR": "Entfernungskandidat",
    "REPARIEREN": "Reparaturkandidat",
    "UNKLAR": "Codepruefung offen",
}

res = {}
for f in sorted(wdir.glob("result_*.json")):
    for x in json.loads(f.read_text(encoding="utf-8")):
        res[x["id"]] = x
assert len(res) == 462, len(res)


def anwenden(r):
    x = res.get(r.get("id"))
    if not x or r.get("gruppe") != "Feldverzeichnis":
        return False
    assert r.get("oberflaechenpruefung") == "Sichtbar – Wirkung prüfen", r["id"]
    u = x["urteil"]
    r["entfernungsentscheid"] = ENTSCHEID[u]
    r["codepruefung"] = PRE + x["begruendung"]
    r["belege"] = list(dict.fromkeys(list(r.get("belege") or []) + list(x["belege"])))
    r.setdefault("gleiche_sichtbare_eingabe", [r["id"]])
    if u == "BEHALTEN":
        r["oberflaechenpruefung"] = "Sichtbar mit belegter Funktion"
    elif u == "ENTFERNBAR":
        r["oberflaechenpruefung"] = "Sichtbar – Entfernung prüfen"
    return True


audit_p = base / "audit.json"
audit = json.loads(audit_p.read_text(encoding="utf-8"))
n = sum(anwenden(r) for r in audit["feldverzeichnis"])
assert n == 462, n
fv = audit["feldverzeichnis"]
ep = audit["entfernungspruefung"]
gepr = [r for r in fv if r.get("entfernungsentscheid") in ENTSCHEID.values() or r.get("entfernungsentscheid") in (
    "Entfernen überschreibt Bestandswert", "Fachentscheidung offen")]
erste = [r for r in gepr if r["gleiche_sichtbare_eingabe"][0] == r["id"]]
ep["sichtbare_bedienelemente"] = len(erste)
ep["ergebnis"] = dict(Counter(r["entfernungsentscheid"] for r in erste))
ep["kandidaten"] = sorted(r["id"] for r in erste if r["entfernungsentscheid"] == "Entfernungskandidat")
ep["reparaturkandidaten"] = sorted(r["id"] for r in erste if r["entfernungsentscheid"] == "Reparaturkandidat")
ep["wirkungspruefung"] = {
    "datum": DATUM,
    "umfang": "Alle 462 Vorkommen mit Status 'Sichtbar – Wirkung prüfen', statisch per git grep/git show auf 7835fcbaa "
              "(11 Pakete nach Template). Kein Laufzeittest.",
    "ergebnis": dict(Counter(res[i]["urteil"] for i in res)),
    "regeln": "BEHALTEN = erreichbare Wirkung belegt (inkl. reiner Anzeige-/Statusfelder). ENTFERNBAR = kein erreichbarer "
              "Leser oder nur Anfrage an Alt-Hersteller ('fachlich' in Begruendung). REPARIEREN = gemeinte Funktion mit "
              "Leser, Verarbeitung defekt. UNKLAR = Wirkung haengt von externem Dienst ab.",
    "nebenbefunde": [
        "versandpakete_stapelverarbeitung: POST status wird ohne Whitelist in UPDATE uebernommen (www/pages/versandpakete.php:522-523); "
        "per GetPOST real_escape_string-escaped und gequotet, daher keine SQL-Injection, nur ungepruefte Statuswerte.",
        "AmaInvoice schreibt Zahlungsweise in auftrag.versandart (classes/Modules/AmaInvoice/Service/AmaInvoiceService.php:504).",
        "Abolauf-Cron ruft GetRechnungsArray auf, das SubscriptionModule nicht hat (SubscriptionCycleFullTask).",
        "dateien.php:323 prueft undefinierte Variable; Titel/Beschreibung werden in DateienEdit nie gespeichert.",
        "kontorahmen: jeder POST mit auswahl[] loescht markierte Konten ohne Rueckfrage.",
        "class.navigation_edit.php:63 unquotierte Array-Keys -> Error unter PHP 8.",
        "adresse.php:4993 und korrespondenz: MailSend mit nie gesetzten Variablen (Projekt bzw. Empfaenger).",
        "USt-Pruefung: Dialog-SPEICHERN ruft cmd=save ohne case in AdresseUstprf (adresse_ustprf.tpl:253).",
    ],
}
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
assert m == 462, m
fl_p.write_text("\n".join(out) + "\n", encoding="utf-8", newline="")

ix_p = base / "index.html"
with open(ix_p, encoding="utf-8", newline="") as f:
    h = f.read()
mt = re.search(r"const rows=(\[.*?\]);(\r?\n)const el=", h, re.S)
rows = json.loads(mt.group(1))
k = sum(anwenden(r) for r in rows)
assert k == 462, k
h = h[:mt.start(1)] + json.dumps(rows, **J) + h[mt.end(1):]

# Reparaturkandidaten als eigene Ansicht
ersetzungen = [
    ('<button id="remove">Entfernungskandidaten</button>',
     '<button id="remove">Entfernungskandidaten</button><button id="repair">Reparaturkandidaten</button>'),
    ("function inGroup(x,v){if(v==='Kandidaten')",
     "function inGroup(x,v){if(v==='Reparatur')return x.entfernungsentscheid==='Reparaturkandidat'&&x.gleiche_sichtbare_eingabe[0]===x.id;if(v==='Kandidaten')"),
    ("el('remove').setAttribute('aria-pressed',group==='Kandidaten');",
     "el('remove').setAttribute('aria-pressed',group==='Kandidaten');el('repair').setAttribute('aria-pressed',group==='Reparatur');"),
    ("el('remove').onclick=()=>{el('q').value='';el('st').value='';tabs('Kandidaten')};",
     "el('remove').onclick=()=>{el('q').value='';el('st').value='';tabs('Kandidaten')};el('repair').onclick=()=>{el('q').value='';el('st').value='';tabs('Reparatur')};"),
]
for alt, neu in ersetzungen:
    if neu in h:
        continue
    assert h.count(alt) == 1, alt
    h = h.replace(alt, neu)
with open(ix_p, "w", encoding="utf-8", newline="") as f:
    f.write(h)

print("uebernommen:", n, ep["wirkungspruefung"]["ergebnis"])
print("gesamt sichtbar geprueft:", ep["sichtbare_bedienelemente"], ep["ergebnis"])
print("oberflaeche:", ob.get("anzahl"))
