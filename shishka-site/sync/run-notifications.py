"""Wake the host's notification job using an expiring capability delivered over private FTPS."""
import hashlib
import importlib.util
import os
import secrets
import sys
import time
from pathlib import Path
from urllib.request import Request, urlopen
from delivery_check import verify

spec = importlib.util.spec_from_file_location("stock_delivery", Path(__file__).with_name("publish-stock.py"))
delivery = importlib.util.module_from_spec(spec)
spec.loader.exec_module(delivery)
nonce = secrets.token_hex(32)
delivery.publish("dispatch", {"digest":hashlib.sha256(nonce.encode()).hexdigest(),"expires":int(time.time())+120})
req = Request("https://shishka.shop/api/dispatch.php", data=b"", headers={"X-Shishka-Tick":nonce})
with urlopen(req,timeout=80) as response:
    if response.status != 204: raise RuntimeError("Notification job did not acknowledge the tick.")
print("Venue notification job completed.")

# Check applied data only after the host has acknowledged the tick. Retry GETs only.
if os.environ.get("SHISHKA_CHECK_RETAIL") or os.environ.get("SHISHKA_CHECK_STOCK"):
    sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
    from monitor import get
    verify(get)
