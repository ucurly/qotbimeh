# Tariff administration and calculation

Core 0.9.0 adds application schema 8. Packaging includes no approved products or rates. Administrators define rules under **تعرفه و نرخ‌گذاری**. Managers issuing a quotation from case finance can choose an effective tariff for the case service or enter negotiated prices. Policy issuance remains a separate staff operation.

## Versions and dates

Choose a published insurance service, a stable lowercase scope key for the insurer/product combination, a Persian title and inclusive start/end dates. Use the same key across versions. Enter Jalali dates with slashes, or canonical Gregorian YYYY-MM-DD. Effective dates are date-only values. Quotation issue uses the WordPress local calendar day. Audit timestamps use UTC.

Save a draft and simulate it with synthetic integer inputs before activating it. Simulations show each evaluated rule, whether it applied, and its before/after amounts. Activate explicitly. An overlapping active period in the same service and scope blocks publication. For immediate replacement select the specific active predecessor on the successor draft. The operation checks both revisions under the service lock, retires the predecessor, checks remaining conflicts and activates the successor in one transaction. Failure rolls back both changes. The successor must be effective today and overlap the predecessor. Schedule non-overlapping future periods with the normal activation action. Existing draft edits use a revision check. Once published, copy the version to change its rules. The version screen compares the preceding version in the same scope. History lists simulations, quotation calculations and committed imports.

## Original rule contract (engine 1)

A tariff contains 1–200 ordered rows. Rule keys and numeric fact keys start with a lowercase ASCII letter and use up to 40 lowercase letters, digits or underscores. Labels are plain text. The first and only base row is unconditional. Rules can use one integer fact predicate with eq, ne, lt, le, gt or ge and a nonnegative integer threshold. A referenced input must be supplied. A reject rule needs a predicate and a zero value. A matching rejection stops evaluation without a payable amount.

Amounts are whole IRR, limited to 10,000,000,000 per intermediate result to match financial line limits. The operations add and subtract apply fixed amounts. Subtraction stops at zero. Relative surcharges and discounts apply to the running balance. Rate 100 means one percent. Factor 10000 means unity. Relative amounts and coefficient results round half up per step in 64-bit integer arithmetic. Unconditional minimum and maximum constraints run last. Inconsistent bounds, excessive amounts and unknown operations fail validation. These conventions define engine behavior. Each real product needs independently approved rules, precision, bounds, inputs, ordering and examples.

## Excel procedure

1. Save a values-only XLSX worksheet with headers in row 1 and one rule per subsequent row. Label the columns code, label, type, value, fact, operator and threshold for automatic matching, or map your own headers. The final three columns are optional for unconditional rules.
2. Upload from the import screen, select the worksheet, inspect the headers and samples, then map each field to a distinct column. Reusable mappings are saved per administrator on successful commit.
3. Preview and inspect the row-numbered report. Fix errors in the source workbook and preview again. Enter the service, scope, title and dates. Commit creates a draft and import record together. Publishing is a separate action.
4. Review the draft, compare it with its predecessor, simulate representative inputs and explicitly activate it.

Only the selected worksheet is committed. Workbooks may contain up to eight sheets, each with columns A–AF and up to 1,000 data rows; the original rule import still accepts at most 200 rules. The compressed file limit is 2 MiB. ZIP totals, entry sizes/counts, parsed XML, strings and cell lengths are bounded separately. Use regular values or shared/inline text. Binary XLS, encrypted workbooks, macros, formula cells, linked workbooks and Excel date serial conversions are outside the supported contract. Tariff effective dates belong to version metadata. No file is published to WordPress Media. The upload is read from PHP temporary storage. Bounded parsed values expire from the administrator's transient after 15 minutes or are cleared on commit. Backups and caches containing parsed rates need restricted access.

## Integrity and financial integration

Schema 8 adds three InnoDB tables with the existing site prefix. Tariffs contain validated rule definitions, publication state and a unique service/scope/version key. Imports contain the file SHA-256, worksheet, column map, row count, unique commit token and actor. Premium snapshots contain the engine version, facts, effective range, tariff identity and full calculation trace. A unique bill/revision key binds priced quotations to their original calculation. Simulations have a null bill. Actor IDs reference existing WordPress users.

Import commits, publication and priced quotation creation use database transactions. A lock on the service serializes publication, version allocation and quote eligibility checks. The manager's request supplies the tariff ID and permitted numeric facts. The server resolves the case service, reads the active version and computes the financial item. Quote idempotency, approval, order conversion, payment and refunds use the existing finance services. Manual amendments create a new financial revision and preserve the original priced revision. No recalculation occurs when reading historical documents.

## Installation and rollback

Use the normal plugin/theme ZIP procedure in DEPLOYMENT.md. The import reader requires PHP ZipArchive and SimpleXML. PHP intl, mbstring and the platform's existing requirements still apply. Set max_input_vars above 1500 for editing a full 200-row draft. A truncated edit is rejected. Install compatible theme and plugin packages together for tariff quotation entry. After upgrade, check schema 8, import a synthetic workbook on staging, verify a quote breakdown and confirm the prior negotiated quote still reads correctly.

