---
title: "SEPA outgoing payments"
topic: finance.sepa
version: 5
keywords:
    - bulk transfer
    - payment run
    - credit transfer file
    - SEPA XML
    - pay suppliers
    - pay invoices
    - take cash discount
    - direct debit
    - direct debit mandate
    - collect payment
    - creditor ID
    - mandate reference
audience: []
modules:
    - module.finance
related:
    - finance.incoming-invoices
    - invoices.manage
    - contacts.manage
---

A payment run bundles released incoming invoices into a SEPA bulk credit
transfer. workDiary produces a **file, not a payment order**: the payment is
triggered in the banking program under its own authorisation.

**Payment proposal:** The list holds every open incoming invoice released for
payment. For each one the most economical execution date is proposed — the
discount date while it is still reachable, otherwise the due date. The
payment amount is then already reduced by the discount. Every position can be
deselected; an invoice without an IBAN, with an invalid IBAN or without the
payee’s name is shown as blocked and is not taken into the run. What the payment reconciliation already knows as paid is not
proposed again: a partial payment reduces the amount, a fully paid invoice drops
out. Invoices in foreign currency are blocked because a SEPA transfer is in
euros; transfer them in the banking program.

**GiroCode and combined PDF:** If the IBAN in an invoice’s GiroCode differs
from the invoice or from the supplier master data, the position is blocked
until someone with release permission confirms the difference via **Confirm
IBAN**; releasing a run checks this again. If the difference only arises
after the run was compiled, **Confirm IBAN** is offered at the item of the
run; the item need not be removed for that. A combined PDF whose invoice
boundaries have not been decided yet is not paid.

**Three steps:** compile (draft) → release → export. Releasing is a separate
right: whoever compiles the run need not be allowed to release it. After the
export the run is immutable; cancelling is possible only before that and
makes the invoices payable again. Before the release, workDiary checks whether a
valid file can be produced; if not, the run stays a draft and the message names
the reason. Umlauts and special characters in names and remittance information
are transliterated for the bank (“ä” becomes “ae”).

**Deduction:** Individual positions can be set to a lower amount while the
run is a draft — for a defect retention towards the supplier, for instance. A
reduced payment amount requires a reason; invoice amount and payment amount
then stand side by side.

**Proof:** The generated file is archived as a confidential document and its
SHA-256 hash recorded on the run. A second retrieval returns the same file —
never a new one with a different message ID, which the bank could read as a
second payment.

**Mandates and collection:** For direct debit the mandate register keeps the
mandate reference, signature date and kind (one-off/recurring). A mandate is
never deleted but revoked — the revocation is the evidence of when collection
was no longer permitted. After 36 months without a collection a mandate
lapses. The lead time is five banking days for the first collection and two
for a subsequent one. Collection requires the organisation's creditor
identifier (setting “creditor identifier” in the settings registry).

**Add-on module:** File generation belongs to the paid banking-format module.
Without it the payment run and mandate register stay usable; only the export
is missing.

A direct debit can refer to an open invoice of the mandate's customer:
“Collect by direct debit” on the invoice opens the collection with amount and
reference prefilled. With an invoice reference, the liquidity forecast counts
the amount only once — in the payment run instead of also as an open receivable.

## Expiry after 36 months

Under the SEPA rulebook a mandate lapses if no collection has been submitted for 36 months. The period starts with the last collection; if a mandate has never been used, it starts with the signature date. The payment run already skips such a mandate; the daily deadline run also sets it to **Expired** and records this in the log. For further collections, obtain a new mandate.

## Binding to the run, cash discount and collection

- **Payable documents:** The payment proposal only contains documents that are
  to be paid. Supplier credit notes, reminders and other document kinds
  without an amount to pay are left out.
- **Omitted items:** If the run does not take a selected invoice, the message
  names it with the reason: not released for payment, not a payable document,
  or already in a run whose payment is still outstanding.
- **Bound until allocated:** An invoice in an exported run stays bound until
  its payment has been allocated in the payment reconciliation. Until then the
  payment proposal does not offer it again. After that the remainder of a
  partial payment is payable again. The liquidity forecast also counts the
  run until this allocation.
- **Cash discount on the execution day:** Whether the cash discount applies is
  decided by the execution day of the run, not by the day it was put
  together. If the discount period has expired on the execution day, the item
  is on hold: adjust the amount or remove the item.
- **Direct debit for an invoice:** At most the open amount is collected, only
  in euro and not alongside a running collection of the same invoice. If the
  invoice is already in a direct debit run, the message names its status and
  execution day.
- **Mandate:** With the file, the collection counts at the mandate: the next
  collection is a recurrent one, and the 36 months run from that day. A
  one-off mandate carries exactly one collection. If a mandate is revoked,
  expired or used up, no file is created until you remove the item or cancel
  the run.
