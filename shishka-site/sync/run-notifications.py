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
    "unavailable", "invalid_response", "verified", "verified_migration",
    "members_changed", "unconfirmed", "save_failed", "configuration_changed",
}


def check_reply(status, headers, expected):
    value = headers.get("X-Shishka-Booking-Telegram")
    state = value if value in STATES else "unverified"
    print(f"Booking Telegram status: {state}.")
    if status != 204 or state not in expected:
        raise RuntimeError(f"Venue notifications not confirmed (HTTP {status}, Telegram {state}).")


spec = importlib.util.spec_from_file_location("stock_delivery", Path(__file__).with_name("publish-stock.py"))
delivery = importlib.util.module_from_spec(spec)
spec.loader.exec_module(delivery)
nonce = secrets.token_hex(32)
ticket = {"digest": hashlib.sha256(nonce.encode()).hexdigest(), "expires": int(time.time()) + 120}
expected = {"ok"}
# One release-only smoke check, delivered via the existing short-lived capability.
# A database marker on the host prevents repeat sends even on a job retry.
if os.environ.get("GITHUB_EVENT_NAME") == "push" and int(time.time()) < 1798394400:
    ticket["booking_check"] = "staff-route-20261227"
    expected = {"verified", "verified_migration"}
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
