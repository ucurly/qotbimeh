# Orders, quotations and receipts

Open **امور مالی** from the customer account or staff workspace. Managers can also open a case and start a quotation or direct order with its case reference. Enter the negotiated line descriptions, quantities, unit prices, discounts, payment terms and last valid Persian calendar date. Each revision has its own saved lines. Customer acceptance of the current open quotation creates one order and preserves the accepted version. Customers can inspect their orders, itemized HTML invoices, receipts, and refund requests. Experts see financial status only while assigned.

## Amounts and lifecycle

Amounts are integer Iranian rials. Each line is quantity × unit price minus the discount for the entire line. Up to 30 lines, 10,000 units per line, and 10 billion IRR per unit are supported. The total must be positive and below 100 trillion IRR. Service title and prices are snapshotted. Managers enter approved amounts manually. Tax rates, statutory fiscal invoice numbering, tariff import and conversion to other currencies require separate business approval.

Open quotations can be revised, rejected, approved or expire. An order can be created on an existing case other than closed or cancelled. Unpaid orders without an active attempt can be cancelled or expire. Expiry is interpreted at 23:59 in the WordPress timezone and stored in UTC. New payment attempts are blocked after expiry. An attempt opened on time can settle later. A successful confirmation marks the order paid. Policy issuance remains a separate manual staff action.

## Gateway integration

Register a trusted PHP object implementing Qotbimeh core's PaymentAdapter via the qb_payment_adapters filter. Use a distinct, stable key per provider. Administrators create named connections and enable each separately. Connections store only an environment variable name starting with QB_PAY_. Load merchant credentials within the adapter. Keep old credentials available securely during reconciliation of historical attempts.

- Implement configured(), sandbox(), hosts() and supportsRefunds(). Declare exact allowed redirect hosts. Use fixed official HTTPS API endpoints, TLS verification, bounded timeouts, redacted errors, and documented provider authentication.
- initialize() receives the server-owned transaction and signed return URL. Use its unique ref as the provider idempotency key and its order_ref, currency and amount as authoritative. Return a ticket and redirect, or rejected only on definitive refusal. Ambiguous failures reserve the open attempt.
- verify() obtains authenticated, server-side evidence. Return state, order, amount, currency and ticket, plus confirmation for success. For recovery before the initial ticket was persisted, bind the response to the same attempt as well. A browser return requests this lookup. Browser parameters cannot supply settlement evidence.
- refund() receives a previously approved reservation and uses the immutable refund ref as its idempotency key. lookupRefund() only queries the provider. Both must bind refund ref, ticket, amount and currency, and include a unique receipt on success. Report failed only on definitive terminal evidence. A timeout or temporarily missing record remains unresolved.
- Before enabling a commercial adapter, verify the official contract, merchant-specific reference uniqueness, currency units, signature/authentication, expiry, refund semantics, redirect hosts and live acceptance with the selected provider. For adapters added after the initial financial release see [payment providers](PAYMENT_PROVIDERS.md). The deterministic fixture requires both a local WordPress environment and QB_PAYMENT_FIXTURE set to true.

## Reconciliation and reports

Administrators review unmatched amounts or references, unknown outcomes, conflicting evidence, late successes and stale active attempts under امور مالی. Open the order and request an authenticated inquiry. Review pending refunds similarly. An unknown refund reserves its amount and an inquiry never submits another refund. Conflicts that cannot be resolved by authenticated lookup require comparison against merchant records. No administrative action forces a payment successful. Importing unmatched bank statement lines requires a selected provider's statement format.

Manager reports show lifetime settled count, gross receipts, confirmed refunds and net receipts per currency, with fixture totals separated. Open requests and ambiguous attempts do not count as settled or refunded. Seven financial events use existing case notifications, optional channel rules, account checks and recipient consent. External sending runs through the existing notification worker.

## Storage, upgrade and recovery

Core and theme 0.7.0 introduce schema 7. Seven InnoDB tables use the site-specific qb_ prefix. Bills link order/quotation, customer, service and case. Bill revisions own immutable bill items. Each transaction belongs to one order and one gateway connection. Refund requests reference a transaction. Financial events link the bill and optional transaction or refund to the actor and UTC time. Unique indexes enforce one conversion per quotation, one active attempt and one settlement per order, unique provider tickets and receipts, and replay protection for submissions.

Back up the database, private storage, installed application code and protected configuration together. Stage the update from schema 6, run scripts/check.sh on a disposable installation, and verify schema readiness and current reports. Deploy the core and compatible theme together for financial screens. Confirm HTTPS, site timezone, the existing notification scheduler and backups. Test each approved provider independently before enabling real payments. For rollback, suspend new payment traffic and drain or reconcile outstanding payments with the merchant first. Keep financial tables and history. Recover a coordinated backup only after reconciling all external activity since that backup. Deactivation retains data.

Managers can issue a tariff-priced quotation for a case through the existing bill service. Its first revision retains the server-calculated IRR amount, exact tariff version and calculation trace. Negotiated quotations and later manual revisions retain their existing behavior. See [Tariff pricing](PRICING.md).

## Product workflows (009)

Product-bound cases create an order through customer acceptance of a versioned quotation. A product can prohibit manual adjustments or require recorded expert review. Configured amendments retain actor, reason, original and revised amount. Online payment is available only if enabled for the pinned product. Payment and manual policy issuance have independent audit records. See [gateway contracts and limitations](PAYMENT_PROVIDERS.md).
