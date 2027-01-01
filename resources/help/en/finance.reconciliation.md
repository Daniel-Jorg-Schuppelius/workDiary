---
title: "Payment reconciliation"
topic: finance.reconciliation
version: 7
keywords:
    - bank reconciliation
    - import bank statement
    - match payments
    - payment matching
    - incoming payments
    - mark invoice paid
    - bank transactions
    - CAMT
    - MT940
    - cash discount
    - partial payment
    - RF reference
    - foreign currency
    - exchange difference
    - incoming invoice paid
audience: []
modules:
    - module.finance
related:
    - finance.transfers
    - roles.buchhaltung
    - glossary.core
---

**Payment reconciliation** imports bank statements in **CAMT.053** (preferred)
or **MT940** (fallback) format, normalises the transactions in a **review
area** and suggests open invoices or approved expenses for allocation. **The
import alone changes no document** – only **confirmation** sets
`invoice → paid` (with payment date) or marks an expense as reimbursed.

## Workflow

1. **Import:** Upload the bank file (optionally pick one of your own bank
   accounts; otherwise it is auto-matched via the IBAN). Identical files are
   rejected as duplicates via the file hash; already known transactions are
   skipped on re-import.
2. **Review:** In the statement detail each transaction shows a status
   (Open/Allocated/Set aside/Unassignable) and – if open – **allocation
   suggestions** with a score and reasons (invoice number, amount, cash
   discount, IBAN match, date proximity).
3. **Confirm:** *Confirm* creates the allocation and applies the effect to the
   document. Alternatively *Set aside* (e.g. a bank fee) or *Unassignable*.
4. **Undo:** A confirmed allocation is **reversible** – it is removed and the
   document effect (paid/reimbursed) is reverted only if this transaction was
   the payment. **The bank transaction itself is never modified.**

The list shows the statements in the period of the header; statements with open
transactions always stay visible. The **Open** and **Allocated** tiles filter for
statements with such transactions.

## Practical cases

- **Find document:** if no suggestion fits, **Find document** on the open
  transaction opens the list of all open invoices, approved expenses and
  customer accounts. You choose the document, the amount (smaller = partial
  payment, larger = overpayment), optionally the kind and a note.
- **Transaction without document:** with local accounting you post a bank fee,
  interest, a private withdrawal or an offsetting directly bank to ledger
  account with **Post to ledger account**, optionally with tax code (the
  transaction is the gross amount) and cost centre. The transaction then
  counts as set aside and posted. **Post to clearing account** and the
  internal transfer remain available.
- **Cash discount:** An underpayment within the discount tolerance counts as a
  full payment with cash discount. If the invoice has its own cash discount
  terms, their amount and deadline apply; otherwise the organisation's discount
  tolerance (default 3 %).
- **Cent tolerance:** Rounding differences up to the organisation's cent
  tolerance (default 0.02) do not prevent a suggestion. You set both tolerances
  in the organisation settings under **Bank reconciliation**.
- **Expenses:** Debits are only suggested for reimbursing approved expenses
  paid privately; company card, cash box and bank transfer are company funds.
- **Partial/overpayment:** tracked as their own allocation kind; on a partial
  payment the invoice stays open.
- **Balance chain:** Opening balance + sum of transactions is checked against
  the closing balance; mismatches are flagged.
- **Incoming invoices:** WorkDiary also suggests debits for approved incoming
  invoices, with the supplier’s cash discount while the deadline runs. The
  payment is then shown on the page of the incoming invoice, and the payment
  proposal takes it into account.
- **Document in foreign currency:** If the invoice is in a different currency than
  the payment, the **document amount** counts when you confirm: the amount in the
  currency of the invoice that the payment settles. The open amount is prefilled.
  A payment that fits the latest stored rate appears as the suggestion “Amount
  matches the rate” and counts as complete; how far it may deviate is set in the
  organisation settings under **Bank reconciliation** as **Rate deviation (%)**.
  Accounting posts the exchange gain or loss together with the payment.
- **Transaction in foreign currency:** If the bank transaction itself is in another
  currency (foreign currency account), it can be allocated to a document but not
  posted. Posting directly to a ledger account or a clearing account and the
  posting suggestions do not accept it, because the amount would otherwise appear
  one to one in the accounting currency. Post the converted amount manually.

## Data protection

Personal bank data (counterparty name, IBAN, remittance info) is stored
**encrypted**. Matching runs solely on unencrypted derivations (IBAN hash,
extracted invoice numbers, amounts, dates). Every allocation action is
recorded in a tamper-evident hash chain.

## Permissions

- **Import bank file** and **confirm/undo allocations:** the *Accounting*
  role (and administrators).
- **Manage own bank accounts:** administrators only.

## RF payment reference

When the RF payment reference is switched on in the organization settings, every invoice carries an
RF creditor reference (ISO 11649) derived from its number — in the payment
details and as a structured reference in the GiroCode. When the customer
pays with this reference, the reconciliation recognises the invoice by it,
even when written in groups of four.

## Provisional statements and link to the previous statement

**CAMT.052** (intraday report), **CAMT.054** (debit/credit notification), **MT942** (interim transaction report) and your own payment orders **PAIN.001/PAIN.008** are imported as **provisional**. Their transactions are shown in the statement as a preview but are neither reconciled nor posted and do not count towards liquidity or key figures. When the binding account statement (**CAMT.053** or **MT940**) for the same account arrives, the provisional statements up to its end date count as **superseded**; only the binding statement is reconciled.

Each binding statement is also checked against its **previous statement** for the same account: the opening balance must equal the predecessor’s closing balance, and no business days may be missing in between. The list shows this as **Link to previous statement** (follows, gap, does not match, first statement). A gap usually means a statement has not been imported yet; once it is added, the link of the following statement is checked again.

## Direction, remainder of a transaction and credit notes

- **Direction:** Incoming money settles outgoing invoices and customer
  accounts, a debit settles incoming invoices and expenses. workDiary rejects
  an allocation in the wrong direction with a message.
- **Partial, down payment and final invoices** appear in the suggestions and
  under **Find document** like any other invoice.
- **Paying out a credit note:** If you refund the balance of a credit note
  (corrective invoice) to a customer, allocate the debit to that credit note.
  The suggestions and **Find document** offer issued credit notes as long as
  an amount remains to be paid out. You may pay out in parts, in total up to
  the amount of the credit note. Incoming money cannot be allocated to a
  credit note.
- **Remainder of a transaction:** The allocations of a transaction must not
  exceed its amount in total. If a remainder is left, the transaction stays
  open and shows the amount not yet allocated. Allocate the remainder to
  another document, or with local accounting post it via **Post remainder to
  ledger account**, for example the fee in a direct debit return. **Post to
  clearing account** is only available for a transaction without allocations.
- **After a clearing entry:** If you later allocate a transaction that sits on
  the clearing account to a document, accounting takes the money from the
  clearing account and not from the bank a second time. As long as the
  clearing entry is not posted, the payment waits in the posting inbox.
- **Returns:** Once a return has taken a payment back, its allocation stays as
  evidence and cannot be undone while the compensation of the return exists.
- **Overlapping statements:** If a file contains transactions that an earlier
  final statement of the same account already knows, they are not created
  again. The statement shows how many; the balances apply to the whole file.
  A file that consists only of known transactions is rejected. The comparison
  runs per account on day, amount, direction, currency, reference, counterparty
  account and remittance information. Two identical transactions in one file
  remain two.