Before upgrading, test coordinated restoration of the database, private storage and matching plugin/theme versions. If schema 8 received writes, preserve those records and use a forward fix or a planned coordinated restore. The older plugin expects its own schema version. Deactivation retains tariff and financial history.

## Multidimensional tariffs (engine 2)

Select **تعرفه چندبعدی** for a new typed tariff. The editor stores a versioned object in the same tariff revision as its inputs, rule sequence, tables and rounding policy. The original list representation continues to select engine 1. Copies retain their engine. Historical bills use their stored breakdown.

1. Add inputs with stable keys, Persian labels/help, units and required status. Use integer, decimal with 1–4 places, yes/no or enum IDs. Numeric bounds apply after exact decimal parsing. Persian digits and the Persian decimal separator are accepted. Optional inputs may have an explicit approved default. An absent optional input fails comparisons; an operation that needs it stops with an error. Required inputs cannot have defaults.
2. For case-derived values enter the published form version ID and compatible field ID. All mapped fields must use the same service and pinned form version. Select/radio options must be covered by the tariff enum. Case quotation uses submitted answers plus approved corrections. Staff cannot override mapped facts. The simulator accepts hypothetical values without reading case data.
3. Define lookup tables using up to eight input dimensions and eight named, nonnegative integer outputs. Use exact enum/boolean cells and interval cells for numeric dimensions. For example, [1,3) includes 1 and excludes 3; both endpoints must fit the input precision and bounds. Model a coverage plan as an enum dimension. A row is selected only when every dimension matches. Overlap is rejected even when outputs agree. A gap requires an explicitly configured output fallback or stops calculation. The snapshot includes the entire matched row or fallback and its outputs.
4. Choose an unconditional fixed or lookup base, then add rules. Predicates support bounded groups of AND/OR, comparisons, ranges and enum membership. Each rule permits four levels, eight children per group and 32 nodes total. A matched rejection stops issuance. Operations can multiply by a nonnegative input, read basis points or fixed IRR from a lookup, or add a tiered charge. Tiers have strictly increasing inclusive upper bounds and whole-IRR rates per unit. Progressive tiers price the portion of the quantity within each tier. Single-bracket tiers apply the matching rate to the entire quantity. Exceeding the last tier fails.
5. Set intermediate precision (0–4 decimal places in IRR), rounding mode (half up, up, down) and final IRR quantum (1, 10, 100 or 1,000). Rates operate on the running balance. Tier contributions accumulate exactly before rounding. Final rounding runs before whole-IRR floor/ceiling constraints. Authoritative money uses checked 64-bit integer arithmetic. Intermediate products beyond signed 64-bit capacity fail. The existing financial line maximum remains in force. Review a simulation, compare predecessor definitions, then publish.

### Import into an advanced draft

Create its inputs, table dimensions and outputs first. Under the draft use **ورود قواعد از اکسل** for its rule sequence, or **ورود جدول از اکسل** for one named lookup. Copy a supplier worksheet into a new workbook using **Paste Special → Values**, put headers in row 1 and save as XLSX. Use plain decimal text for fixed precision and text cells for intervals. Remove formulas and external references throughout the workbook.

Select the sheet and map its columns. Rule imports require code, label and type; map value, input, table, output, when or tiers as appropriate for the operation. The last two use the same bounded JSON condition/tier structures as the editor. Lookup imports require one column per dimension and output. Inspect errors and the first ten rows before committing the replacement to the draft. Every import validates the complete definition and uses its expected draft revision. Published rows cannot be changed through import. This supports tabular values-only workbooks; conversion of proprietary layouts and legacy XLS is an offline step.

The parser accepts at most eight worksheets, 1,000 data rows per sheet, 32 columns and 32,000 cells per workbook. Limits include 2 MiB compressed, 8 MiB total expanded, 160 ZIP entries, 2 MiB per XML part and 240 characters per cell. Advanced tariffs support 32 inputs, 100 rules, eight tables, 1,000 rows per table and 2,000 rows total. Long condition trees can be entered through the builder when they exceed the Excel cell limit. Only administrators can see import data. The staged lookup preview expires after 15 minutes.

Signed numeric inputs are supported for comparisons and dimensions. Quantities for multiplication and tier charges must be nonnegative. Input magnitude after scaling must fit 10,000,000,000. For example, precision 4 permits values up to 1,000,000.0000. Quote snapshots include original supplied or defaulted values, input definitions, working precision, evaluated operations and the version-pinned field sources.

## Product workflows (009)

The product fixes the service and tariff scope and can map the selected plan to a typed enum input. Bound cases resolve the active date-eligible tariff server-side. Mandatory product pricing rejects negotiated amounts, direct orders and unrelated tariff IDs. Existing unbound cases retain negotiated pricing. A published tariff update never rewrites an existing quotation.
