"""Private read-only Retail bridge. Never print raw API replies, keys or names."""
import json
import subprocess
from pathlib import Path

HERE = Path(__file__).parent
CODES = {'stock-auth','stock-rights','stock-format','stock-source','retail-default','retail-point','retail-empty','retail-error'}

def read(env):
    test = subprocess.run(['php', str(HERE/'retail-check.php')], env={}, capture_output=True, timeout=10)
    if test.returncode:
        return 'fixture', []
    run = subprocess.run(['php', str(HERE/'retail.php')], env=env, capture_output=True, timeout=120)
    if run.returncode:
        code = run.stderr.decode(errors='replace').strip()
        return code if code in CODES else 'retail-error', []
    return 'ok', json.loads(run.stdout)['items']

def sync(env):
    code, rows = read(env)
    if code != 'ok':
        print('::warning::Retail price list unavailable: '+code)
        return
    print('Retail read: %d rows, %d with sales price.' % (len(rows),sum(r['price'] is not None for r in rows)))
