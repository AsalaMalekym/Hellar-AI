"""Small public GET checks for shishka.shop. Never print response bodies, sessions or guest data."""
import html
import json
import re
import sys
import time
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.request import HTTPRedirectHandler, Request, build_opener
from sync.delivery_check import refresh_data

ORIGIN = "https://shishka.shop/"
PUBLIC = Path(__file__).parent / "public"
MENU = (PUBLIC / "api/pages/menu.php").read_bytes()

def script_path(name):
    paths = re.findall(rb'<script\s+src="(' + re.escape(name.encode('ascii')) + rb'(?:\?v=[\w.-]+)?)"', MENU)
    if len(paths) != 1:
        raise ValueError("Missing or duplicate script in menu template: " + name)
    return paths[0]


CATALOG = script_path("catalog.js")
MENU_JS = script_path("menu.js")
FLOOR_JS = script_path("floor.js")


def linked_scripts(body):
    # The guest page must load each expected version exactly once.
    scripts = re.findall(rb'<script\s+src="([^"]+)"', body)
    for expected in (CATALOG, MENU_JS, FLOOR_JS):
        name = expected.partition(b"?")[0]
        if [src for src in scripts if src.partition(b"?")[0] == name] != [expected]:
            return False
    return scripts.index(CATALOG) < scripts.index(MENU_JS)


def same_script(body, path):
    # Git checkout and FTPS can differ in line endings. Never execute remote JS.
    local = PUBLIC / path.partition(b"?")[0].decode("ascii")
    required = (b"menu-search", b"retail-menu") if path == MENU_JS else (b"ShishkaFloor",)
    return (all(marker in body for marker in required)
            and body.replace(b"\r\n", b"\n") == local.read_bytes().replace(b"\r\n", b"\n"))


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


def retail_age(stamp, now):
    if not stamp:
        print("::warning::Retail price snapshot has no confirmed timestamp.")
        return
    age = now-stamp
    print(f"Retail: applied price snapshot age {age//60} minutes ({age} seconds total)")
    if age < -120 or age > 3600:
        print("::warning::Check the applied Retail price snapshot separately from warehouse delivery.")
    elif age > 900:
        print("Retail: price snapshot older than one scheduled interval.")


def approved_rows(rows, allowed):
    return isinstance(rows, dict) and rows.keys() <= allowed.keys() and all(
        isinstance(row, list) and len(row) == 2 and type(row[0]) is int and 0 < row[0] <= 100000
        and type(row[1]) is bool for row in rows.values())


def refresh(body, initial):
    now, at, rows = refresh_data(body)
    if not initial:
        return False
    stamp, previous, allowed = initial
    if at < stamp or not approved_rows(rows, allowed) or not previous.keys() <= rows.keys():
        return False
    # A newer export may land between GETs. At equal timestamps only stop flags can expire.
    if at != stamp:
        return True
    if rows.keys() != previous.keys():
        return False
    return all(price == rows[key][0] and
               (stopped == rows[key][1] or (stopped and now - at > 3600))
               for key, (price, stopped) in previous.items())


def page(body, account, initial=None):
    number = re.search(rb"\$venuePhone = '(\+7 [0-9() -]+)'", (PUBLIC / "api/pages/_contact.php").read_bytes())[1]
    dial = b"tel:+" + re.sub(rb"\D", b"", number)
    marker = b'id="panel-visits"' if account else b'id="menu-search"'
    if account and b'id="stock-apply"' not in body:
        return False
    if not account:
        if not linked_scripts(body) or b'captcha.js' in body:
            return False
        retail = re.search(rb'<meta name="retail-menu" content="([^"]*)"(?: data-as-of="([0-9]{1,12})")?>', body)
        if not retail:
            return False
        rows = json.loads(html.unescape(retail[1].decode("utf-8")))
        allowed = {c["id"]: c["price"] for c in read_cards((PUBLIC / "catalog.js").read_bytes())
                   if type(c["price"]) is int}
        if rows != [] and not approved_rows(rows, allowed):
            return False
        if initial is not None:
            initial[:] = [int(retail[2] or 0), rows or {}, allowed]
        print(f"Retail: {len(rows)} public price bindings")
        if rows:
            retail_age(int(retail[2] or 0), int(time.time()))
            changed = sum(row[0] != allowed[key] for key, row in rows.items())
            stopped = sum(row[1] for row in rows.values())
            print(f"Retail: {changed} prices differ from fallback, {stopped} stopped")
        else:
            print("::warning::Retail bindings absent. Guest menu uses the approved static catalogue.")
        for host in (b"vk.ru", b"telegram.me"):
            pattern = rb'href="https://' + re.escape(host) + rb'/[^"]+"'
            links = sorted(re.findall(pattern, MENU))
            if not links or sorted(re.findall(pattern, body)) != links:
                return False
    return (marker in body and b'id="site-entry"' not in body and b"Fatal error" not in body
            and re.findall(rb'href="(tel:[^"]+)"', body) == [dial] * (1 if account else 3)
            and body.count(number) == (2 if account else 4)
            and (b'captcha.js?' in body if account else b'data-open-floor' in body))


def read_cards(body):
    # Read the data as JSON. Never execute scripts downloaded from the site.
    match = re.fullmatch(rb'(?:\s*//[^\n]*\n)*\s*window\.shishkaMenu\s*=\s*(\[.*\])\s*;?\s*', body, re.S)
    return json.loads(match[1].decode("utf-8")) if match else None


def menu_cards(body):
    cards = read_cards(body)
    if not cards or cards != read_cards((PUBLIC / "catalog.js").read_bytes()):
        return False
    fields = ("id", "name", "group", "family", "image")
    for card in cards:
        if not isinstance(card, dict) or not card.get("price"):
            return False
        if not all(isinstance(card.get(k), str) and card[k].strip() for k in fields):
            return False
    return len({card["id"] for card in cards}) == len(cards)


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
        seconds = int(time.time()) - stamp
        age = seconds // 60
        print(f"Catalogue: stock snapshot age {age} minutes ({seconds} seconds total)")
        if seconds > 3600 or seconds < -120:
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
        except (URLError, OSError, ValueError, TypeError, KeyError, AttributeError, IndexError, RecursionError) as exc:
            problem = type(exc).__name__
        if attempt == 0:
            print(f"Rechecking {name} after {problem}")
            time.sleep(4)
    print(f"::error::{name} failed twice ({problem})")
    return False


def main():
    initial = []
    probes = [
        ("Guest menu, contacts and phone", "", lambda b: page(b, False, initial)),
        ("Open menu price refresh", "api/index.php?action=retail-menu", lambda b: refresh(b, initial)),
        ("Account and phone", "account.html", lambda b: page(b, True)),
        ("Menu cards", CATALOG.decode("ascii"), menu_cards),
        ("Menu script", MENU_JS.decode("ascii"), lambda b: same_script(b, MENU_JS)),
        ("Booking script", FLOOR_JS.decode("ascii"), lambda b: same_script(b, FLOOR_JS)),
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
