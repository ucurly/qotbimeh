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
