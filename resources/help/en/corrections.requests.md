---
title: "Time corrections"
topic: corrections.requests
version: 4
keywords:
    - correction request
    - missed clock-in
    - forgot to clock out
    - add missing time
    - fix time entry
    - correct working time
    - request correction
    - timesheet correction
    - punch correction
audience: []
related:
    - attendance.manage
    - time-entries.edit
---

Correction requests let you add forgotten or incorrect punches without
hiding existing bookings through compensating entries. A request bundles, for
a given date, a reason and individual items that each create, change or
delete a time booking or attendance period. A new request starts as a draft.

The overview shows your own requests as well as those submitted on your
behalf, with their status. With the appropriate permission, HR and team
leads can submit corrections on behalf of other employees; the affected
person remains the owner while you are the requester.

Submitted requests either go through approval or are applied directly as a
self-correction, depending on the organization's configuration. Applied
corrections are always marked as manual entries so that the change and its
reason remain traceable. Drafts and submitted requests can be withdrawn.

## Filling in the request

1. Choose the **Reference date** and write a short reason.
2. Choose the action: **Create**, **Change** or **Delete** — and whether it concerns a time booking or an attendance.
3. For **Change** and **Delete**, select the entry of that day under **Affected entry**. When changing, its current values are already in the fields. Only what you change is saved.
4. Use **Add change** to include more entries in the same request.

Enter **times** as they were on the clock. If the end is earlier than the start, the following day counts. If you file the request for a person in another time zone, their local time applies; the dialog tells you so.

**Time booking:** Enter start and end, or leave both empty and enter the duration. You can choose active projects with their open tasks. The field **Order** shows the orders of the project; use **— no order —** to detach the booking.

**Attendance:** A new one needs start and end. When the request is applied, the duration and the statutory minimum break are calculated again.

If something does not fit, the reason is shown at the field. Your entries stay in place.

## Adjusted time stamps

If an approved or self-applied request changes a closed time stamp, it then shows **Adjusted**. A time stamp that is still running stays open so that clocking out remains possible.
