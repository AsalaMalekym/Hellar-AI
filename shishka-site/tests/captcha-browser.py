"""Browser regression against an isolated PHP instance with a private local test mailbox."""
import os
import json
import re
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
from email import message_from_bytes
from datetime import datetime, timedelta
from pathlib import Path
from urllib.parse import urlencode
from urllib.request import urlopen
from zoneinfo import ZoneInfo

from selenium import webdriver
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as conditions
from selenium.webdriver.support.ui import WebDriverWait

PUBLIC = Path(__file__).resolve().parents[1] / "public"

def check_browser(site, mailbox):
    options = webdriver.ChromeOptions()
    options.add_argument("--headless=new")
    options.add_argument("--no-sandbox")
    options.add_argument("--disable-dev-shm-usage")
    options.add_argument("--window-size=390,840")
    options.binary_location = shutil.which("google-chrome") or shutil.which("chromium")
    driver = webdriver.Chrome(options=options, service=Service(shutil.which("chromedriver")))
    try:
        wait = WebDriverWait(driver, 35)
        def shown(css):
            return wait.until(conditions.visibility_of_element_located((By.CSS_SELECTOR, css)))
        def click(css):
            wait.until(conditions.element_to_be_clickable((By.CSS_SELECTOR, css))).click()
        def fill(name, value):
            shown(f'#sheet-content [name="{name}"]').send_keys(value)
        def human(root):
            click(f'{root} button[role=checkbox]')
            shown(f'{root} button[aria-checked=true]')

        deep_link=site+"/account.html?from=guest#settings"
        driver.get(deep_link)
        assert not driver.find_elements(By.CSS_SELECTOR,"#site-entry,#entry-check")
        shown("#panel-settings")
        assert not driver.find_element(By.ID,"stock-workflow").get_attribute("href")
        assert not driver.find_element(By.ID,"stock-manual").is_displayed()
        assert driver.current_url==deep_link
        missing=driver.execute_async_script("""
            const done=arguments[0];
            (async()=>{
              const state=await (await fetch('/api/index.php?action=state')).json();
              const rejected=[];
              for(const action of ['login','request-code','request-reset']){
                const response=await fetch('/api/index.php?action='+action,{method:'POST',
                  headers:{'Content-Type':'application/json','X-CSRF-Token':state.csrf},body:'{}'});
                rejected.push([response.status,(await response.json()).error]);
              }
              done(rejected);
            })().catch(()=>done([]));
        """)
        assert missing==[[422,"captcha"]]*3
        # A summary view is not a booking intent. Test on loopback only.
        driver.execute_cdp_cmd("Page.addScriptToEvaluateOnNewDocument",{"source":
            "window.hallOpens=0;window.addEventListener('guest-hall',()=>window.hallOpens++);"})
        driver.get(site+"/")
        for width in (360,390):
            driver.execute_cdp_cmd("Emulation.setDeviceMetricsOverride",{
                "width":width,"height":840,"deviceScaleFactor":1,"mobile":True})
            summary=shown(".table-preview")
            stamp=shown(".table-preview time").get_attribute("datetime")
            assert "5 свободных столиков" in summary.text
            assert driver.execute_script("""
                const el=arguments[0],r=el.getBoundingClientRect();
                return r.left>=0 && r.right<=innerWidth && el.scrollWidth<=el.clientWidth
                    && document.documentElement.scrollWidth<=innerWidth && innerWidth===arguments[1]
            """,summary,width)
        assert driver.execute_script("return window.hallOpens") == 0
        click(".table-preview")
        shown('#floor-places [data-state="free"]')
        assert driver.execute_script("return window.hallOpens") == 1
        assert shown("#floor-date").get_attribute("value")==stamp[:10]
        assert shown("#floor-from").get_attribute("value")==stamp[11:16]
        assert len(driver.find_elements(By.CSS_SELECTOR,'#floor-places [data-state="free"]'))==8
        click("#floor-close")
        shown(".table-preview time")
        local=datetime.now(ZoneInfo("Europe/Moscow")).strftime("%Y-%m-%d %H:%M")
        festive="2026-12-01" <= local < "2027-01-01 06:00"
        # The real lounge photograph replaces the seasonal illustration.
        cover = shown(".hero-photo img")
        assert cover.get_attribute("src").endswith("/media/rooms/55.webp?v=2")
        assert cover.get_property("naturalWidth") == 1536
        assert not driver.find_elements(By.CSS_SELECTOR, ".hero .winter-scene")
        assert shown(".room[data-gallery] [data-step='1']").is_enabled()
        assert shown(".room[data-gallery] .room-controls span").text == "1 / 4"
        if festive:
            assert shown(".new-year").get_attribute("aria-haspopup")=="dialog"
            assert [t.get_attribute("datetime") for t in driver.find_elements(By.CSS_SELECTOR,".night-range time")]==[
                "2026-12-31T18:00+03:00","2027-01-01T06:00+03:00"]
            assert "31 декабря 18:00 — 1 января 06:00" in shown(".night-contact").text
            if local < "2026-12-31 18:00":
                click(".new-year")
                shown('#floor-places [data-state="free"]')
                assert shown("#floor-date").get_attribute("value")=="2026-12-31"
                assert shown("#floor-from").get_attribute("value")=="18:00"
                assert driver.execute_script("return window.hallOpens") == 2
                click("#floor-close")
        else:
            assert not driver.find_elements(By.CSS_SELECTOR,".new-year,.night-contact")
        driver.execute_cdp_cmd("Emulation.clearDeviceMetricsOverride",{})
        print("Verified table preview, guest plan and mobile widths 360 and 390.")
        driver.get(site+"/#menu")
        shown("#menu-search")
        shown("#tariffs .tariff")
        assert len(driver.find_elements(By.CSS_SELECTOR, "#tariffs .tariff"))==5
        assert [re.sub(r"\D","",x.text) for x in driver.find_elements(By.CSS_SELECTOR,".tariff bdi")]==["1000","1200","1600","1800","2000"]
        hours="Сегодня · 11:00–23:00" if festive else "Ежедневно · 11:00–23:00"
        if festive and local >= "2026-12-31": hours="31 декабря · 18:00–06:00"
        assert shown(".hero-hours").text == hours
        for selector in (".tariff", ".tile"):
            card=shown(selector)
            name=card.find_element(By.CSS_SELECTOR,".card-name").text
            price=card.find_element(By.CSS_SELECTOR,"bdi").text
            driver.execute_script("arguments[0].click()",card)
            assert shown("#product-name").text==name
            assert shown("#product .price").text==price
            assert shown("#product [data-open-floor]").is_enabled()
            assert len(driver.find_elements(By.CSS_SELECTOR,"#product .rec"))==3
            other=shown("#product .rec")
            expected=other.find_element(By.CSS_SELECTOR,".card-name").text
            driver.execute_script("arguments[0].click()",other)
            assert shown("#product-name").text==expected
            assert driver.execute_script("const p=document.querySelector('#product');return p.scrollWidth <= p.clientWidth")
            driver.execute_script("document.querySelector('#product [data-close]').click()")
        assert driver.execute_script("return document.documentElement.scrollWidth <= window.innerWidth")
        # This temporary cache belongs only to the loopback test site.
        sample=PUBLIC/"api"/"stock-cache"/"snapshot.php"
        fixture={"updatedAt":int(time.time()),"warehouses":[{"warehouse":"ул. Краснорядская ,д. 5","items":[
            {"name":"Табак Bonche","category":"Материалы / Табак","quantity":20,"key":"private"},
            {"name":"Табак Darkside","category":"Материалы / Табак","quantity":0},
            {"name":"Tea","category":"Материалы / Чай","quantity":12}]}]}
        with sample.open("x") as f:
            f.write("<?php http_response_code(404); exit; __halt_compiler();\n"+json.dumps(fixture))
        try:
            driver.get(site+"/#tobacco")
            shown("#brand-confirm")
            assert not driver.find_elements(By.CSS_SELECTOR,".brand-card")
            assert not driver.find_element(By.ID,"tariffs").is_displayed()
            driver.execute_script("document.getElementById('brand-confirm').click()")
            assert shown(".brand-card bdi").text=="Bonche"
            assert len(driver.find_elements(By.CSS_SELECTOR,".brand-card"))==1
            wait.until(lambda d:d.execute_script("return document.querySelector('.brand-card img').naturalWidth>0"))
            assert "₽" not in shown("#brand-panel").text
            assert driver.execute_script("return document.documentElement.scrollWidth <= window.innerWidth")
            print("Verified five prices and the mobile 18+ menu against a private stock fixture.")
        finally:
            sample.unlink()
        driver.get(deep_link)
        click("#user-button")
        click("#switch-auth")
        fill("email","guest@example.invalid")
        click("#sheet-content [type=submit]")
        shown("#auth-check .human-status:not(:empty)")
        assert not mailbox.exists()
        human("#auth-check")
        click("#sheet-content [type=submit]")
        shown('#sheet-content [name=code]')
        first_delivery=mailbox.stat().st_mtime_ns
        WebDriverWait(driver,75).until(conditions.element_to_be_clickable((By.ID,"resend"))).click()
        click("#resend-check button[role=checkbox]")
        wait.until(lambda _: mailbox.stat().st_mtime_ns!=first_delivery and mailbox.stat().st_size>0)
        wait.until(conditions.invisibility_of_element_located((By.ID,"resend-check")))
        message=message_from_bytes(mailbox.read_bytes())
        assert message["To"]=="guest@example.invalid"
        code=re.match(r"\d{6}",message.get_payload(decode=True).decode()).group()
        fill("code",code)
        fill("name","Тестовый гость")
        fill("password","example-password-123")
        click("#sheet-content [type=submit]")
        wait.until(lambda d: d.find_element(By.ID,"user-title").text=="Тестовый гость")
        click("#user-button")
        click("#logout")
        wait.until(lambda d: d.find_element(By.ID,"user-title").text=="Гость")
        click("#user-button")
        fill("email","guest@example.invalid")
        fill("password","example-password-123")
        click("#sheet-content [type=submit]")
        shown("#auth-check .human-status:not(:empty)")
        human("#auth-check")
        click("#sheet-content [type=submit]")
        wait.until(lambda d: d.find_element(By.ID,"user-title").text=="Тестовый гость")
        click("#user-button")
        click("#logout")
        wait.until(lambda d: d.find_element(By.ID,"user-title").text=="Гость")
        click("#user-button")
        click("#forgot-password")
        fill("email","guest@example.invalid")
        human("#reset-check")
        click("#sheet-content [type=submit]")
        shown("#back-login")
        def reset_link():
            payload=message_from_bytes(mailbox.read_bytes()).get_payload(decode=True) or b""
            return re.search(rb"#reset=[0-9a-f]{64}",payload)
        match=wait.until(lambda _:reset_link())
        link=site+"/account.html"+match.group().decode()
        driver.get(link)
        shown("#reset-again")
        fill("password","new-test-password-456")
        click("#sheet-content [type=submit]")
        shown("#forgot-password")
        fill("email","guest@example.invalid")
        fill("password","new-test-password-456")
        human("#auth-check")
        click("#sheet-content [type=submit]")
        wait.until(lambda d: d.find_element(By.ID,"user-title").text=="Тестовый гость")
        driver.get(link)
        shown("#reset-again")
        fill("password","unused-password-789")
        click("#sheet-content [type=submit]")
        wait.until(lambda d:"Ссылка недействительна" in d.find_element(By.ID,"sheet-error").text)
        now=datetime.now(ZoneInfo("Europe/Moscow"))
        date=(now+timedelta(days=2)).date().isoformat()
        start=date+" 18:00"
        end=date+" 20:00"
        database=mailbox.parent/"private"/"account.sqlite"
        with sqlite3.connect(database) as db:
            db.execute("INSERT INTO bookings VALUES(?,?,?,?,?,?)",("a"*32,"Камин","fireplace",start,end,""))
            # Keep the isolated walk-in fixture open on both sides of the special shift.
            boundary="18:00" if now.strftime("%Y-%m-%d %H:%M") < "2026-12-31 18:00" else "06:00"
            db.execute("INSERT INTO venue_settings(k,v) VALUES('hours',?)",(json.dumps([[boundary,boundary]]*7),))
        params=urlencode(dict(table="fireplace",start=start,end=end,guests=2))
        driver.get(site+"/#booking?"+params)
        click("#wait-toggle")
        wait.until(lambda d:"Сообщим" in d.find_element(By.ID,"floor-notice").text)
        click("#floor-my")
        click("#floor-mine [data-leave]")
        wait.until(lambda d:not d.find_elements(By.CSS_SELECTOR,"#floor-mine [data-leave]"))
        click("#wait-toggle")
        wait.until(conditions.text_to_be_present_in_element((By.ID,"wait-toggle"),"Убрать"))
        with sqlite3.connect(database) as db:
            db.execute("UPDATE users SET admin=1 WHERE login='guest@example.invalid'")
        driver.get(site+"/account.html#analytics")
        shown('[data-page="analytics"]')
        shown(".report-kpi")
        click(".report-filters button:last-child")
        wait.until(lambda d:len(d.find_elements(By.CSS_SELECTOR,".report-bar"))==30)
        assert driver.execute_script("return document.documentElement.scrollWidth <= window.innerWidth")
        # Only the temporary loopback store receives this synthetic price list.
        staged=PUBLIC/"api"/"stock-cache"/"retail.php"
        row={"id":"alpine","key":"f"*64,"price":370,"stopped":False}
        try:
            driver.get(site+"/account.html#stock")
            shown("#stock-apply")
            click("#stock-manual summary")
            link=shown("#stock-workflow")
            assert link.get_attribute("href")=="https://github.com/AsalaMalekym/Hellar-AI/actions/workflows/shishka-stock.yml"
            assert "noreferrer" in link.get_attribute("rel")
            click("#stock-manual summary")
            for offset,price,stopped,expected in [
                (-20,370,False,"привязка 370 ₽"),
                (-15,375,False,"370 ₽ → 375 ₽"),
                (-10,375,True,"Добавлено в стоп-лист"),
                (-5,375,False,"Убрано из стоп-листа"),
            ]:
                row.update(price=price,stopped=stopped)
                with staged.open("x") as f:
                    f.write("<?php http_response_code(404); exit; __halt_compiler();\n"+json.dumps({"at":int(time.time())+offset,"rows":[row]}))
                click("#stock-apply")
                wait.until(lambda d:expected in d.find_element(By.CSS_SELECTOR,"#stock-history li:first-child").get_attribute("textContent"))
                assert "375 ₽ → 375 ₽" not in driver.find_element(By.ID,"stock-history").get_attribute("textContent")
                assert "Применено на сайте" in shown("#stock-sync").text
                staged.unlink()
            assert driver.execute_script("return document.documentElement.scrollWidth <= window.innerWidth")
            driver.get(site+"/#menu")
            shown(".tile")
            assert any("375" in el.text and "Альпийский луг" in el.text for el in driver.find_elements(By.CSS_SELECTOR,".tile"))
            stamp=driver.find_element(By.CSS_SELECTOR,'meta[name="retail-menu"]').get_attribute("data-as-of")
            assert 0<=time.time()-int(stamp)<120
            assert "f"*64 not in driver.page_source
            print("Verified protected Retail import and mobile guest display with isolated fixtures.")
            with urlopen(site+"/api/index.php?action=retail-menu",timeout=5) as response:
                public=json.load(response)
                assert set(public)=={"at","now","items"} and public["at"]==int(stamp)
                assert public["items"]=={"alpine":[375,False]}
            # Simulate another accepted export in the isolated store while the guest tab stays open.
            with sqlite3.connect(database) as db:
                state=json.loads(db.execute("SELECT v FROM venue_settings WHERE k='retail_v1'").fetchone()[0])
                state["at"]=int(time.time())
                state["items"]["alpine"]["stopped"]=True
                db.execute("UPDATE venue_settings SET v=? WHERE k='retail_v1'",(json.dumps(state),))
            driver.execute_script("""
                const now=Date.now;
                try {
                    Date.now=()=>now()+901000;
                    window.dispatchEvent(new Event('pageshow'));
                } finally {Date.now=now;}
            """)
            wait.until(lambda d:"Нет в наличии" in d.find_element(By.CSS_SELECTOR,'.tile[data-product-id="alpine"]').text)
            print("Verified in-place menu refresh with an isolated stop flag.")
        finally:
            staged.unlink(missing_ok=True)
            with sqlite3.connect(database) as db:
                db.execute("DELETE FROM venue_settings WHERE k='retail_v1'")
        driver.get(site+"/account.html#admin")
        click("#walk-in")
        shown("#walk-limit")
        click("#sheet-content [type=submit]")
        wait.until(lambda d:"Гости с улицы" in d.find_element(By.ID,"booking-list").text)
        removed=driver.execute_async_script("""
            const done=arguments[0];
            (async()=>{
              const state=await (await fetch('/api/index.php?action=state')).json();
              return (await fetch('/api/index.php?action=delete',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':state.csrf},body:JSON.stringify({id:'a'.repeat(32)})})).ok;
            })().then(done).catch(()=>done(false));
        """)
        assert removed
        def offered_link():
            message=message_from_bytes(mailbox.read_bytes())
            body=message.get_payload(decode=True) or b""
            return re.search(rb"https://shishka\.shop/(#booking\?[^\s]+)",body)
        offer=wait.until(lambda _:offered_link())
        with sqlite3.connect(database) as db:
            db.execute("UPDATE users SET admin=0 WHERE login='guest@example.invalid'")
        driver.get(site+"/"+offer.group(1).decode())
        shown("#floor-form")
        assert shown("#floor-details h3").text=="Камин" and shown("#floor-party").get_attribute("value")=="2"
        click("#floor-form [type=submit]")
        shown("#floor-again")
        def venue_message():
            msg=message_from_bytes(mailbox.read_bytes())
            if msg["To"]=="venue@example.invalid":
                return (msg.get_payload(decode=True) or b"").decode()
        notice=wait.until(lambda _:venue_message())
        assert all(t in notice for t in ("Новая бронь","18:00","Камин","Гостей — 2","guest@example.invalid",date))
        assert "20:00" not in notice
        driver.get(site+"/account.html")
        shown("#account-visits [data-calendar]")
        assert not driver.find_elements(By.CSS_SELECTOR,"#wallet,#balance,#panel-wallet")
        # Resume a mail offer after the sign-in screen has outlasted its initial start minute.
        now=datetime.now(ZoneInfo("Europe/Moscow"))
        earlier=now-timedelta(minutes=5)
        until=now+timedelta(hours=1)
        driver.execute_script("sessionStorage.setItem('shishka.visit.draft',JSON.stringify(arguments[0]))",
                              dict(table="trio",guests=2,date=earlier.strftime("%Y-%m-%d"),**{"from":earlier.strftime("%H:%M")},
                                   to=until.strftime("%H:%M"),offerEnd=until.strftime("%Y-%m-%d %H:%M")))
        driver.get(site+"/account.html#booking")
        shown("#floor-form")
        restored=shown("#floor-date").get_attribute("value")+" "+shown("#floor-from").get_attribute("value")
        assert restored>=now.strftime("%Y-%m-%d %H:%M")
        assert not driver.find_elements(By.ID,"floor-to")
        driver.delete_all_cookies()
        driver.get(site+"/index.php")
        shown("#menu-search")
        driver.get(site+"/account.php")
        shown("#panel-visits")
        assert not driver.find_elements(By.CSS_SELECTOR,"#site-entry,#entry-check")
        assert not driver.find_element(By.CSS_SELECTOR,'[data-page="analytics"]').is_displayed()
        print("Verified mobile guest entry, deep link, registration email and password sign-in with independent checks and admin reporting.")
    finally:
        driver.quit()

