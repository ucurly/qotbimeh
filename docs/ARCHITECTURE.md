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

## Case operations · schema 3

All table names use the site prefix and `qb_`. The cases table links a native customer and published service to a random 96-bit reference. Its expert column is the current assignment. Assignments and history append the actor and UTC time for each change. Documents represent both requirements and unsolicited files. Versions link each (document, revision) to a unique immutable storage key. Messages have an explicit internal flag. Notifications link recipients to cases and contain event types. Receipts make retries idempotent by actor, operation and form token.

The migration adds InnoDB tables using the existing schema lock. Writes lock the case row and commit the assignment, review, version, history, receipt and notification changes together as applicable. Read authorization uses the current assignment. Deactivation retains tables and files. Cases::NEXT defines allowed transitions. Staff move submitted cases through review, customer response or document collection to completion and closure, or cancellation where permitted. Every transition records a public reason. Case completion has no issuance side effect.

Creation, status changes, document requests, acceptance, rejection, staff replies and shared files produce recipient notifications. The post-commit qb_case_notification hook carries notification ID, event and recipient for future delivery adapters. The plugin registers no public operational content types or REST collections.

## Staff control center · schema 4

The protected staff route dispatches by capability. Workspace builds the case scope first, then applies report or queue filters. ControlCenter handles allowed views, POSTs and CSV. Case links use the existing object-authorized detail and download controllers. All writes concerning a case still pass through Cases::mutate.

Schema 4 extends cases with normal-by-default priority and nullable UTC deadline, receipts with operation and short operational detail, and audit records with an optional case reference. Indexes support time, service, workflow state, deadline and case activity lookups. Archived 004B records retain their original meaning. History and assignments provide older transitions and allocations. Receipt-based activity starts with the upgrade. Existing notifications now support expert assignment, plan change, customer reply and submitted file events.

### Service-specific intake (schema 5)

The core plugin owns schemas, rules, normalization, authorization and submission. The theme renders steps, answers and the date picker. The database prefix precedes each table name.

| Table | Responsibility |
|---|---|
| qb_forms | Editable definition, revision counter, service and availability. A unique nullable active_service selects at most one live form per service. |
| qb_form_versions | Immutable publication snapshot including field and option IDs, labels, constraints and service. |
| qb_requests | Customer-owned draft or submission pinned to a version. Stores last step, revision, answers and unique case association. |
| qb_form_files | Private staged object metadata scoped to a request and field. |
| qb_corrections | Field-specific instructions, revised value, state, actors and UTC timestamps. The original answer remains in the submission. |

FormRequests validates the pinned schema, then uses the existing Cases creation transaction. A successful creation callback links the submission and transfers private object metadata to case document versions. The existing receipt makes retries idempotent. Future intake behavior can be implemented at this boundary. Assignment, review and manual issuance remain independent. Services without a published dynamic form retain basic intake.

## QOTBIME-006A

Schema 6 routes committed case notification records to an external delivery queue. OTP delivery remains synchronous through the existing provider interface. [Notification integration and provider matrix](NOTIFICATIONS.md)

## Financial subsystem

Core 0.7 adds versioned billing records, a payment adapter contract and a separately auditable transaction and refund ledger. The theme renders customer and staff views through the existing protected portal. [Finance guide](FINANCE.md)

## QOTBIME-007

Destinations resolves native Pages, archives and existing portal controllers. Provisioning version 1 uses options and owned Page metadata, independently of operational schema 7. [Installation, provisioning and readiness](SITE_SETUP.md)

QOTBIME-008 separates pure ordered premium arithmetic from private workbook parsing, transactional tariff storage and quotation issuance. The three additive schema 8 tables, locking boundaries and snapshot contract are documented in [PRICING.md](PRICING.md).

R1 dispatches list-shaped definitions to the original engine and explicit engine-2 objects to the multidimensional evaluator. Input normalization, bounded predicates and table validation are separate from quotation creation. The existing tariff row and financial transaction hold the full version and its result. Atomic replacement checks the named predecessor and both revisions within the existing service lock. No schema migration is required. [Contracts and arithmetic](PRICING.md)

## Product workflows (009)

Schema 9 stores draft products, immutable product_versions, product_scopes, case-level product_cases, product_adjustments, import provenance in product_imports and manually issued policies. Existing form requests pin their product, version and plan. Existing document slots carry collection stage and review requirements. Insurers use private WordPress content records. Product, tariff and quotation snapshots serve separate purposes. See [products](PRODUCTS.md) and [package contract](PRODUCT_PACKAGE.md).
