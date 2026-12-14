"""Check the published guest pages and ordinary guest API contract without creating an account."""
import json
import re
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
    for path in ("","index.html","account.html","index.php","account.php"):
        status,body,headers=read(path)
        marker=b'id="panel-visits"' if path.startswith("account") else b'id="menu-search"'
        assert status==200 and marker in body and b'id="site-entry"' not in body,path
        assert b'traffic.js?v=stats1' in body and b'id="entry-check"' not in body,path
        counter=re.search(rb'<meta name="shishka-traffic" [^>]+data-counter="([0-9]{0,12})"',body)
        assert counter is not None and b'src="https://mc.yandex.ru/' not in body,path
        if path.startswith("account"):
            assert not counter[1] and b'id="metrics-settings"' not in body,path
        else:
            assert b'id="metrics-settings"' in body and "https://mc.yandex.ru" in headers.get("Content-Security-Policy",""),path
            if not path:
                print("Published guest menu counter:",counter[1].decode() or "disabled by administrator")
        assert "frame-ancestors 'none'" in headers.get("Content-Security-Policy","")
    assert read("captcha.js?v=3")[0]==200
    status,body,_=read("api/index.php?action=state")
    assert status==200 and json.loads(body)["user"] is None and json.loads(body)["csrf"]
    status,body,_=read("api/index.php?action=floor&initial=1")
    assert status==200 and not json.loads(body)["admin"] and json.loads(body)["tables"]
    for action in ("stock","bookings","analytics"):
        status,body,_=read("api/index.php?action="+action)
        expected=(403,"denied") if action=="analytics" else (401,"login")
        assert (status,json.loads(body)["error"])==expected,action
    from pathlib import Path
    root=Path(__file__).parent / "public"
    stats=("account.js","floor.js","analysis-panel.css","analysis-panel.js","traffic.js","metrics-choice.css","gate-page.js")
    for path in stats+("catalog.js","menu.js","visit-languages.js","stock.js","style.css","floor.css","account.css","captcha.css","preferences.js","media/shishka-lounge.webp"):
        version="stats1" if path in stats else "cards1" if path in ("menu.js","style.css","visit-languages.js") else "menu5" if path in ("catalog.js","stock.js") else "lounge1"
        status,body,_=read(path+"?v="+version)
        assert status==200 and body==(root/path).read_bytes(),path
    from concurrent.futures import ThreadPoolExecutor
    def photo(path):
        status,body,_=read(path.relative_to(root).as_posix()+"?v=1")
        assert status==200 and body==path.read_bytes(),path
    with ThreadPoolExecutor(max_workers=4) as pool:
        list(pool.map(photo, sorted((root/"media"/"brands").glob("*.webp"))))
    print("Verified published menu scripts and product thumbnails against the release.")
    print("Guests can open the menu and floor directly. Admin data stays restricted.")

if __name__=="__main__":
    main()
