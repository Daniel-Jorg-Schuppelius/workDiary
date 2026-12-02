---
title: "Stock levels & scanning"
topic: inventory.stock
version: 11
keywords:
    - inventory
    - stock on hand
    - goods receipt
    - stock withdrawal
    - stock transfer
    - reservation
    - reorder point
    - minimum stock
    - block batch
    - batch management
    - FEFO
    - scan barcode
    - stock value
    - unit cost
audience: []
modules:
    - module.lager
related:
    - warehouses.manage
    - inventory.counts
    - inventory.labels
    - articles.master
---

The stock overview shows, per selected warehouse, the balances of
variants: available, physical and reserved quantity, moving average price
and stock value, and the reorder point. Active reservations and variants
below the reorder point are listed separately.

With posting permission you record manual movements (receipt, issue,
reservation, release) including ownership type, and you can set minimum
and reorder levels per variant and warehouse. Issuing into negative is
only possible if you explicitly allow it.

Lots are managed in the lot list with remaining quantity; there you can
split and merge lots. The scan view resolves a code (serial number, lot,
GTIN or SKU) and posts an action directly (receipt, issue, transfer). All
movements write to the append-only movement journal and cannot be undone;
corrections are made via counter-postings.

A lot can be **blocked** and **released** again in the lot list — each with
a reason; both are recorded in the audit log. The stock of a blocked lot
stays in the warehouse, but the pick list no longer suggests it; splitting
and merging is only possible after release. On merging, the stock of the
source lot moves to the target lot via counter-postings (transfer out/in);
the merged lot is closed afterwards and no longer accepts receipts.

**Issuing by lot.** If the warehouse holds lot stock, the posting form
offers the field “Lot (issue)”: left empty, the issue follows FEFO
(earliest best-before date first, as on the pick list); otherwise exactly
the chosen lot is issued. For receipt, reservation and release the field
has no effect. Batch-tracked articles can be issued this way as long as
their lots cover the quantity — stock without a lot is not issued for them;
receipts still go through goods receipt. A transfer by scan takes the lots
along to the target warehouse; a scanned lot code posts exactly that lot.

**Blocking in the stock.** Blocking a lot posts its stock to the state
“blocked”: it stays in the warehouse but no longer counts as available and
appears in the stock overview in the column “Blocked”. A blocked lot accepts
no goods receipt; returns and restocking into it stay blocked. Releasing
posts the blocked stock back. Splitting a lot is a posting as well: the
split quantity moves to the new lot in the movement journal.

**Cleaning up legacy stock.** Until October 2026 issues carried no lot, so
the stock of a lot may exceed what is actually left of it. Your
administrator checks this with the command `inventory:lots:repair`: without
options it is a dry run with a table per lot (ledger balance, remaining
quantity of the valuation layers, difference); with `--apply` it re-posts
the difference to “without lot” under FIFO or FEFO valuation, and the total
stock stays the same. It does not check lots under moving average —
there the valuation keeps no lot layers; blocked lots are re-posted only
after their release.

**Aligning the valuation book.** Until November 2026 some receipts entered the warehouse without a value (manual receipts, stock count surpluses, lot receipts under moving average), so the valuation book can be below the stock. Your administrator checks this with the command `inventory:valuation-check`: a table per variant and warehouse with own stock, quantity in the valuation book and difference, without values. With `--align` it adds the missing quantity without a stock movement — at the variant's purchase price, otherwise at the warehouse average. This value is an estimate; the warehouse audit records quantity and unit cost. Under FIFO and FEFO the added quantity is issued first, as the oldest. The command also reports a valuation book above the stock, an average of zero or below with positive stock, and a book in a currency other than the organisation’s default currency. With `--repair` (look at it with `--dry-run` first) it lowers a book above the stock to the stock — under FIFO and FEFO the surplus layer remainders leave in the order of the method — and derives an average of zero or below from the stock journal if the journal yields the same quantity as the book. Both are recorded in the warehouse audit; nothing is deleted. What cannot be derived unambiguously is only named. With FIFO and FEFO, `--repair` lowers the layers of the lot that lacks the quantity if lot stock and remaining layers name it unambiguously; otherwise the layers are consumed in the order of the method, and the result says so. The dry run shows the same verdict.

