def exercise(admin, manager, base, out):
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
