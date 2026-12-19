"""Publish a sanitized balance snapshot over the site's existing private FTPS channel."""
import ftplib
import hashlib
import io
import json
import math
import os
import re
import secrets
import ssl
import subprocess
import sys
import time
from pathlib import Path
from delivery_check import remember

PREFIX = b"<?php http_response_code(404); exit; __halt_compiler();\n"
ERRORS = {"stock-auth", "stock-rights", "stock-format", "stock-warehouse", "stock-source"}
WAREHOUSE_ERRORS = {"stock-no-companies", "stock-no-warehouses", "stock-warehouse-not-found"}

def clean_group(raw):
    warehouse = raw["warehouse"]
    if not isinstance(warehouse, str) or not warehouse or not isinstance(raw["items"], list):
        raise ValueError("stock-format")
    items = []
    for item in raw["items"]:
        name, category, unit, qty = (item[k] for k in ("name", "category", "unit", "quantity"))
        if not all(isinstance(s, str) for s in (name, category, unit)) or not name:
            raise ValueError("stock-format")
        if qty is not None and (type(qty) not in (int, float) or not math.isfinite(qty)):
            raise ValueError("stock-format")
        key = item["key"]
        if not isinstance(key,str) or not re.fullmatch(r"[0-9a-f]{64}", key):
            raise ValueError("stock-format")
        items.append({"key":key,"name":name, "category":category, "unit":unit, "quantity":qty})
    key = raw["key"]
    if not isinstance(key,str) or not re.fullmatch(r"[0-9a-f]{64}", key):
        raise ValueError("stock-format")
    return {"key":key,"warehouse":warehouse,"items":items}

def stock_data(raw):
    groups = [clean_group(group) for group in raw["warehouses"]]
    if not groups or len({g["key"] for g in groups}) != len(groups):
        raise ValueError("stock-format")
    first = next((g for g in groups if g["warehouse"].casefold() == "табак"), groups[0])
    return {"warehouses":groups,"warehouse":first["warehouse"],"items":first["items"],"updatedAt":int(raw["updatedAt"])}

def publish(kind, payload):
    data = PREFIX + json.dumps(payload, ensure_ascii=False, allow_nan=False).encode("utf-8")
    for attempt in range(2):
        # A timed-out rename may already have succeeded. Never replay it.
        rename_started = False
        try:
            # The destination denies HTTP access. Even temporary files have a PHP refusal prefix.
            with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=25) as ftp:
                ftp.connect("server244.hosting.reg.ru", 21)
                ftp.login(os.environ["FTP_USER"], os.environ["FTP_PASSWORD"])
                ftp.prot_p()
                ftp.cwd("api/stock-cache")
                temporary = "stage-" + secrets.token_hex(16) + ".php"
                try:
                    ftp.storbinary("STOR " + temporary, io.BytesIO(data))
                    rename_started = True
                    ftp.rename(temporary, kind + ".php")
                except Exception:
                    try:
                        ftp.delete(temporary)
                    except ftplib.all_errors:
                        pass
                    raise
                if kind == "snapshot" and os.environ.get("GITHUB_EVENT_NAME") == "workflow_dispatch":
                    received = hashlib.sha256()
                    ftp.retrbinary("RETR snapshot.php", received.update)
                    if received.digest() != hashlib.sha256(data).digest():
                        raise RuntimeError("The stored balance snapshot differs from the export.")
                    print("Verified the delivered snapshot on the site host.")
            remember(kind, payload)
            return
        except TimeoutError:
            if kind != "snapshot" or attempt or rename_started:
                raise
            print("Stock upload timed out before rename. Retrying once on a new connection.")
            time.sleep(5)


def main():
    env = {k:v for k,v in os.environ.items() if k.startswith("SABY_") or k in ("PATH","LANG","LC_ALL")}
    # A transport failure for balances must not be reported as a Retail API failure.
    try:
        return balances(env)
    finally:
        try:
            import retail
            retail.sync(env, publish)
        except Exception:
            print("::warning::Retail staging incomplete. Previous menu retained.")


def balances(env):
    command = ["php", str(Path(__file__).with_name("export.php"))]
    run = subprocess.run(command, capture_output=True, env=env)
    # Retry only the read-only export, before publishing a snapshot or a problem marker.
    if run.returncode == 1 and run.stderr.strip() == b"stock-source":
        print("Stock source unavailable. Retrying the read once in 60 seconds.", flush=True)
        time.sleep(60)
        run = subprocess.run(command, capture_output=True, env=env)
    try:
        if run.returncode:
            code = run.stderr.decode(errors="replace").strip()
            if code in WAREHOUSE_ERRORS:
                print("Saby warehouse selection:", code, file=sys.stderr)
                code = "stock-warehouse"
            raise ValueError(code if code in ERRORS else "stock-source")
        source = json.loads(run.stdout)
        snapshot = stock_data(source)
        menu_count = source.get("menuCount")
    except (KeyError, TypeError, ValueError) as error:
        code = str(error) if str(error) in ERRORS else "stock-format"
        publish("problem", {"error":code, "lastAttempt":int(time.time())})
        print("Stock export:", code, file=sys.stderr)
        return 1
    publish("snapshot", snapshot)
    if type(menu_count) is int:
        print(f"Matched {menu_count} guest menu entries.")
    else:
        print("::warning::No usable menu assortment in this export.")
    groups = snapshot["warehouses"]
    quantities = [row for group in groups for row in group["items"] if row["quantity"] is not None]
    categories = {row["category"] for row in quantities if row["category"]}
    print(f"Delivered {len(groups)} warehouses, {len(categories)} categories and {len(quantities)} quantity records.")
    return 0

if __name__ == "__main__":
    sys.exit(main())
