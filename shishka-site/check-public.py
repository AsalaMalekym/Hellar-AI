"""Check the published guest pages and ordinary guest API contract without creating an account."""
import html
import json
import re
from datetime import datetime
from pathlib import Path
from zoneinfo import ZoneInfo
from urllib.error import HTTPError
from urllib.request import Request, urlopen

ORIGIN = "https://shishka.shop/"

def read(path):
    req = Request(ORIGIN+path,headers={"User-Agent":"Shishka release check","Cache-Control":"no-cache"})
    try:
        response=urlopen(req,timeout=20)
    except HTTPError as error:
        response=error
    with response:
        return response.status,response.read(),response.headers

def main():
    root=Path(__file__).parent / "public"
    table_count=sum(p["seats"]>1 for p in json.loads((root/"room.json").read_bytes()))
    def check_preview(data):
        assert set(data)=={"date","from","free","total","today"}
        assert type(data["today"]) is bool and type(data["free"]) is int
        assert 0<=data["free"]<=data["total"]==table_count
        assert re.fullmatch(r"\d{4}-\d{2}-\d{2}",data["date"]) and re.fullmatch(r"([01]\d|2[0-3]):[0-5]\d",data["from"])
    phone=re.search(rb"\$venuePhone = '(\+7 [0-9() -]+)'",(root/'api/pages/_contact.php').read_bytes())[1]
    dial=b'tel:+'+re.sub(rb'\D',b'',phone)
    assert re.fullmatch(rb'tel:\+7\d{10}',dial)
    now=datetime.now(ZoneInfo("Europe/Moscow")).strftime("%Y-%m-%d %H:%M")
    lights="2026-12-01" <= now < "2027-01-15"
    icons = {
        "favicon.png": {"image/png"},
        "apple-touch-icon.png": {"image/png"},
        "favicon.ico": {"image/x-icon", "image/vnd.microsoft.icon"},
    }
    for icon, types in icons.items():
        status, data, headers = read(icon)
        assert status == 200 and headers.get_content_type() in types, icon
        assert data and data == (root / icon).read_bytes(), icon
    for path in ("","index.html","account.html","index.php","account.php"):
        status,body,headers=read(path)
        marker=b'id="panel-visits"' if path.startswith("account") else b'id="menu-search"'
        assert status==200 and marker in body and b'id="site-entry"' not in body,path
        head = body.split(b"</head>", 1)[0]
        assert head.count(b'rel="icon"') == 1 and b'href="/favicon.png"' in head, path
        assert b'rel="apple-touch-icon"' in head and b'href="/apple-touch-icon.png"' in head, path
        assert (b'lights.css?v=1' in body)==lights,path
        assert b'traffic.js?v=stats1' in body and b'id="entry-check"' not in body,path
        links=re.findall(rb'href="(tel:[^"]+)"',body)
        assert links==[dial]*(1 if path.startswith("account") else 3),path
        assert body.count(phone)==len(links)+1,path
        counter=re.search(rb'<meta name="shishka-traffic" [^>]+data-counter="([0-9]{0,12})"',body)
        assert counter is not None and b'src="https://mc.yandex.ru/' not in body,path
        if path.startswith("account"):
            assert b'account.css?v=dec26b' in body
            assert b'id="stock-apply"' in body and b'stock.js?v=retail3' in body
            assert b'id="stock-manual" hidden' in body and b'AsalaMalekym/Hellar-AI' not in body
            assert not counter[1] and b'id="metrics-settings"' not in body,path
        else:
            assert re.search(rb'<meta name="retail-menu" content="[^"]*" data-as-of="[0-9]{1,12}">',body)
            assert b'menu.js?v=retail2' in body
            assert b'media/rooms/55.webp?v=2' in body and b'media/rooms/67.webp?v=2' in body
            assert b'gallery.js?v=dec26b' in body and b'gallery.css?v=dec26b' in body
            assert b'class="winter-scene"' not in body
            assert b'floor.js?v=tables1' in body and b'style.css?v=tables1' in body
            preview=re.search(rb'data-preview="([^"]+)"',body)
            assert preview,path
            check_preview(json.loads(html.unescape(preview[1].decode())))
            assert b'id="metrics-settings"'  in body and "https://mc.yandex.ru" in headers.get("Content-Security-Policy",""),path
            if not path:
                print("Published guest menu counter:",counter[1].decode() or "disabled by administrator")
                if "2026-12-01" <= now < "2027-03-01":
                    assert b'winter.css?v=2027' in body
                    assets=["winter.css","media/crystal.svg"]
                    if lights:
                        for asset in ("lights.css","media/pine-lights.webp","media/holiday-tree.webp","media/pine-sprig.svg"):
                            status,content,_=read(asset+"?v=1")
                            assert status==200 and content==(root/asset).read_bytes(),asset
                        print("Verified garlands and hall decorations on the public site.")
                    if now < "2027-01-01 06:00":
                        status,info,_=read("api/index.php?action=hours")
                        assert status==200
                        if json.loads(info)["week"][3] is not None:
                            assert b'winter.js?v=2027' in body and b'class="new-year"' in body
                            assert b'2026-12-31T18:00+03:00' in body and b'2027-01-01T06:00+03:00' in body
                            assert body.count("Работаем в новогоднюю ночь".encode())==2
                            assets.append("winter.js")
                            for day,at,expected in [("2026-12-31","17:59",False),("2027-01-01","00:30",True)]:
                                status,plan,_=read(f"api/index.php?action=floor&date={day}&from={at}")
                                assert status==200 and json.loads(plan)["withinHours"] is expected
                            print("Verified New Year hours on the menu and guest floor plan.")
                    for asset in assets:
                        status,content,_=read(asset+"?v=2027")
                        assert status==200 and content==(root/asset).read_bytes(),asset
                    print("Verified winter assets on the public site.")
                if now >= "2027-01-01 06:00":
                    assert b'class="new-year"' not in body and b'class="night-contact"' not in body
        assert "frame-ancestors 'none'" in headers.get("Content-Security-Policy","")
    assert read("captcha.js?v=3")[0]==200
    status,body,_=read("api/index.php?action=state")
    assert status==200 and json.loads(body)["user"] is None and json.loads(body)["csrf"]
    status,body,_=read("api/index.php?action=floor&initial=1")
    assert status==200 and not json.loads(body)["admin"] and json.loads(body)["tables"]
    status,body,_=read("api/index.php?action=table-preview")
    assert status==200 and set(json.loads(body))=={"preview"}
    check_preview(json.loads(body)["preview"])
    print("Verified public table preview and refresh.")
    for action in ("stock","bookings","analytics","retail-refresh"):
        status,body,_=read("api/index.php?action="+action)
        expected=(403,"denied") if action=="analytics" else (401,"login")
        assert (status,json.loads(body)["error"])==expected,action
    status,body,_=read("api/index.php?action=retail-menu")
    public=json.loads(body)
    assert status==200 and set(public)=={"at","now","items"}
    allowed={c['id'] for c in json.loads((root/'catalog.js').read_text().split('window.shishkaMenu =',1)[1].strip().rstrip(';')) if type(c['price']) is int}
    if public['items']:
        assert type(public['at']) is int and public['at']<=public['now']+60
        for key,row in public['items'].items():
            assert key in allowed and len(row)==2 and type(row[0]) is int and type(row[1]) is bool
    print("Verified public menu refresh fields.")
    stats=("account.js","floor.js","analysis-panel.css","analysis-panel.js","traffic.js","metrics-choice.css","gate-page.js")
    for path in stats+("catalog.js","menu.js","visit-languages.js","stock.js","style.css","floor.css","account.css","captcha.css","preferences.js","gallery.js","gallery.css"):
        version="contact1" if path in ("preferences.js","menu.js") else "stats1" if path in stats else "cards1" if path in ("style.css","visit-languages.js") else "menu5" if path in ("catalog.js","stock.js") else "lounge1"
        if path=="menu.js":version="retail2"
        if path=="stock.js":version="retail3"
        if path in ("account.css","gallery.css","gallery.js"):version="dec26b"
        if path in ("floor.js","style.css"):version="tables1"
        status,body,_=read(path+"?v="+version)
        assert status==200 and body==(root/path).read_bytes(),path
    from concurrent.futures import ThreadPoolExecutor
    def photo(path):
        status,body,_=read(path.relative_to(root).as_posix()+"?v=1")
        assert status==200 and body==path.read_bytes(),path
    with ThreadPoolExecutor(max_workers=4) as pool:
        list(pool.map(photo, sorted((root/"media"/"brands").glob("*.webp"))))
        # Five different interiors and details on the home page and one in the account.
        def room(number):
            file = f"media/rooms/{number}.webp"
            status, body, _ = read(file+"?v=2")
            assert status == 200 and body == (root/file).read_bytes(), file
        list(pool.map(room, (55,67,78,54,65,77)))
    print("Verified published menu scripts and product thumbnails against the release.")
    print("Guests can open the menu and floor directly. Admin data stays restricted.")

if __name__=="__main__":
    main()
