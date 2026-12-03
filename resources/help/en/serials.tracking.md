---
title: "Serial numbers"
topic: serials.tracking
version: 1
keywords:
    - SN
    - serial number tracking
    - device ID
    - traceability
    - device passport
    - verify authenticity
    - block device
    - stolen device
    - product recall
    - scrap device
    - warranty check
    - lifecycle
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - articles.master
    - manufacturing.orders
---

Serial numbers track individual devices across their entire life
cycle. Each serial number is unique per article (duplicate
guard) and moves through the states created, in stock, reserved,
shipped, returned, blocked or scrapped. It is linked to article,
variant, warehouse and – on delivery – the customer supplied and the
associated delivery.

The overview can be filtered by status and serial number. The detail
page shows the device passport with origin, any manufacturing order,
shipping link and status – useful for warranty and fraud checks, for
example to identify whom a device was actually shipped to.
Verification checks an entered serial number for authenticity and
current status.

Blocking marks a device as unavailable (for example lost, stolen or
recall) and can be lifted again. Scrapping is a terminal status and
irreversible. Viewing and verifying are possible with the inventory
read permission; blocking, unblocking and scrapping require the
inventory posting permission.

A serial number is unique per article; the same number can exist for two articles. Verification and the public device passport then show every match with its article. The scan view and the stocktake scan do not post such a number and ask for the code of the article or the variant. If an article assigns serial numbers by its own scheme, the counter skips a number that has already been entered by hand.

**Status:** Besides the states named above there are “At supplier” (after the return to the supplier) and “Installed” (as a part in a manufacturing order). Unblocking restores the status the serial number had before the block – a shipped device stays shipped. Once a return to stock is posted, the number is free and no longer linked to the former customer. If a reversal takes back a stock movement, the number follows. Scrapping in this administration changes only the status, not the stock level.

**Record serial numbers:** If goods are in the warehouse without a number, or their number is still recorded in another warehouse, enter it with “Record serial numbers” – one number per line, with variant and warehouse. This does not change the stock level. You can record at most as many numbers as there are units of this variant in the warehouse. A part that was removed again, or a unit that comes back from the supplier, returns to the warehouse in the same way. When you transfer stock by scan, a single scanned serial number moves along by itself.

**Withdrawal for a customer:** If you take goods with serial numbers via “Issue from stock” in the customer record, first choose the goods from the list “Goods with serial numbers” and then name as many numbers as items. The numbers are then “Shipped” and stand with the customer; warranty check, customer portal and recall find them. With “Return to stock” on the line you say which items come back; the material costs go down accordingly. If you remove the line, all numbers still with the customer go back. Older withdrawals without numbers can still be returned as a whole.

**Number on the goods receipt:** The goods receipt books the item with its number. If this receipt is taken back by a counter-posting, the number remains as “Created” without a warehouse.
