# Packaging and deployment
For development follow README.md. Compose is local-only. For staging, install compatible WordPress, PHP 8.3 and MariaDB 11.4 on the host. Enable HTTPS and Persian site language. From the repository root create two conventional installable archives:

```sh
python3 scripts/package.py dist
```

Upload each through its corresponding WordPress installer and activate. Verify the RTL page, local font and schema option. Before updates, back up database and files together and verify restoration on staging. Roll back code and matching database backup together when a migration changes data. Require explicit approval for production.

## Configure the corporate website
1. Activate Qotbimeh Core and the قطبیمه theme. Set فارسی in Settings → General and choose the Post name permalink structure. The versioned route registration refreshes rewrites on upgrade when required. Configure the site timezone; campaign dates use that timezone.
2. In Appearance → Customize → Site Identity set the site name, logo and site icon. In «هویت بصری و راه‌های ارتباطی» set light/dark accents, appearance preference, optional dark logo, footer text, telephone, email, messaging, consultation and account URLs. Leave unavailable destinations empty. Colors with insufficient tonal-text contrast fall back to approved defaults. Appearance → «تنظیمات قطبیمه» links to the panel and resets its appearance/contact settings.
3. Inspect the automatic homepage and posts page mappings in Settings → راه‌اندازی قطبیمه. Explicitly map existing content when required. Create child pages under the homepage. Choose the section type in «تنظیمات بخش صفحه اصلی». Publish/draft sections to enable/disable, and set Page Attributes → Order to arrange them. Title, blocks, featured image, button label and destination are editable. Hero uses the featured image; trust accepts one item per line or a list. Service, campaign and article sections accept ordered post IDs or select current content automatically. Free-content sections support columns, logos/galleries, partner links, advantages, organization/cooperation copy and native Details FAQ blocks. Publish partner marks and corporate claims only after approval.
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

## Case portal and document volume

Deploy the matching theme and core plugin. Activation or plugin load upgrades to schema 3. Use a published insurance service to start intake. Customers enter via their account, experts and managers via the staff entry. Managers assign an active expert before expert review.

Local Compose mounts a distinct private_documents volume. After docker compose up -d, run `docker compose exec wordpress install -d -o www-data -g www-data -m 700 /var/lib/qotbimeh/documents`. The app reads QB_PRIVATE_DIR from the environment or wp-config.php. For Apache or Nginx configure a canonical absolute directory outside every document root and upload tree, accessible only to the PHP service user. Protect its parent directories against renaming. Exclude all server aliases, static mappings, CDN origins and public backups pointing into private storage. Verify externally that a synthetic stored object cannot be retrieved directly. After verifying the actual HTTP mappings, set QB_VERIFIED_PRIVATE_DIR in production wp-config.php to that exact canonical directory. Changing QB_PRIVATE_DIR invalidates that confirmation. A shared VPS directory must meet the same conditions. No public media fallback exists.

Provide PHP fileinfo, a private upload temporary directory and enough disk capacity. Align proxy, post_max_size and upload_max_filesize with the configured limits. Defaults are 8 MiB per file and 64 MiB per case including historical and archived versions. Site code may adjust qb_private_file_limit and qb_private_case_limit. Production requires a maintained scanner connected to qb_scan_private_upload (temporary path and validated MIME). Return literal true only on an explicit clean verdict. Failures and missing scanners block release. Local validation alone does not scan for malware. The qb_private_store filter accepts a PrivateStore implementation for a future verified private backend.

Back up the database and volume at the same consistent checkpoint with writes paused, encrypt both and restrict restore access. Test a restore into an isolated site by downloading a historical version as its authorized customer, verifying bytes and checking staff-only denial. Before resuming writes, reconcile qb_versions.storage_key and bytes against the restored directory. Investigate missing objects; isolate unreferenced objects left by a process or disk crash. Preserve both snapshots until reconciliation and retention approval. Exclude all account routes and qb_app queries from page/edge caches and disable production error display.

## Staff operations

Deploy both components together and verify schema version 4. Set the WordPress timezone before entering deadlines. Open the account control as staff or use /account/staff/ (plain permalinks use ?qb_app=staff). The administrator system section links to native roles, authentication configuration and Site Health. Managers find profile completion, verified mobiles, customer case history and suspension in the customer directory. The staff section shows specialization, current workload and last successful login. Use case detail for individual reassignment, priority, optional local deadline, review and correspondence. Experts use the review, upcoming and newly assigned queues; in-app notifications link back to authorized cases.