## Units, stock journal and settings

**Entering in a unit of the article.** If an article has further units with a conversion factor (for example 1 roll = 100 m), the posting form and the scan view offer a **unit** selection next to the quantity. Postings are always made in the base unit; the quantity entered and its unit stay with the movement. Rounding is commercial to four decimal places. A quantity that amounts to zero in the base unit and a unit not maintained for the article are rejected.

**Stock journal.** The **stock journal** tab lists all movements with time, warehouse, movement type, quantity in the base unit and the column **Entered as** (quantity and unit entered). Search, warehouse and the period at the top narrow the list.

**Shelf life.** If an article carries the property “shelf life required”, the warehouse accepts its receipt only via the goods receipt of a purchase order with lot and best-before date. Manual receipts and scan receipts are rejected. A lot that is already known brings its date with it. The best-before notification lists lots with stock in the stock journal whose date falls within the lead time — whatever the valuation method; used-up lots are not reported.

**Inventory settings.** With the right to configure inventory you open the **inventory settings** in the stock overview. There you choose the **valuation method** of the organisation (moving average, FIFO or FEFO) and the **reservation timing** of manufacturing (on release or at start). When switching to FIFO or FEFO, existing stock receives an opening layer at the previous average price. Switching back to the moving average is only possible once no stock remains in layers, because the average was not maintained during that time.

## Rights, reservations and article numbers

**Separate rights.** Posting, counting stock, approving stock count differences, changing reservations and compensating external postings are separate rights. Anyone who was allowed to post keeps counting, reserving and compensating; your administrator can separate the rights per role.

**Changing a reservation.** With the right for reservations, the pencil icon of an active reservation opens a dialog showing the reserved, issued and open quantity. There you set the priority (a lower number means higher priority) and release a partial quantity, for example to assign it to another order.

**Four-eyes approval.** In the inventory settings you can enable four-eyes approval for stock count differences, with a threshold for the stock value of the difference per line. At or above the threshold, the person who counted does not approve. Threshold and approver are recorded in the audit log.

**SKU and GTIN.** The inventory settings show who maintains article number, variant SKU and GTIN. This is chosen on the “Number ranges” page at the range “Article”. If a merchandise management system maintains the numbers, the fields are locked in the article master and arrive with the synchronisation.

**Negative stock with four eyes:** If the organisation requires four-eyes approval for issues into negative stock in the inventory settings, an issue with “Allow negative stock” becomes a request in the approval inbox. It is posted only once another person with the “Approve negative stock” permission agrees; requester and approver are recorded in the audit log.

**Stock per ownership type:** Issues and reservations check the stock of the selected ownership type. Customer goods, consignment, supplier or project stock in the same warehouse does not cover an issue from own stock – and vice versa. After an issue into negative stock, the next receipt first settles the shortfall; only the quantity that actually remains in the warehouse is then valued, at the cost price of that receipt. If a receipt settles a shortfall, the stock journal shows the valuation difference at its movement: settled quantity × (cost price of the receipt − cost of the earlier issues); it is not posted. The valuation book of a warehouse keeps one currency per article: as long as the book holds stock it keeps that currency, an empty book uses the organisation’s default currency. A receipt in another currency is converted at the monthly rate of the posting day.

**Owner of customer material:** In the posting form you select the customer as owner for customer material. Issues and reservations with an owner check only that owner’s goods — another customer’s goods do not cover them — and an issue into negative stock is not possible with an owner. Without an owner the customer material in the warehouse counts as a whole, as before. The stock journal names the owner at the movement.

**Third-party stock in the overview:** Below each variant the stock overview shows third-party stock in separate “of which …” rows – per ownership type and, for customer material, per owner, with available, physical and reserved quantity. The quantities are included in the figures of the variant; third-party stock is not valued. A settled stock is not shown.

**Material usage on timesheets:** Material linked to a stock-managed item posts the withdrawal from the warehouse marked “Default” (if there are several, the first by name) when it is recorded on a timesheet or on “Today”. The movement appears in the stock journal with the quantity and unit entered; a change posts the difference, deleting returns it. The rules of this page apply: negative stock only with the permission and, if required, four eyes, batches by best-before date, serial numbers only via the warehouse. Material you have so far also withdrawn here should in future only be recorded on the timesheet — otherwise the withdrawal counts twice.

