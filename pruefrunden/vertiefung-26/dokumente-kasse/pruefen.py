"""Reproduce the local PDF and project XML comparisons. Requires PyMuPDF and Docker."""
import hashlib
import json
import os
import subprocess
from pathlib import Path

import pymupdf

HERE = Path(__file__).resolve().parent
CONTAINER = os.environ.get("AUDIT_DOK_CONTAINER", "oxe-feld-dok-26b-app-1")


def execute(*command):
    return subprocess.check_output(["docker", "exec", CONTAINER, *command])


def measure(kind, variant):
    state = json.loads(execute("php", "-d", "zend.exception_ignore_args=0",
                               "/probe/dokument.php", kind, variant))
    if "bytes" not in state and "renderer_only_bytes" not in state:
        return state
    data = execute("cat", f"/tmp/fieldprobe-{kind}-{variant}.pdf")
    assert len(data) == state.get("bytes", state.get("renderer_only_bytes"))
    with pymupdf.open(stream=data, filetype="pdf") as doc:
        assert len(doc) == 1
        page = doc[0]
        spans = [
            (s["text"], s["size"])
            for block in page.get_text("dict")["blocks"]
            for line in block.get("lines", [])
            for s in line["spans"]
        ]
        state["pdf"] = {
            "pages": len(doc),
            "images": len(page.get_images()),
            "text": page.get_text(),
            "body_font_pt": [size for text, size in spans if "PRUEFBRIEFTEXT" in text],
            "pixels_sha256_72dpi": hashlib.sha256(page.get_pixmap().samples).hexdigest(),
        }
    return state


def main():
    cases = {
        "brief": ["basis", "changed", "control", "auftrag", "firma"],
        "arbeitsnachweis": ["standard", "basis", "header", "footer", "global", "record", "position"],
        "provisionsgutschrift": ["standard", "basis", "header", "footer"],
        "reisekosten": ["basis", "global", "record", "position"],
    }
    results = {kind: {v: measure(kind, v) for v in variants} for kind, variants in cases.items()}
    pos = json.loads(execute("php", "/probe/kasse.php"))
    assert len(pos["felder"]) == 6 and list(pos["module"].values()) == ["null"] * 3
    assert not set(k for k in pos["v1_project_keys"] if k.startswith("pos_"))
    for states in pos["felder"].values():
        assert [set(row.values()) for row in states] == [{"0"}, {"1"}, {"0"}]
    assert pos["count_before"] is False
    for states in pos["count_check"].values():
        assert [row["setting"] for row in states] == [0, 1, 0]
        assert all(row["found"] and not row["next_day"] for row in states)
    brief = results["brief"]
    assert [brief[v]["pdf"]["body_font_pt"] for v in ("basis", "changed", "control")] == [[10], [10], [19]]
    assert brief["basis"]["pdf"]["pixels_sha256_72dpi"] == brief["changed"]["pdf"]["pixels_sha256_72dpi"]
    assert brief["basis"]["pdf"]["pixels_sha256_72dpi"] != brief["control"]["pdf"]["pixels_sha256_72dpi"]
    assert brief["auftrag"]["phase"] == "pdf" and "anrede" in brief["firma"]["error"]
    for kind, marker in [("arbeitsnachweis", "ABN"), ("provisionsgutschrift", "PROV")]:
        r = results[kind]
        assert "error" in r["standard"]
        for variant in ["header", "footer"]:
            token = "TEST" + marker + variant.upper()
            assert token not in r["basis"]["pdf"]["text"] and token in r[variant]["pdf"]["text"]
            assert token not in r["footer" if variant == "header" else "header"]["pdf"]["text"]
    for kind in ["arbeitsnachweis", "reisekosten"]:
        r = results[kind]
        assert "seriennummer" in r["position"]["error"]
        assert [r[v]["pdf"]["images"] for v in ["basis", "global", "record"]] == [1, 1, 0]
        assert r["basis"]["pdf"]["pixels_sha256_72dpi"] == r["global"]["pdf"]["pixels_sha256_72dpi"]
        assert r["basis"]["pdf"]["pixels_sha256_72dpi"] != r["record"]["pdf"]["pixels_sha256_72dpi"]
    defaults = json.loads(execute("php", "/probe/standardtexte.php"))
    assert len(defaults) == 4
    for field, texts in defaults.items():
        assert texts["before"] == "CUSTOM" + field
        assert texts["after"] and texts["after"] != texts["before"]
    evidence = {"source": json.loads(execute("cat", "/var/www/html/gitinfo.json")),
                "mariadb": execute("php", "-r", "require '/probe/bootstrap.php'; "
                                   "echo $sql->query('SELECT VERSION()')->fetchColumn();").decode(),
                "pymupdf": pymupdf.VersionBind, "dokumente": results, "kasse": pos, "standardtexte": defaults}
    (HERE / "messdaten.json").write_text(json.dumps(evidence, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    print(f"{sum(len(v) for v in cases.values())} PDF-Varianten und 18 POS-Zustandswechsel geprueft.")


if __name__ == "__main__":
    main()
