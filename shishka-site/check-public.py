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
        assert b'id="panel-wallet"' not in body and b'id="menu-search"' not in body,path
        assert "frame-ancestors 'none'" in headers.get("Content-Security-Policy","")
    assert read("captcha.js?v=3")[0]==200 and read("gate-page.js?v=3")[0]==200
    status,body,_=read("api/index.php?action=entry-state")
    assert status==200 and json.loads(body)["entered"] is False and json.loads(body)["csrf"]
    for action in ("state","floor"):
        status,body,_=read("api/index.php?action="+action)
        assert status==403 and json.loads(body)["error"]=="entry",action
    print("Fresh guests see the CAPTCHA on all entry URLs; visitor APIs require an approved session.")

if __name__=="__main__":
    main()
