"""Disposable Compose installation only. Receive test codes through a private local socket."""
import os
import secrets
import shutil
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright

BASE = "http://127.0.0.1:3000"
DC = ["docker", "compose", "exec", "-T"]
OUT = Path(os.environ["QB_SCREENSHOT_DIR"])
OUT.mkdir(parents=True, exist_ok=True)
assert os.environ["COMPOSE_PROJECT_NAME"].startswith("qotbimehcheck")

def cli(code, **env):
    flags = [part for key in env for part in ("-e", key)]
    return subprocess.check_output(
        DC + flags + ["wordpress", "php"], input='<?php require "wp-load.php";' + code,
        text=True, env={**os.environ, **env}
    ).strip()

def route(name):
    return BASE + "/?qb_app=" + name

def capture(page, name, mask=None):
    page.evaluate("document.fonts.ready")
    page.screenshot(path=OUT / (name + ".png"), mask=mask or [], mask_color="#798578")

password = secrets.token_urlsafe(34)
cli("""
if (wp_get_environment_type() !== 'local' || get_option('blog_public')) exit(1);
wp_set_password(getenv('QB_TEST_PASSWORD'), get_user_by('login','foundation-test')->ID);
foreach (['qb_expert','qb_manager'] as $role) {
    $id=wp_insert_user(['user_login'=>$role.'_fixture','user_pass'=>getenv('QB_TEST_PASSWORD'),'role'=>$role]);
    if(is_wp_error($id)) exit(1);
}
update_option('permalink_structure','');
update_option('qb_otp_provider','local-harness');
""", QB_TEST_PASSWORD=password)
subprocess.run(DC + ["wordpress", "sh", "-ec",
    'mkdir -p wp-content/mu-plugins; install -d -o www-data -g www-data -m 700 /tmp/qb-browser; '
    'printf "%s" \'<?php if (wp_get_environment_type()==="local") define("QB_OTP_TEST_SOCKET","/tmp/qb-browser/otp");\' > wp-content/mu-plugins/qb-disposable.php'], check=True)
subprocess.run(DC + ["wordpress","sh","-c","cat > wp-content/mu-plugins/qb-disposable-file-tests.php"],
    input=Path(__file__).with_name("case_faults.php").read_bytes(),check=True)
receiver = subprocess.Popen(DC + ["--user","www-data","wordpress","php","-r",
    '$s=stream_socket_server("udg:///tmp/qb-browser/otp",$n,$e,STREAM_SERVER_BIND);if(!$s)exit(1);'
    'echo "ready\n";flush();while($p=stream_socket_recvfrom($s,100)){echo substr($p,strpos($p," ")+1)."\n";flush();}'],
    stdout=subprocess.PIPE, text=True)
assert receiver.stdout.readline().strip() == "ready"

def staff_login(browser, name):
    staff = browser.new_context(viewport={"width":1440,"height":960})
    page = staff.new_page()
    page.goto(BASE+"/wp-login.php")
    page.locator("#user_login").fill(name)
    page.locator("#user_pass").fill(password)
    with page.expect_navigation(wait_until="domcontentloaded"):
        page.locator("#wp-submit").click()
    assert any(c["name"].startswith("wordpress_logged_in_") for c in staff.cookies()), "Staff login did not establish a WordPress session"
    return page

