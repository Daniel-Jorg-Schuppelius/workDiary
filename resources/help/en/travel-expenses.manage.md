---
title: "Travel logs, expenses & allowances"
topic: travel-expenses.manage
version: 10
keywords:
    - travel expenses
    - expense report
    - expense claim
    - mileage log
    - mileage allowance
    - per diem
    - meal allowance
    - scan receipt
    - reimburse expenses
    - company car
    - 1 percent rule
    - driving times
    - trip log
    - record a trip
audience: []
modules:
    - module.spesen
related:
    - invoices.manage
    - exports.payroll
    - reports.overview
---

Travel logs, expenses and meal allowances document business travel as
separate records connected by period and receipt context.

Typical flow:

1. Record date, route, purpose, vehicle and odometer values.
2. Add expenses with category, amount, payment method and receipt.
3. For multi-day travel, calculate allowances from travel times and
   destination.
4. Review the data and submit it for approval or accounting.

Receipts, odometer values and travel times must be plausible. Approved
or settled records must not be changed silently; corrections need a
traceable workflow.

## Recording a trip

You add a new trip via **New …** in the sidebar: in the **Planning** group,
**Trip log** opens the **Record new trip** dialog. All recorded trips are
listed under **Trips & expenses** → **Logbook**.

- **Trip:** **Date**, **Vehicle** (vehicle type with its rate per kilometre),
  **Fleet vehicle (optional)**, **Trip type** as well as **From (address)** and
  **To (address)**.
- **Distance & rate:** **Distance (km, one-way)** is required. If **Rate €/km
  (optional)** stays empty, the rate of the fleet vehicle applies, otherwise
  that of the vehicle type. Add **Odometer at start (km)**, **Odometer at end
  (km)**, **Start (time)** and **End (time)**; if the trip ends after midnight,
  simply enter the smaller time.
- **Assignment:** **Project (optional)**, **Customer (optional)** and
  **Purpose**. Choosing a customer pre-fills the destination from the customer address, and for per diems the place and country; your own entries stay.
- **Options & notes:** **Round trip (doubles km)**, **Reimbursable**
  (preselected) and **Notes**.

**Capture** saves the trip in your name and returns to the list. If start and
end are filled in, WorkDiary by default creates a non-billable time entry for
the travel time. A higher odometer reading at the end is copied to the fleet
vehicle. If the fleet vehicle is in **Logbook mode**, odometer readings are
required and the trip is locked after the end of the day. Anyone signed in can
record trips as long as your organization uses the module; a trip always
belongs to the person who recorded it.

## Per diem: with or without an overnight stay

If a trip runs past midnight, the form asks **Stayed overnight?**. The preset is Yes
from 24 hours on, otherwise No. You can change it.

- **With an overnight stay:** one partial rate each for the departure and the return
  day, full days in between.
- **Without an overnight stay,** for example for night work, the better of two
  calculations applies.
- **Each day on its own:** one partial rate for each day with more than 8 hours, one full
  rate for each day with 24 hours.
- **Both days together** (only with one midnight): one partial rate for more than 8 hours,
  one full rate from 24 hours on. It counts for the day with the longer absence.

Examples without an overnight stay, rates for Germany: 20:00 to 06:00 is 10 hours, so
14 euros. 22:00 to 05:00 is 7 hours, so nothing. 08:00 to 14:00 on the next day is more
than 8 hours on both days, so 14 euros twice.

The day without its own rate stays in the list. Enter the meals you were given on that
day there. On a trip over two days they reduce the one rate. The meals are kept when you
switch.

Older trips without this answer are calculated as with an overnight stay. If one of
them is still a draft, the form asks the next time you edit it. Submitted trips stay as
they are. A trip created from a logbook entry has no answer at first either: add it in
the dialog that opens.

## Three-month limit

For the same place of work, the tax-free allowance is available for three months only. The
tile **3-month rule** names the last day.

- The limit only starts in a week in which you were there on at least three days. With two
  days a week at most, it does not run.
- Four full weeks without a day there restart it, whatever the reason for the break.
- WorkDiary warns you if days of the trip are after the end. Nothing is blocked.

## Cancelling a trip

If you cancel a submitted trip, its open expense is cancelled too. If the expense has
already been approved, reimbursed, invoiced or corrected, the trip remains.

## Receipt requirement

If the category requires a receipt, the expense can only be submitted with one.
After that:

- **Replacing a receipt:** While the expense is submitted, at least one receipt
  always stays attached. Upload the new one first, then delete the old one.
- **Changing the category:** After submission you can only switch to a category
  with a receipt requirement once the receipt has been uploaded.
- **Approving:** Approval checks the receipt again. If it is missing, the person
  adds it or the expense is rejected.
