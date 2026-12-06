# Development rules
Read the current task, docs/PROGRESS.md and the relevant module documentation. Implement only the authorized phase. Preserve existing work and update progress with executed checks and blockers.
Prefer native WordPress, then maintained free plugins and supported hooks before custom code. Record dependency choices. Keep operational logic in the plugin and Persian RTL presentation in the theme. Never patch upstream code.
Preserve manual staff issuance, including after payment. Keep the homepage corporate and calculator-free. Exclude licensing and activation services.
Follow docs/SECURITY.md. Use synthetic fixtures. Keep core, vendor dependencies, uploads, backups and secrets out of Git. Run scripts/check.sh before review. Production deployment requires explicit approval.

Use the shared Persian calendar service for human-facing dates. Store instants in UTC and civil dates in Gregorian ISO format. Respect the configured site timezone. Keep published form definitions immutable, validate active fields on the server and keep submissions independent of downstream workflows. Preserve settings, files and historical answers across versioned upgrades. Use shared responsive spacing, normal-flow footers, safe-area clearance and actions next to their fields. Verify short and landscape screens as well as long pages.

Keep OTP values out of queues, logs and fixtures captured in screenshots. Verify external notification contracts with deterministic fixtures, recheck consent and case access at dispatch, and record live acceptance separately.

Keep educational publishing in native WordPress. Preserve destination mappings, custom menus, reading settings and editorial content during activation and recovery. Setup completion and live production acceptance are separate milestones.

Keep product declarations portable, preserve immutable application contracts, pin pricing scope on the server and verify each merchant against independent payment evidence. Keep unresolved commercial questions visible before publication.
