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
