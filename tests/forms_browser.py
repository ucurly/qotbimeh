"""Exercise the published request flow with existing disposable WordPress identities."""
import json
from shutil import copyfile


def exercise(customer, admin, manager, cli, route, capture, out):
    base = route("login").split("/?")[0]
    registry = base + "/wp-admin/admin.php?page=qb-forms"
    for src, dest in [("login-390", "login-mobile"), ("login-390-dark", "login-dark"),
                      ("login-1440", "login-desktop"), ("verification", "otp")]:
        copyfile(out / (src+".png"), out / ("forms-"+dest+".png"))
    admin.goto(registry)
    capture(admin, "forms-settings")
    assert manager.request.get(registry).status == 403
    admin.get_by_role("button", name="ساخت فرم").click()
    builder_url = admin.url
    editor = admin.locator("#qb-editor")
    editor.get_by_role("button", name="افزودن فیلد").click()
    editor.get_by_label("برچسب", exact=True).fill("موضوع درخواست")
    editor.get_by_label("الزامی", exact=True).check()
    editor.get_by_label("عنوان فرم", exact=True).fill("درخواست مشاوره نمونه")
    editor.get_by_role("button", name="افزودن بخش").click()
    editor.get_by_label("عنوان بخش").fill("مدارک درخواست")
    editor.get_by_label("نوع فیلد").select_option("file")
    editor.get_by_role("button", name="افزودن فیلد").click()
    editor.get_by_label("الزامی", exact=True).check()
    capture(admin, "forms-field")
    editor.locator("summary").filter(has_text="شرط نمایش فیلد").click()
    editor.get_by_role("button", name="افزودن شرط").last.click()
    editor.locator(".qb-rule").first.get_by_label("مقدار").fill("مشاوره")
    editor.locator(".qb-rule").first.scroll_into_view_if_needed()
    capture(admin, "forms-conditions")
    editor.locator(".qb-live input[type=file]").wait_for(state="attached")
    editor.locator(".qb-live").scroll_into_view_if_needed()
    editor.locator(".qb-live input[type=text]").first.fill("مشاوره")
    assert editor.locator(".qb-live input[type=file]").is_visible()
    capture(admin, "forms-preview")
    admin.locator("[name=service]").select_option(index=1)
    service = admin.locator("[name=service]").input_value()
    admin.locator("button[value=save]").click()
    schema = json.loads(admin.locator("input[name=schema]").input_value())
    field = schema["steps"][0]["fields"][0]["id"]
    editor.get_by_label("نوع فیلد").select_option("date")
    editor.get_by_role("button", name="افزودن فیلد").click()
    editor.locator(".qb-live input[data-jalali]").wait_for()
    admin.evaluate("scrollTo(0,0)")
    capture(admin, "forms-builder")
    admin.locator("button[value=publish]").click()
    customer.goto(route("request")+"&service="+service)
    customer.locator("[value=start]").click()
    draft = customer.url
    assert manager.request.get(draft).status == 403
    customer.locator("[value=next]").click()
    assert customer.locator(".field-error").first.inner_text()
    customer.locator("#field-"+field).fill("مشاوره")
    for width, height in [(320,550),(390,844),(768,1024),(844,390),(1024,768),(1440,960)]:
        customer.set_viewport_size({"width":width,"height":height})
        for theme in ["dark","light"]:
            if (customer.locator("body").get_attribute("data-theme")=="dark") != (theme=="dark"):
                customer.locator(".theme").click()
            assert customer.evaluate("document.documentElement.scrollWidth <= innerWidth")
            action=customer.locator(".request-form button[value=next]")
            action.evaluate("e=>e.scrollIntoView({block:'center',behavior:'instant'})")
            assert action.evaluate("""e=>{const r=e.getBoundingClientRect();
                return e.contains(document.elementFromPoint(r.left+r.width/2,r.top+r.height/2));}""")
            assert customer.locator("footer.endnote").evaluate("e=>getComputedStyle(e).position!=='fixed'")
    customer.evaluate("scrollTo(0,0)")
    capture(customer,"forms-steps")
    customer.locator(".calendar-key").click()
    assert customer.locator("dialog[open]").count()
    capture(customer,"forms-calendar")
    customer.locator(".calendar-grid button").first.click()
    customer.locator("[value=save]").click()
    customer.goto(route("account"))
    capture(customer,"forms-resume")
    customer.goto(draft)
    assert customer.locator("#field-"+field).input_value()=="مشاوره"
    customer.locator("[value=next]").click()
    customer.locator("input[type=file]").set_input_files({
        "name":"example.pdf","mimeType":"application/pdf","buffer":b"%PDF-1.4\n%%EOF\n"})
    customer.locator("[value=next]").click()
    capture(customer,"forms-submission")
    payload = {name:customer.locator("input[name="+name+"]").first.input_value()
               for name in ["_wpnonce","revision"]}
    customer.locator("[value=submit]").click()
    case = customer.url
    assert customer.locator("#answers").is_visible()
    download_url = customer.locator("#documents .case-version a").first.get_attribute("href")
    private = customer.request.get(download_url)
    assert private.status==200 and private.body()==b"%PDF-1.4\n%%EOF\n"
    assert "no-store" in private.headers["cache-control"]
    replay = customer.request.post(draft,form={**payload,"intent":"submit"})
    assert replay.status == 200 and "ref=" in replay.url
    manager.goto(case)
    manager.locator("#answers").scroll_into_view_if_needed()
    capture(manager,"forms-staff-review")
    request = manager.locator('form:has(input[value="correct_request"])')
    request.locator("xpath=ancestor::details").evaluate("e=>e.open=true")
    request.locator("[name=reason]").fill("تاریخ درخواست را بازبینی کنید.")
    request.locator("[name=field]").select_option(index=1)
    request.locator("button").click()
    customer.goto(case)
    response = customer.locator('form:has(input[value="correct_reply"])')
    response.locator("[data-jalali]").fill("۱۴۰۳/۰۱/۰۱")
    response.evaluate("e=>e.scrollIntoView({block:'center'})")
    capture(customer,"forms-correction")
    response.locator("button:not([type=button])").click()
    manager.goto(case)
    manager.locator('form:has(input[value="correct_approve"]) button').click()
    assert "اصلاح تأیید شد" in manager.locator("#answers").inner_text()
    admin.goto(builder_url)
    editor.get_by_label("نمایش", exact=True).select_option("single")
    editor.get_by_label("عنوان فرم", exact=True).fill("نسخه تک‌صفحه‌ای")
    admin.locator("button[value=publish]").click()
    customer.goto(case)
    assert "درخواست مشاوره نمونه" in customer.locator("#answers").inner_text()
    customer.goto(route("request")+"&service="+service)
    customer.locator("[value=start]").click()
    assert customer.locator(".request-section").count()==2
    assert not customer.locator("input[type=file]").is_visible()
    customer.locator("#field-"+field).fill("مشاوره")
    assert customer.locator("input[type=file]").is_visible()
    customer.locator("#field-"+field).fill("دیگر")
    customer.locator("[value=next]").click()
    assert customer.locator("[value=submit]").is_visible()
    filter_response = manager.request.get(route("staff")+"&view=reports&fa_from=1402/12/29&fa_to=1403/01/01")
    assert filter_response.status==200 and "۱۴۰۳/۰۱/۰۱" in filter_response.text()
    assert manager.request.get(route("staff")+"&view=reports&fa_from=1402/12/30").status==400
    admin.goto(base+"/wp-admin/customize.php")
    admin.locator("#customize-controls").wait_for()
    admin.locator("#accordion-section-qb_brand .accordion-section-title").click()
    admin.locator("#customize-control-qb_accent").wait_for(state="visible")
    admin.wait_for_function("document.querySelector('#customize-control-qb_accent').getBoundingClientRect().left >= 0")
    admin.frame_locator("#customize-preview iframe").last.locator("main.canvas").wait_for(timeout=15000)
    capture(admin,"forms-theme-settings")
    admin.goto(builder_url)
    admin.set_viewport_size({"width":390,"height":844})
    assert admin.locator("#qb-editor").is_visible()
    print("Builder, publication, conditions, private upload, draft resume, duplicate submit, correction and Jalali picker passed.")
