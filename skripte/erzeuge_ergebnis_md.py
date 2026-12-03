"""Erzeugt ERGEBNIS.md aus audit/audit.json. Aufruf: python -X utf8 skripte/erzeuge_ergebnis_md.py ."""
import json
import sys
from pathlib import Path

base = Path(sys.argv[1])
a = json.loads((base / "audit" / "audit.json").read_text(encoding="utf-8"))
ep = a["entfernungspruefung"]
fv = {r["id"]: r for r in a["feldverzeichnis"]}
GH = "https://github.com/openxe-org/openxe/blob/" + a["upstream"] + "/"


def zelle(s):
    return (s or "").replace("|", "\\|").replace("\n", " ")


def beleg(r):
    for b in r.get("belege", []):
        if ":" in b and not b.startswith("laufzeit"):
            p, z = b.rsplit(":", 1)
            return "[%s](%s%s#L%s)" % (b, GH, p, z)
    return ""


def tabelle(ids):
    zeilen = ["| ID | Menüpfad | Feld | Schlüssel | Begründung | Beleg |", "|---|---|---|---|---|---|"]
    for i in sorted(ids, key=lambda i: (fv[i]["pfad"], i)):
        r = fv[i]
        grund = (r.get("codepruefung") or r.get("entfernungstest") or "").split("): ", 1)[-1]
        schluessel = "`%s`" % zelle(r["schluessel"]) if r["schluessel"] else "–"
        zeilen.append("| %s | %s | %s | %s | %s | %s |" % (
            i, zelle(r["pfad"]), zelle(r["beschriftung"]) or "–", schluessel, zelle(grund), beleg(r)))
    return "\n".join(zeilen)


erg = ep["ergebnis"]
teile = [
    "# Ergebnis Feldaudit OpenXE 1.13",
    "",
    "Erzeugt aus `audit/audit.json` (Upstream `%s`)." % a["upstream"],
    "",
    "| Urteil | Anzahl |",
    "|---|---|",
] + ["| %s | %d |" % (k, v) for k, v in sorted(erg.items(), key=lambda kv: -kv[1])] + [
    "",
    "## Entfernungskandidaten (%d)" % len(ep["kandidaten"]),
    "",
    "Kein erreichbarer Code in 1.13 nutzt Wert oder Aktion. Kandidaten mit Vermerk \"fachlich\" haben eine technische "
    "Wirkung, die in OpenXE keinen Sinn mehr ergibt (z. B. Anfrage an den früheren Hersteller).",
    "",
    tabelle(ep["kandidaten"]),
    "",
    "## Reparaturkandidaten (%d)" % len(ep["reparaturkandidaten"]),
    "",
    "Funktion ist gemeint und wird gelesen, die Verarbeitung ist defekt. Nicht entfernen.",
    "",
    tabelle(ep["reparaturkandidaten"]),
    "",
    "## Fachentscheidung offen (%d)" % len(ep.get("fachentscheidungen", [])),
    "",
    "Technisch ohne Wirkung in OpenXE, aber Entfernen ist keine reine Aufräumarbeit: Der Wert geht über die REST-API "
    "hinaus, oder das Element ist unfertig und könnte fertiggebaut werden. Vor einer Umsetzung klären.",
    "",
    tabelle(ep.get("fachentscheidungen", [])),
    "",
    "## Codeprüfung offen",
    "",
    tabelle([i for i, r in fv.items() if r.get("entfernungsentscheid") == "Codepruefung offen"]),
    "",
    "## Nebenbefunde",
    "",
] + ["- " + n for n in ep["codepruefung"]["nebenbefunde"] + ep["wirkungspruefung"]["nebenbefunde"]] + [""]
(base / "ERGEBNIS.md").write_text("\n".join(teile), encoding="utf-8")
print(erg, len(ep["kandidaten"]), len(ep["reparaturkandidaten"]))
