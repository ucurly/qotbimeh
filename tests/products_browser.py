import json
from pathlib import Path

def exercise(admin, manager, customer, cli, base, out):
    url = base + "/wp-admin/admin.php?page=qb-products"
    assert manager.request.get(url).status == 403
    assert admin.request.post(base+"/wp-admin/admin-post.php",form={"action":"qb_products","op":"new"}).status==403
    admin.goto(url)
    admin.get_by_role("button",name="ساخت محصول با راهنما").click()
    editor=admin.locator("#qb-product-editor")
    editor.get_by_label("نام فارسی محصول").fill("محصول آزمایشی مرورگر")
    admin.get_by_text("پیش‌نویس ذخیره شد.",exact=True).wait_for()
    admin.reload()
    assert editor.get_by_label("نام فارسی محصول").input_value()=="محصول آزمایشی مرورگر"
    editor.get_by_role("button",name="بعدی").click()
    editor.locator("fieldset").first.get_by_role("button",name="افزودن").click()
    editor.locator("summary").first.click()
    for width,height in [(320,640),(390,844),(768,1024),(1024,768),(1440,900),(844,390)]:
        admin.set_viewport_size({"width":width,"height":height})
        for theme in ("light","dark"):
            admin.emulate_media(color_scheme=theme)
            assert editor.evaluate("n=>n.scrollWidth<=n.clientWidth+1")
            if (width,theme) in [(390,"dark"),(1440,"light"),(768,"light")]:
                admin.screenshot(path=out / f"product-editor-{width}-{theme}.jpg",quality=75)
    admin.set_viewport_size({"width":1440,"height":900})

    admin.goto(url)
    sample=Path(__file__).resolve().parents[1]/"wp-content/plugins/qotbimeh-core/resources/example.qbplan"
    admin.locator("[name=package]").set_input_files(sample)
    admin.get_by_role("button",name="بررسی و نگاشت").click()
    admin.get_by_role("heading",name="بررسی بسته",exact=False).wait_for()
    admin.screenshot(path=out/"product-package-review.jpg",quality=75)
    for k in ("service","insurer"):
        admin.locator(f"[name={k}]").select_option(index=1)
    admin.get_by_role("button",name="ثبت پیش‌نویس جدید").click()
    assert admin.locator("#qb-product-editor").count()==1
    with admin.expect_download() as downloaded:
        admin.get_by_role("button",name="دریافت بسته").click()
    assert json.loads(downloaded.value.path().read_text())["format"]=="qotbimeh.product"
    admin.get_by_role("button",name="ساخت رونوشت").click()
    assert "رونوشت" in admin.get_by_label("نام فارسی محصول").input_value()
    # Use the published synthetic service and available plan created by the integration suite.
    public=cli("global $wpdb;$p=$wpdb->get_row('SELECT id,service,published FROM '.\\\\Qotbimeh\\\\Core\\\\Cases::table('products').' WHERE available=1 AND archived=0 LIMIT 1');echo wp_json_encode([$p->id,get_permalink($p->service)]);".replace("\\\\","\\"))
    pid,service_url=json.loads(public)
    customer.goto(service_url)
    catalog=customer.locator("section").filter(has=customer.get_by_role("heading",name="محصولات بیمه",exact=True)).last
    catalog.scroll_into_view_if_needed()
    customer.screenshot(path=out/"product-catalog.jpg",quality=75)
    catalog.locator("input[type=checkbox]").first.check()
    catalog.get_by_role("button",name="مقایسه تا سه محصول").click()
    table=customer.get_by_role("region",name="جدول مقایسه")
    table.wait_for()
    customer.set_viewport_size({"width":390,"height":844})
    table.scroll_into_view_if_needed()
    customer.screenshot(path=out/"product-comparison-mobile.jpg",quality=75)
    customer.goto(service_url+("&" if "?" in service_url else "?")+"product_ref="+str(pid))
    action=customer.get_by_role("link",name="درخواست طرح آزمون")
    action.scroll_into_view_if_needed()
    customer.screenshot(path=out/"product-detail-plan.jpg",quality=75)
    action.click()
    consent=customer.locator("[name=accept]")
    consent.check()
    customer.screenshot(path=out/"product-intake.jpg",quality=75)
    customer.get_by_role("button",name="ثبت درخواست",exact=True).click()
    customer.locator("#history").wait_for()
    customer.screenshot(path=out/"product-customer-case.jpg",quality=75)
    manager.goto(customer.url)
    manager.get_by_text("ثبت صدور دستی بیمه‌نامه",exact=True).click()
    manager.screenshot(path=out/"product-staff-issuance.jpg",quality=75)
    admin.goto(base+"/wp-admin/edit.php?post_type=qb_insurer")
    admin.screenshot(path=out/"product-insurers.jpg",quality=75)
