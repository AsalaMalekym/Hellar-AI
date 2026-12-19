"""Verify the guest-facing result of this job without replaying the delivery."""
import hashlib
import html
import json
import os
import re
import time
from http.client import HTTPException


def fingerprint(rows):
    encoded = json.dumps(rows, sort_keys=True, separators=(",", ":"), allow_nan=False)
    return hashlib.sha256(encoded.encode()).hexdigest()


def remember(kind, payload):
    # Share only a timestamp and a digest of public fields between steps of one job.
    path = os.environ.get("GITHUB_ENV")
    if not path or kind not in ("snapshot", "retail"):
        return
    try:
        if kind == "snapshot":
            line = "SHISHKA_CHECK_STOCK=%d" % payload["updatedAt"]
        else:
            rows = {r["id"]: [r["price"], r["stopped"]] for r in payload["rows"]}
            if not rows or len(rows) != len(payload["rows"]):
                raise ValueError()
            line = "SHISHKA_CHECK_RETAIL=%d:%s" % (payload["at"], fingerprint(rows))
        with open(path, "a", encoding="utf-8") as env:
            print(line, file=env)
    except (OSError, KeyError, TypeError, ValueError):
        # A local receipt failure after a successful rename must not trigger another upload.
        print("::warning::Could not prepare the public %s check." % kind)


def retail_matches(body, expected):
    tags = re.findall(rb'<meta name="retail-menu" content="([^"]*)" data-as-of="([0-9]+)">', body)
    if len(tags) != 1:
        return False
    content, stamp = tags[0]
    rows = json.loads(html.unescape(content.decode()))
    return bool(rows) and isinstance(rows, dict) and stamp.decode()+":"+fingerprint(rows) == expected


def stock_matches(body, expected):
    data = json.loads(body)
    return (isinstance(data, dict) and isinstance(data.get("brands"), list)
            and type(data.get("updatedAt")) is int and str(data["updatedAt"]) == expected)


def verify(get, pause=time.sleep):
    # The REG.RU release also runs the notification step, without any staged exports.
    for label, key, path, matches in (
        ("Retail", "SHISHKA_CHECK_RETAIL", "", retail_matches),
        ("Stock", "SHISHKA_CHECK_STOCK", "api/index.php?action=assortment", stock_matches),
    ):
        expected = os.environ.get(key)
        if not expected:
            continue
        for attempt in range(2):
            try:
                body = get(path)
                if body and matches(body, expected):
                    print(label + " confirmed on the public site for this export.")
                    break
                reason = "different public data" if body else "no usable response"
            except (OSError, HTTPException, ValueError, TypeError, RecursionError):
                reason = "read or format error"
            if not attempt:
                pause(4)
        else:
            print("::warning::%s not confirmed after two public checks (%s)." % (label, reason))
