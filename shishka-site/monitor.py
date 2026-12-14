"""Small public GET checks for shishka.shop. Never print response bodies, sessions or guest data."""
import json
import re
import sys
import time
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.request import HTTPRedirectHandler, Request, build_opener

ORIGIN = "https://shishka.shop/"
PUBLIC = Path(__file__).parent / "public"
TIMEOUT = 8
MAX_BODY = 600000


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


http = build_opener(NoRedirect())


def get(path):
    req = Request(ORIGIN + path, headers={"User-Agent": "Shishka Uptime Monitor", "Cache-Control": "no-cache"})
    with http.open(req, timeout=TIMEOUT) as response:
        body = response.read(MAX_BODY + 1)
        return body if response.status == 200 and 0 < len(body) <= MAX_BODY else b""


def page(body, account):
    number = re.search(rb"\$venuePhone = '(\+7 [0-9() -]+)'", (PUBLIC / "api/pages/_contact.php").read_bytes())[1]
    dial = b"tel:+" + re.sub(rb"\D", b"", number)
    marker = b'id="panel-visits"' if account else b'id="menu-search"'
    return (marker in body and b'id="site-entry"' not in body and b"Fatal error" not in body
            and re.findall(rb'href="(tel:[^"]+)"', body) == [dial] * (1 if account else 3)
            and body.count(number) == (2 if account else 4)
            and (b'captcha.js?' in body if account else b'data-open-floor' in body))


def state(data):
    return 'user' in data and data['user'] is None and bool(data.get('csrf'))


def floor(data):
    expected = {p["id"] for p in json.loads((PUBLIC / "room.json").read_bytes())}
    return (data.get("signedIn") is False and data.get("admin") is False and bool(data.get("slot"))
            and set(data["tables"]) == expected
            and all(type(t["busy"]) is bool for t in data["tables"].values()))


def assortment(data):
    if not isinstance(data.get("brands"), list) or "updatedAt" not in data:
        return False
    stamp = data["updatedAt"]
    if stamp is None:
        print("::warning::Guest catalogue has no usable stock snapshot. Check the stock delivery job.")
    elif type(stamp) is int:
        age = int((time.time() - stamp) // 60)
        print(f"Catalogue: stock snapshot age {age} minutes")
        if age > 60 or age < -2:
            print("::warning::Stock delivery is delayed or timestamp is invalid. Check the separate sync job.")
    else:
        return False
    return True


def check(name, path, contract):
    for attempt in range(2):
        then = time.monotonic()
        try:
            if contract(get(path)):
                ms = int(1000 * (time.monotonic() - then))
                print(f"OK {name} ({ms} ms)")
                return True
            problem = "unexpected response"
        except HTTPError as exc:
            problem = f"HTTP {exc.code}"
            exc.close()
        except (URLError, OSError, ValueError, TypeError, KeyError, AttributeError, IndexError) as exc:
            problem = type(exc).__name__
        if attempt == 0:
            print(f"Rechecking {name} after {problem}")
            time.sleep(4)
    print(f"::error::{name} failed twice ({problem})")
    return False


def main():
    probes = [
        ("Guest menu and phone", "", lambda b: page(b, False)),
        ("Account and phone", "account.html", lambda b: page(b, True)),
        ("Menu script", "menu.js", lambda b: b"menu-search" in b),
        ("Booking script", "floor.js", lambda b: b"ShishkaFloor" in b),
        ("Guest session", "api/index.php?action=state", lambda b: state(json.loads(b))),
        ("Hours", "api/index.php?action=hours", lambda b: len(json.loads(b)["week"]) == 7),
        ("Floor availability", "api/index.php?action=floor&initial=1", lambda b: floor(json.loads(b))),
        ("Menu availability", "api/index.php?action=assortment", lambda b: assortment(json.loads(b))),
    ]
    failures = sum(not check(*probe) for probe in probes)
    print(f"Site checks passed: {len(probes)-failures}/{len(probes)}")
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
