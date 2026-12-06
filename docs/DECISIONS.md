# Foundation decisions
Use official WordPress Apache/PHP and MariaDB images in Compose for local parity. Pin application and database release tags and PHP minor line. Named volumes isolate runtime data from source. There are no generated PHP or JavaScript dependencies.
Use a minimal theme and distinct core plugin. Select no external business plugins until their workflows and free-tier constraints are evaluated.
Open decisions include hosting, private storage backend, provider contracts, commerce and OTP extensions, tariff schema, backup retention and final design language.

## QOTBIME-002
Keep the review fixture outside installable packages. Scope shared theme styling to .qb and use native controls and small DOM helpers. Use the same component assets for static review and future WordPress templates. Ship original local WebP illustrations and attributed SVG subsets. Final accent and icon selection await review.
Retain the current runtime pins. Current WooCommerce and Yoast candidates require a staged WordPress upgrade before adoption. No third-party plugin was installed.

## 002-R1 visual revision
Solar Linear supersedes the earlier icon shortlist. Replace the previous illustrations with coordinated studio product studies. The review homepage, service guide, customer desk and library share theme assets. Keep the header in document flow, separate the mobile support action and use native dialogs. Palette, imagery, layout and sample copy are pending approval. Plugin strategy and manual issuance rules carry forward.

## QOTBIME-003
PR #2 and its approved R2 commit were verified in main at f5f85f1. Keep homepage layout in ordered native child pages so publication, revisions and media editing work without a page builder. Use the Customizer for theme-specific presentation. Use posts for editorial categories and blocks for FAQs, teams, logos and long-form content. Compute campaign status at request time so expiration does not wait for a cron tick. Do not add commerce, authentication or SEO dependencies.

004A uses capability-scoped native WP identities, a database-enforced mobile mapping, and independent OTP delivery adapters. Production login stays unavailable until a verified adapter is selected. Protected forms never accept an owner ID or return URL. Existing users are not reassigned application roles.

004B uses private InnoDB records, a local non-public volume, streamed authorized downloads and immutable per-document audience. Document requirements and staff uploads share the same version model. Reviewed replacements append bytes and metadata. No runtime package or business plugin is added. Storage adapters and scanner callbacks are trusted server integrations.

004C retains the centralized state machine. A personal queue preset stores status, service, queue and sort preference in user metadata. Bulk assignment requires explicit selection and processes up to 20 currently unassigned active cases through independent locked mutations. Stale or ineligible rows are skipped and the page reports the count. The suggestion identifies the least active workload among the displayed eligible experts. Managers choose the destination. No automatic allocator or analytics dependency was introduced.

### 005 — Intake and calendar

Use immutable schema snapshots with stable field IDs instead of coupling case history to editable WordPress content. Several drafts may target a service, with one active publication. Explicit customer draft saving avoids writing each keystroke. Replacing a publication requires an explicit restart for unfinished requests. The provisional submission action creates one consultation case; pricing, payment and issuance are separate future decisions.

Use PHP intl/ICU and browser Intl for the Persian calendar. Date-only values never undergo timezone conversion. Display instants in the configured WordPress timezone. Report date inputs represent inclusive local days; existing UTC creation-month groupings and rolling KPI definitions remain unchanged.

## QOTBIME-006A

Use the native WordPress HTTP, mail and cron services. An ambiguous external outcome terminates automatic delivery. Polling is preferred over unauthenticated callbacks. [Notification integration and provider matrix](NOTIFICATIONS.md)

## Financial subsystem

Use integer IRR and negotiated line prices pending approved tariffs and tax requirements. Preserve quotation revisions and the original settlement after refunds. Keep sandbox totals separate from live receipts. [Finance guide](FINANCE.md)

## QOTBIME-007

The owner removed the dedicated academy and LMS. Use native publishing for educational material. Render defaults for unassigned navigation locations to avoid creating or overwriting administrator menus. [Installation, provisioning and readiness](SITE_SETUP.md)

## Product workflows (009)

Reuse native services, protected documents, forms, pricing and finance. Package import can add drafts and link approved local entities. Keep all external AI processing outside WordPress. Preserve human approval for publication, paid integration testing and issuance.