Reports default to cases created in the last 30 local calendar dates. Set both endpoints for another period, up to one year. Operational queues default to all creation dates. All filters use current permissions. Current status buckets and staff workloads are snapshots. Completed includes currently completed or closed cases. Active excludes completed, closed and cancelled. Review queues count cases with at least one pending document. Overdue requires an explicit deadline before now on an active case. Upcoming means within seven days. The staff directory workload counts all currently active assignments.

Monthly volume uses UTC creation month within the selected cohort. Average first assignment and first completion are elapsed hours from creation to the earliest recorded nonzero assignment or completed transition. Pending age is mean elapsed hours to now among active cases. Reviewed volume counts customer-request versions with an accepted or rejected outcome. Customer response activity counts public customer messages. Assignment distribution counts nonzero assignment events. Unobserved durations display a dash. Service and staff groupings display up to 100 groups ordered by volume. CSV uses the same calculations and filters. Activity and security log filters use event dates. Response latency, contractual SLAs and historical workload snapshots are unavailable.

### Release 0.5 and configure forms

1. On staging verify PHP intl, mbstring and fileinfo, the private storage and scanner prerequisites above, scheduled cleanup and uncached account routes. Choose Asia/Tehran in WordPress General Settings for Iranian deployments. An upgrade preserves the administrator’s timezone.
2. Pause writes. Back up the database, private volume, theme and plugin at one checkpoint. Include keys referenced by **both** qb_versions and qb_form_files during reconciliation, including pending cleanup. Install qotbimeh-core 0.5 first, verify qotbimeh_schema_version is 5, then install theme 0.5. Exercise historical cases, authentication, report filters and a synthetic submission on staging. Roll back using the matched database, objects and code snapshot with writes still paused.
3. In the operational administration menu open «فرم‌های خدمات», create a form and choose its published service. Configure one page or ordered steps. Add fields, persistent labels and options. Conditions may reference earlier fields only. Inspect the preview, save the draft, then publish. Unpublish the prior active form before switching definitions. Archiving retains history. Brand identity, navigation and footer remain in the native theme appearance controls.
4. Sign in as a synthetic customer, select the service, save and resume, review, then submit. Use the existing case detail to check documents or request a correction. Production release requires approved field lists and retention, operational backups, an actual scanner and the existing authentication prerequisites.

## QOTBIME-006A

Before enabling external delivery, configure the encryption key, scheduler, approved sender and patterns and perform controlled live acceptance in staging. Rehearse a coordinated restore with the separate encryption key. [Notification integration and provider matrix](NOTIFICATIONS.md)

## Financial subsystem

Release 0.7 requires a schema 6 to 7 staging rehearsal, a coordinated backup, HTTPS and scheduler verification. A separate merchant integration and live acceptance are required before enabling real payments. [Finance guide](FINANCE.md)

## QOTBIME-007

Theme and core 0.8.0 support either activation order. Build the two WordPress installation ZIPs from the release commit and verify setup on staging. [Installation, provisioning and readiness](SITE_SETUP.md)

For schema 8 and 0.9.0 packages, enable PHP ZipArchive and SimpleXML and use 64-bit PHP. Build using python3 scripts/package.py dist and upload dist/qotbimeh-core.zip and dist/qotbimeh.zip through WordPress. Back up before activation and verify both a historical quotation and a staging tariff quote after migration. See [Upgrade and rollback](PRICING.md).

R1 retains schema 8 and the same PHP extensions. Ship its matching theme and core packages before creating engine-2 drafts. Test representative company-approved workbook layouts and boundary examples on staging. An older plugin cannot evaluate engine-2 definitions. After R1 data has been written use a forward fix or a coordinated pre-upgrade restore; keep historical quotes and snapshots in backups.

Use the matching 0.9.1 packages for the typed staff input controls and local Vazirmatn administration styling. No additional PHP extension or database migration is needed for R1.

## Product workflows (009)

Build the matching 0.10.0 packages with python3 scripts/package.py dist. Back up the database, private files and protected server configuration as one recovery point. Install the plugin and theme ZIPs on staging. Schema 8 upgrades additively to 9. Verify old cases, quotations, receipts and documents, then test a synthetic product through manual issuance. Roll back both packages and restore the coordinated backup if new-schema writes must be undone. Preserve later business records before restoring. Complete provider live acceptance, scanner, HTTPS, scheduler, restore and device checks before enabling real intake or payments.
