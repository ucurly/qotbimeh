"""Authenticated tariff import and responsive administration on disposable WordPress."""
from tariff_fixture import workbook

def exercise(admin, manager, cli, base, out):
    url = base + "/wp-admin/admin.php?page=qb-tariffs"
    assert manager.request.get(url).status == 403
    assert admin.request.post(base + "/wp-admin/admin-post.php", form={"action":"qb_tariffs","op":"activate","id":"1"}).status == 403
    admin.goto(url + "&view=import")
    admin.locator("[name=workbook]").set_input_files({"name":"synthetic.xlsx","mimeType":"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet","buffer":workbook()})
    admin.get_by_role("button", name="بررسی کارپوشه").click()
    admin.get_by_role("link", name="Rules", exact=True).click()
    admin.get_by_role("button", name="اعتبارسنجی و پیش‌نمایش").click()
    assert admin.get_by_text("گزارش اعتبارسنجی").is_visible()
    for width in (390,768,1440):
        for theme in ("light","dark"):
            admin.set_viewport_size({"width":width,"height":850})
            admin.emulate_media(color_scheme=theme)
            assert admin.locator(".qb-rates").evaluate("(el) => el.scrollWidth <= el.clientWidth + 1")
            admin.locator(".qb-rates nav").scroll_into_view_if_needed()
            admin.screenshot(path=out / f"pricing-preview-{width}-{theme}.jpg",quality=65)
    form=admin.locator("form").filter(has=admin.locator("[name=op][value=commit]"))
    service=cli("echo get_posts(['post_type'=>'qb_service','numberposts'=>1])[0]->ID;")
    for key,value in {"service":service,"scope":"browser_sample","title":"نمونه آزمون ورود","starts":"2026-01-01","ends":"2030-01-01"}.items():
        form.locator(f"[name={key}]").fill(str(value))
    form.get_by_role("button").click()
    assert admin.locator("fieldset").count()==2
    admin.get_by_role("button",name="فعال‌سازی",exact=True).click()
    admin.get_by_role("button",name="محاسبه و ثبت جزئیات").click()
    admin.locator(".qb-rates details summary").first.click()
    detail = admin.locator(".qb-rates details").first
    assert detail.locator("tbody tr").count() == 2
    assert detail.locator("tbody tr").last.locator("td").last.inner_text() == "1502"
    admin.screenshot(path=out/"pricing-calculation.jpg",quality=65)
    # Build a synthetic typed lookup draft through the same visual controls used by staff.
    admin.goto(url+"&view=advanced")
    builder=admin.locator("[data-contract]")
    builder.get_by_role("button",name="افزودن ورودی",exact=True).click()
    inputs=builder.locator("fieldset").first
    inputs.get_by_label("شناسه لاتین").fill("units")
    inputs.get_by_label("عنوان فارسی").fill("واحد آزمایشی")
    builder.get_by_role("button",name="افزودن جدول",exact=True).click()
    table=builder.locator("fieldset").nth(1)
    table.get_by_label("شناسه جدول").fill("matrix")
    table.get_by_label("ابعاد (شناسه ورودی‌ها با کاما)").fill("units")
    table.get_by_label("ستون‌های خروجی با کاما").fill("cost")
    builder.get_by_role("button",name="افزودن قاعده",exact=True).click()
    rule=builder.locator("fieldset").nth(2)
    rule.get_by_label("شناسه قاعده").fill("base")
    rule.get_by_label("عنوان قاعده").fill("پایه نمونه")
    rule.get_by_label("عملیات").select_option("lookup_base")
    rule.get_by_label("جدول",exact=True).fill("matrix")
    rule.get_by_label("خروجی",exact=True).fill("cost")
    editor=admin.locator("form").filter(has=builder)
    for k,v in {"service":service,"scope":"visual_lookup","title":"نمونه آزمون جدول","starts":"2026-01-01","ends":"2030-01-01"}.items():
        editor.locator(f"[name={k}]").fill(str(v))
    editor.get_by_role("button",name="ذخیره تعرفه پیشرفته").click()
    assert admin.locator("summary",has_text="ورود جدول از اکسل · matrix").count()==1
    for actor,op in [(manager,"lookup_commit"),(admin,"replace"),(admin,"advanced")]:
        assert actor.request.post(base+"/wp-admin/admin-post.php",form={"action":"qb_tariffs","op":op,"id":"1"}).status==403
    for width,height in [(320,640),(390,844),(768,1024),(1024,768),(1440,900),(844,390)]:
        admin.set_viewport_size({"width":width,"height":height})
        for theme in ("light","dark"):
            admin.emulate_media(color_scheme=theme)
            assert admin.locator(".qb-rates").evaluate("(el) => el.scrollWidth <= el.clientWidth + 1"),(width,theme)
            if (width,theme) in [(390,"dark"),(768,"light"),(1440,"light")]:
                builder.get_by_role("heading",name="ورودی‌های قیمت‌گذاری").evaluate("(el) => el.scrollIntoView({block:'start'})")
                admin.evaluate("window.scrollBy(0,-60)")
                admin.screenshot(path=out / f"pricing-r1-editor-{width}-{theme}.jpg",quality=65)
    admin.set_viewport_size({"width":1440,"height":900})
    admin.locator("summary",has_text="ورود جدول از اکسل · matrix").click()
    lookup=admin.locator("details").filter(has=admin.get_by_text("ورود جدول از اکسل · matrix",exact=True))
    lookup.locator("[name=workbook]").set_input_files({"name":"matrix.xlsx","mimeType":"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet","buffer":workbook(large=True)})
    lookup.get_by_role("button",name="بررسی کاربرگ‌ها").click()
    lookup.get_by_role("link",name="Rules",exact=True).click()
    lookup.get_by_role("button",name="پیش‌نمایش جدول").click()
    lookup.get_by_text("تعداد ردیف: 800").wait_for()
    lookup.get_by_text("تعداد ردیف: 800").evaluate("(el) => el.scrollIntoView({block:'center'})")
    admin.screenshot(path=out/"pricing-r1-lookup.jpg",quality=65)
    lookup.get_by_role("button",name="جایگزینی ردیف‌های پیش‌نویس").click()
    admin.get_by_role("button",name="فعال‌سازی",exact=True).click()
    admin.locator("[name='facts[units]']").fill("799")
    admin.get_by_role("button",name="محاسبه و ثبت جزئیات").click()
    detail=admin.locator(".qb-rates details").first
    detail.locator("summary").click()
    assert detail.locator("tbody tr").last.locator("td").last.inner_text()=="800"
    print("R1 visual builder, XLSX lookup commit, simulation and twelve responsive/theme combinations passed.")
    # Import the rule sequence into a successor without touching the live table.
    admin.goto(url)
    admin.locator(".qb-rates a").filter(has_text="visual_lookup").first.click()
    admin.get_by_role("button",name="ساخت نسخه جدید",exact=True).click()
    admin.locator("summary",has_text="ورود قواعد از اکسل").click()
    rule_import=admin.locator("details").filter(has=admin.get_by_text("ورود قواعد از اکسل",exact=True))
    rule_import.locator("[name=workbook]").set_input_files({"name":"rules.xlsx","mimeType":"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet","buffer":workbook()})
    rule_import.get_by_role("button",name="بررسی کاربرگ‌ها").click()
    rule_import.get_by_role("link",name="Rules",exact=True).click()
    rule_import.get_by_role("button",name="پیش‌نمایش جدول").click()
    rule_import.get_by_text("تعداد ردیف: 2",exact=True).wait_for()
    rule_import.get_by_role("button",name="جایگزینی ردیف‌های پیش‌نویس").click()
    admin.get_by_role("button",name="تعریف شرط",exact=True).first.click()
    box=builder.locator("fieldset").filter(has=admin.get_by_label("شناسه ورودی شرط",exact=True)).last
    box.get_by_label("شناسه ورودی شرط").fill("units")
    box.get_by_label("عملگر شرط").select_option("ge")
    box.get_by_label("مقدار شرط").fill("0")
    box.scroll_into_view_if_needed()
    admin.screenshot(path=out/"pricing-r1-conditions.jpg",quality=65)
    admin.get_by_role("button",name="ذخیره تعرفه پیشرفته").click()
    admin.get_by_role("button",name="جایگزینی اتمی نسخه فعال 1").click()
    admin.locator("[name='facts[units]']").fill("5")
    admin.get_by_role("button",name="محاسبه و ثبت جزئیات").click()
    detail=admin.locator(".qb-rates details").first
    detail.locator("summary").click()
    assert detail.locator("tbody tr").last.locator("td").last.inner_text()=="1502"
    case_ref=cli(r"""global $wpdb;echo $wpdb->get_var($wpdb->prepare("SELECT ref FROM {$wpdb->prefix}qb_cases WHERE service=%d AND status='submitted' ORDER BY id DESC LIMIT 1",get_posts(['post_type'=>'qb_service','numberposts'=>1])[0]->ID));""")
    manager.goto(base+"/?qb_app=finance&case="+case_ref)
    quote=manager.locator("details").filter(has=manager.locator("summary",has_text="visual_lookup"))
    quote.locator("summary").click()
    quote.locator("[name='facts[units]']").fill("5")
    quote.locator("[name=expires]").fill(cli(r"echo \Qotbimeh\Core\PersianDate::date(gmdate('Y-m-d',time()+7*DAY_IN_SECONDS));"))
    quote.get_by_role("button",name="صدور پیشنهاد با تعرفه").click()
    manager.get_by_text("نمونه آزمون جدول",exact=True).wait_for()
