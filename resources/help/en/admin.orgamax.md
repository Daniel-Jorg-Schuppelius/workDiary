---
title: "orgaMAX accounting"
topic: admin.orgamax
version: 4
keywords:
    - orgaMAX API
    - accounting integration
    - accounting software
    - invoicing sync
    - transfer invoices
    - sync customers
    - payment status
    - master data sync
    - connect bookkeeping
    - synchronization
audience:
    - admin
modules:
    - module.finance
related:
    - admin.integrations
    - admin.plugins
---

orgaMAX accounting is connected as a per-organisation plugin via the
official OpenAPI (not orgaMAX ERP). orgaMAX remains the leading system for
activated capabilities.

Connection:

1. **Start a connection intent** (private pilot mode with API key/secret or
   published extension with operator secret). WorkDiary generates a callback
   URL with a state token.
2. Store the URL as the extension URL in orgaMAX and open it — orgaMAX
   appends the `iid`. A foreign `iid` without a valid intent is never bound.
3. **Explicitly confirm** the detected account; the scope preflight blocks
   on missing grants instead of partially activating.

Data ownership per capability (customers, suppliers, articles, billing,
payments, expenses, documents): exactly one system leads; the safe default
is manual review. Master data is matched via the integration inbox — no
shadow master data.

Billing: released transfers (Finance → Transfers, target orgaMAX) create at
most ONE orgaMAX order (source marker + reconciliation instead of blind
retries). Converting to an invoice, irreversible locking, sending and
recording payments are separate, individually permissioned and audited
actions. Invoice number, status, payment and PDF visibly come from orgaMAX.
If orgaMAX does not answer when converting or when recording a payment,
WorkDiary does not blindly send again: the retry first asks — the order for
its invoice, the payment via the outstanding amount of the invoice. If that
cannot be decided, the operation stops and appears as a case in the
integration inbox; please check it in orgaMAX then.

You settle a pending operation at its case in the integration inbox: “Check
again” asks orgaMAX once more and closes the case if the operation was carried
out there — nothing is sent. If orgaMAX never gives a clear answer, check in
orgaMAX yourself and choose “Mark as carried out” (with the invoice number for
a conversion, with explicit confirmation for a payment) or “Not carried out –
send again”. An operation rejected by orgaMAX can be sent once more there with
“Send again”. Each decision requires the permission of the respective invoicing
action and is recorded in the audit log.

Tax case: the orgaMAX API has no tax type, only the rate per position.
Transfers and invoices are therefore only sent as taxable or as a small
business (§ 19, 0 %). Reverse charge, § 13b, intra-Community supply, export
and services not taxable in Germany are blocked before sending, with the
reason — bill them in WorkDiary or enter them in orgaMAX.

Polling runs budgeted with checkpoints (hourly, configurable); "Sync now"
respects the same limits. Expense/receipt hand-over stays blocked until the
receipt pilot is confirmed.

Document mirror: if billing or payments is active, the sync mirrors the
orgaMAX invoices including their positions, and with the expenses capability
also the expenses as incoming documents. They appear in the document feed, in
the customer and supplier file, in revenue, open items and commissions and in
the purchasing of subscriptions and licences; recurring templates appear in the
subscriptions and licences reconciliation (the orgaMAX API provides no interval
or next run). With the articles capability, the orgaMAX articles are part of
the article catalogue. Data is only read — WorkDiary does not write expenses
back.

WorkDiary only transfers suppliers if the suppliers capability is active and
“WorkDiary leads” is set; orgaMAX then assigns the supplier number.
