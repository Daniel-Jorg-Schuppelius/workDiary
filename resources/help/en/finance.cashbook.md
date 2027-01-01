---
title: "Cash book"
topic: finance.cashbook
version: 2
keywords:
    - petty cash
    - cash receipts
    - cash expenses
    - cash count
    - daily closing
    - end of day closing
    - cash payment
    - cash difference
    - cash ledger
    - reverse cash entry
audience:
    - admin
    - geschaeftsfuehrung
modules:
    - module.kasse
related:
    - invoices.manage
---

The **cash book** documents cash income and expenses in a GoBD-compliant way
(MVP-414). workDiary is not a point-of-sale system (no POS, no TSE duty).

- **Immutable**: entries get a sequential voucher number and a hash chain;
  editing and deleting are technically impossible.
- **Reversal instead of deletion**: corrections are counter-entries with a
  mandatory reason; the original remains.
- **Daily closing**: cash count with expected/counted/difference; afterwards
  all entries up to the closing date are locked.
- **Cash payment**: an income entry can reference an invoice — full coverage
  marks the invoice as paid.
- The cash book is part of the **GoBD Z3 export** (kassenbuch.csv).

## Cash book and local accounting

If the organisation runs local accounting, cash documents appear in the
posting inbox. The following applies:

- **Net and tax separately:** Cash income or a cash expense with a tax rate
  posts the net amount to the revenue or expense account and the tax to the
  tax account.
- **Cash payment of an invoice:** If the income names an invoice, it settles
  the receivable of that invoice and posts no second revenue. If the invoice
  is not posted yet, the cash document waits in the posting inbox with the
  notice to post the invoice first.
- **Cancellation:** The counter entry of a cash document posts the same
  accounts as its original document with the opposite sign; cancelling income
  therefore takes the revenue back.
- **Backdated expense:** An expense with an earlier date is rejected if it
  would make the cash balance negative on a later day.
- **Deposit and withdrawal:** Post cash from the bank or to the bank as an
  internal transfer at the cash document; the document is then coupled with
  the bank transaction and is not posted separately.