- **After approval** no receipt can be deleted, not even by administrators.

Receipts stay deletable in a draft and after a rejection. Meal allowances need
no receipt.

Only drafts and rejected expenses can be submitted, also by administrators. The
bulk rejection skips your own expenses and names the reason; the rest is rejected.

## Linking an expense to an accounting document

If the same expense is already recorded as an incoming document in
accounting, link it to the expense in the receipt dialog. Suggestions are
documents with the same gross amount (to within two cents) whose document date
is at most 14 days away from the expense date. **Link** confirms that it is the
same transaction: from then on only the document counts in the document flow.
A document belongs to exactly one expense; you remove the link in the same
dialog.

This works with Lexoffice and with every program whose incoming documents
WorkDiary mirrors (sevDesk, Akaunting, Invoice Ninja). Pushing an expense as a
new document (below) is available for Lexoffice only.

## Pushing an expense to accounting as a voucher

An **approved** expense can be pushed directly from the receipt dialog to the
leading accounting system as a purchase voucher — instead of entering it there
a second time. The external voucher ID comes back on creation; the duplicate
cannot arise in the first place.

Three rules:

- **Approved expenses only.** The push is irrevocable — the target system
  knows neither update nor delete for vouchers. Corrections run there as a
  counter-voucher.
- **No push without a posting category.** The mapping is maintained per
  expense category (Administration → Expense categories); a guessed category
  would be worse than the error message.
- **From the push on, the voucher leads.** The link can no longer be removed —
  the voucher exists, linked or not.

The expense's receipt files are uploaded along — without a file the voucher is
worthless to accounting.

### Correcting with a counter voucher

If something is wrong with an expense that was already pushed, correct it in the
receipt dialog **with a counter voucher** – a reason is required. A purchase
credit note for the same amount is pushed, cancelling the original voucher in
accounting. At the same time a new expense is created as a **draft** that refers
to the old one; it goes through approval and pushing like any other.

If the original expense was approved but not yet reimbursed, it is cancelled –
otherwise both would be paid out. If it was already reimbursed, the draft points
out that only the difference must be reimbursed.

## Scan a receipt instead of typing it

Instead of entering amount, date and merchant by hand, you can **photograph
the receipt or upload it as a PDF**. Recognition reads the usual fields and
pre-fills the form.

The result is a **suggestion**, not a finished entry: check amount, date, tax
rate and merchant before saving. Poorly lit photos, thermal paper and
handwritten receipts are the most common sources of misreadings.

The original receipt stays attached to the record unchanged — recognition does
not replace it, it only saves you the typing.

## Logbook: signature, correction and 1% comparison

In logbook mode the driver completes a trip **with their signature**; the trip is
locked afterwards. A trip already locked at the end of the day can still be
signed. If a trip in the middle of the chain is corrected by a reversal trip and
its end odometer reading changes, the next trip automatically starts there — as a
follow-up correction, the original remains.

The **1% comparison** below the logbook report compares the logbook method with
the 1% rule per vehicle and year. The vehicle needs the gross list price and the
home–work distance; you enter other annual costs (leasing, insurance, tax) there,
energy comes from the fuel and charging receipts. Optionally, a setting blocks new
trips while a vehicle's mandatory inspection is overdue.

**Driving and rest times.** If your organisation applies the driving time
rules, enter a second driver on the trip (multi-manning) or mark crossings
where the vehicle travels on a ferry or train. The second driver gets no
driving time, but their time in the vehicle does not count as rest; in
multi-manning 9 hours of rest within 30 hours are enough. A ferry or train
crossing does not interrupt the rest.

**Receipt duty and reimbursement:** If the category requires a receipt, the expense stays a draft until one is attached; upload it via “Receipt file” and then submit. Marking an expense as reimbursed opens a dialog for the reimbursement reference (for example the transfer reference); it appears in the expense export.

**Reimbursement reference and vehicle:** When reimbursing an expense or allowance you enter a reference, for example the payment reference of the transfer. In the logbook you record the licence plate or name of private or third-party vehicles.

## Receipt amount, tax and rebilling

- **The receipt amount leads:** The gross amount of the receipt is decisive.
  workDiary calculates the net amount from gross and tax rate; the tax is
  gross minus net. If you change the tax rate, the gross amount stays. The net
  amount only leads if you change the net amount alone or no gross amount has
  been entered.
- **Rebilling to the customer:** An expense goes onto the invoice as a line
  with its net amount; the invoice calculates the VAT. Small businesses rebill
  the gross amount.
- **Foreign currency:** If the expense is in a different currency from the
  invoice, workDiary converts at the monthly rate. If the rate is missing, no
  expense is taken over; the message names currency and month. You maintain
  the rates in accounting, with the posting rules, under “Exchange rates”.
