---
title: "Change reports from the customer portal"
topic: customer.change-requests
version: 2
keywords:
    - change report
    - change of address
    - change of bank account
    - new IBAN
    - four-eyes principle
    - call-back
    - verified by phone
    - customer portal my details
audience: []
related:
    - customer.intakes
    - customer.queries
---

In the portal under **My details**, customers report changes to their address,
delivery address, bank account, contact details and contact persons. No report
changes the master data directly: it is applied only after your confirmation.
People with the right **Review and apply change reports from the customer
portal** may review them. Open reports also appear in the work queue, in the
approval inbox and on the customer's cockpit.

The list always shows open reports and closed ones within the period selected
in the header. The IBAN appears there with its last four digits only.

## Review

**Review** opens the report with **Reported change**: for each field, the
value at the time of the report and the reported value. If the master data has
changed since the report, the page also shows **Master data today**. Applying
the report overwrites that state, so you acknowledge the difference explicitly
in the confirmation dialog. Such a report cannot be confirmed from the approval
inbox.

- **Apply** writes the reported values to the master data; the change appears
  in the customer's change history.
- **Reject** requires a reason, which the customer reads in the portal.

If a contact person who has areas such as invoices or reminders assigned gets a
new email address, the review page warns you: once applied, the emails of those
areas go to the new address.

If the accounting program leads the master data, enter the change there as
well, otherwise the next synchronisation overwrites it.

## Bank account: four eyes and call-back

A new bank account needs two confirmations by two different people. The
**First confirmation** does not change the master data yet; whoever gave it
cannot give the second one – not even from the approval inbox.

Verify the change by phone first. The card **Call-back about the bank account**
lists the telephone numbers from the master data – never call a number from the
report or from an email. If a contact change from the portal was applied
recently, the card warns you. Numbers that an applied portal report brought
into the master data are never offered; the card only says how many are held
back. Then use a number from another source, such as the contract or a
letterhead.

**Verified by phone** records the call-back with person and time. Once the
report is applied, the record also counts for the sender check of emails: the
new IBAN then counts as known under the customer's email addresses (customer, contact persons, portal accounts).
Addresses that also belong to a supplier are excluded so that the check of the
supplier's bank account is not bypassed.

Once applied, an email goes to the customer's email address in the master
data: the bank account was changed, the IBAN with its last four digits only,
and a request to get in touch if the customer did not ask for the change. If
that address itself came into the master data through a portal report, the
email also goes to the address before it. The customer sees other decisions in
the portal only.
