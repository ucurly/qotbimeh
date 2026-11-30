# Architecture
Classic PHP theme templates render the public interface. Native pages, posts, menus, users and capabilities provide editorial and identity services. Use native administration where practical and custom screens for insurance operations.
The namespaced core plugin autoloads its own classes. Schema version 1 established the site option; version 2 adds the operational tables below. Activation and normal plugin loads migrate older installations. Deactivation retains data. Add ordered, retryable migrations for dedicated transactional tables when their module arrives. Advance versions only after verifying each change.
Integrations use replaceable adapters or supported plugin APIs. Deploy both components on ordinary WordPress hosting or a VPS without a Node service, headless tier or microservices.

## Corporate content
Core registers public service and campaign post types and a hierarchical service taxonomy. Native posts, categories and tags form the editorial center. Pages, block content, attachments, site identity and menu locations remain native. Public search explicitly permits published, password-free pages, posts, campaigns and services. Homepage section pages are omitted from results and the page sitemap.

The theme uses the WordPress hierarchy: front-page.php composes published child sections, index.php serves archive/category/taxonomy/search results, single.php serves articles, and two post-type templates render insurance content. page.php serves corporate/legal/FAQ pages with native blocks; contact.php adds configured channels. Templates share parts for cards, reading layouts, navigation, contact actions, disclosures and empty results. Campaign eligibility uses inclusive site-local calendar dates at render time. Core handles scheduled publication, and historical campaign pages retain their end status without an active CTA.

## Identity and operational records (004A)
WordPress user IDs remain the identity keys. Core stores names, optional email and registration time. User metadata stores application suspension, last login (UTC) and the reminder preference. Completion derives from both names. Site-prefixed schema version 2 adds four InnoDB tables through an additive, locked migration. Deactivation retains records.

| Table suffix | Purpose and constraints |
|---|---|
| qb_identity | Canonical +989 mobile primary key, unique WP user ID, UTC verification time. Creating the user and mapping uses a mobile-scoped database lock and transaction. |
| qb_challenge | One current challenge per mobile, unique keyed ticket digest, keyed code proof, Unix expiry, remaining attempts. Successful verification conditionally deletes exactly one row. |
| qb_limit | HMAC bucket key, atomic hit count and window expiry. IP addresses are used only to derive keys. |
| qb_audit | Event, actor/target user IDs, outcome, UTC timestamp. IDs and timestamps support restricted review. |

Future case records will reference a customer user ID and a consultation submission. Assignment records will associate staff, cases and access periods. Append status history independently of private staff notes. Documents will reference opaque private storage keys, uploader, customer/case, scan state and grants. Orders and verified payment transactions will reference cases; notification records will reference recipients. Policy records will reference a manual staff issuance decision and a private delivered file. These future records have no tables or public routes in 004A.
