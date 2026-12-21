"""Offline age checks. No traffic, cookies, or sales data."""
import contextlib
import io
import sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import monitor

def report(stamp):
    output=io.StringIO()
    with contextlib.redirect_stdout(output):
        monitor.retail_age(stamp, 100000)
    return output.getvalue()

assert '::warning::' in report(0)
assert '::warning::' in report(100121)
assert '::warning::' not in report(100120)
assert 'older than' not in report(99100)
assert 'older than' in report(99099)
assert '::warning::' not in report(96400)
assert '::warning::' in report(96399)

# Compare the menu a guest has already loaded with its anonymous refresh.
import json
import time
from unittest.mock import patch
from sync import delivery_check as delivery

now = int(time.time())
rows = {"tea": [300, True]}
initial = [now, rows, {"tea": 300, "water": 200}]

def reply(at=now, items=rows, **extra):
    return json.dumps({"now": now, "at": at, "items": items, **extra}).encode()

def accepted(body, baseline=initial):
    try:
        return monitor.refresh(body, baseline)
    except ValueError:
        return False

assert accepted(reply())
assert accepted(reply(now+1, {"tea": [350, False]}))
assert not accepted(reply(now-1))
assert not accepted(reply(now+61))
assert not accepted(reply(now=True))
assert not accepted(reply(now=now-125))
assert not accepted(reply(extra=True))
assert not accepted(reply(None, []))
assert accepted(reply(None, []), [0, {}, {}])
assert not accepted(reply(items={"tea": [350, True]}))
assert not accepted(reply(items={"tea": [300, False]}))
assert accepted(reply(now-3602, {"tea": [300, False]}), [now-3602, rows, initial[2]])
for wrong in ([], {}, {"other":[100, False]}, {"water":[200, False]}, {"tea":[True, False]},
              {"tea":[300, 1]}, {"tea":[300, False, 42]}, {"tea":[0, False]}):
    assert not accepted(reply(now+1, wrong))
expected = str(now) + ":" + delivery.fingerprint(rows)
assert delivery.refresh_matches(reply(), expected)
assert not delivery.refresh_matches(reply(now-1), expected)
assert not delivery.refresh_matches(reply(items={"tea":[300, False]}), expected)

with patch.dict("os.environ", {"SHISHKA_CHECK_RETAIL": expected}, clear=True):
    paths = []
    def fetch(path):
        paths.append(path)
        if not path:
            return ('<meta name="retail-menu" content="{&quot;tea&quot;:[300,true]}" data-as-of="%d">' % now).encode()
        return b'{}' if len(paths) == 2 else reply()
    output = io.StringIO()
    with contextlib.redirect_stdout(output):
        delivery.verify(fetch, pause=lambda _: None)
    assert paths == ["", "api/index.php?action=retail-menu", "api/index.php?action=retail-menu"]
    assert output.getvalue().count("confirmed on the public site") == 2

# Exercise the exact guest URLs without issuing a request.
template = monitor.MENU
assert monitor.linked_scripts(template)
for path in (monitor.CATALOG, monitor.MENU_JS, monitor.FLOOR_JS):
    assert not monitor.linked_scripts(template.replace(path, b"missing.js"))
    stale = path.partition(b"?")[0] + b"?v=old-version"
    assert not monitor.linked_scripts(template.replace(path, stale))
    assert not monitor.linked_scripts(template + b'<script src="' + stale + b'"></script>')
assert not monitor.linked_scripts(template.replace(monitor.CATALOG, b"swap.js")
                                  .replace(monitor.MENU_JS, monitor.CATALOG)
                                  .replace(b"swap.js", monitor.MENU_JS))
for path in (monitor.MENU_JS, monitor.FLOOR_JS):
    script = (monitor.PUBLIC / path.partition(b"?")[0].decode("ascii")).read_bytes()
    assert monitor.same_script(script, path)
    assert monitor.same_script(script.replace(b"\r\n", b"\n").replace(b"\n", b"\r\n"), path)
    assert not monitor.same_script(script[:len(script)//2], path)
    assert not monitor.same_script(b"// menu-search retail-menu ShishkaFloor", path)
