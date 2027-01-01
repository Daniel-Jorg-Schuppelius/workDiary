---
title: "Fixed asset register and depreciation"
topic: accounting.fixed-assets
version: 2
keywords:
    - depreciation
    - fixed assets
    - asset accounting
    - straight-line depreciation
    - declining balance
    - special depreciation
    - low-value assets
    - book value
    - asset disposal
    - depreciation schedule
    - capitalize asset
    - useful life
audience:
    - admin
    - geschaeftsfuehrung
    - buchhaltung
modules:
    - module.finance
related:
    - accounting.closing
    - accounting.posting
    - accounting.overview
---

The **fixed asset register** is the accounting view of long-lived assets:
acquisition or production cost, useful life, residual value and the accounts
involved. It answers “what is this machine still worth on the reporting
date” — not “where is it and when was it last serviced”. That belongs in the
equipment record.

**Equipment and fixed asset are two different things.** Linking them is
possible but not required: an operating fixture can be capitalised without an
equipment record, and a piece of equipment may be low-value and written off
at once. Treating them as the same thing produces either assets without a
book value or equipment that does not exist in the books.

## What is recorded here

1. **Acquisition**: date, cost, currency. The system assigns the number.
2. **Useful life in months** and the **depreciation method**. Together they
   determine how the value is spread over the years.
3. **Residual value**, if a memo value or an expected sale proceeds remains
   at the end of the useful life.
4. **Accounts** for fixed assets and depreciation — they steer where the
   depreciation entry goes.

## How depreciation comes about

Depreciation lines are **calculated, not typed**. The period-end close
proposes them per asset and financial year; posting happens exclusively
through the posting inbox.

**The register posts nothing by itself.** That is deliberate: depreciation is
a decision taken at the year-end close, not a side effect of maintaining
master data. Creating an asset does not change any balance.

## Declining-balance and special depreciation

**Declining-balance depreciation** writes off a fixed percentage of the book
value each year. It is only permitted for acquisitions within the statutory
periods; the dialog shows the highest rate for your acquisition date and
useful life. As soon as spreading the remaining value evenly is higher, the
schedule switches to straight-line depreciation by itself.

**Special depreciation under § 7g** is entered on the asset as an amount per
fiscal year — in the year of acquisition and the four following years, at most
40 % of the acquisition cost in total. Afterwards the remaining value is spread
over the remaining useful life. Whether your business meets the requirements
(profit threshold) is not checked by the app; please clarify this with your tax
adviser. A year whose depreciation has already been posted can no longer be
changed.

## Disposal

A disposal (sale, scrapping, theft) is recorded with a date. The asset does
**not** disappear from the register — the history stays readable, otherwise a
later reconciliation against the balance sheet would be impossible.

## Asset classes and fixed assets from a document

Under “Asset classes” you create defaults such as “Vehicles” or “Software”:
useful life, method and accounts. If you choose a class when creating a fixed
asset, WorkDiary fills the fields you leave empty from the class. Existing
assets keep their values when you change a class later.

On an incoming invoice and on an approved expense, “Record as fixed asset”
creates a fixed asset directly. Name, date and net amount are prefilled, and
the asset refers to the document. One document yields at most one fixed asset.

## Disposal and depreciation of the disposal year

A disposal cannot be entered for a year whose depreciation has already been
prepared or posted. Reverse that depreciation first; after that the plan
calculates depreciation up to the month of disposal. In the cash-basis income
statement the residual book value on disposal counts as a business expense.
