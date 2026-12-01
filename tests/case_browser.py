"""Operational integration checks for the disposable WordPress site."""
from concurrent.futures import ThreadPoolExecutor
from urllib import request, parse
from uuid import uuid4

PDF=b"%PDF-1.4\n1 0 obj <<>> endobj\n%%EOF\n"

def exercise(page, manager, expert, cli, route, capture, out, receiver):
    def form(p, op):
        return p.locator("form").filter(has=p.locator(f'input[name=intent][value="{op}"]')).first
    def submit(p, op, fields=None, upload=None):
        f=form(p,op)
        details=f.locator("xpath=ancestor::details[1]")
        if details.count():
            details.evaluate("el=>el.open=true")
        for key,value in (fields or {}).items():
            el=f.locator(f'[name="{key}"]')
            if el.evaluate("e=>e.tagName")=="SELECT":
                el.select_option(str(value))
            else:
                el.fill(str(value))
        if upload:
            f.locator('input[type=file]').set_input_files(upload)
        f.locator('button').click()
        p.wait_for_load_state()
    fixture={"name":"sample.pdf","mimeType":"application/pdf","buffer":PDF}
    page.goto(route("intake"))
    if page.locator("body").get_attribute("data-theme")=="dark":
        page.locator(".theme").click()
    submit(page,"create",{"title":"بررسی مدارک خودرو","body":"درخواست بررسی مدارک نمونه برای مشاوره بیمه."})
    assert page.locator('#history').is_visible(), page.locator("body").inner_text()[:1000]
    detail=page.url.replace("&saved=1","")
    assert expert.request.get(detail).status==403
    assert page.request.post(detail,form={"intent":"status"}).status==403
    nonce=form(page,"message").locator("[name=_wpnonce]").input_value()
    for op in ["status","assign","share","internal","note","archive","decide"]:
        assert page.request.post(detail,form={"intent":op,"token":str(uuid4()),"_wpnonce":nonce}).status==403
    manager.goto(detail)
    expert_id=cli("echo get_user_by('login','qb_expert_fixture')->ID;")
    submit(manager,"assign",{"expert":expert_id})
    manager.locator("#assignments").scroll_into_view_if_needed()
    capture(manager,"cases-manager")
    expert.goto(detail)
    submit(expert,"status",{"status":"review","reason":"بررسی اولیه آغاز شد."})
    submit(expert,"request",{"title":"مدرک خودرو","instructions":"یک نسخه خوانا ارسال کنید."})
    page.goto(detail)
    page.locator("#documents").scroll_into_view_if_needed()
    capture(page,"cases-upload")
    # Real multipart POST with a harmless unsupported extension and mismatched type.
    for name,body in [("sample.txt",b"sample"),("sample.png",PDF),("sample.svg",b"fixture"),("large.pdf",PDF+b"0"*(1024*1024))]:
        submit(page,"upload",upload={"name":name,"mimeType":"application/octet-stream","buffer":body})
        assert page.locator("[role=alert]").is_visible()
    before=cli('echo count(glob(getenv("QB_PRIVATE_DIR")."/*"));')
    for fault in ["storage","database","scanner"]:
        cli("update_option('qb_disposable_fault','"+fault+"');")
        try:
            submit(page,"upload",upload=fixture)
            assert page.locator("[role=alert]").is_visible()
            assert cli('echo count(glob(getenv("QB_PRIVATE_DIR")."/*"));')==before
        finally:
            cli("delete_option('qb_disposable_fault');")
    submit(page,"upload",upload=fixture)
    expert.goto(detail)
    download=expert.locator('#documents a[href*="revision"]').first.get_attribute("href")
    res=expert.request.get(download)
    assert res.body()==PDF and "no-store" in res.headers["cache-control"] and res.headers["x-content-type-options"]=="nosniff"
    assert expert.request.get(download.replace("revision=1","revision=99")).status==403
    submit(expert,"decide",{"decision":"rejected","reason":"لطفاً نسخه خواناتر را ارسال کنید."})
    page.goto(detail)
    submit(page,"upload",upload=fixture)
    expert.goto(detail)
    # Competing reviews of the same version must have one winner.
    f=form(expert,"decide")
    fields={e.get_attribute("name"):e.input_value() for e in f.locator("input[type=hidden]").all()}
    cookies="; ".join(c["name"]+"="+c["value"] for c in expert.context.cookies())
    def review(_):
        data=parse.urlencode({**fields,"decision":"accepted","token":str(uuid4())}).encode()
        try:
            return request.urlopen(request.Request(detail,data=data,headers={"Cookie":cookies})).status
        except request.HTTPError as error:
            return error.code
    with ThreadPoolExecutor(2) as pool:
        assert sorted(pool.map(review,[0,1]))==[200,403]
    expert.goto(detail)
    submit(expert,"share",{"title":"گزارش بررسی"},fixture)
    submit(expert,"internal",{"title":"پیوست داخلی نمونه"},fixture)
    submit(expert,"note",{"body":"یادداشت خصوصی نمونه"})
    submit(expert,"message",{"body":"گزارش بررسی آماده دریافت است."})
    expert.locator("#documents details").first.evaluate("el=>el.open=true")
    expert.locator("#documents").scroll_into_view_if_needed()
    capture(expert,"cases-expert")
    internal=expert.locator(".case-item").filter(has_text="پیوست داخلی نمونه").locator("a").first.get_attribute("href")
    page.goto(detail)
    assert page.request.get(internal).status==403
    assert "پیوست داخلی نمونه" not in page.content() and "یادداشت خصوصی نمونه" not in page.content()
    row=page.locator("#documents .case-item").filter(has_text="گزارش بررسی")
    assert page.request.get(row.locator("a").get_attribute("href")).body()==PDF
    row.scroll_into_view_if_needed()
    capture(page,"cases-download")
    submit(page,"message",{"body":"گزارش را دریافت کردم."})
    page.locator("#messages").scroll_into_view_if_needed()
    capture(page,"cases-messages")
    page.goto(route("alerts"))
    capture(page,"cases-notifications")
    submit(page,"read")
    for width in [320,390,768,1024,1440]:
        page.set_viewport_size({"width":width,"height":844 if width<768 else 960})
        for dark in [False,True]:
            for dst in [route("account"),route("cases"),detail]:
                page.goto(dst)
                if (page.locator("body").get_attribute("data-theme")=="dark")!=dark:
                    page.locator(".theme").click()
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth && getComputedStyle(document.body).direction==="rtl"'),(dst,width)
                if dst==route("account") and (width==390 or width==1440 and not dark):
                    assert not page.locator(".case-profile dd").first.is_visible()
                    capture(page,"cases-dashboard-"+str(width)+("-dark" if dark else ""))
                if width==1440 and not dark and dst!=route("account"):
                    capture(page,"cases-list" if dst==route("cases") else "cases-detail")
                    if dst==detail:
                        page.locator("#history").screenshot(path=out/"cases-timeline.png")
    outsider=page.context.browser.new_context()
    other=outsider.new_page()
    other.goto(route("login"))
    other.locator("[name=mobile]").fill("09120000005")
    other.locator(".identity-form button").click()
    other.locator("[name=code]").fill(receiver.stdout.readline().strip())
    other.locator(".identity-form button").click()
    other.locator("[name=first_name]").fill("مشتری")
    other.locator("[name=last_name]").fill("دیگر")
    other.locator(".identity-form button").click()
    assert other.request.get(detail).status==403 and other.request.get(download).status==403
    assert "بررسی مدارک خودرو" not in other.request.get(route("cases")).text()
    outsider.close()
    manager.goto(detail)
    replacement=cli("echo wp_insert_user(['user_login'=>'replacement-expert-fixture','user_pass'=>wp_generate_password(40),'role'=>'qb_expert']);")
    manager.reload()
    submit(manager,"assign",{"expert":replacement})
    assert expert.request.get(detail).status==403 and expert.request.get(download).status==403
    submit(manager,"assign",{"expert":0})
    assert manager.locator("#assignments select").input_value()=="0"
    manager.goto(detail)
    private_file=manager.locator("#documents .case-item").filter(has_text="پیوست داخلی نمونه")
    private_file.locator("details").last.evaluate("el=>el.open=true")
    private_file.locator("form").filter(has=manager.locator('input[value="archive"]')).locator("button").click()
    assert manager.request.get(internal).status==403
    customer=cli('global $wpdb;echo $wpdb->get_var("SELECT customer FROM {$wpdb->prefix}qb_cases ORDER BY id DESC LIMIT 1");')
    manager.goto(route("intake")+"&customer="+customer)
    submit(manager,"create",{"title":"درخواست ثبت شده توسط مدیر","body":"مشاوره نمونه"})
    assert manager.locator("#assignments").is_visible()
    base=route("cases").split("/?")[0]
    key=cli('global $wpdb;echo $wpdb->get_var("SELECT storage_key FROM {$wpdb->prefix}qb_versions LIMIT 1");')
    for path in ["/wp-content/uploads/"+key,"/documents/"+key]:
        public=page.request.get(base+path)
        assert public.status in (200,403,404) and PDF not in public.body() and "application/pdf" not in public.headers.get("content-type","")
    for path in ["/?rest_route=/wp/v2/media","/?s="+parse.quote("پیوست داخلی نمونه"),"/?feed=rss2","/?sitemap=index"]:
        public_body=page.request.get(base+path).text()
        assert key not in public_body and "یادداشت خصوصی نمونه" not in public_body and "qb_app=file" not in public_body
    print("Case intake, assignments, timeline, private exchange, replacement, concurrent review, messages, notices and responsive layouts passed.")
