---
title: "Contact persons by area"
topic: admin.contact-areas
version: 1
keywords:
    - area
    - contact person
    - responsibility
    - accounting
    - payroll
    - invoice recipient
    - recipient
    - birthday
    - date of birth
audience:
    - admin
related:
    - contacts.manage
    - circulars.overview
    - invoices.manage
---

Areas sort the contact persons of a customer or supplier by responsibility:
accounting, payroll, invoices, management. Whoever is responsible for an area
at a customer receives the emails for that area.

## Maintaining areas

1. **New area** opens the dialog. The **label** appears in the customer form;
   the **key** (lower-case letters, digits, underscore) cannot be changed after
   creation.
2. The **order** sets the display in the form and in the customer cockpit.
3. An area is **switched off**, not deleted. The assignments on the contact
   persons remain but no longer select recipients.

Industry profiles bring suggestions. Installing them only adds missing areas;
your own labels stay.

## How the recipient is chosen

On the customer you tick the areas for each contact person. When sending:

- If there is a reachable contact person with the area, they receive the
  email. A contact person marked as main contact takes precedence.
- Otherwise the email goes to the customer's main contact.

This applies to requesting and reminding about documents (area *Accounting*,
changeable in the dialog), to sending invoices and dunning letters (area
*Invoices*) and to circulars with a selected area. In the customer cockpit the
card **Contact persons by area** shows who would currently be chosen.

## Birthdays

The **Birthdays** switch is off by default. When switched on, the field *date
of birth* appears on the contact person and on the customer as a person,
together with the tile *Birthdays this week* and the calendar entries — without
the year and only for people allowed to read customers or suppliers.

Only record a date of birth to maintain the customer relationship and only if
the person can expect it. The data appears in the access report under Art. 15
GDPR. **Switching off deletes all stored dates of birth** of the organisation;
the dialog asks for confirmation first.
