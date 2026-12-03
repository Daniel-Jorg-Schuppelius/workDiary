---
title: "Conflicts with external systems (stock)"
topic: inventory.conflicts
version: 5
keywords:
    - stock discrepancy
    - sync error
    - synchronization conflict
    - failed sync
    - ERP sync
    - compensating entry
    - reconcile stock
    - data mismatch
audience:
    - admin
    - geschaeftsfuehrung
    - teamleitung
modules:
    - module.lager
related:
    - inventory.stock
    - warehouses.manage
---

If an external system holds inventory sovereignty (such as an ERP or
merchandise management system), WorkDiary mirrors every locally posted stock
movement to it. This page shows the cases where mirroring has permanently
failed — it is the place for deliberate follow-up work.

**Transfer with idempotency:** Each movement creates at most one delivery
job in a persistent queue. Even if the same operation is triggered several
times, only one transfer results — duplicate postings in the external system
are ruled out. Temporary errors are retried automatically.

**When a conflict arises:** If the delivery of a movement fails for good —
for example because the external system rejects it — a conflict is created.
The local posting remains in place, but the external stock now differs. Each
conflict appears here with a reference to the underlying movement and waits
for a conscious decision.

**Resolving:** There are two paths per conflict. *Keep local* explicitly
accepts the difference and closes the conflict without any further posting —
appropriate when the local state is correct in business terms.
*Compensate* offsets the local movement with an equal counter-posting in the
same stock. Nothing is ever deleted retroactively or technically rolled
back; the inventory ledger stays complete, and every decision is recorded
with person and timestamp.

**Permissions & filters:** The “Conflicts” tab in the inventory tab bar
shows the number of open conflicts. Viewing requires the inventory read
permission; resolving requires the posting permission, because the
compensation is a real stock posting. The list can be filtered by open or
all conflicts.

Open conflicts should be reviewed promptly: as long as they exist, local and
external stock differ — affecting availability, purchase proposals and
valuation.

**Valuation of the compensation:** The counter-posting in free own stock is valued. A compensated issue comes back in at its unit cost, so the stock value is as before; without a cost value the purchase price applies, otherwise the average. A compensated receipt goes out by the valuation method. Counter-postings in other states and in third-party stock carry no value.

**Serial number in the compensation:** If the movement carries a serial number, the counter-posting carries it too. If the item has been received again since an issue that is being reversed, the counter-posting is refused – otherwise the serial number would be in stock twice. In that case keep the local state or correct the stock manually.

**Serial numbers:** If a serial number belongs to the movement, its status follows the reversal: a scrapped or returned unit is “In stock” again afterwards. If the reversal takes back a whole delivery, this applies to all its numbers; for a part of a delivery they stay “Shipped”, because it is unknown which unit came back.

**Stalled transfers:** If the job of a transfer gets lost or no matching plugin is available, a conflict is created as well, after one day at the latest. Below the status you see whether the transfer definitely did not arrive or whether that is unclear. If it is unclear, please check the external system before a counter-posting – otherwise the quantity is missing there twice or stands there twice.

**Several serial numbers:** A movement of several items (finished goods, delivery, consumption) knows its numbers; the counter-posting takes them back together. If a receipt is taken back, all its items must still be in the warehouse – an item that was delivered, installed or moved is not taken out a second time. After that only the number remains (“Created”); if the item does arrive, the goods receipt accepts it again. For postings from older program versions the numbers of a movement are not recorded.
