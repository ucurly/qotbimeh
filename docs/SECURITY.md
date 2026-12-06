# Data and operations
Use synthetic development records. Keep credentials in protected runtime configuration. Exclude secrets, dumps and private files from source and minimize personal information in logs.
Authorize every sensitive action server-side with capabilities and case/document ownership or assignment. Apply nonces for CSRF protection. Validate and sanitize inputs, escape output by context and prepare parameterized queries.
Rate-limit login and OTP requests and verification. Validate upload size, actual type and allowed extensions. Disable execution and store private documents outside the web root or in verified private storage. Serve through an authorized download path. Public media URLs are unsuitable.
Verify payment amounts, currency units and provider references server-side. Enforce unique transaction processing. Audit staff actions, document access and transaction state without logging secrets. Restrict exports. Test backup restoration and obtain explicit approval before production.

## Operational authority
| Principal | Present scope |
|---|---|
| Administrator | Existing manage_options, edit_users, promote_users and related native capabilities govern configuration, staff creation, role assignment and security review. Existing administrators retain native authentication. |
| Insurance manager | qb_staff, qb_customers and qb_staff_status. Inspect and suspend/reactivate ordinary customers and ordinary experts. No role grants, audit/configuration access, administrator targets or self-suspension. |
| Insurance expert | qb_staff for the staff entry page. No customer directory or customer records. Future case access requires an explicit assignment. |
| Customer | qb_self for their own verified account only. The profile handler derives the target from the WordPress session. New accounts get an opaque random login. |

Portal POSTs bind nonces to route, WP session and a random HttpOnly browser cookie, including before login. Redirect destinations are constructed by the server. Routes send no-store and noindex headers. Requests/resends are limited to five per phone and twenty per IP in 15 minutes, with a 60-second phone cooldown. Verification permits five guesses per challenge and forty requests per IP in 15 minutes. A delivery replacement invalidates the previous challenge. The random code is checked with a keyed proof; a matching ticket, expiry and remaining guess budget are required for atomic consumption.

Passwords, native application passwords and password reset are unavailable for customer OTP access. The positive customer capability and restricted permission set exclude mixed privileged accounts. Suspension destroys sessions, removes pending challenges and denies authentication; capability changes invalidate sessions. Phone changes have no self-service endpoint. Public author archives, user sitemaps and REST user discovery exclude operational identities. Use separate editorial users for named public bylines.

Daily WP-Cron removes expired challenges and throttle buckets and audit events older than 90 days. Failed authentications are sampled per keyed IP window. The log contains no message payload, mobile, code, session token or credential. Database administrators retain underlying write access. Set backup retention separately. Before 004B, validate file signatures and sizes, quarantine for malware scanning, reject executable uploads, and require server-side ownership or live staff assignment before short-lived delivery from verified private storage. Audit every grant and download.

## Case and document authority

| Principal | Case and file scope |
|---|---|
| Customer with OTP session | Create and read own cases, reply, submit to a requested slot, replace a rejected revision, download own submissions and explicitly shared versions. |
| Active assigned expert | Read and update assigned cases, request and review files, send customer files/replies, post private files/notes and archive documents. |
| Active manager or administrator | Same operational actions across cases, create cases for verified customers, assign, remove or reassign ordinary experts. |

Unassigned cases remain available to their customer and authorized managers. Each new request checks current account and assignment. Staff-only documents and messages are filtered before pagination. Visibility is immutable. Archival disables downloads and removes customer access to every version. Earlier reviews remain associated with their respective versions. Permanent erasure and retention periods require business approval. Archival retains bytes and counts toward quota.

The web controller validates a route- and case-bound nonce for every mutation. Uploads use PHP request quarantine, an extension allowlist, server-detected MIME, signature and size checks, 30 attempts per user per hour, case quotas and production malware scan approval. Downloads stream authenticated attachments with no-store, nosniff and sandbox headers. Audit events identify the operation, actor and target customer. File bytes, filenames and correspondence stay out of audit records.

## Staff workspace controls

Customers cannot enter the staff route. Experts see current assignments only in queues, counts, activity and document review. Expert notifications require both the recipient and current case assignment, including when changing read state. Managers may inspect customers, plan cases, allocate eligible experts and export aggregate reports. Native role grants and the security audit require administrator privileges. Staff with assignment history cannot be deleted through WordPress user deletion. Suspend historical staff instead.

Every operational POST verifies a staff-view and browser-bound nonce. Case detail mutations additionally bind the case reference and recheck current ownership or assignment. Priority edits compare the prior plan revision under the case lock. Exports stream the filtered summary only, use no-store headers, quote CSV fields, neutralize formula prefixes and preserve Persian text as UTF-8 with BOM. No message bodies, phones, references or file contents are exported. Keep WordPress audit retention and private route cache exclusions in effect.

### Forms and draft attachments

Form administration and preview require active administrator access. Customer draft access requires its owner and an eligible session. Case review reuses current assignment/ownership checks. POST operations verify nonces. Schema validation permits bounded groups of comparisons against earlier fields. Saving removes inactive and unrecognized fields. The server re-evaluates all active answers before case creation. Revisions detect stale edits. Corrections can only change a requested answer without changing the historical form path.

Staged uploads use the existing private store, quarantine validation, scanner and quotas. A draft grants no download URL. Submission transfers the already validated objects to case-controlled document versions. Daily cleanup processes abandoned drafts after 30 days and retries discarded-object removal. Submitted history and referenced versions survive archival.

## QOTBIME-006A

Notification mutations require an active administrator and a nonce. Jobs must recheck current case authorization, consent and suspension. Keep provider keys separate from database backups and all secret-bearing traffic out of debug logs. [Notification integration and provider matrix](NOTIFICATIONS.md)

## Financial subsystem

Financial mutations require current case access, the appropriate role and a scoped nonce. The signed browser return triggers independent server verification. Settlement binds the order, currency, amount and provider identifiers under transaction locks. Ambiguous attempts and refunds remain reserved for reconciliation. [Finance guide](FINANCE.md)

## QOTBIME-007

Setup and repair require an active administrator, operation-scoped nonce and valid target. Public editorial queries only list published, unprotected content. No account or payment callback receives a public Page record. [Installation, provisioning and readiness](SITE_SETUP.md)

Tariff administration checks active administrator access and operation-specific WordPress nonces. Workbook contents are untrusted data. The reader bounds ZIP/XML resource consumption, rejects formulas, disallows DTD declarations and uses network-disabled XML parsing without archive extraction. The server binds each preview token to the administrator and validates rules again on commit. Managers can issue case-scoped quotations only through finance authorization. Changing browser-side amounts cannot change tariff calculations. See [Tariff boundaries](PRICING.md).

R1 bounds the complete workbook cell count, lookup row/dimension counts, condition trees, tier count and numeric precision. A lookup preview is bound to the administrator, tariff, draft revision, import kind and table. Commit revalidates the combined contract. Mapped quotation inputs are read from the authorized case's version-pinned submission and approved corrections. Browser-supplied overrides are rejected. Only stored scalar values and allowlisted operations participate in pricing.

## Product workflows (009)

Product import, draft mutations and release require an active administrator and request nonce. Preview tokens are user-scoped. Imported data cannot grant commercial approval. The ledger verifies amounts and external references server-side. A signed return URL alone cannot settle a bill. Document evidence remains in private storage and case assignment is rechecked on manual issuance. See [payment providers](PAYMENT_PROVIDERS.md).
