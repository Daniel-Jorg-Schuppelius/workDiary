---
title: "DATEV posting batch"
topic: finance.datev-bookings
version: 10
keywords:
    - DATEV export
    - tax advisor
    - export bookings
    - EXTF
    - chart of accounts
    - SKR03
    - SKR04
    - debtor number
    - posting key
    - revenue account
    - accounting export
    - journal entries
    - tax check
    - missing VAT ID
    - foreign currency
    - exchange difference
    - exchange gain
    - exchange loss
audience: []
modules:
    - module.finance
schema: process
related:
    - invoices.manage
    - finance.transfers
    - finance.reconciliation
    - roles.buchhaltung
---

## Purpose and background

The DATEV posting batch hands issued invoices, credit notes and
optionally approved expenses of a closed period to the tax advisor as
a verifiable DATEV file (format V700). Principle: WorkDiary creates
**no** accounting, but a clean handover batch. If external billing
software (DATEV or Lexoffice) runs the invoices, they do **not**
belong in the local batch — they are excluded automatically and shown
in the review view.

## Requirements

The administration stores the organisation's accounting configuration
once:

- advisor and client number,
- chart of accounts (SKR03 or SKR04) and account number length,
- default revenue account plus a separate account for tax-free 0 %
  revenue,
- the base of the debtor number range,
- the mapping of tax rates (19 %, 7 %, 0 %) to DATEV posting keys,
- the write-protection flag (GoBD) and character set (usually
  ISO-8859-1).

A debtor number can be kept per customer; if missing, it is derived
deterministically from the number range base and the customer number.
Creating, finalising and downloading batches is for the
**accounting** role (and administrators); the configuration is
maintained by administrators.

For local accounting the **Accounts** section also holds the **cash discount
account** and the **write-off account (bad debts)**: the counter accounts used
when an open item is settled with a cash discount or written off. Left empty,
the default of the chart of accounts applies (SKR03 8736 and 2400, SKR04 4736 and 6930). If the write-off account stays on the default, the share with 7 % or 19 % VAT goes to the bad-debt account of its rate (2401 and 2406 or 6931 and 6936); only there does DATEV also report the reduction in field 50. For payables there are the
**account for cash discounts received** (3736 or 5736) and the **write-off
account for payables** (other income, 2709 or 4839). If a local chart of accounts exists, an entered account must exist
there; if an effective account is missing, the page says so.

**Account for exchange gains** and **Account for exchange losses** take the
difference when an invoice in foreign currency is paid at another rate (empty =
2660 and 2150 in SKR03, 4840 and 6880 in SKR04).

## Recommended workflow

1. **Create the batch:** choose the period, optionally include
   approved expenses — a **draft** with the posting-ready documents
   appears.
2. **Review:** the preview shows the posting record per document —
   debit/credit flag, debtor and revenue account, posting key,
   document number, gross amount — plus the total. Missing master
   data appears as a **warning**, missing posting keys as a blocking
   **error**.
3. **Finalise:** only now the DATEV file is created; a SHA-256
   checksum is recorded and the documents count as handed over. A
   finalised batch is **immutable**.
4. **Download** and provide it to the tax office.

![DATEV posting batches with key figures, configuration and batch creation](media/buchhaltung/datev-stapel.png)
*The batch overview: key figures, configuration, EXTF master data and “Create batch”.*

## Practical example

At the start of the month accounting creates the batch for the
previous month: two documents warn about missing debtor numbers —
after maintaining them on the customer the warnings disappear, the
batch is finalised and the CSV goes to the tax office with its
checksum.

## Common mistakes

- **Handing over the same invoice twice:** finalised documents are
  locked — corrections run via credit note or correction document in
  the next batch.
- **Ignoring warnings:** missing master data otherwise surfaces at
  the tax office.
- **Expecting receipts in the batch:** PDFs/photos are not part of
  the batch; they stay on the case and go to the office separately.

## Effects and next steps

Issued, partially paid and paid invoices with a document date in the period are
considered; credit notes become reversed postings. After the
handover: maintain payment reconciliation and export the next period
only after it has been closed.

