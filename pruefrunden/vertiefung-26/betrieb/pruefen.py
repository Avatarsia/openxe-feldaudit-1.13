"""Fuehrt nur lokale Methodenproben mit eigener kurzlebiger MariaDB aus."""
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys
import time

here = Path(__file__).resolve().parent
source = Path(sys.argv[1]).resolve()
if not (source / "www/pages/produktion.php").is_file():
    raise SystemExit("OpenXE-Quellpfad als erstes Argument uebergeben")
name = "openxe-audit-betrieb-" + secrets.token_hex(5)
env = dict(os.environ, MARIADB_RANDOM_ROOT_PASSWORD="1", MARIADB_USER="probe",
           MARIADB_PASSWORD=secrets.token_urlsafe(27), MARIADB_DATABASE="probe")
subprocess.run(["docker", "run", "--rm", "-d", "--name", name,
                "--label", "com.docker.compose.project=" + name,
                "--tmpfs", "/var/lib/mysql", "-p", "127.0.0.1::3306",
                *[arg for key in ("MARIADB_USER", "MARIADB_PASSWORD", "MARIADB_DATABASE",
                                  "MARIADB_RANDOM_ROOT_PASSWORD") for arg in ("-e", key)],
                "mariadb:10.11@sha256:ce66c7be32a03aabe7241d0a10993a2db827ef652a35d25727d92a832ac8ef73"],
               env=env, check=True, stdout=subprocess.DEVNULL)
try:
    for _ in range(65):
        state = subprocess.run(["docker", "exec", name, "healthcheck.sh", "--connect",
                                "--innodb_initialized"], capture_output=True)
        if state.returncode == 0:
            break
        time.sleep(1)
    else:
        raise RuntimeError("Lokale Test-DB nicht bereit")
    port = subprocess.check_output(["docker", "port", name, "3306"], text=True).strip()
    if not port.startswith("127.0.0.1:"):
        raise RuntimeError("Unerwartete Portbindung")
    env["PROBE_PORT"] = port.split(":")[1]
    env["PROBE_SOURCE"] = str(source)
    run = subprocess.run(["php", "-d", "disable_functions=curl_exec,curl_setopt_array",
                          str(here / "proben.php")], env=env, capture_output=True)
    if run.returncode:
        raise RuntimeError(run.stderr.decode("utf8", errors="replace") + run.stdout.decode("utf8", errors="replace"))
    result = json.loads(run.stdout)
    assert len(result["felder"]) == 13
    (here / "messwerte.json").write_text(json.dumps(result, indent=2, ensure_ascii=False) + "\n", encoding="utf8")
    print("13 Feldproben bestanden.")
finally:
    subprocess.run(["docker", "stop", name], check=True, stdout=subprocess.DEVNULL)
