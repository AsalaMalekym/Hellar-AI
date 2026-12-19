"""Private read-only Retail bridge. Never print raw API replies, keys or names."""
import json
import subprocess
import time
from pathlib import Path

HERE = Path(__file__).parent
CODES = {'stock-auth','stock-rights','stock-format','stock-source','retail-default','retail-unverified','retail-many','retail-ambiguous','retail-schema','retail-point','retail-empty','retail-error'}

def read(env):
    test = subprocess.run(['php', str(HERE/'retail-check.php')], env={}, capture_output=True, timeout=10)
    if test.returncode:
        return 'fixture', []
    run = subprocess.run(['php', str(HERE/'retail.php')], env=env, capture_output=True, timeout=120)
    if run.returncode:
        code = run.stderr.decode(errors='replace').strip()
        return code if code in CODES else 'retail-error', []
    return 'ok', json.loads(run.stdout)['items']

def sync(env, publish):
    try:
        code, rows = read(env)
        matches = select(rows) if code == 'ok' else []
        if rows:
            print('Retail validation: %d rows, %d published, %d safe matches, %d initial price matches.' %
                  (len(rows),sum(r.get('published') is True for r in rows),len(matches),sum(r['initial'] for r in matches)))
        if not matches and code == 'ok':
            code = 'retail-unmatched'
    except Exception:
        matches, code = [], 'retail-error'
    if not matches:
        print('::warning::Retail price list unavailable: '+code)
        publish('retail-problem', {'code':code, 'at':int(time.time())})
        return
    publish('retail', {'at':int(time.time()), 'rows':matches})
    print('Retail delivery: %d validated candidates staged for the host.' % len(matches))

def select(rows):
    import re
    from collections import Counter
    raw = (HERE.parent/'public/catalog.js').read_text(encoding='utf-8')
    cards = json.loads(raw.split('window.shishkaMenu =',1)[1].strip().rstrip(';'))
    def norm(s):
        return ' '.join(s.casefold().replace('ё','е').split())
    names = {norm(c['name']):c for c in cards}
    used = Counter(r['key'] for r in rows)
    repeated = Counter(norm(r['name']) for r in rows)
    result = []
    for r in rows:
        name = norm(r['name'])
        c = names.get(name)
        if not c or r['published'] is not True or r['variant'] or used[r['key']]!=1 or repeated[name]!=1:
            continue
        if not re.fullmatch('[a-f0-9]{64}',r['key']) or type(c['price']) is not int:
            continue
        if re.search('материал|сырь|закуп|себестоим|внутрен|инвентар|табак|алкогол|полуфабрикат',norm(r['category'])):
            continue
        if norm(r['unit']).strip('.') not in {'шт','порц','порция','усл','услуга','чайник'}:
            continue
        price = r['price']
        if type(price) not in (int,float) or not 1<=price<=100000 or int(price)!=price:
            continue
        result.append(dict(id=c['id'],key=r['key'],price=int(price),initial=price==c['price'],stopped=r['stopped'] is True))
    return result