## Invoices in foreign currency

The batch is kept in the accounting currency. An invoice in foreign currency goes
out at the monthly rate of its invoice month; original amount and rate are shown
in the preview. If the rate is missing, no batch is created – add it under
**Exchange rates**.

**Include exchange differences from payments** adds one line for the exchange gain
or loss per payment that the payment reconciliation has allocated to an invoice
already handed over. The booking date of the payment decides. If the allocation is
undone later, the next batch with reversals takes the line back as a general
reversal. Your tax office posts the payment itself from the bank statement as
usual. No line is created here for incoming invoices; local accounting posts their
exchange differences.

## Transmission and cover report

After finalising, **Record transmission** captures what happens to the batch: **transmitted** to the accountant, then **confirmed** or **rejected** there. A rejected batch is transmitted again once the issue is resolved; corrections to documents still go through the next batch. Each step is recorded with time, person and an optional note in the batch history, and the list shows the current status. Please keep notes free of personal data, as the history cannot be changed.

The **cover report (PDF)** summarises the batch for the accountant: period, advisor and client number, number of booking records and reversals, total, file checksum, totals by revenue account and by tax key, and the history.

## DATEV handover from the journal

If WorkDiary keeps the general ledger, the DATEV posting batch is built from
the posted journal entries (card **DATEV handover** in **Period closing**).
Each entry becomes booking records against an anchor line – usually the
receivable, payable or money account – so DATEV books it exactly once. A line
with a tax code goes out gross with its **DATEV posting key**; the tax lines
are omitted because DATEV books the tax itself. With reverse charge (§ 13b,
intra-Community acquisition) the amount stays net and DATEV books output and
input tax. On an automatic account (field **DATEV automatic account** on the
account) DATEV computes the tax from the account, and the batch sets no key
there. If the automatic does not fit the entry, key 40 suspends it and the tax
remains a separate record. A cash discount with tax correction also goes out as
one record.

## Sales without tax

If an invoice shows no tax, the batch books it according to its tax case — like the
accounting: intra-community supply (SKR03 8125 / SKR04 4125), service to another EU
country (8336/4336), domestic reverse charge (8337/4337), export (8120/4120),
non-taxable sale in a third country (8338/4338). These are DATEV automatic
accounts; the batch sets no tax key there. Tax-exempt domestic sales stay on the
configured account for tax-exempt revenue.

## Tax check before finalising

The preview of a draft shows the **tax check** of the batch with a link to the
document. **Errors** block **Finalize**: a record with a tax rate but without a
BU key on an account that is not an automatic account; a tax-exempt
intra-Community supply or reverse charge in another EU country without the
customer's VAT ID; a deactivated account of the local chart of accounts.
**Notes** list records whose tax rate differs from the code of the automatic
account, and domestic reverse charge without a VAT ID. Automatic accounts are
the accounts with a default tax code in the local chart of accounts, without a
local chart those of the template for the configured chart. If an error is
correct in a particular case, a person with **Release the tax check before the
DATEV export** releases it with a reason; the release is recorded in the
batch log and also applies when the same document is in a new draft. The check
does not change the batch.

## Document date, financial year and tax rates in the batch

- **Document date:** Each record carries the date of its document (invoice
  date, expense date, payment day of the exchange difference), not the first
  day of the batch period.
- **Financial year:** The file header names the financial year from the accounting
  setup, even if it differs from the calendar year. A batch does not extend
  beyond the end of a financial year; create a separate batch per financial year.
- **Several tax rates:** An invoice with several tax rates appears in the
  batch with one line per rate.
- **Partially paid invoices** belong in the batch like issued and paid
  invoices.
- **Cancellation:** A cancellation document is posted on the opposite side of
  its invoice. If the cancelled invoice has already been taken back by a
  general reversal, the check reports the record so that it is not cancelled
  twice.
- **Expenses:** An expense is posted to the expense account of its category
  with the input tax key for the tax rate; the counter account is the
  liabilities to employees. Without an assignment for the category, the
  default expense account of the chart of accounts applies.
