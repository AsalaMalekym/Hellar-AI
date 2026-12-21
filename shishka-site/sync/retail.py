"""Private read-only Retail bridge. Never print raw API replies, keys or names."""
import json
import subprocess
import time
from pathlib import Path

HERE = Path(__file__).parent
CODES = {'stock-auth','stock-rights','stock-format','stock-source','retail-default','retail-zero','retail-unverified','retail-many','retail-ambiguous','retail-schema','retail-point','retail-empty','retail-error'}

def read(env):
    test = subprocess.run(['php', str(HERE/'retail-check.php')], env={}, capture_output=True, timeout=10)
    if test.returncode:
        return 'fixture', []
    # Only retry the read, before any file is staged. Never replay a delivery.
    code, rows = read_prices(env)
    if code != 'stock-source':
        return code, rows
    print('Retail source unavailable. Retrying the read once in 60 seconds.', flush=True)
    time.sleep(60)
    return read_prices(env)

def read_prices(env):
    try:
        run = subprocess.run(['php', str(HERE/'retail.php')], env=env, capture_output=True, timeout=120)
    except subprocess.TimeoutExpired:
        return 'stock-source', []
    if run.returncode:
        code = run.stderr.decode(errors='replace').strip()
        return code if code in CODES else 'retail-error', []
    return 'ok', json.loads(run.stdout)['items']

def sync(env, publish):
    try:
        code, rows = read(env)
        matches = select(rows) if code == 'ok' else []
        if rows:
            approved = card_names()
            candidates = [r for r in rows if r['name'].strip().casefold() in approved]
            print("Retail eligibility (existing titles): %d explicitly unpublished, %d unspecified, %d other formats." %
                  (sum(r.get('published') is False for r in candidates),
                   sum(r.get('published') is None for r in candidates),
                   sum(r.get('published') is not None and type(r.get('published')) is not bool for r in candidates)))
            print("Retail safeguards: %d missing flag, %d attributes, %d modifiers, %d mandatory/unknown, %d incomplete paths, %d portion units, %d tea groups." %
                  tuple(sum(bool(check(r)) for r in candidates) for check in (
                      lambda r:r.get('noFlag'),lambda r:r.get('attributes'),lambda r:r.get('modifiers'),
                      lambda r:r.get('required'),lambda r:r.get('unknownParent'),lambda r:serving(r['unit']),
                      lambda r:'чай' in r['category'].casefold())))
            prices = {c['name'].casefold():c['price'] for c in cards_data()}
            print("Retail cross-check: %d equal existing prices, %d variants." %
                  (sum(r['price']==prices[r['name'].strip().casefold()] for r in candidates),
                   sum(bool(r['variant']) for r in candidates)))
            print("Retail coverage: %d priced, %d distinct keys, %d title candidates." %
                  (sum(type(r.get('price')) in (int,float) and r['price']>0 for r in rows),
                   len({r['key'] for r in rows}),sum(r['name'].strip().casefold() in approved for r in rows)))
            print('Retail validation: %d rows, %d published, %d safe matches, %d initial price matches.' %
                  (len(rows),sum(r.get('published') is True for r in rows),len(matches),sum(r['initial'] for r in matches)))
        if rows and not matches and not any(r.get('published') is True for r in rows):
            matches, code = [], 'retail-unpublished'
        elif any(r.get('verify') for r in rows):
            # One unnamed point list is insufficient. Verify against independent existing sales prices.
            anchors = [r for r in matches if r['initial']]
            if len(anchors)<5 or len({r['price'] for r in anchors})<3 or len(anchors)*5<len(matches)*4:
                matches, code = [], 'retail-unverified'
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

def cards_data():
    raw = (HERE.parent/'public/catalog.js').read_text(encoding='utf-8')
    return json.loads(raw.split('window.shishkaMenu =',1)[1].strip().rstrip(';'))

def card_names():
    return {c['name'].casefold() for c in cards_data()}

def serving(unit):
    return unit.strip().casefold().strip('.') in {'шт','порц','порция','усл','услуга','чайник'}

# Previously reviewed fixed-price teas. A null publication field never adds an SKU
# or grants publication rights to a new card. Only an existing price may be linked.
REVIEWED = {'alpine': ('Альпийский луг', 370),
 'cherry': ('Вишнёвый сад', 370),
 'dahongpao': ('Дахунпао', 470),
 'taiga': ('Таёжный сбор', 370),
 'raspberry': ('Малина с мятой', 320),
 'earl-grey': ('Earl Grey', 320),
 'herbs': ('Целебные травы', 270),
 'immune': ('Имунный', 270),
 'fruit-blend': ('Нахальный фрукт', 320),
 'green': ('Классический зелёный', 270),
 'black': ('Классический чёрный', 270),
 'longjing': ('Лунцзин', 570),
 'jasmine': ('Жасминовая жемчужина', 470),
 'xiaozhong': ('Сяо Чжун копченый премиальный', 570),
 'jinjunmei': ('Цзинь Цзюнь Мэй', 520),
 'dianhong': ('Дянь Хун', 420),
 'dahongpao-premium': ('Дахунпао Премиум', 570),
 'milk-premium': ('Молочный улун Премиум', 520),
 'milk': ('Молочный улун', 420),
 'tieguanyin': ('Тегуаньинь', 420),
 'tieguanyin-premium': ('Тегуаньинь Премиум', 520),
 'gaba-black-jack': ('Габа Блэк Джек', 1170),
 'gaba-alishan': ('Габа Алишань', 920),
 'gaba-lugu': ('Габа Лугу', 770),
 'gaba-honey': ('Габа Медовая', 670)}

def select(rows):
    import re
    from collections import Counter
    cards = cards_data()
    def norm(s):
        return ' '.join(s.casefold().replace('ё','е').split())
    names = {norm(c['name']):c for c in cards}
    if len(names)!=len(cards) or len({c['id'] for c in cards})!=len(cards):
        raise ValueError('duplicate local card')
    used = Counter(r['key'] for r in rows)
    repeated = Counter(norm(r['name']) for r in rows)
    result = []
    for r in rows:
        name = norm(r['name'])
        c = names.get(name)
        if not c or r['variant'] or used[r['key']]!=1 or repeated[name]!=1:
            continue
        if r['published'] is not True:
            if not (r['published'] is None and r.get('noFlag') is False and r.get('modifiers') is False
                    and r.get('verify') is True and REVIEWED.get(c['id'])==(c['name'],c['price'])
                    and r['name'].strip()==c['name'] and c['family']!='hookah'):
                continue
        if not re.fullmatch('[a-f0-9]{64}',r['key']) or type(c['price']) is not int:
            continue
        if re.search('материал|сырь|закуп|себестоим|внутрен|инвентар|табак|алкогол|полуфабрикат',norm(r['category'])):
            continue
        if not serving(r['unit']):
            continue
        price = r['price']
        if type(price) not in (int,float) or not 1<=price<=100000 or int(price)!=price:
            continue
        result.append(dict(id=c['id'],key=r['key'],price=int(price),initial=price==c['price'],stopped=r['stopped'] is True))
    return result
