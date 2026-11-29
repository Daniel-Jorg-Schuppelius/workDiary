---
title: "Contract management"
topic: contracts.overview
version: 3
keywords:
    - contract register
    - contracts
    - notice period
    - contract term
    - contract renewal
    - auto renewal
    - maintenance contract
    - lease agreement
    - framework agreement
    - deadline reminder
    - indexation
audience: []
modules:
    - module.contracts
related:
    - asset-finance.overview
    - documents.manage
---

The module keeps general contracts (rent, maintenance, software, framework agreements) as dedicated files with term, notice period, renewal and indexation logic.

**Deadlines in view:** Termination and renewal dates trigger reminders through the notification rules (multi-level escalation, optional calendar channel), so no contract renews unnoticed.

**Obligations:** Recurring duties (payments, inspections, reports) are tracked per contract and appear in the calendar (menu “Calendar”), together with contract end, renewal and index review.

**Complete or end the series:** “Done” ticks off an obligation; for a recurring obligation the next due date is created immediately. If a recurring obligation should no longer apply, choose **End series**: the obligation is closed without a follow-up obligation and no longer appears in the calendar.

**Legacy obligations “counselling visit every three months”:** If the work queue points to such obligations from the former care contract template, the notice leads to the filtered contract list. **Close legacy obligations** closes all affected obligations there in one step and without follow-up obligations – including those on ended contracts; since then the home care rule set of the customer deadlines calculates the deadline.

**Links:** Leasing/financing contracts from asset management can be attached to a contract; documents attach to the file as everywhere else.

**Note on an obligation:** For each contract obligation (deadline, duty) you can store a note, for example what has to be done or whom to inform.
