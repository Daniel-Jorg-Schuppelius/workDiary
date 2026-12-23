---
title: "Customer deadlines"
topic: customers.deadlines
version: 2
keywords:
    - Customer deadlines
    - Deadlines
    - Client deadlines
    - Advance VAT return
    - Permanent filing extension
    - Wage tax return
    - EC sales list
    - Annual tax return
    - Contribution statement
    - Counselling visit
    - Service scope
    - Disclosure
    - Deposit
    - Annual financial statements
    - Tax assessment
    - Objection deadline
    - Deemed notification
    - Custom deadline
audience: []
related:
    - contacts.manage
    - work-queue.overview
    - delegations.manage
    - accounting.filings
---

Some deadlines do not depend on a contract but on a customer's
characteristics and on the law: the advance VAT return of a tax firm's client,
the social security contribution statement of a payroll client, the
counselling visit of a care client. workDiary calculates these **customer
deadlines** from the customer's deadline traits and service scope, reminds in
good time and ticks them off as soon as the matching order is completed. The
interface says “customer” – in a tax firm that is the client (in workDiary
“tenant” means the organisation).

## Rule sets

A **rule set** contains the statutory rules of an industry. It is enabled when
the industry profile brings it along or when you enable it under **Customer
deadlines › Settings**.

- **Tax advisory:** advance VAT return (10th day after the period, one month
  later with a permanent filing extension), special VAT prepayment (10 February
  for monthly filers with an extension), wage tax return (10th day, never
  extended), EC sales list (25th day, never extended), annual returns per type
  of tax from the service scope (advised: end of February of the second
  following year, otherwise 31 July; transitional deadlines up to 2024) and –
  with the **payroll** service – the social security contribution statement
  and due date (third-last bank working day, statement two bank working days
  earlier). If a tax deadline falls on a weekend or a holiday **at the tax
  office's location**, the next working day applies; with several health
  insurers the earliest date of all federal states applies.
- **Home care:** counselling visit under § 37(3) SGB XI – mandatory only with
  care allowance and care grade 2 to 5, once per half-year; with care grade 4
  and 5 on request once per quarter. workDiary reads the care grade from the
  customer's classification.

## Maintaining deadline traits

In the **customer cockpit**, the **Customer deadlines** card shows the traits
and the next open deadlines. **Deadline traits** opens the dialog, prefilled
like the current version (“as last year”). A change applies from the chosen day
and closes the previous version – past deadlines keep their basis. workDiary
then recalculates only **open** deadlines; done, extended and
requested-in-advance ones stay as they are. Nothing due before the start of
the first version is created.

If the **federal state of the tax office** or of the collecting agencies is
missing, workDiary uses the organisation's holiday region and flags the
deadline.

**Service scope** lists the customer's services (entry type and product group,
mandatory or optional, period type, valid from/until). The tax advisory rule
set reads the annual returns and the payroll service from it; the service plan
shows them per period.

Use the pencil to change a service: product group, mandatory or optional,
period type, validity and note – also afterwards. An empty “Valid until”
reopens a service that has ended. The entry type can only be changed as long
as nothing depends on the service. **Delete** is meant for typing errors and
only possible while no order, no service plan detail (“not applicable”,
“documents received on”) and no completed or processed deadline stems from
the service; **end** a service that was actually provided instead. After every
change workDiary recalculates the customer's open deadlines.

## Working on deadlines

Clicking a deadline opens it with its history. You can mark it **done**,
**extend** it (new date and reason), flag it as **requested in advance** (the
tax office wants the return earlier, § 149(4) AO), **waive** it or **reopen**
it. A completed order with a period completes the matching deadline by itself –
for example a **counselling visit** order for 2026-H1 the visit of the first
half-year, or a **payroll** order for March the wage tax return and the
contribution dates of March. If
the client files wage tax quarterly or annually, no monthly order completes
that deadline: complete it by hand or with an **advance return** order with
the product group wage tax for the quarter.

## Disclosure of annual financial statements

