"""Wake the host's notification job using an expiring capability delivered over private FTPS."""
import hashlib
import importlib.util
import os
import secrets
import sys
import time
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import Request, urlopen
from delivery_check import verify

# Public CI logs must never contain a Telegram response, a URL with bot
# credentials, a booking count, a guest name, or arbitrary HTTP header values.
STATES = {
    "ok", "pending", "failed", "module_missing", "configuration_missing",
    "configuration_invalid", "not_private", "forbidden", "route_mismatch",
    "migrated", "network", "rate_limited", "unauthorized", "rejected",
    "unavailable", "invalid_response",
}


def check_reply(status, headers, expected):
    value = headers.get("X-Shishka-Booking-Telegram")
    state = value if value in STATES else "unverified"
    print(f"Booking Telegram status: {state}.")
    if status != 204 or state not in expected:
        raise RuntimeError(f"Venue notifications not confirmed (HTTP {status}, Telegram {state}).")


# Do not replay older staff alerts during the staged cutover. The public
# deployment itself also runs this client after all PHP files are in place.
if os.environ.get("GITHUB_ACTIONS") == "true" and time.time() < 1798394400:
    import json
    with urlopen(f"https://shishka.shop/shishka-health.json?check={time.time_ns()}", timeout=12) as receipt:
        revision = json.load(receipt)["revision"]
    if revision in {
        "32c832ec509458013f88338043fc0a9a479b6d92",
        "b3a0c149cd1bbe91635c6eafd97394bc8c2d24b6",
    }:
        print("Deferring the staff queue until visit expiry checks are published.")
        sys.exit(0)

spec = importlib.util.spec_from_file_location("stock_delivery", Path(__file__).with_name("publish-stock.py"))
delivery = importlib.util.module_from_spec(spec)
spec.loader.exec_module(delivery)
nonce = secrets.token_hex(32)
ticket = {"digest": hashlib.sha256(nonce.encode()).hexdigest(), "expires": int(time.time()) + 120}
expected = {"ok"}
delivery.publish("dispatch", ticket)
req = Request("https://shishka.shop/api/dispatch.php", data=b"", headers={"X-Shishka-Tick":nonce})
try:
    with urlopen(req, timeout=80) as response:
        check_reply(response.status, response.headers, expected)
except HTTPError as error:
    with error:
        check_reply(error.code, error.headers, expected)
    raise
print("Venue notification job completed.")

# Check applied data only after the host has acknowledged the tick. Retry GETs only.
if os.environ.get("SHISHKA_CHECK_RETAIL") or os.environ.get("SHISHKA_CHECK_STOCK"):
    sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
    from monitor import get
    verify(get)
