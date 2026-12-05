"""Public editorial screens and administrative setup on the disposable WordPress site."""
def exercise(customer, admin, manager, cli, route, out):
    base=route("login").split("/?")[0]
    setup=base+"/wp-admin/options-general.php?page=qb-setup"
    admin.set_viewport_size({"width":1280,"height":850})
    def shot(page,name):
        page.evaluate("document.fonts.ready");page.evaluate("new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))")
        page.screenshot(path=out/("site-"+name+".jpg"),quality=66)
    assert manager.request.get(setup).status==403
    assert admin.request.post(base+"/wp-admin/admin-post.php",form={"action":"qb_setup","op":"finish"}).status==403
    for step,name in [(1,"setup"),(2,"health"),(3,"registry"),(10,"summary")]:
        admin.goto(setup+"&step="+str(step))
        assert admin.locator(".qb-setup").is_visible()
        shot(admin,name)
    admin.get_by_role("button",name="ثبت پایان راه‌اندازی").click()
    assert "راه‌اندازی اولیه ثبت شده" in admin.locator(".qb-setup").inner_text()
    cli(r"""wp_delete_post(\Qotbimeh\Core\Destinations::page('payment-terms'),true);""")
    admin.goto(setup+"&step=3")
    card=admin.locator("section").filter(has=admin.get_by_role("heading",name="شرایط خرید و پرداخت"))
    card.scroll_into_view_if_needed();shot(admin,"repair")
    card.get_by_role("button",name="ساخت صفحه").click()
    assert "پیش‌نویس" in card.inner_text()
    for path,name in [("themes.php?page=qb-brand","appearance"),("nav-menus.php","menus")]:
        admin.goto(base+"/wp-admin/"+path);shot(admin,name)
    # Personal identifiers are confined to synthetic accounts and fixtures.
    customer.set_viewport_size({"width":1280,"height":850});customer.goto(route("account"));shot(customer,"account")
    manager.set_viewport_size({"width":1280,"height":850});manager.goto(route("staff"));shot(manager,"workspace")
    article=cli(r"""
        $cat=wp_insert_term('راهنماهای نمونه','category')['term_id'];
        $content='<!-- wp:paragraph --><p>پرسش‌های خود را پیش از مشاوره یادداشت کنید.</p><!-- /wp:paragraph -->';
        foreach(['مرور درخواست','مدارک مورد نیاز','فرایند بررسی','پیگیری پرونده'] as $heading){
          $content.='<!-- wp:heading --><h2 class="wp-block-heading">'.$heading.'</h2><!-- /wp:heading -->';$content.=str_repeat('<p>این متن نمونه برای بررسی نمایش فارسی است.</p>',2);}
        $content.='<figure class="wp-block-table"><table><tbody><tr>'.str_repeat('<td>شناسه‌نمونه‌طولانی</td>',12).'</tr></tbody></table></figure>';
        $id=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'راهنمای مرور درخواست بیمه','post_content'=>$content,'post_excerpt'=>'آشنایی با مراحل بررسی و پیگیری درخواست','post_category'=>[$cat]]);
        wp_set_post_tags($id,'راهنما');stick_post($id);
        foreach(['private','draft'] as $status){wp_insert_post(['post_title'=>'never-public-editorial-'.$status,'post_status'=>$status,'post_category'=>[$cat]]);}
        $image=get_posts(['post_type'=>'attachment','post_status'=>'inherit','numberposts'=>1])[0];
        $download=wp_upload_bits('editorial-example.txt',null,'Public editorial fixture');
        $extra='<p><a download href="'.esc_url($download['url']).'">دریافت نمونه عمومی</a></p>';
        wp_update_post(['ID'=>$id,'post_content'=>$content.$extra]);
        foreach(range(1,4) as $n){$peer=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'یادداشت تحریریه '.$n,'post_category'=>[$cat]]);set_post_thumbnail($peer,$image->ID);}
        update_option('posts_per_page',2);
        echo $id;
    """)
    public=admin.context.browser.new_context(reduced_motion="reduce")
    page=public.new_page()
    article_url=base+"/?p="+article
    urls=cli(r"""foreach(['about','contact','journal','faq'] as $key){echo \Qotbimeh\Core\Destinations::url($key)."\n";}""").splitlines()
    cat=cli("echo get_category_link(get_cat_ID('راهنماهای نمونه'));")
    for url,name in [(base,"homepage"),*zip(urls,["about","contact","archive","faq"]),(cat,"category"),(base+"/?s=راهنمای","search"),(base+"/?p=999999999","404")]:
        page.goto(url);shot(page,name);assert "never-public-editorial" not in page.locator("body").inner_text()
    page.goto(cat)
    assert page.locator("a.next.page-numbers").count()==1
    page.locator("a.next.page-numbers").click()
    assert page.locator(".entry-card").count()>0
    tag=cli("echo get_tag_link(get_term_by('name','راهنما','post_tag')->term_id);")
    page.goto(tag);assert page.get_by_text("راهنمای مرور درخواست بیمه",exact=True).count()>0
    page.goto(base+"/?s=unpublished-empty-007");assert page.locator(".empty-state").is_visible()
    page.goto(article_url)
    assert page.get_by_role("heading",name="مطالب مرتبط").count()==1
    assert page.request.get(page.get_by_text("دریافت نمونه عمومی").get_attribute("href")).body()==b"Public editorial fixture"
    assert any("۰"<=c<="۹" for c in page.locator(".byline time").inner_text())
    legal=cli(r"""$id=\Qotbimeh\Core\Destinations::page('terms');wp_update_post(['ID'=>$id,'post_status'=>'publish','post_content'=>'این صفحه فقط نمونهٔ نمایشی در محیط آزمون است.']);echo get_permalink($id);""")
    page.goto(legal);shot(page,"legal")
    for width,height in [(320,640),(390,844),(768,1024),(1024,768),(1440,900),(844,390)]:
        page.set_viewport_size({"width":width,"height":height});page.goto(article_url)
        for dark in (False,True):
            if (page.locator("body").get_attribute("data-theme")=="dark")!=dark:page.locator(".theme").click()
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1"),(width,dark)
            assert page.locator("[data-article-toc]").is_visible()
            if (width,dark) in [(390,False),(1440,True),(1440,False)]:shot(page,"mobile" if width==390 else "dark" if dark else "article")
    table=page.locator(".wp-block-table");table.scroll_into_view_if_needed();shot(page,"blocks")
    assert page.locator('head meta[property="og:title"]').count()==1
    assert 'noindex' in public.request.get(route("login")).headers.get("x-robots-tag","")
    public.close()
    print("Setup, scoped repair, public editorial isolation, Persian article, responsive table and six browser sizes passed.")
