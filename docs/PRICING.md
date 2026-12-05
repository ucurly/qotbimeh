# Tariff administration and calculation

Core 0.9.0 adds application schema 8. Packaging includes no approved products or rates. Administrators define rules under **تعرفه و نرخ‌گذاری**. Managers issuing a quotation from case finance can choose an effective tariff for the case service or enter negotiated prices. Policy issuance remains a separate staff operation.

## Versions and dates

Choose a published insurance service, a stable lowercase scope key for the insurer/product combination, a Persian title and inclusive start/end dates. Use the same key across versions. Enter Jalali dates with slashes, or canonical Gregorian YYYY-MM-DD. Effective dates are date-only values. Quotation issue uses the WordPress local calendar day. Audit timestamps use UTC.

Save a draft and simulate it with synthetic integer inputs before activating it. Simulations show each evaluated rule, whether it applied, and its before/after amounts. Activate explicitly. An overlapping active period in the same service and scope blocks publication. To replace it, deactivate the existing version and activate the reviewed draft. This can leave a short interval without an available tariff. Existing draft edits use a revision check. Once published, copy the version to change its rules. The version screen compares the preceding version in the same scope. History lists simulations, quotation calculations and committed imports.

## Rule contract

A tariff contains 1–200 ordered rows. Rule keys and numeric fact keys start with a lowercase ASCII letter and use up to 40 lowercase letters, digits or underscores. Labels are plain text. The first and only base row is unconditional. Rules can use one integer fact predicate with eq, ne, lt, le, gt or ge and a nonnegative integer threshold. A referenced input must be supplied. A reject rule needs a predicate and a zero value. A matching rejection stops evaluation without a payable amount.

Amounts are whole IRR, limited to 10,000,000,000 per intermediate result to match financial line limits. The operations add and subtract apply fixed amounts. Subtraction stops at zero. Relative surcharges and discounts apply to the running balance. Rate 100 means one percent. Factor 10000 means unity. Relative amounts and coefficient results round half up per step in 64-bit integer arithmetic. Unconditional minimum and maximum constraints run last. Inconsistent bounds, excessive amounts and unknown operations fail validation. These conventions define engine behavior. Each real product needs independently approved rules, precision, bounds, inputs, ordering and examples.

## Excel procedure

1. Save a values-only XLSX worksheet with headers in row 1 and one rule per subsequent row. Label the columns code, label, type, value, fact, operator and threshold for automatic matching, or map your own headers. The final three columns are optional for unconditional rules.
2. Upload from the import screen, select the worksheet, inspect the headers and samples, then map each field to a distinct column. Reusable mappings are saved per administrator on successful commit.
3. Preview and inspect the row-numbered report. Fix errors in the source workbook and preview again. Enter the service, scope, title and dates. Commit creates a draft and import record together. Publishing is a separate action.
4. Review the draft, compare it with its predecessor, simulate representative inputs and explicitly activate it.

Only the selected worksheet is committed. Workbooks may contain up to eight sheets, each with columns A–P and up to 200 data rows. The compressed file limit is 2 MiB. ZIP totals, entry sizes/counts, parsed XML, strings and cell lengths are bounded separately. Use regular values or shared/inline text. Binary XLS, encrypted workbooks, macros, formula cells, linked workbooks and Excel date serial conversions are outside the supported contract. Tariff effective dates belong to version metadata. No file is published to WordPress Media. The upload is read from PHP temporary storage. Bounded parsed values expire from the administrator's transient after 15 minutes or are cleared on commit. Backups and caches containing parsed rates need restricted access.

## Integrity and financial integration

Schema 8 adds three InnoDB tables with the existing site prefix. Tariffs contain validated rule definitions, publication state and a unique service/scope/version key. Imports contain the file SHA-256, worksheet, column map, row count, unique commit token and actor. Premium snapshots contain the engine version, facts, effective range, tariff identity and full calculation trace. A unique bill/revision key binds priced quotations to their original calculation. Simulations have a null bill. Actor IDs reference existing WordPress users.

Import commits, publication and priced quotation creation use database transactions. A lock on the service serializes publication, version allocation and quote eligibility checks. The manager's request supplies the tariff ID and permitted numeric facts. The server resolves the case service, reads the active version and computes the financial item. Quote idempotency, approval, order conversion, payment and refunds use the existing finance services. Manual amendments create a new financial revision and preserve the original priced revision. No recalculation occurs when reading historical documents.

## Installation and rollback

Use the normal plugin/theme ZIP procedure in DEPLOYMENT.md. The import reader requires PHP ZipArchive and SimpleXML. PHP intl, mbstring and the platform's existing requirements still apply. Set max_input_vars above 1500 for editing a full 200-row draft. A truncated edit is rejected. Install compatible theme and plugin packages together for tariff quotation entry. After upgrade, check schema 8, import a synthetic workbook on staging, verify a quote breakdown and confirm the prior negotiated quote still reads correctly.

Before upgrading, test coordinated restoration of the database, private storage and matching plugin/theme versions. If schema 8 received writes, preserve those records and use a forward fix or a planned coordinated restore. The older plugin expects its own schema version. Deactivation retains tariff and financial history.
