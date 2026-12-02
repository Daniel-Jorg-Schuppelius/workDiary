---
title: "Stocktake"
topic: inventory.counts
version: 5
keywords:
    - inventory count
    - physical inventory
    - stock count
    - cycle count
    - annual inventory
    - count sheet
    - count stock
    - inventory differences
    - post differences
    - ABC class
    - scan count
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - warehouses.manage
    - articles.master
---

On this page you carry out stocktakes per warehouse. The list shows the
counts within the selected period. You can open a full stocktake or start
a cyclic partial count over an ABC class, which covers only the variants
that are due.

In the detail view you record the counted quantities per line, optionally
also by scan. While a count is open, results can still be added and
changed.

Posting the differences creates correction movements in the stock and
closes the count. This action requires a separate approval permission and
cannot be undone; therefore check the counted values before you apply the
differences.

## Counting in units and approval

If an article has further units, the counted quantity can be entered in one of these units per line in the count list, when scanning and in mobile counting; it is stored in the base unit. Counting and approving are separate rights. If four-eyes approval is enabled, differences at or above the threshold are not approved by the person who counted them.

**Counting offline with a unit:** Even without a connection, the mobile view counts in the selected unit (for example carton). When the count is sent, the server converts it into the base unit, exactly as online.

## Finish, reopen or discard counting

**Finish counting** freezes the counted quantities for review; nothing more can be entered afterwards. Whoever approves differences can **reopen counting** for corrections, post the differences or **discard the stocktake** – a discarded stocktake posts nothing. The review step is optional; approval is also possible directly from counting.

**Valued differences:** Differences in free own stock are valued. A surplus comes in like a manual receipt (purchase price of the variant, otherwise the warehouse average), a shortage goes out by the valuation method — with FIFO and FEFO from the oldest or earliest-expiring layers, with the moving average at the average price. Differences in reserved or blocked stock and in third-party stock do not change the stock value. Four-eyes approval measures the value booked this way; if it applies, nothing is posted.

**Lot, bin and owner:** The count list has one line per variant for each lot, bin and – for customer material – owner with stock; a variant in three lots appears in three lines. The difference of a line is posted with exactly these attributes, so lot and bin stock match the count afterwards. Stock without a lot or without a bin has a line of its own. When scanning, a lot code hits the line of its lot. If a variant lies in several lots or bins, the count does not accept a scan without a lot – enter the quantity in the matching line of the count list instead. Counts opened before this rule keep their lines without lot and bin.

**One count per stock:** Only one stocktake of the same stock can be open in a warehouse. A full stocktake can only be opened when no count of the warehouse is open any more; a cycle only when no open count covers the same variants. Two cycles over different variants run side by side. Post the differences of the open count or discard it (approval right) – open counts are listed regardless of the selected period. The scheduled cycle skips variants that are being counted. If two counts of the same stock are still open from earlier, the second approval only posts what the first has not posted yet; the count list shows the remaining difference. If this cannot be assigned because of other lots, bins or owners, nothing is posted – discard the stocktake then and count again.
