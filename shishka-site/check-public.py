"""Read-only release checks against the venue's published HTTPS site."""
import json
from datetime import datetime, timedelta, timezone
from urllib.request import Request, urlopen
from urllib.parse import urlencode

ORIGIN = "https://shishka.shop/"

def read(path):
    req = Request(ORIGIN + path, headers={"User-Agent": "Shishka release check", "Cache-Control": "no-cache"})
    with urlopen(req, timeout=20) as response:
        return response.read(), response.headers

def main():
    home, headers = read("")
    assert b'id="menu-search"' in home and b'data-open-floor' in home
    assert "frame-ancestors 'none'" in headers.get("Content-Security-Policy", "")
    assert headers.get("X-Content-Type-Options", "").lower() == "nosniff"
    account, _ = read("account.html")
    assert all(key in account for key in [b'id="my-visits"', b'id="stock-buy"', b'id="panel-settings"'])
    worker, _ = read("captcha-worker.js?v=1")
    assert b"crypto.subtle.digest" in worker
    state, _ = read("api/index.php?action=state")
    guest = json.loads(state)
    assert guest["user"] is None and guest["csrf"] and isinstance(guest["methods"], dict)
    room, _ = read("room.json")
    venue_time = timezone(timedelta(hours=3))
    tomorrow = (datetime.now(venue_time) + timedelta(days=1)).date().isoformat()
    query = urlencode({"action":"floor", "date":tomorrow, "from":"18:00", "to":"20:00"})
    floor, _ = read("api/index.php?" + query)
    available = json.loads(floor)
    assert available["signedIn"] is False and available["admin"] is False
    assert set(available["tables"]) == {row["id"] for row in json.loads(room)}
    assert all(set(row) == {"busy"} and isinstance(row["busy"], bool) for row in available["tables"].values())
    print("Public menu, guest account, CAPTCHA worker, response headers and eight-place floor plan served over HTTPS.")

if __name__ == "__main__":
    main()