The tax advisory rule set tracks the **disclosure** of annual financial
statements for customers obliged to disclose: corporations and commercial
partnerships without a natural person as fully liable partner (§ 264a HGB,
e.g. a GmbH & Co. KG). The deadline ends **one year after the balance sheet
date** (§ 325(1a) HGB), even if that day is a Saturday, Sunday or public
holiday – workDiary does not move it. A balance sheet date of 29.02. ends on
28.02. of the following year. Micro-entities **deposit** instead of
publishing (§ 326(2) HGB); the deadline is then called “deposit” and is the
same.

The deadline traits **Subject to disclosure**, **Size class** and **Balance
sheet date** (DD.MM, empty 31.12.) control this. If “Subject to disclosure”
is empty, workDiary only recognises a corporation where it is certain – from
a commercial register number in division B (HRB) or from the legal form at
the end of the name (GmbH, UG (haftungsbeschränkt), AG, SE, KGaA) – and only
if the customer has the **annual financial statements** service. workDiary
does not recognise a GmbH & Co. KG by itself: choose “Commercial partnership
under § 264a HGB” there. You mark the disclosure as completed by hand.

## Tax assessments and objection deadline

**Record tax assessment** in the overview or in the customer cockpit opens a
dialog: tax type (the organisation’s product groups), period, date of the
assessment, the day it was **posted or made available** (empty: date of the
assessment) and a note. workDiary calculates:

- the **deemed notification** on the fourth day after posting (§ 122(2) and
  (2a) AO; for assessments sent until 31.12.2024, on the third day). If it
  falls on a Saturday, Sunday or public holiday, it is the next working day;
- the **end of the objection period** one month after notification (§ 355(1)
  AO), on the day with the same number or – if there is none – at the end of
  the month, moved to the next working day.

Public holidays apply at the tax office’s location from the deadline traits,
otherwise the organisation’s region (the deadline is then marked). The
objection deadline is a deadline in the same register as all customer
deadlines – with calendar, work queue, reminder and early warning. On the
deadline, workDiary shows the calculation, e.g. “Posted 27.11.2025 · notified
01.12.2025 (four-day rule) · ends 02.01.2026 instead of 01.01.2026 because of
New Year’s Day”. On request, a **review order** “Review tax assessment” is
created for the customer and the responsible person, due when the advance
warning starts.

If **mail filing** recognises a tax assessment in a filed attachment, its log
offers **Record tax assessment** prefilled. workDiary only reads the text
already recognised in the background and never records anything by itself.

## Custom deadlines

**Custom deadline** creates a deadline freely: customer, title, date,
advance warning in days (empty: organisation default), responsible person
and note. It is part of the register as well. Recalculating the rule sets
leaves tax assessments and custom deadlines untouched.

## Overview, reminders and deputies

- **Customer deadlines** lists all deadlines with a traffic light (overdue,
  within advance warning, on track), filters by rule set, deadline type,
  responsibility and status, and export as CSV or Excel. It shows the deadlines in
  the period of the header; earlier deadlines stay until they are done.
- The **responsible person** receives one bundled reminder when deadlines
  enter the advance warning period (default 7 days, adjustable per rule set)
  and another one when they become overdue. Deadlines up to the weekend and
  overdue ones appear in their **work queue** and **calendar**.
- During a **deputyship**, the deputy sees these deadlines and reminders marked
  “On behalf of …”. On departure or final handover, responsibility passes to
  the successor.

People with the permission **View customer deadlines** may see customer
deadlines; traits, service scope and all deadlines are maintained by those who
have **Manage customer deadlines and deadline traits**. The responsible person
also works on their own deadlines with the view permission.

## Deadlines in the customer portal

In the customer deadline settings, choose under **Show in the customer portal**
which kinds of deadlines customers see under **What is coming up**. By default
none are shown. Customers only see their own open deadlines of the chosen kinds
and only with the “What is coming up” area release; tax assessments and custom
deadlines do not appear there.

## What workDiary does not do

It does not submit anything to ELSTER, DATEV or care insurers and does not keep
books for customers. Agreed deadlines remain contract obligations, deadlines on
equipment remain inspection plans.

workDiary does not file annual financial statements with the company
register and does not lodge objections; it records a tax assessment only when
you do.
