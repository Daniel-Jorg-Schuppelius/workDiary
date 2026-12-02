---
title: "Manufacturing orders"
topic: manufacturing.orders
version: 7
keywords:
    - production order
    - work order
    - bill of materials
    - BOM
    - recipe
    - material requirements
    - MRP
    - production confirmation
    - scrap
    - subcontracting
    - customs documents
    - proforma invoice
    - commercial invoice
    - delivery note
    - shipping label
    - shipment status
    - cancel shipment
    - related documents
    - document chain
    - delivery note number
audience: []
modules:
    - module.lager
related:
    - manufacturing.work-centers
    - procurement.orders
    - articles.master
    - inventory.stock
---

Manufacturing orders represent the production of a finished good based
on its bill of materials or recipe. Only articles flagged as
manufacturable can be selected; the system derives the material
requirement from the target quantity, variant and bill of materials. On
release a snapshot of the bill of materials is captured, so later
changes no longer affect the running order.

The flow follows a state machine: draft, released, in progress,
waiting, blocked, completed or cancelled. Material is locked against
stock via "Reserve", starting records execution, and partial reports
capture produced, good, scrap and rework quantities. Finished goods are
booked into stock via "Deliver"; this requires a variant and warehouse
to be set.

From the detail page an order can be assigned to a work center with a
planned occupancy time, or commissioned to a supplier as subcontracting
(which creates a purchase order). The planning view shows the
multi-level material requirements explosion (MRP) for a finished good as
well as quality metrics per article. Cancelling is irreversible;
creating, reporting and delivering require the right **Post stock
movements**.

**Valued material consumption:** Posted material consumption — via the reservation or, without one, directly from the warehouse — is issued by the item's valuation method: FIFO and FEFO consume the valuation layers, the moving average reduces its book. The stock movement names the order as its document, and the actual material cost of the line is the cost of this issue; it flows into the post-calculation. Material from third-party stock remains unvalued.

**Valued receipt of the finished good:** The good quantity of a report goes into stock at its production cost — actual material consumption plus labour at the internal rate, divided by the good quantity. With partial reports, each report books the increase since the previous one, so all receipts together add up to the production cost of the order. Labour recorded only after the last report stays outside the stock value.

## Complete, wait, block

A running order shows only the actions its status allows in the header:

- **Complete**: finishes an order *in progress*. This is only possible once
  a **good quantity** has been reported; otherwise a notice appears.
  Completing records the completion date, freezes the **production record**
  and releases unused material reservations. Afterwards the order can no
  longer be changed and counts in the article's **post-calculation**.
- **Set to waiting**: pauses the order, for example until material arrives.
- **Block**: stops the order, for example because of a quality problem.
- **Resume**: sets a waiting or blocked order back to *in progress*. The
  procedure run from the start continues.

Completing, waiting, blocking and resuming require the right **Post stock
movements**.

## Shipping on the delivery

With an active shipping connection (see “Shipping connections DHL, UPS and
FedEx”) you create a shipping order including a label on a delivery with a
customer via **Ship**. The delivery then shows the status, for example
**Shipping: Label created**, with the parcel service and tracking number. If
you hover over the status, you see when it was last checked with the parcel
service. Next to the status you find:

- **Download label**: downloads the shipping label again.
- **Check shipment status**: queries the current status from the parcel
  service immediately – no longer available for **Delivered** or
  **Cancelled**. WorkDiary also checks open shipments regularly by itself.
- **Cancel shipment**: only in the status **Draft** or **Label created** and
  after a confirmation prompt. The label becomes invalid. You can then create a
  new shipping order, and the parcels of the delivery can be edited again.

Creating a shipping order, checking the shipment status and cancelling a
shipment require the right **Post stock movements**.

## Customs documents for shipments outside the EU

For every delivery with a recipient, “Customs documents” creates a commercial
invoice (for a sale) or a pro forma invoice (gift, sample, returned goods,
repair and other reasons) as a PDF. The dialog shows whether the destination
is outside the EU and stores the chosen reason for export on the delivery. The
document lists the description of goods, customs tariff number, country of
origin, quantity, net weight and value; gross weight and number of parcels
come from the recorded parcels. Maintain the customs tariff number, country of
origin and net weight on the article, and the sender's EORI number in the
organisation settings. If any of this is missing, the dialog names it and
creates no document. The customs documents do not replace an electronic
export declaration.

The **Delivery notes** page lists all deliveries in the selected period — with
delivery note PDF, sending by email, customs documents and shipping status,
without going through each manufacturing order. The filter “Not shipped” shows
what is still waiting for a label.

Every delivery creates a delivery note as a separate document with a number
from the range “Delivery note” (**Number ranges**). If an accounting program
assigns the number and rejects the transfer, the stock posting stays and the
delivery note remains a draft; **Deliver** on its page tries again. Delivery
notes from before this change keep their number `LS-…`.

## Related documents

At the bottom of the page, **Related documents** lists every document
connected to this one: the quote and its versions, invoices, down payments and
the final invoice, credit notes and cancellations, delivery notes,
manufacturing orders and handovers. If an accounting program has taken over a
document, its counterpart appears there with the program's number. Links the
program reports itself, such as a down payment created in Lexoffice, appear as
well. The **Relation** column says what the document is to this one; "via …"
names the document through which the connection exists.

## Delivery without a customer and cancellation

A delivery without a customer needs no invoicing; its invoicing status shows **Not required**. A cancelled order closes its open material shortages – they no longer feed into purchase proposals.

**Reserving again and consuming more:** “Reserve material” creates a further reservation for a target quantity still open as soon as stock is there. Consumption of a material line draws on all open reservations of the order, oldest first. If you consume more than is reserved, the remainder is issued from free stock; if that is not enough, nothing is posted. Completion and cancellation release all open reservations of the order. Reservations left behind by earlier completions or cancellations are released by your administrator with the command `manufacturing:reservations:release-stale` (look at `--dry-run` first).

**Serial numbers on delivery:** “Deliver” opens a dialog with the serial numbers that are “In stock” for this variant in the order’s warehouse. You tick numbers, type them in or scan them. If the article requires serial numbers, choose exactly as many as the quantity, and the quantity is a whole number; otherwise the selection is optional. The chosen numbers then count as delivered to the customer – parcels, returns in the customer portal, warranty check and recall know them. If fewer numbers are recorded than goods are in the warehouse, record the missing ones in the same dialog with “Record serial numbers”. Devices delivered before this rule are still “In stock”; the dialog warns you if more numbers are recorded than units are there. In that case, compare the number on the device.

**Installed serial numbers:** If a material requires serial numbers, “Post consumption” opens a dialog with the same selection. The chosen numbers are then “Installed” and shown at the material of the order. The selection is optional so that production keeps running; if numbers are missing, the message says how many.
