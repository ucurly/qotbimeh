# Plugin strategy · 002
**Installed project plugin:** qotbimeh-core 0.1.0, WP 6.9+ and PHP 8.3+. Owns application migrations and future insurance authorization. No third-party runtime plugin was added.

The versions below are evaluation snapshots from the official WordPress.org plugin API on 2026-11-28. Minimum versions are directory declarations. No candidate has undergone integration or vulnerability testing here. All listed directory candidates reported an update in November 2026 except Cache Enabler (September). Recheck release notes, known advisories, licensing, PHP 8.3 behavior and staging compatibility immediately before adoption.

| Need | Recommendation and free scope | Limit, integration and remaining project work |
|---|---|---|
| Commerce | Provisional [WooCommerce 11.3.1](https://wordpress.org/plugins/woocommerce/) for cart, checkout, orders and refunds. Native posts lack order semantics. | Requires WP 7.0; foundation uses 6.9.4. Plan a tested core upgrade first. Verify HPOS and checkout-block compatibility. Core must map cases to orders and enforce manual issuance. |
| Conditional forms | Provisional [Forminator 1.58.6](https://wordpress.org/plugins/forminator/), minimum WP 6.4. Its free forms support conditional fields and entry handling. Native forms suffice for simple editorial contact. | Map validated fields to case records through supported hooks. Keep private insurance uploads out of ordinary form storage. Evaluate accessibility and retention before enabling submissions. |
| OTP | Retain native users, sessions and capabilities. Defer phone-login plugin selection to 004. | Core lacks mobile OTP. Compare free login plugins against Iranian routing, anti-enumeration, expiry, throttling and account linking. Paid SMS delivery and provider registration are external dependencies. |
| Iranian SMS | Defer Kavenegar, Melipayamak, IPPanel and SMS.ir selection to 006. Evaluate maintained free connectors against each provider’s official template and delivery APIs. | A generic notification plugin cannot establish adapter parity. Verify credential protection, delivery receipts, retry limits and OTP template approval before implementing missing adapters. |
| Payments | Prefer one maintained free WooCommerce gateway per approved merchant contract. Defer Zarinpal, Zibal, IDPay and Behpardakht selection to 006. | Confirm supported checkout, callbacks, amount verification, Rial/Toman conversion and idempotency in sandbox. Reconciliation and issuance separation remain application responsibilities. |
| SEO | Start with core titles, canonical URLs and sitemaps. Provisional [Yoast SEO 28.9](https://wordpress.org/plugins/wordpress-seo/) for editable metadata and schema. | Requires WP 7.0. Free tier excludes premium redirects. Verify Persian output and one schema owner per entity. |
| SMTP | Provisional [FluentSMTP 2.4.5](https://wordpress.org/plugins/fluent-smtp/), minimum WP 6.5. Routes native wp_mail through an authenticated transport. | Requires an external mail account. Verify protected credentials, redact/disable message-body logs and test deliverability. |
| Roles | Final foundation choice: native roles and capabilities. [Members 3.3.4](https://wordpress.org/plugins/members/) optionally provides free role editing; minimum WP 6.0/PHP 8.0. | Restrict privileged editing. Case ownership and assigned-expert checks belong in core regardless of editor. |
| Structured content | Prefer native blocks, post types and registered meta. Optional [ACF 6.8.12](https://wordpress.org/plugins/advanced-custom-fields/), minimum WP 6.2, for editorial field UI. | Repeater and options-page workflows are premium. Keep private case data in dedicated tables and validate metadata on write. |
| Persian and Jalali | Final: native fa_IR translations and RTL. Provisional [Parsi Date 6.6.1](https://wordpress.org/plugins/wp-parsidate/), minimum WP 5.3, for Persian calendar presentation. | Audit date filters, admin editing and commerce exports; retain canonical timestamps. Avoid overlapping commerce localization unless a specific gap is demonstrated. |
| Backup | Prefer verified host snapshots. Provisional [UpdraftPlus 1.26.16](https://wordpress.org/plugins/updraftplus/) for free scheduled file/database backup and restore. | Check protected remote storage, retention and restore drill. Coordinate separate backups for private storage; prevent public archive access. |
| Security | Native updates, least privilege and host hardening first. Provisional [Wordfence 9.1.1](https://wordpress.org/plugins/wordfence/) for free firewall and scanning on compatible hosting. | Free signature/rule updates may lag premium. Benchmark scan load and check host firewall overlap. Authorization and OTP abuse controls remain application code. |
| Cache | Prefer host cache with route exclusions. Provisional [Cache Enabler 1.8.17](https://wordpress.org/plugins/cache-enabler/) for public page caching on hosting without it. | Validate purge behavior and bypass all authenticated, portal, document, cart and checkout requests. Test for cross-customer leakage. |

Provider choices and commercial terms require official documentation and test accounts in their implementation phase. Free code does not include third-party service fees.

004A retains native WP users, roles, password handling, administration and sessions. Core supplies mobile uniqueness, atomic challenges, browser-bound forms and a provider interface specific to this platform. No runtime plugin or SDK added. Playwright is a CI-only browser test dependency.

005 adds PHP intl with ICU Persian calendar data as a hosting requirement and uses native browser Intl. No WordPress localization plugin, external date service, JavaScript framework or additional business plugin is required.

## QOTBIME-006A

PHP sodium protects provider credential revisions. Existing WordPress mail transport suffices for optional transactional mail. No SMS SDK, SMTP plugin or queue service was installed. [Notification integration and provider matrix](NOTIFICATIONS.md)

## QOTBIME-007

No additional runtime dependency. Native posts, Gutenberg and WordPress taxonomies support educational publishing. [Installation, provisioning and readiness](SITE_SETUP.md)

The schema 8 import reader uses maintained PHP ZipArchive/libzip and SimpleXML/libxml2 extensions for the bounded tabular XLSX contract. No Composer package or external plugin is shipped. OpenSpout 4.x provides streaming spreadsheet access. PhpSpreadsheet offers richer XLS/XLSX and formula functionality. Both have wider format behavior and deployment requirements than the values-only contract needs. No third-party reader code is redistributed. Binary XLS conversion is an offline administrator step. [OpenSpout](https://github.com/openspout/openspout/tree/4.x) · [PhpSpreadsheet and its MIT license](https://github.com/PHPOffice/PhpSpreadsheet) · [PHP ZIP](https://www.php.net/manual/en/book.zip.php) · [PHP SimpleXML](https://www.php.net/manual/en/book.simplexml.php)
