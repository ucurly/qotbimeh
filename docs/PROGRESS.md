# QOTBIME-001
Foundation implemented on foundation-001 after initializing the empty remote main branch. Both components, local Compose environment, CI and phase documentation are in review.

Local checks passed: Compose configuration validation, Bash syntax and font WOFF2 signature. The local Docker smoke run stopped extracting the WordPress image with “no space left on device” in the daemon's VFS store. Reproduce with scripts/check.sh on a Docker host with sufficient storage.

Next authorized planning item: 002, plugin selection and design system. Provider choices, brand palette, slogans, icons and homepage composition remain open.

[GitHub Actions integration run](https://github.com/ucurly/qotbimeh/actions/runs/46169138239) passed on WordPress 6.9.4, PHP 8.3 and MariaDB 11.4.10. It verified PHP syntax, plugin activation/deactivation/reactivation, schema marker persistence, theme activation, Persian RTL output and local font delivery. An additional local Playground attempt stopped during runtime fetch.

## QOTBIME-002
Built the interactive review library, six original illustrations, both icon samples and the plugin strategy on merged main (58aba73). Desktop/mobile captures are in preview/screenshots.
Chromium passed at 1440×1000, 390×844 and 320×720: RTL, no horizontal page overflow, local assets, theme persistence, keyboard tab switching, modal dismissal, form validation, synthetic file selection, success toast, pagination, empty search and all twenty comparison glyphs. Node syntax checks and preview launcher syntax passed. Local Docker foundation checks again stopped during layer extraction with “no space left on device”; CI runs the same foundation suite. Physical iOS Safari remains unverified.
Await visual approval of accent, icon family, illustrations and navigation before 003. Plan WordPress compatibility review before adopting commerce or Yoast.

## QOTBIME-002-R1
Revised all review surfaces on design-system-002 for existing PR #2. Added three realistic concepts, a review index, six replacement product images and an architectural cover. Solar is approved. The earlier composition and screenshots are superseded.
Chromium passed for all five pages at 1440×960, 390×844 and 320×720: RTL, page width, local resources, visible SVG geometry, theme persistence and keyboard search/dialog dismissal. Scrolling removed the header from view on content pages; narrow layouts retained their floating dock. Checked mobile sheet geometry and focus return, RTL tab keys and dropdown dismissal. Captured viewport and full-page images for all three concepts at 1440 and 390. Physical iOS Safari remains untested.
Local scripts/check.sh stopped extracting the WordPress image with “no space left on device” in Docker VFS. Existing GitHub Actions runs the same checks. Next step is client review of composition, palette, artwork and copy.

## QOTBIME-002-R2
Refined the approved R1 layouts on the existing review branch. Consolidated desktop navigation, removed breadcrumbs and repeated section labels, grouped case status and document actions, and added shared glass, button and feedback treatments. File selection is local; the download is a synthetic checklist.
Reviewed screenshots in light and dark, then corrected mobile copy wrapping, trust-item alignment and dashboard artwork cropping. Chromium passed all five pages at 320, 390, 768, 1024 and 1440px in both themes. Checked overflow, visible control sizes, dock separation, local assets, theme persistence, search focus and dismissal, file selection/download, tabs and busy feedback. A separate 320px check covered sheet placement, focus containment/return and reduced motion. Axe-core 4.14.1 returned zero violations for the selected WCAG A/AA rules on the ten settled 390px page/theme combinations. Physical iOS and assistive-technology review remain pending. Local Docker extraction stopped with “no space left on device”; the foundation workflow runs on GitHub.

## QOTBIME-003
Verified PR #2 merged the approved R2 commit into main at f5f85f1. Implemented the corporate theme, public service/campaign records, native brand controls, ordered homepage sections and explicit local fixtures. Production copy, contacts, partner permissions, legal text and final artwork require owner approval.

Verified on a running WordPress 6.9.4 / PHP 8.3.31 installation with MariaDB. Local PHP lint passed on 26 theme/plugin files. The corporate integration checks passed, a repeated seed preserved the post count, and runtime checks verified section visibility/order, campaign expiration, draft isolation, noindex and Customizer persistence. Chromium exercised 12 routes at 320, 390, 768, 1024 and 1440px, including search, no results, 404, archives and detail pages. All 14 collected internal destinations resolved. Checked keyboard dialog/disclosure behavior, RTL, dark-mode persistence and overflow. Inspected the actual WordPress desktop, mobile, dark and settings captures in docs/screenshots. Local browser verification used a local WordPress container image and a loopback port override. The repository CI exercises the pinned official images. No production deployment. Next roadmap item: 004, administration, authentication and customer portal.

## QOTBIME-004A
Verified 003 commit 34bb539 on main (merge 6fed68c). Implemented the protected single-site account routes, version-2 schema, identity and OTP services, role boundaries, scoped administration and expiring audit records. No live SMS adapter or private file workflow. See SECURITY.md and DEPLOYMENT.md for controls and go-live prerequisites.

The disposable WordPress CI ran activation, migrations, public website regressions and the OTP integration suite. Two concurrent PHP processes raced the same proof; exactly one registered the customer. Invalid, expired, exhausted and reused challenges, duplicate mobiles, repeat sends, mixed privileged accounts, suspension and production selection of the local transport were rejected. Chromium exercised login at 320, 390, 768, 1024 and 1440px in both themes and completed the registration, profile, logout, staff access and suspension flows. Synthetic review captures are in docs/screenshots/identity. Local Docker storage was exhausted, so these integration and browser results come from GitHub-hosted CI. Next review is the identity/authorization PR; 004B's assignment and private storage contracts remain proposals.

## QOTBIME-004B

Verified 004A commit acf70b7 on main at merge 84a8563. Schema 3, protected customer and staff case screens, assignment history, reviewed file versions, private downloads, correspondence and notifications are implemented on the phase branch. Production setup and restore checks are in DEPLOYMENT.md.

GitHub-hosted WordPress tests passed for customer and manager intake, assignment and removal, case transitions, version replacement, private sharing in both directions, archival and read notifications. Two simultaneous reviews produced one accepted change. Separate verified customers, unassigned experts, revoked experts and suspended accounts were denied. Upload tests checked unsupported types, size, MIME mismatch, scanner failure, partial writes and database rollback. Identity and corporate regressions ran in the same suite. Chromium exercised dashboard, list and detail screens at 320, 390, 768, 1024 and 1440 pixels in light and dark. See docs/screenshots/cases for the review captures. Local Docker image extraction exhausted the VFS store.

Review the phase PR, verify production storage isolation and scanner operation, and approve retention before live documents. Physical iOS and production restoration remain unverified. 004C awaits separate authorization.

## QOTBIME-004C

Verified that main at 034dd531 includes the 004B merge and the 004A and 003 foundations. Implemented the three staff workspaces, case filters and presets, explicit assignment, priorities and deadlines, staff specialization, customer history, scoped activity, notifications and bounded aggregate exports. Schema 4 extends existing records. No runtime dependency was added.

GitHub-hosted WordPress ran the corporate, identity and private-document regressions plus operational checks. A fixed cohort verified three hours to first assignment and 24 hours to first completion. Tests exercised native and operational permission boundaries, revoked and suspended access, CSRF, audit restrictions, formula-safe CSV, notification read state and report isolation. Chromium exercised operational screens at 320, 390, 768, 1024 and 1440 pixels in light and dark modes. Visual review led to labelled case columns, more room for mobile references and streamlined staff navigation. Review captures are in docs/screenshots/operations.

The workflow reference remains read-only. Report definitions and time bases are in DEPLOYMENT.md. Physical device and production-scale load testing remain pending. Next step is staff acceptance testing on staging after PR review.

## QOTBIME-005

Verified PR #6 and 97a0142 on main. Core and theme 0.5 implement the service form builder, immutable versions, owned drafts, private file staging, transactional case creation, answer corrections and shared Persian calendar. Schema 5 adds five form tables and a replacement-file size limit on existing document slots. Theme brand settings remain in the Customizer.

GitHub Actions ran the WordPress corporate, identity, document and operational regression tests. Form checks exercised schema upgrades, immutable publication, conditional validation, draft ownership, private upload, review, duplicate submission and correction. ICU tests covered Nowruz, valid/invalid Esfand 30, local midnight and Persian/Arabic/Latin digits. Chromium exercised both themes and desktop, tablet, mobile and landscape viewports. Screenshot inspection led to wider fields, a sticky builder preview and role-specific review captures in docs/screenshots/forms. No physical iOS test or production release was performed.

Next step is staging acceptance with approved service definitions, the production scanner and a verified paired database/private-storage restore.

## QOTBIME-006A

Verified the 005 merge e5cb40d on main. Schema 6 adds protected provider connections, immutable message revisions, durable external dispatch and per-event routing metadata on existing notices. Four SMS adapters, synchronous production OTP, optional wp_mail, provider/rule administration and account preferences are implemented. See [provider contracts, routing and staging acceptance](NOTIFICATIONS.md).

GitHub-hosted WordPress and MariaDB exercised provider acceptance with mocked HTTP, ambiguity, duplicate and concurrent dispatch, opt-out, staff suspension/reassignment, case preservation after transport failure and repeat migrations. The corporate, identity, document, workspace, forms and Persian date regression suites also ran. Chromium exercised actual notification administration and customer pages at 320, 390, 768, 1024 and 1440 pixels plus short landscape, in light and dark emulation. Visual review led to a two-column template editor, themed buttons and clearer error and preview captures. See [screenshots](screenshots/sms/). No physical device or live provider account was tested.

## Financial subsystem

QOTBIME-006B adds customer orders, quotations, itemized receipts, staff oversight, gateway connections, transaction verification, refund reservations and reconciliation. The branch includes real WordPress/MariaDB and browser regression coverage using deterministic gateways. [Finance guide](FINANCE.md)

The Foundation workflow passed PHP lint and the real WordPress/MariaDB regression suite, including a schema 6 upgrade, concurrent verification by two processes, mismatched and late evidence, partial and full refunds, and ambiguous refund recovery. Browser checks exercised quotation approval through refund approval in Chromium, denied unauthorized access, and checked six viewport sizes in light and dark modes. [CI run](https://github.com/ucurly/qotbimeh/actions/runs/47202994815) · [Financial screens](screenshots/finance/)

## QOTBIME-007

007 adds automatic site provisioning, repair, an administrator setup wizard, native editorial presentation and reproducible packages. The academy phase has been removed. [Installation, provisioning and readiness](SITE_SETUP.md)

The schema 7 preservation test, provisioning and repair checks, full WordPress/MariaDB regressions and Chromium editorial checks passed. The browser exercised six viewport sizes with light and dark article rendering. [CI run](https://github.com/ucurly/qotbimeh/actions/runs/47213075698) · [22 inspected screens](screenshots/editorial/). Two independent package builds from the same commit produced byte-identical theme and plugin ZIPs.

Targeted native destination repair now rebinds stale WordPress Reading and Privacy options. A deleted static front page can be restored when WordPress clears its settings during deletion. Replacement legal pages start in draft.

## QOTBIME-008

Added schema 8 tariff drafts, immutable published rules, worksheet inspection/mapping/preview, transactional import, publication conflict checks, simulations and immutable quotation calculation snapshots. No real product configuration is bundled. Synthetic workbook, pricing, upgrade, concurrent publication and browser coverage run alongside the existing WordPress suites. Operational instructions and supported formats are in [PRICING.md](PRICING.md).

The full disposable WordPress/MariaDB and browser workflow passed on commit 93b2d5f. Verified paired installations build byte-identical ZIPs. [Desktop workbook preview](screenshots/pricing/pricing-preview-1440-light.jpg) · [Mobile workbook preview](screenshots/pricing/pricing-preview-390-dark.jpg) · [Calculation history](screenshots/pricing/pricing-calculation.jpg).

## QOTBIME-008-R1

Extended PR #11 with versioned typed facts and form mappings, grouped predicates, multidimensional table imports, tier charges, fixed precision and atomic successor publication. Existing tariff arrays continue through engine 1, and engine 2 writes immutable financial breakdowns to the same schema 8 tables. [Configuration and supported workbook limits](PRICING.md)

[WordPress/MariaDB and Chromium CI](https://github.com/ucurly/qotbimeh/actions/runs/47553551427) passed the original platform suites, nested predicates, decimal/tier math, missing and overlapping rows, 800-row workbook import, approved form mapping, immutable quote history and concurrent atomic replacement. The browser created a multidimensional tariff, imported lookup and rule sheets, issued a case quotation and checked five widths plus short landscape in both themes. [Editor](screenshots/pricing/pricing-r1-editor-1440-light.jpg) · [Conditions](screenshots/pricing/pricing-r1-conditions.jpg) · [Lookup preview](screenshots/pricing/pricing-r1-lookup.jpg) · [Mobile](screenshots/pricing/pricing-r1-editor-390-dark.jpg).

## Product workflows (009)

QOTBIME-009 is under review in PR #12. Core and theme 0.10.0 use schema 9. Product administration, package review, tariff binding, private policy delivery and commercial transport work are on the feature branch. Live payment/SMS acceptance and physical iOS testing are outstanding. [Product operations](PRODUCTS.md) · [Payment provider matrix](PAYMENT_PROVIDERS.md).
