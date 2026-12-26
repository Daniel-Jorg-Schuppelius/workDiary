---
title: "Entry Types"
topic: catalog.entry-types
version: 2
keywords:
    - entry kinds
    - order types
    - job types
    - service call types
    - malfunction
    - maintenance
    - installation
    - diary types
    - default duration
    - required fields
    - default values
audience:
    - admin
related:
    - diary-entries.create
    - admin.classifications
    - catalog.activity-categories
    - glossary.core
---

Entry types define the kinds of diary and job entries, such as service,
incident, maintenance or installation. Each type has a unique slug, a
label, an icon and a colour and provides the defaults for new entries.

The requirement and permission toggles control whether a type demands a
customer, address, schedule or tour, and whether priority or tour are
allowed. The default status, default service duration and default priority
are applied when an entry is created.

Inactive types no longer appear in the selection. A type that is still used
by entries cannot be deleted; set it to inactive in that case.

## In the customer portal

For your own entry types, the timeline icon opens the **In the customer
portal** dialog:

- **Show orders of this type in the portal as a stage bar**: customers see the
  title, stage and contact person under **Where does my matter stand?** — no
  notes and no amounts. The customer also needs the corresponding area
  release.
- **Stages**: each stage groups one or more statuses. Without your own stages,
  “Received → In progress → Done” applies.
- **After a customer approval**: the status the order moves to after a
  submitted document is approved (**In progress** or **Completed**), or **Do
  not change status**.

The tax advisory industry profile ships stages from “Documents received” to
“Assessment received”; you switch the type to visible in the portal yourself.