**Variant of a material usage:** If the item has several active variants, the usage posts the variant selected on the timesheet, without a selection the default variant. Changing the variant returns the previous one and withdraws the new one.

**Valuation of issues:** Issues from own stock — in the posting form, by scan, after a four-eyes approval, for material consumption in manufacturing and when a reservation is fulfilled — are valued by the item's valuation method like deliveries and material usage: FIFO and FEFO consume the valuation layers, the moving average reduces the average book at the current average price. Issues from third-party stock (customer, consignment, supplier, project) remain unvalued. The stock issue in the customer file also posts by the item's method; deleting the allocation returns it as a new layer at the issue's unit cost for FIFO and FEFO, and into the average book for the moving average.

**Valuation of receipts:** A receipt into own stock — in the posting form and by scan — is valued like the goods receipt of a purchase order. In the **Unit cost** field you enter the price per entered unit (for example per carton), with a comma or a point; it is posted per base unit. If left empty, the purchase price of the variant applies (without its own, that of the item), without a purchase price the current average of the warehouse, and without any valuation zero. The price is in the currency in which the valuation keeps the item in the warehouse, otherwise in that of the organisation; a purchase price in another currency is converted at the monthly rate of the posting day. If the rate is missing, the receipt is refused: maintain the rate in accounting under “Posting rules” → “Exchange rates” or enter the cost price. The stock journal shows the value of every movement, for converted receipts with the price in document currency and the rate. With FIFO and FEFO the receipt adds a valuation layer; with the moving average it recalculates the average. Receipts into third-party stock remain unvalued. The goods receipt of a purchase order into a lot follows the method as well: under moving average it goes into the average book, under FIFO and FEFO it becomes a layer with lot and best-before date.

**Currency and rate at the receipt:** If the unit cost is in a currency other than the valuation book, select the **price currency** in the posting form and enter in the **Rate** field the units of this currency per 1 unit of the book currency (for example 1.0823 USD per 1 EUR). The rate you enter takes precedence over the monthly rate from accounting and is kept at the stock movement together with the price in document currency; if the field is empty, the monthly rate applies. Without a rate from the field or from accounting the receipt is refused; it is never posted 1:1. This way you can post a receipt in a foreign currency even without the finance module. Without a selected currency, the currency of the valuation book applies.

**Redistributing reservations:** In the “Edit reservation” dialog you hand over open quantity to another reservation of the same article, warehouse and ownership, for example to an order with higher priority. A newer reservation never silently displaces an older one; the redistribution is recorded in the audit log and the material line of a manufacturing order follows it.

**Manual release:** The “release” movement only releases quantities that you reserved with the “reservation” movement without a reservation record — in the same warehouse, bin and ownership type (for customer material, of the same owner). Anything beyond that is rejected, and the message names the quantity that is freely reserved. Quantities held by a reservation (for example a production order) are released in the “Reservations” list via the pencil icon of the reservation.

**Stock value per method:** Average price and stock value in the overview
follow the article’s valuation method: for the moving average from the average
ledger, for FIFO and FEFO from the open valuation layers (value of the remaining
quantities, average = value ÷ quantity). The ABC classification of cycle counts
uses the same values.

**Valuation of transfers and corrections:** A transfer takes its value along. The source warehouse issues by its method and the target warehouse receives the same value: with FIFO and FEFO one layer per consumed layer with its unit cost, receipt date and best-before date; with the moving average the target warehouse recalculates its average. The stock value across all warehouses stays the same. Corrections of free own stock are valued too — stock count differences, the counter-posting of a conflict with the external system and the takeover count when switching from a merchandise management system: a surplus like a manual receipt (purchase price, otherwise average), a shortage by the valuation method. The counter-posting of a valued issue comes back in at the issue's unit cost. Reservations, blocks, quarantine and third-party stock do not change the stock value.

**Changing the method with old stock:** When changing from moving average to FIFO or FEFO, the average book applies: the opening layer takes its quantity and average. Residual layers from lot receipts of earlier versions are set to zero (recorded in the warehouse audit, nothing is deleted). When changing back to moving average, the book takes over negative own stock at the last known cost; the next receipt settles the shortfall first.
