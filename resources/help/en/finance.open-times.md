---
title: "Open times"
topic: finance.open-times
version: 5
keywords:
    - unbilled time
    - unbilled hours
    - billable hours
    - billing check
    - work in progress
    - WIP
    - time not invoiced
    - prepare billing run
    - hours per customer
    - mark as billed
audience: []
modules:
    - module.finance
related:
    - finance.transfers
    - roles.buchhaltung
    - glossary.core
---

The **Open times** worklist shows all time entries of the
organization that have **not been billed** yet — regardless of who
recorded them. It is the accounting team's control instrument so no
times slip through before an invoicing run.

What counts as "open"? An entry that has not been consumed by any
billing path yet — neither by a local invoice nor by a customer
account closing or a facturation handover.

Customers with a running balance (special terms in "customer account"
or "retainer" mode) are **not** listed: their times are not invoiced
but settled through the monthly block on the customer file — here they
would be permanent residents. A note above the list states how many
entries are hidden this way. Customers in "monthly invoice" mode stay
visible, they run through normal invoicing.

Features:

1. **KPIs** at the top: number of open entries, open time (clock and
   decimal format), projected net revenue. The warning tiles "Late
   entries" and "Older than 45 days" always count across the whole
   backlog — regardless of the selected period.
2. **Period**: the list follows the global date selection in the
   page header. From/to parameters in the address bar (bookmarks)
   override it.
3. **Filters**: customer, project, employee, and the billable
   toggle. Use "Non-billable only" to review times marked
   non-billable deliberately or by mistake. Times on **internal
   projects** (without a customer) count as non-billable — there is
   nobody to invoice them to — and therefore appear only in this view
   unless the project is explicitly set to "billable".
4. **Totals per customer & project** as an expandable block above
   the entry list.
5. **CSV export** with the duration in both formats (H:MM and
   decimal).
6. **Mark as billed**: for rolling out the system, closes all open
   times up to a cut-off date that were already billed outside the
   system — optionally for a single customer and, if desired,
   including non-billable entries. The action is available to
   administration and accounting and cannot be undone with a click.
7. **Prepare transfer**: opens the dialog of the billing transfer with
   the filtered customer and the period of the list. The same action is
   available per customer in the totals. **Go to transfer backlog**
   leads to batch creation for several customers.
8. The badges **in draft** and **in transfer** show that an entry is
   already part of a transfer and lead there. Confirmed transfers hold
   their times; they cannot be transferred a second time.
9. **Transfer selection**: select individual times. One draft with only
   these times is created per customer of the selection. Selectable are
   billable times with a customer that no confirmed transfer holds.

Clicking a warning tile filters the list to those entries and switches to "All"; the filter bar offers the same value.

The page is visible to roles with the permission "view all time
entries" (by default accounting, management, and administration).