def main():
    with tempfile.TemporaryDirectory() as temp:
        root=Path(temp)
        mailbox=root/"mail.eml"
        send=root/"sendmail"
        send.write_text('#!/bin/sh\ncat > "'+str(mailbox)+'"\n')
        send.chmod(0o700)
        # The built-in server is loopback-only. Simulate the HTTPS indicator normally set by the host.
        router=root/"router.php"
        router.write_text("""<?php
        $_SERVER['HTTPS']='on';
        $path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
        if($path==='/'||$path==='/index.html')$path='/index.php';
        if($path==='/account.html')$path='/account.php';
        if(substr($path,-4)!=='.php')return false;
        $file=realpath($_SERVER['DOCUMENT_ROOT'].$path);
        if(!$file||strpos($file,$_SERVER['DOCUMENT_ROOT'].'/')!==0){http_response_code(404);return;}
        require $file;
        """)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1",0))
            port=sock.getsockname()[1]
        private=root/"private"
        private.mkdir()
        (private/"rates.refresh").write_text(str(int(time.time())))
        site=f"http://localhost:{port}"
        with (root/"php.log").open("w") as log:
            server=subprocess.Popen(["php","-d","sendmail_path="+str(send),"-d","session.save_path="+temp,
                                     "-S",f"127.0.0.1:{port}","-t",str(PUBLIC),str(router)],
                                    env={**os.environ,"SHISHKA_PRIVATE_DIR":str(private),"SHISHKA_RESEND_KEY":"","SHISHKA_BOOKING_INBOX":"venue@example.invalid"},
                                    stdout=log,stderr=log)
            try:
                for _ in range(70):
                    try:
                        with urlopen(site+"/api/index.php?action=state",timeout=1) as ready:
                            if ready.status==200: break
                    except OSError: time.sleep(.1)
                check_browser(site,mailbox)
            finally:
                server.terminate()
                server.wait(timeout=5)

if __name__=="__main__":
    main()
