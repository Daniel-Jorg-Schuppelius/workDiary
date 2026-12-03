---
title: "Custom fields"
topic: admin.custom-fields
version: 2
keywords:
    - user-defined fields
    - additional fields
    - extra fields
    - add field
    - custom attributes
    - more fields
    - extend form
audience:
    - admin
related:
    - admin.handbook
    - admin.branch-profiles
    - contacts.manage
---

Under **Custom fields** you extend customers, orders, assets, articles and
projects with fields your organisation needs in addition — for example a
utility customer number, an inspection interval on an asset or a cost centre
on a project.

For each subject you maintain one field list: label, type (text, number,
date, choice, checkbox, scale, …), required flag, options, unit and value
range. The fields appear in the subject's form as the section "Additional
fields", on the detail page and in exports; text values feed the search.

Notes:

- **Deactivate instead of delete**: once values exist, switch the field list
  off — stored values are kept and can be shown again later, even if the
  record is saved in the meantime.
- **Removing a single field**: its values stay stored but are no longer shown
  anywhere – not in the form, not in the search, not in the export. If you
  create the field again with the same label, they are back. If a value does
  not fit the new type, the field stays empty until you enter a new one. A
  different field never shows the old values. The disclosure under Art. 15
  GDPR still lists them as “field no longer in use”; anonymisation deletes
  them as well.
- **Keys derive from the label** and stay stable even if you rename the
  label later.
- **Industry profiles** ship suitable fields; your own fields are never
  overwritten.
- File, photo and signature fields are not available here — use
  attachments and forms for those.

**List, export and search:** Custom fields exist for customers, suppliers, leads, orders, assets, articles and projects. Fields with a list column appear in the respective overview. The CSV export of customers, suppliers and orders appends the fields as columns; the global search finds the values as they are displayed — including choices, dates and numbers. The data transfer for re-import does not contain custom fields.
