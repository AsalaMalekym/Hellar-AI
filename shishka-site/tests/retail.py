import sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'sync'))
from retail import select
row = dict(name='Малина с мятой',unit='шт.',key='f'*64,price=320,category='Чай',
           published=True,variant=False,stopped=False,purchasePrice=17)
assert select([row])==[dict(id='raspberry',key='f'*64,price=320,initial=True,stopped=False)]
for bad in [dict(published=False),dict(published=None),dict(name='Иное'),dict(price=None),
            dict(price=True),dict(variant=True),dict(unit='г'),dict(category='Материалы / Чай')]:
    assert not select([{**row,**bad}])
assert not select([row,row])
assert not select([row,dict(row,key='a'*64)])
assert not select([row,dict(row,name='Другой')])
assert select([dict(row,price=330,stopped=True)])[0]['initial'] is False

import retail
sent=[]
def staged(kind, data):
    sent.append((kind, data))

retail.read=lambda env: ('ok',[row])
retail.sync({},staged)
assert sent[0][0]=='retail' and sent[0][1]['rows']==select([row])
retail.read=lambda env: ('retail-point',[])
retail.sync({},staged)
assert sent[1][0]=='retail-problem' and sent[1][1]['code']=='retail-point'
retail.read=lambda env: ('ok',[row,row])
retail.sync({},staged)
assert sent[2][0]=='retail-problem' and 'rows' not in sent[2][1]
retail.read=lambda env: ('ok',[dict(row,verify=True)])
retail.sync({},staged)
assert sent[-1][0]=='retail-problem' and sent[-1][1]['code']=='retail-unverified'
approved=[dict(row,key=f'{i:064x}',name=c['name'],price=c['price'],verify=True)
          for i,c in enumerate(retail.cards_data()) if type(c['price']) is int]
retail.read=lambda env: ('ok',approved)
retail.sync({},staged)
assert sent[-1][0]=='retail' and len(sent[-1][1]['rows'])==len(approved)
for flag in (None,False,0,1,'true'):
    retail.read=lambda env: ('ok',[dict(row,published=flag)])
    retail.sync({},staged)
    assert sent[-1][0]=='retail-problem' and sent[-1][1]['code']=='retail-unpublished'
legacy=[dict(r,published=None,noFlag=False,modifiers=False,attributes=True) for r in approved]
retail.read=lambda env: ('ok',legacy)
retail.sync({},staged)
assert sent[-1][0]=='retail' and {r['id'] for r in sent[-1][1]['rows']}==set(retail.REVIEWED)
for patch in [dict(published=False),dict(noFlag=True),dict(variant=True),dict(modifiers=True),dict(category='Материалы')]:
    assert not select([dict(r,**patch) for r in legacy])
