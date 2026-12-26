---
title: "Creating an order"
topic: diary-entries.create
version: 7
keywords:
    - To assign
    - new order
    - new job
    - create job
    - new entry
    - work order
    - service call
    - fault report
    - maintenance job
    - installation job
    - order book
    - entry type
    - log a job
    - planned duration
audience: []
schema: process
related:
    - protocols.create
    - time-entries.start
    - projects.manage
    - reports.entry-type-analysis
---

## Purpose and background

Order entries are WorkDiary's order book: every maintenance, fault or
assembly job gets an entry with customer, type and status. The entry
anchors protocols, times and later billing — and its status
transitions map the order lifecycle traceably.

## Requirements

- An existing **customer** (required), optionally a **project**.
- Suitable **entry types** (e.g. maintenance, fault, assembly) —
  maintained by the administration.
- The right to create order entries.

## Recommended workflow

1. Open **New …** → **Order** in the sidebar or the quick action on the
   dashboard.
2. Record the **customer** (required) and a **project** if
   applicable.
3. Choose the **entry type** and describe the **content** in one or
   two sentences.
4. If the entry type requires an **address**, it is prefilled with the
   selected customer's address — change it only if the site differs. The
   **Date** in **Date & service time** defaults to today, or to the day of
   the start for a fixed period; left empty, the same default applies when
   saving.
5. Optionally enter the **Planned duration (HH:MM)** in the **Period** section,
   e.g. 1:30. If the field stays empty, the service duration of a dispatched order, otherwise the length of the time slot or the
   duration of the appointment applies. It is the plan in **Plan/actual**, the
   **Order-type analysis** and **Staff capacity**.
6. Status transitions then run through the **detail modal** — no bulk
   update from the list.

![Order book work list with status counters and entries](media/auftraege/arbeitsliste.png)
*The work list: status counters on top, below the orders with status and actions.*

## “To assign” stack

If the stack is enabled in the organization, open orders without a
responsible person are listed under **To assign** — without parked orders and
without orders under review. The order: deadline, then readiness, then since
when the order can start. **Take next** makes you responsible for the first
order you may take; two people never get the same one. If a team is assigned
to an entry type, only its members take those orders. With **Back to the
stack** you return an order with a reason; taking and returning appear in the
history. Whoever edits the organization enables the stack (**Stack
settings**); when disabled, distribution stays as it is.

## Practical example

A fault report comes in by phone: the back office creates an entry of
type "fault" with customer and short description in under a minute.
The technician finds the order on their list, starts the clock on it
and attaches the protocol later.

## Common mistakes

- **Expecting bulk status changes:** transitions deliberately run one
  by one through the detail modal — this keeps the audit trail clean
  and prevents mass resets.
- **Using a "miscellaneous" customer:** without a real customer link,
  reporting and billing are missing later.
- **Writing novels:** one or two sentences are enough — details
  belong in the protocol.

## Effects and next steps

With the entry the anchor for everything else exists: book time on
it, create a protocol if needed and drive the status to completion.
The type analysis later shows what the business really spends its
time on.
