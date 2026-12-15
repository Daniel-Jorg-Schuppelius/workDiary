---
title: "Recurring templates (plan)"
topic: finance.resale.plan
version: 2
keywords:
    - recurring templates
    - recurring invoice
    - template proposal
    - plan check
    - execution status
    - subscription without template
audience: []
modules:
    - module.reselling
related:
    - finance.resale
    - finance.resale.accounts
    - finance.resale.periods
---

**Recurring templates** are the recurring invoices of the accounting program;
the register mirrors them, assigns their lines to subscriptions and checks
stock against plan. The "Template proposal" page names which templates
still need to be created.

**Recurring templates (plan):** If an accounting program issues the invoices,
recurring invoices are created there as recurring templates. The register
mirrors them (Lexoffice: daily and after the voucher sync, read-only) and shows
per template in the license account its status, rhythm, next run and the
licence lines with the subscriptions they invoice. The subscription ↔ template
line assignment is proposed by the run — first via the invoice the template
last created that is assigned to a period, otherwise via same recipient,
article and quantity (with several end customers of a partner only when
named) — you confirm, assign manually or
remove. Periods billed by a running template are left out of the invoice proposal;
whatever ends before its first execution stays in. Old years can thus still
be billed after the template has been created. **Checks stock ↔ plan** report before the invoice: subscription
without template, template without subscription ("Create subscription from
template" takes over article, quantity, rhythm and price), differing quantity,
template running past the subscription end, template paused or ended while the
subscription runs, next run more than seven days off the period start, last run
failed — in the tile, the weekly digest and the work queue. Every mirrored
invoice carries the reference to its template.

**Template proposal and execution status:** The "Template proposal" page
(from the periods list) lists, per recipient with external invoicing
authority, the subscriptions without an assigned template with article, line
text, quantity, unit, unit price, interval and first execution; recipients
covered by the register's recurring run are marked. You create the template
in the accounting program, the next mirror proposes the assignment. Per
template, the license account shows what became of the last execution —
invoice paid, open (check dispatch in the program) or missing — and on a
failed execution the program's message as a tooltip; whether an invoice was
sent by e-mail is unknown to the Lexoffice API. A template line takes at most
as many licenses as it invoices; domain subscriptions are only assigned when
the domain is named exactly.

**Template as the anchor of the assignment:** Once a template line is
assigned to a subscription (confirmed, set by hand or taken from an invoice
link), the invoices of that line go to the license year of this subscription
or one of its predecessors that contains the invoice date — even if another
subscription of the same product starts closer to that date. Such links count
as certain and carry the template as a note. The line is not proposed to a
subscription outside this chain; if it finds no place, it appears under
“lines without subscription”. If the assignment is wrong, change the
assignment of the template line, not the link every year. The anchor does not
apply when the article of the invoice differs from that of the template line
or the invoice predates the subscription. For each assignment the template
block shows the **billing run**: the license year of the last run and whether
it is linked to the voucher of that run. “Voucher not linked” leads straight
to the assignment.

**Subscription ends, template keeps running:** If a subscription has an end
(cancelled or ended) and the assigned template would run again afterwards, the
register reports this from the cancellation on, not only after the last
regular run. The finding names the end of the subscription, the first run
after it and whether the template can end: if no other running subscription
uses it, set the template's end date to the end of the subscription in the
accounting program; if further subscriptions run through it, remove only the
lines of this subscription. With a matching end date the finding disappears.
The subscription page marks the template as well and opens it in the
accounting program.

**Template ends, subscription continues:** If a template has an end date
within the next 90 days and the assigned subscription runs beyond it, the
register reports this in advance. Create the follow-up template, otherwise the
next licence year stays without an invoice. **Short term:** A month quantity
that is not a multiple of the rhythm (“7 months” on a yearly template) counts
as one licence over these months.

**Before the next run:** Findings on templates show when the template runs
next and which amount the line will bill then. If a template with a finding
runs within the next 30 days, it appears in the overview under “Check
templates before the next run”. **Ended product:** If a template bills an
article whose subscription has ended for the recipient, the finding states the
end and, after a product change, the subscription that has been running since.
**Price differs:** The price of the line per licence is compared with the sale
price of the subscription (tolerance 5 %, at least €1).
