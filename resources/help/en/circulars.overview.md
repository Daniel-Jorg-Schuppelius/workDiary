---
title: "Customer circulars"
topic: circulars.overview
version: 2
keywords:
    - mass email
    - bulk email
    - newsletter
    - customer notification
    - announcement
    - mail merge
    - email all customers
    - price change notice
    - opt-out
    - mandatory notice
audience: []
related:
    - contacts.manage
    - invoices.manage
    - admin.contact-areas
---

Circulars are business notices to a filtered set of customers — a price
change, a maintenance window, altered emergency hours. Not a newsletter: no
tracking pixel, no rewritten links.

**Audience:** The set is determined through the existing customer filters
(search, city, postcode prefix, only customers with an active project).
Before sending, the recipient count is shown with the full list — a mail to
every customer must not be triggered by accident.

**Bulk-mail opt-out:** Customers with the *No bulk mail* switch are skipped.
Circulars marked as a *mandatory notice* still reach them; that is reserved
for legally required information.

**Proof:** Every recipient produces a row — including those skipped, with a
reason (a missing e-mail address, for instance). The notice is additionally
filed as a communication note in the customer file and, on request, appears
in the customer portal.

**Placeholders:** `:firma`, `:kunde` and `:ansprechpartner` are replaced per
recipient. If a value is missing the spot stays empty — nothing is invented.

## Templates and attachment

When creating a circular, you can attach a **file** that every email carries. **Save as template** (circular menu) creates a copy with text, filters, switches and attachments. Templates are listed above the list; **Create from template** opens the dialog prefilled, and the template’s attachments are taken over. A template itself is never sent.

## Distribution lists, area and formatting

A **distribution list** is a named audience: customer filters, explicitly included and excluded customers and, optionally, a contact-person area. Lists are shown above the table with their current recipient count. Choosing a list when creating a circular takes over its current state; later changes to the list do not alter a circular already created. A list only takes customers, never suppliers or other contacts.

**Area:** If an area is chosen (for instance *Accounting*), the mail goes to the contact person with that area; if a customer has none, to the main contact. The preview shows, per customer, the address the mail will actually be sent to.

**Formatting:** The text is laid out in the editor (paragraphs, emphasis, lists, links). It is cleaned when saved; every mail additionally carries a plain-text part. Each recipient receives a separate mail — no blind copy, so that the proof per recipient holds.
