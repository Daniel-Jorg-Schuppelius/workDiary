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

**Change or delete an obligation:** Use the pencil on an open obligation to change title, due date, warning period, recurrence, responsible person and note; the type stays. If you change the due date or warning period after a reminder has been sent, workDiary sends a new reminder for the new date; earlier reminders stay on record and the rescheduling appears in the contract history. A missed obligation is open again once its due date is today or later (extension). You can delete an open obligation only while nothing depends on it: no reminder sent, no note for the next period and no completed predecessor in the same series. Otherwise, close the obligation without completing it in the same dialog. Subscription dates from reselling are maintained by the subscription and cannot be changed here.

**Legacy obligations “counselling visit every three months”:** If the work queue points to such obligations from the former care contract template, the notice leads to the filtered contract list. **Close legacy obligations** closes all affected obligations there in one step and without follow-up obligations – including those on ended contracts; since then the home care rule set of the customer deadlines calculates the deadline.

**Links:** Leasing/financing contracts from asset management can be attached to a contract; documents attach to the file as everywhere else.

**Note on an obligation:** For each contract obligation (deadline, duty) you can store a note, for example what has to be done or whom to inform.
