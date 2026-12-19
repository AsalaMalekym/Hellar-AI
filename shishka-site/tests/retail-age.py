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
