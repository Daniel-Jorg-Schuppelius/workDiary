---
title: "Edit a work order"
topic: diary-entries.edit
version: 6
keywords:
    - change order
    - order details
    - case file
    - change status
    - complete job
    - close order
    - add attachment
    - add comment
    - mandatory classification
    - attachment size limit
    - request documents
    - waiting for customer
    - friendly reminder
    - park order
    - follow-up
    - ready to start
audience: []
related:
    - diary-entries.create
    - protocols.create
---

Tap the order title in the order book list to open the detail view
(case file). Direct editing happens in the individual sections
(comments, attachments, times, protocols).

Keep in mind:

- Mandatory classifications must be filled in before the status can be
  changed to **Done**.
- Communication notes are kept chronologically below the order and stay
  visible for its entire lifetime.
- Attachments may be up to **25 MB**; larger files must be referenced
  via external storage.
- You change the **Planned duration (HH:MM)** in the edit dialog in the
  **Period** section. If you clear the field, the service duration of a dispatched order, otherwise the length of the time slot or
  the duration of the appointment applies again.

**Lifecycle:** You hand back an accepted order via **Return acceptance** with a
reason; the order is then "Planned" again. **Pause** and **Cancel** stop running
stopwatches on the order and book the time. **Complete** requires that no
stopwatch is running – the message names who is still active. A cancellation
archives open protocols and aborts running procedure runs; signed protocols
stay. On acceptance the person who signed at the customer is recorded; if the
protocol carries no customer signature, the dialog asks for the name.

**Invoiced:** When you issue an invoice that bills times of a signed-off order, or
hand these times over to your accounting program, the order switches to "Invoiced"
by itself and names the document. If the document is cancelled, the order is
"Signed off" again. If the document already exists before sign-off, the sign-off
switches the order straight to "Invoiced". Manual entry remains possible.

**Material:** A material invoice or the handover of material likewise marks the
order as invoiced if the material is on a timesheet with times of this order.

**Filtering the history:** Above the history you choose a period, one or more
types, a person and "Customer-relevant only".

## Documents and ready to start

In the **Documents and follow-up** section you keep the list of documents you
expect from the customer for this order. **From data sheet** adds the documents
stored for this customer and service (otherwise the organisation's templates);
**Copy previous year** copies the list of the last order of the same kind. Each
item is "expected", "requested", "received" or "not needed"; on receipt you
record the date and, if you wish, the document.

The **Ready to start** light shows green when everything is there, yellow when
something is still missing and red when a document marked as important is
missing. Without a list there is no light. The light blocks nothing: you can
always start. In the order book, orders that are ready to start come first, and
the **Ready to start** filter narrows the list. You open the **Document data
sheet** of a customer from the customer cockpit or from the **Waiting for
customer** list (permission "Manage the expected documents sheet").

## Requesting documents and reminders

**Request documents** opens an email to the customer with the text block and the
list of missing items. After sending, the items are "requested" and the order
appears in the **Waiting for customer** list. The order status only changes if
you choose "Set order to 'Waiting for customer'".

The **Waiting for customer** list shows per order what is missing, for how many
days you have been waiting and when you last sent a reminder, oldest first. If
the customer replies (email, upload in the portal, query), the row shows
**Reply received – view**; the row stays until the documents have arrived or you
stop waiting. **Send a friendly reminder** sends an email without a deadline, if
you wish for all waiting orders of a customer together; each order keeps its own
record. You set after how many days the work queue suggests a reminder in the
list (default 14 days). Reminders are only sent when you trigger them.

## Parking an order

**Park** puts an open order aside with a reason and a note until a given day or
until a specific document arrives. Until then it is missing from the order book
and the work queue; **Show parked** displays it. On the chosen day (from midnight
in your time zone) or on receipt it returns as **Follow-up due**, and the person
responsible is notified. **Stop parking** brings it back at any time. Parking
does not change the status.

## Submitting for approval

In the **Customer approvals** section you submit a document of the order to the
customer for approval, such as the finished tax return. **Submit for approval**
opens a dialog with **Document**, **Note to the customer** and **Channel**. The
current version is submitted with its checksum (SHA-256); confidential
documents and personnel files cannot be submitted. A new submission of the same
document replaces the open one and needs a new approval.

- **Customer portal**: the customer sees the submission under **Approvals**,
  opens the version and approves it or asks a question. Before the approval,
  workDiary checks the checksum again. A question appears as a query on the
  order.
- **Email**: the version is sent as an attachment with the order tag in the
  subject. If the customer replies, the reply is shown in the section; if it
  contains words such as “approved”, it is marked **Looks like an approval**.
  Nothing is approved until you choose **Record as approval**.

After the approval, the person and the time are recorded on the order and in
the document history, and the person who submitted it is notified. If the entry
type defines a status after customer approval, the order moves there via the
permitted status path; if that step is not permitted, it stays and the history
gives the reason. **Withdraw** ends an open submission.
