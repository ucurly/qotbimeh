"""Authenticated UI checks using only the disposable integration fixture."""
def exercise(customer, admin, manager, cli, route, capture):
    base = route("login").split("/?")[0]
    url = base + "/wp-admin/admin.php?page=qb-channels&tab="
    assert manager.request.get(url+"sms").status == 403
    assert admin.request.post(base+"/wp-admin/admin-post.php", form={
        "action":"qb_channels","op":"settings","tab":"email"}).status == 403
    for width,height in [(320,568),(390,844),(768,1024),(1024,768),(1440,900),(844,390)]:
        admin.set_viewport_size({"width":width,"height":height})
        for theme in ("light","dark"):
            admin.emulate_media(color_scheme=theme)
            admin.goto(url+"overview")
            assert admin.locator(".qb-channel-admin h1").is_visible()
            assert admin.evaluate("document.documentElement.scrollWidth <= innerWidth+1")
    admin.set_viewport_size({"width":1280,"height":850})
    capture(admin,"sms-dark")
    admin.emulate_media(color_scheme="light")
    for tab,name in [("overview","overview"),("sms","providers"),("templates&event=otp","editor"),
                     ("rules","rules"),("email","email"),("log","history")]:
        admin.goto(url+tab)
        capture(admin,"sms-"+name)
    admin.goto(url+"sms&provider=kavenegar")
    inputs=admin.locator('input[type=password]')
    assert inputs.first.input_value()==""
    capture(admin,"sms-config")
    # Use a synthetic active connection only for rendering the test action.
    cli("update_option('qb_active_kavenegar',get_option('qb_last_kavenegar'));")
    admin.reload()
    admin.locator('input[name=recipient]').first.scroll_into_view_if_needed()
    capture(admin,"sms-test")
    admin.goto(url+"templates&event=otp")
    admin.locator("select[name=provider]").evaluate("el => el.scrollIntoView({block:'center'})")
    capture(admin,"sms-routing")
    admin.locator("textarea").fill("کد نمونه ")
    admin.locator("[data-variable=otp]").click()
    assert "••" in admin.locator("[data-preview]").inner_text()
    admin.locator("[data-preview]").evaluate("el => el.scrollIntoView({block:'center'})")
    capture(admin,"sms-preview")
    admin.goto(url+"templates")
    capture(admin,"sms-templates")
    admin.goto(url+"log")
    assert admin.locator(".qb-channel-admin section").count()>0
    admin.locator("[data-delivery-state=unknown]").first.evaluate("el => el.scrollIntoView({block:'center'})")
    capture(admin,"sms-errors")
    customer.goto(route("alerts"))
    capture(customer,"sms-center")
    customer.set_viewport_size({"width":390,"height":844})
    customer.goto(route("settings"))
    customer.locator("[name=notify_sms]").scroll_into_view_if_needed()
    capture(customer,"sms-mobile")
    print("Notification screens, six viewport sizes, two themes, masking, preview and admin authorization passed.")