with sync_playwright() as pw:
    chrome=shutil.which("google-chrome") or shutil.which("chromium")
    browser=pw.chromium.launch(executable_path=chrome,args=["--no-sandbox"])
    ctx=browser.new_context(reduced_motion="reduce")
    page=ctx.new_page()
    errors=[]
    page.on("pageerror", lambda e: errors.append(type(e).__name__))
    for width,height in [(320,720),(390,844),(768,1024),(1024,768),(1440,960)]:
        page.set_viewport_size({"width":width,"height":height})
        for dark in [False,True]:
            page.goto(route("login"))
            if (page.locator("body").get_attribute("data-theme")=="dark") != dark:
                page.locator(".theme").click()
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth && getComputedStyle(document.body).direction==="rtl"')
            page.locator("input[name=mobile]").focus()
            assert page.locator("input[name=mobile]").evaluate('e=>e===document.activeElement && e.matches(":focus")')
            if width in [390,1440] and (not dark or width==390):
                capture(page, "login-"+str(width)+("-dark" if dark else ""))
    page.locator(".theme").click()
    footer = page.locator("footer.endnote").bounding_box()
    assert footer["y"] + footer["height"] >= page.viewport_size["height"] - 64
    capture(page, "forms-footer")
    # Anonymous direct profile access resolves only to the login form.
    page.goto(route("settings")+"&user_id=1")
    assert page.locator("[name=mobile]").is_visible()
    assert ctx.request.post(route("login"),form={"mobile":"09120000004"}).status==403
    assert "no-store" in ctx.request.get(route("login")).headers["cache-control"]
    page.locator("[name=mobile]").fill("۰۹۱۲۰۰۰۰۰۰۴")
    page.locator(".identity-form button").click()
    page.locator("[name=code]").wait_for()
    capture(page,"verification")
    code=receiver.stdout.readline().strip()
    assert len(code)==6
    assert page.locator("[data-resend]").is_disabled()
    wrong=str((int(code)+1)%1000000).zfill(6)
    page.locator("[name=code]").fill(wrong)
    page.locator(".identity-form button").click()
    assert page.locator("[role=alert]").is_visible()
    page.locator("[name=code]").fill(code.translate(str.maketrans("0123456789","۰۱۲۳۴۵۶۷۸۹")))
    page.locator(".identity-form button").click()
    page.locator("[name=first_name]").wait_for()
    capture(page,"profile-completion")
    page.locator("[name=first_name]").fill("کاربر")
    page.locator("[name=last_name]").fill("آزمایشی")
    page.locator(".identity-form button").click()
    assert page.locator(".identity-panel h2").inner_text()=="کاربر آزمایشی"
    capture(page,"account",mask=[page.locator("dd").first])
    page.locator(".theme").click()
    capture(page,"account-dark",mask=[page.locator("dd").first])
    page.goto(route("account")+"&user_id=1")
    assert page.locator(".identity-panel h2").inner_text()=="کاربر آزمایشی"
    assert ctx.request.get(route("staff")).status==403
    assert ctx.request.post(route("settings"),form={"first_name":"ممنوع"}).status==403
    assert ctx.request.post(route("settings"),form={"_wpnonce":"invalid","first_name":"ممنوع"}).status==403
    page.goto(route("settings"))
    nonce=page.locator(".identity-form [name=_wpnonce]").input_value()
    response=ctx.request.post(route("settings"),form={"_wpnonce":nonce,"first_name":"نام","last_name":"نمونه","email":"",
        "target":"1","user_id":"1","role":"administrator","redirect_to":"https://example.invalid/"},max_redirects=0)
    assert response.status==303 and response.headers["location"].startswith(BASE)
    assert cli('echo get_user_by("login","foundation-test")->first_name;') != "نام"
    customer_id=cli('global $wpdb;echo $wpdb->get_var("SELECT user_id FROM {$wpdb->prefix}qb_identity WHERE mobile=\'+989120000004\'");')
    assert customer_id.isdigit()
    assert cli('echo user_can('+customer_id+',"manage_options")?"bad":"ok";')=="ok"
    # Direct REST access from an unrelated anonymous browser.
    public=browser.new_context()
    assert public.request.get(BASE+"/?rest_route=/wp/v2/users/"+customer_id).status==404
    assert public.request.get(BASE+"/?author="+customer_id).status==404
    page.goto(route("logout"))
    page.locator(".identity-form button").click()
    page.goto(route("account"));assert page.locator("[name=mobile]").is_visible()
    cli('global $wpdb;$wpdb->query("DELETE FROM {$wpdb->prefix}qb_limit");')
    page.locator("[name=mobile]").fill("09120000004");page.locator(".identity-form button").click()
    page.locator("[name=code]").fill(receiver.stdout.readline().strip());page.locator(".identity-form button").click()
    assert page.locator(".identity-panel h2").inner_text()=="نام نمونه"
    admin=staff_login(browser,"foundation-test")
    for slug,name in [("qb-customers","customer-management"),("qb-staff","staff-management"),("qb-security","authentication-settings")]:
        admin.goto(BASE+"/wp-admin/admin.php?page="+slug)
        admin.locator(".wrap h1").wait_for(state="visible")
        capture(admin,name)
    manager=staff_login(browser,"qb_manager_fixture")
    assert manager.goto(BASE+"/wp-admin/admin.php?page=qb-security").status==403
    assert manager.request.post(BASE+"/wp-admin/admin-post.php",form={"action":"qb_status","target":"1","status":"suspended"}).status==403
    assert manager.request.get(BASE+"/wp-admin/user-new.php").status==403
    manager.goto(BASE+"/wp-admin/admin.php?page=qb-customers")
    manager.locator("#qb-filter input[name=s]").fill("۰۹۱۲۰۰۰۰۰۰۴")
    manager.locator("#qb-filter button").click()
    assert manager.locator("tbody tr").count()==1
    row=manager.locator("tr").filter(has_text="نام نمونه")
    row.locator("form button").click()
    page.goto(route("settings"));assert page.locator("[name=mobile]").is_visible()
    manager.locator("tr").filter(has_text="نام نمونه").locator("form button").click()
    expert=staff_login(browser,"qb_expert_fixture")
    assert expert.goto(BASE+"/wp-admin/admin.php?page=qb-customers").status==403
    cli('global $wpdb;$wpdb->query("DELETE FROM {$wpdb->prefix}qb_limit");')
    page.goto(route("login"))
    page.locator("[name=mobile]").fill("09120000004")
    page.locator(".identity-form button").click()
    page.locator("[name=code]").fill(receiver.stdout.readline().strip())
    page.locator(".identity-form button").click()
    from case_browser import exercise
    exercise(page,manager,expert,cli,route,capture,OUT,receiver)
    from workspace_browser import exercise as workspace_checks
    workspace_checks(page,admin,manager,expert,cli,route,capture)
    from forms_browser import exercise as form_checks
    form_checks(page,admin,manager,cli,route,capture,OUT)
    from sms_browser import exercise as sms_checks
    sms_checks(page,admin,manager,cli,route,capture)
    from finance_browser import exercise as financial_checks
    expert=staff_login(browser,"qb_expert_fixture")
    financial_checks(page,admin,manager,expert,cli,route,capture)
    from editorial_browser import exercise as site_checks
    site_checks(page,admin,manager,cli,route,OUT)
    from pricing_browser import exercise as pricing_checks
    pricing_checks(admin,manager,cli,BASE,OUT)
    from products_browser import exercise as product_checks
    product_checks(admin,manager,page,cli,BASE,OUT)
    assert not errors,errors
    browser.close()
receiver.terminate()
print("Five responsive widths, both themes, local OTP, customer sessions, profile ownership, CSRF, safe redirect, role boundaries, privacy, logout, suspension/reactivation and admin pages passed.")
