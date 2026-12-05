"""Financial handoff on a real, disposable WordPress site. All amounts are synthetic."""
def exercise(customer, admin, manager, expert, cli, route, capture):
    case = cli(r"""
        global $wpdb;
        wp_set_current_user($wpdb->get_var("SELECT user_id FROM {$wpdb->prefix}qb_identity WHERE mobile='+989120000004'"));
        echo \Qotbimeh\Core\Cases::mutate('','create',[
          'token'=>wp_generate_uuid4(),'service'=>get_posts(['post_type'=>'qb_service','numberposts'=>1])[0]->ID,
          'title'=>'پرونده آزمایشی مالی','body'=>'آزمون مرورگر']);
    """)
    expiry = cli(r"echo \Qotbimeh\Core\PersianDate::date(gmdate('Y-m-d',time()+7*DAY_IN_SECONDS));")
    base = route("finance")
    manager.goto(base+"&case="+case)
    manager.locator('[name="lines[0][label]"]').fill("مشاوره نمونه")
    manager.locator('[name="lines[0][unit_price]"]').fill("250000")
    manager.locator('form').filter(has=manager.locator('[name=op][value=issue]')).locator('[name=expires]').fill(expiry)
    manager.get_by_role("button", name="ثبت سند").click()
    manager.get_by_text("مشاوره نمونه",exact=True).wait_for()
    quote = manager.url
    customer.goto(quote)
    capture(customer,"finance-quotation")
    customer.get_by_role("button",name="پذیرش پیشنهاد و ایجاد سفارش").click()
    pay = customer.get_by_role("button",name="پرداخت سفارش")
    pay.wait_for()
    order = customer.url
    capture(customer,"finance-order")
    assert expert.request.get(order).status == 403
    assert customer.request.post(order,form={"op":"cancel"}).status == 403
    assert customer.request.get(base.split("?")[0]+"?qb_payment_return="+"a"*32+"&proof=invalid").status == 403
    pay.click()
    customer.get_by_text("شماره رسید",exact=False).wait_for()
    customer.locator("summary",has_text="درخواست استرداد").click()
    customer.locator("[name=amount]").fill("100000")
    customer.locator("[name=reason]").fill("استرداد آزمایشی")
    customer.get_by_role("button",name="ثبت درخواست").click()
    admin.goto(order)
    admin.get_by_role("button",name="تأیید استرداد").click()
    assert admin.get_by_text("استرداد بخشی",exact=False).first.is_visible()
    for width,height in [(320,640),(390,844),(768,1024),(1024,768),(1440,900),(844,390)]:
        customer.set_viewport_size({"width":width,"height":height})
        customer.goto(order)
        for dark in (False,True):
            if (customer.locator("body").get_attribute("data-theme")=="dark") != dark:
                customer.locator(".theme").click()
            assert customer.evaluate("document.documentElement.scrollWidth <= innerWidth+1"),(width,dark)
            if (width,dark) in [(390,False),(1440,True),(1440,False)]:
                capture(customer,"finance-"+("dark" if dark else "mobile" if width==390 else "receipt"))
    admin.goto(base)
    admin.get_by_role("heading",name="گزارش دریافت‌ها").scroll_into_view_if_needed()
    capture(admin,"finance-report")
    admin.locator("summary",has_text="اتصال‌های درگاه").click()
    admin.locator("[name=adapter]").scroll_into_view_if_needed()
    capture(admin,"finance-gateways")
    print("Financial browser workflow, forged return, role boundaries and six sizes in both themes passed.")
