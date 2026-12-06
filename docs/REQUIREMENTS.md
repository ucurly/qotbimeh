# Confirmed product requirements
Brand credibility, corporate identity and service presentation lead the homepage. Exclude homepage calculation. Every policy requires manual issuance by authorized staff. Payment cannot trigger issuance. Exclude licensing systems, activation mechanisms, servers and SDKs. Business owners will supply actual products, tariffs and calculation rules later.

| Module | Required scope beyond foundation |
|---|---|
| Public site | Corporate homepage, about, history, team, advantages, insurance categories and services, B2B cooperation, consultations, campaigns and offers, articles, news, circulars, FAQs, contact and support, search, SEO and structured metadata. Editors control navigation, homepage sections, banners, brand settings, social links and contacts. |
| Administration | Operational dashboard, customer, staff and expert management, granular roles, assignment and tracking, products, dynamic forms, private files, orders, transactions, financial and operational reports, authorized Excel/CSV exports, SMS and gateway settings, notification templates, content, media, audit activity, system settings, maintenance, backup and health. |
| Customer portal | Registration, login, mobile OTP, profile, consultation, case tracking, private uploads and downloads in both directions, assigned-expert messaging, order and payment history, policy delivery, notifications and renewals. |
| Operations | Configurable categories, products, conditional forms, required documents per product, consultations, staff assignment, internal notes isolated from customer correspondence, status history, document review and correction, manual issuance, secure delivery and renewal tracking. |
| Pricing and sales | Configurable engine, Excel tariff import with preview and validation, effective dates and versions, coverage, coefficients, discounts, eligibility, quotes, orders, historical snapshots, online payment, refunds, reconciliation and configurable expert approval/payment sequence. Restrict formulas to validated operations. |
| Notifications | Switchable SMS adapters, default selection, private credentials, connection tests, OTP and transactional templates, delivery logs, bounded retries, in-app and email delivery, scheduled renewal reminders. Evaluate Kavenegar, Melipayamak, IPPanel and SMS.ir against official APIs. |
| Payments | Switchable gateways and default selection, protected credentials, server verification, idempotency, explicit Rial/Toman conversion, history, refunds and reconciliation. Evaluate Zarinpal, Zibal, IDPay and Behpardakht Mellat via maintained WooCommerce extensions and official documentation. |
| Infrastructure | Central settings, Persian localization, Jalali presentation, consistent internal timestamps, configurable currency, SMTP, private storage, migrations, scheduled work, recovery, error logging, deployment and installable archives. |

All customer flows must be responsive, Persian and RTL. Design requirements live in DESIGN_SYSTEM.md and data controls in SECURITY.md. Provider names and plugins are candidates pending evaluation.

004A implements customer mobile identity, self-service profile/preferences, scoped staff administration and restricted security auditing. Private file exchange, staff assignments and operational case views remain future modules. The role matrix is maintained in SECURITY.md.

004B delivers published-service intake, owned customer cases, explicit assignments, reviewed and versioned private files in both directions, separate staff correspondence and recipient notifications. Managers and assigned experts handle the minimal operational workflow. Advanced CRM remains a later phase.

004C delivers administrator, manager and expert workspaces over production records. Managers direct work, experts act on current assignments and administrators retain infrastructure and audit authority. Workflow rules are read-only in this release. Priority and deadlines are internal planning data. Sales, issuance and external messaging remain outside this phase.

Dynamic intake must preserve its published definition and original answers for each submission. Only active, configured fields may enter a case. Request-specific corrections require explicit staff review. Basic consultation remains available without a form. Individual service workflows and production field lists await business approval. Persian display dates, canonical storage, accessible short-page layouts, mobile safe-area clearance and non-destructive independent releases apply to future modules.

## QOTBIME-006A

Optional transactional SMS and email require explicit rules and recipient consent. Security OTP uses its own approved pattern and routing. [Notification integration and provider matrix](NOTIFICATIONS.md)

## Financial subsystem

Customers may approve an exact quotation revision and pay an order. Managers enter negotiated amounts, assigned experts inspect status, and administrators configure gateways and authorize refunds. Issuance remains manual. [Finance guide](FINANCE.md)

## QOTBIME-007

Educational content uses native posts, categories, tags and Gutenberg. Dedicated academy, LMS, courses, instructors, enrollments, certificates and course purchases have been removed from the product scope. [Installation, provisioning and readiness](SITE_SETUP.md)

## Product workflows (009)

Approved scope includes configurable product contracts, portable draft import, human-reviewed pricing examples, optional commercial gateway adapters and manual issuance. Insurer approval, actual rates and commercial terms must come from the business owner.
