---
title: "Create the next period"
topic: diary-entries.follow-up
version: 3
keywords:
    - Routine
    - next period
    - next year
    - following year
    - period order
    - annual order
    - monthly order
audience: []
related:
    - diary-entries.review
    - carry-forward.notes
    - customers.deadlines
---

You do not re-enter orders with a **period** (such as “Income tax 2025”) for
the next period: **Create next period** creates the order with one click.

## What is copied

- customer, entry type and product group,
- responsibility, review requirement and named reviewer,
- the procedures of the order as new runs.

**Notes** for the next period appear in the new order automatically. Content
and notes, times and the result are not copied.

## Due date from the customer deadlines

The due date of the new order comes from the **customer deadlines**: the
earliest date among the customer’s deadlines in the new period that the rule
set assigns to the entry type and product group of the order. Waived
deadlines do not count. Without a matching deadline the due date stays empty.

## Single or in bulk

- **Single:** on the order via **Create next period**.
- **In bulk:** in the order book via **Next period in bulk**, choose entry type
  and period. The preview shows which orders will be created and which already
  exist; only then do you create them.

## No duplicates

There is at most one order per customer, entry type, product group and period.
If it already exists, the existing order is named instead of creating a second
one. Cancelled orders do not count.

## Routines: orders per customer and period

Under **Routines** (Capture menu) you create recurring orders without a
project. A routine applies to a fixed customer or to a **customer
selection**:

- a saved filter of the customer list (copied when saving),
- a characteristic of a deadline rule set, such as “Permanent extension: yes”,
- a service from the service plan.

With a customer selection, exactly one order is created per customer and
period, even if the run starts several times; a deleted order does not come
back. A routine with a selection does not catch up on past dates. The
**customer responsibility** from the customer deadlines is responsible,
otherwise the person of the routine; if neither exists, the order goes to the
“To assign” stack. A procedure template starts its run on the order when it
is created.

**Who is affected?** shows before the first run which customers get an order
on the next date and who becomes responsible. Planned dates also appear in
the calendar. Industry profiles supply routines as inactive suggestions; they
only become active once you edit and enable them.
