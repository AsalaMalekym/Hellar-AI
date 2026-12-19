"""Isolated test of the two GitHub steps. No Saby, website or mail requests."""
import html
import io
import json
import os
import sys
import tempfile
from contextlib import redirect_stdout
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]/"sync"))
from delivery_check import remember, verify, retail_matches, stock_matches

def page(at=123456, rows=None):
    if rows is None:
        rows = {"two":[420, True], "one":[370, False]}
    tag = '<meta name="retail-menu" content="%s" data-as-of="%d">'
    return (tag % (html.escape(json.dumps(rows)), at)).encode()

with tempfile.TemporaryDirectory() as temp, patch.dict(os.environ, {}, clear=True):
    env = Path(temp)/"step.env"
    os.environ["GITHUB_ENV"] = str(env)
    remember("dispatch", {"digest":"do-not-copy"})
    remember("retail-problem", {"code":"offline"})
    verify(lambda path: sys.exit("Unexpected request without a delivery"))
    assert not env.exists()
    remember("snapshot", {"updatedAt":123450,"warehouses":["private"]})
    remember("retail", {"at":123456, "rows":[
        {"id":"one","key":"private","price":370,"stopped":False},
        {"id":"two","key":"private","price":420,"stopped":True}]})
    lines = env.read_text()
    assert "private" not in lines and "one" not in lines and "two" not in lines
    os.environ.update(dict(l.split("=", 1) for l in lines.splitlines()))
    expected = os.environ["SHISHKA_CHECK_RETAIL"]
    assert retail_matches(page(), expected)
    for wrong in [page(123450), page()+page(), page(rows={}), page(rows={"one":[370, False]}),
                  page(rows={"one":[371,False],"two":[420,True]}),
                  page(rows={"one":[370,False],"two":[420,False]})]:
        assert not retail_matches(wrong, expected)
    stock = b'{"updatedAt":123450,"brands":[]}'
    assert stock_matches(stock, "123450") and not stock_matches(stock, "123449")
    calls = []
    def read(path):
        calls.append(path)
        if len(calls)==1:
            raise TimeoutError()
        return stock if path else page()
    output = io.StringIO()
    with redirect_stdout(output):
        verify(read, lambda _: None)
    assert calls == ["","","api/index.php?action=assortment"]
    assert output.getvalue().count("confirmed on the public site")==2
    output = io.StringIO()
    with redirect_stdout(output):
        verify(lambda path: stock if path else b'broken', lambda _: None)
    assert "::warning::Retail" in output.getvalue() and "Stock confirmed" in output.getvalue()
print("Delivery checks passed with isolated fixtures.")
