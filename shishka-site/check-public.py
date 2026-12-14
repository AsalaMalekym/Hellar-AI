"""Check the published entry screen and ordinary guest API contract without creating an account."""
import json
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
        assert status==200 and b'id="site-entry"' in body,path
        assert b'id="panel-visits"' not in body and b'id="menu-search"' not in body,path
        assert "frame-ancestors 'none'" in headers.get("Content-Security-Policy","")
    assert read("captcha.js?v=3")[0]==200 and read("gate-page.js?v=3")[0]==200
    status,body,_=read("api/index.php?action=entry-state")
    assert status==200 and json.loads(body)["entered"] is False and json.loads(body)["csrf"]
    for action in ("state","floor","stock","assortment"):
        status,body,_=read("api/index.php?action="+action)
        assert status==403 and json.loads(body)["error"]=="entry",action
    from pathlib import Path
    root=Path(__file__).parent / "public"
    for path in ("catalog.js","menu.js","visit-languages.js","stock.js","account.js","floor.js","style.css","floor.css","account.css","captcha.css","preferences.js","media/shishka-lounge.webp"):
        version="cards1" if path in ("menu.js","style.css","visit-languages.js") else "menu5" if path in ("catalog.js","stock.js") else "lounge1"
        status,body,_=read(path+"?v="+version)
        assert status==200 and body==(root/path).read_bytes(),path
    from concurrent.futures import ThreadPoolExecutor
    def photo(path):
        status,body,_=read(path.relative_to(root).as_posix()+"?v=1")
        assert status==200 and body==path.read_bytes(),path
    with ThreadPoolExecutor(max_workers=4) as pool:
        list(pool.map(photo, sorted((root/"media"/"brands").glob("*.webp"))))
    print("Verified published menu scripts and product thumbnails against the release.")
    print("Fresh guests see the CAPTCHA on all entry URLs; visitor APIs require an approved session.")

if __name__=="__main__":
    main()
