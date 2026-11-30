# Packaging and deployment
For development follow README.md. Compose is local-only. For staging, install compatible WordPress, PHP 8.3 and MariaDB 11.4 on the host. Enable HTTPS and Persian site language. From the repository root create two conventional installable archives:

```sh
(cd wp-content/themes && zip -qr ../../qotbimeh.zip qotbimeh)
(cd wp-content/plugins && zip -qr ../../qotbimeh-core.zip qotbimeh-core)
```

Upload each through its corresponding WordPress installer and activate. Verify the RTL page, local font and schema option. Before updates, back up database and files together and verify restoration on staging. Roll back code and matching database backup together when a migration changes data. Require explicit approval for production.

## Configure the corporate website
1. Activate Qotbimeh Core and the قطبیمه theme. Set فارسی in Settings → General and choose the Post name permalink structure. Save permalinks once after an existing installation upgrades. Configure the site timezone; campaign dates use that timezone.
2. In Appearance → Customize → Site Identity set the site name, logo and site icon. In «هویت بصری و راه‌های ارتباطی» set light/dark accents, appearance preference, optional dark logo, footer text, telephone, email, messaging, consultation and account URLs. Leave unavailable destinations empty. Colors with insufficient tonal-text contrast fall back to approved defaults. Appearance → «تنظیمات قطبیمه» links to the panel and resets its appearance/contact settings.
3. Create a homepage and a separate empty posts page; assign both in Settings → Reading. Create child pages under the homepage. Choose the section type in «تنظیمات بخش صفحه اصلی». Publish/draft sections to enable/disable, and set Page Attributes → Order to arrange them. Title, blocks, featured image, button label and destination are editable. Hero uses the featured image; trust accepts one item per line or a list. Service, campaign and article sections accept ordered post IDs or select current content automatically. Free-content sections support columns, logos/galleries, partner links, advantages, organization/cooperation copy and native Details FAQ blocks. Publish partner marks and corporate claims only after approval.
4. Use خدمات بیمه to create services. Set title, excerpt, category, featured image, menu order and details. The optional dedicated artwork picker overrides the detail image. Add FAQs as Details blocks and group related services in a common category. Use native Posts for articles, guides, news and circulars. Category peers supply related articles. Manage featured articles through the homepage section.
5. Use کمپین‌ها to create a campaign. Set artwork, description, related service, promotional label, terms, action URL and optional inclusive start/end dates (Gregorian YYYY-MM-DD). Use WordPress Schedule for delayed publication. Upcoming and ended campaigns remain informational on their own pages; only active campaigns appear in homepage slots or show a participation CTA. Exclude campaign/landing pages from long-lived caches or purge at date boundaries.
6. Use ordinary Pages for company, history, experts, cooperation and legal material. Keep unapproved copy in Draft. Use Details blocks for FAQ pages and the «تماس و مشاوره» template for the contact destination. Define actual contact channels before launch.
7. Assign native menus in Appearance → Menus to desktop, mobile, footer and social locations. Use short labels and three or four mobile items. In Screen Options enable menu item CSS Classes; choose icon-home, icon-services, icon-user, icon-education, icon-support, icon-documents, icon-layers, icon-shield or icon-notifications. A compass is the fallback. Link only to working routes. Replace all public artwork using featured images, block images, the service artwork picker or Site Identity.

## Local WordPress preview
Start Compose as in README.md, complete the installer, activate both components, select فارسی, and enable “Discourage search engines” under Reading. The development Compose file sets WP_ENVIRONMENT_TYPE to local. Choose Post name permalinks. On a disposable local installation run:

```sh
docker compose exec -T --user www-data -e QOTBIMEH_SEED=1 wordpress php < scripts/seed.php
```

Open http://localhost:3000/ for the actual WordPress homepage. The script checks environment, installation, indexing and an explicit opt-in before writing. It locates its fixtures by stable metadata, imports the seven provisional WebPs as Media Library attachments, sets unassigned menus and supplies a sample homepage if none is assigned. Existing fixture content and artwork are preserved on repeat runs. Legal and unapproved corporate pages start as drafts. Deploy source ZIPs only; keep development databases, uploads, scripts, preview pages and review captures out of production. Use a clean production database with approved content, and review Reading visibility before launch.

## Operational accounts
Activate or update Core, then visit Settings → Permalinks if the host requires a rewrite refresh. Customer entry is /account/login/, with verify, complete, account, settings and logout under the same prefix; plain permalinks use ?qb_app=login etc. /account/staff/ uses native WP login. Pretty URLs require the normal WordPress front-controller rewrite. Leave later dashboard, cases, documents, orders, notifications, academy and staff operations modules unlinked.

Create staff through Users → Add New and assign the dedicated expert or manager role. Use Users for password resets, editing and authorized role changes. Use عملیات بیمه for customer/staff search, status filters and session-revoking suspension. The administrator-only امنیت ورود screen selects the delivery provider and sets challenge length (6–8 digits) and expiry (60–300 seconds). No configured provider means customer authentication is unavailable.

Production requires HTTPS, correct trusted reverse-proxy scheme/remote address handling, secure WordPress salts, protected DB access, transactional storage for WP user tables, reliable cron and backups, and MFA or equivalent stronger authentication for privileged staff. Exclude /account/* and requests with qb_app from every page cache/CDN; honor no-store and logged-in cookies. Never cache or log request bodies/cookies for these endpoints. Keep WP_DEBUG_DISPLAY disabled. Review compatibility before granting nonstandard capabilities or enabling multisite.

Implement an OtpProvider in a maintained integration and register it with the qb_otp_providers filter. Provide a stable ID, configured() validation and deliver() returning true only for provider-confirmed acceptance. Resolve credentials from protected server configuration; map provider-specific approved templates and normalize safe failures internally. No production SMS adapter ships in 004A. Kavenegar, Melipayamak, IPPanel and SMS.ir are future candidates.

The local harness additionally requires WP_ENVIRONMENT_TYPE=local, the explicit local-harness provider ID, and QB_OTP_TEST_SOCKET pointing to a private Unix datagram socket outside the web root. The test process owns the receiver, keeps the code in memory and removes the disposable database/container afterwards. Never configure a receiver or copy test databases into production. Run scripts/check.sh for the disposable WordPress integration suite. To include screenshots, set QB_SCREENSHOT_DIR to an output directory and install the CI Playwright version and Chrome on the test host.
