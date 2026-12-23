---
title: "Mapping inbox"
topic: admin.integration-inbox
version: 8
keywords:
    - integration inbox
    - import conflicts
    - reconciliation
    - match records
    - unmatched records
    - field conflict
    - sync conflict
    - unknown phone number
    - unknown devices
    - mapping
    - review imports
    - invoice inquiry
    - authenticity check
audience: []
related:
    - admin.integrations
    - admin.import
    - contacts.manage
    - finance.open-times
---

The mapping inbox collects **incoming imports that could not be matched
automatically** – from connected systems, the CSV import and the email intake.
Nothing is created blindly: you decide for each entry.

**Three cases:**

- **Unmatched** – there is no matching record for the incoming one.
- **Ambiguous** – several records are possible matches.
- **Field conflict** – the record is known, but the local and the remote
  state contradict each other. Both states are shown side by side.
  For customers the delivery address counts as well; **Adopt remote** writes
  only the differing fields, the rest of the address and bank details stays.

**Number already assigned:** A special field conflict. An accounting
program assigned a number to a customer or supplier that another record in
WorkDiary already carries. The case names the holder. Change the number
there, then choose **Adopt remote**; the next sync also takes it over on
its own.

**Event removed at the source:** A calendar subscription reports that an
event already booked as time is missing from the calendar. There is no remote
state to take over. Open the time entry, delete it (with the same rights as in
the time list; billed time stays) or acknowledge the notice if the time should
remain.

**Deciding:** You link an entry to an existing record, create it as a new one
or discard it. For a field conflict you choose whether the local state stays
or the remote one is applied. The decision remains visible on the entry
(Linked, Created, Keep local, Remote applied, Discarded); use the status
filter to bring up resolved entries again.

**Groups:** Entries that belong together appear at the top as a group and are
decided in one step:

- **Imported time** of an unknown project: choose or name the customer,
  optionally the end customer, and the project, then book the group.
- **Unknown devices** from remote support: bind them to a device and book.
- **Unknown phone numbers:** assign them to a customer; "Remember number
  permanently" applies to future calls, a shared number only to this one.
- **Unknown users** of a time import: assign them to a user.
- **Recurring appointments** from calendars: create all as appointments.
- **Orders** from the B2B catalogue: book as order.

"Show entries" expands what is behind a group. A group can also be dismissed
as a whole.

**Filters:** The tabs separate by source; the number is the count of open
entries. You can also filter by status, case and entity. Very long selection
lists are cut to 1000 entries – the search field at the top right narrows the
selection.

**Manage mappings:** WorkDiary remembers a mapping once made; future imports
of the same record then pass without asking. Under "Manage mappings" you view
and remove these links.

**E-mails:** An entry from the e-mail intake can be taken over as a
communication note on the customer, as a service ticket, into the document
storage or as an incoming invoice. If WorkDiary recognised an invoice or
document number but did not assign the e-mail by itself (several numbers,
unknown sender), the entry shows the candidates; **Record as invoice
inquiry** takes the e-mail with the entered number as an inquiry about the
invoice or the accounting program's document. **Book as note on the order**
attaches the e-mail to an open order, for example when a customer replies to
the invoice but means the order.

The page is open to people who are allowed to manage billing.

**Data ownership:** Cases marked “Data ownership” were created by an integration that does not lead the area (see the “Data ownership” page). The case names the leading system; nothing was written. **Take over once** writes the held-back state exactly once – for example the ticket, the appointment or the stock booking – while **Discard** drops it, and the same operation does not come back. The type filter “Data ownership” shows only these cases.

**Reopened:** An applied “Data ownership” case reopens when the integration wants to write a new state of the same operation; a dismissed one stays dismissed. If the leadership allows the write again, the next synchronisation closes open cases itself as applied. Earlier “led elsewhere” review cases become “Data ownership” cases at the next synchronisation.

**Failed transfer:** WorkDiary could not send an operation to the connected system. There is no remote state here. **Send again** tries once more, **Dismiss** closes the case. If it is certain that nothing arrived (for example because the address was rejected before sending), the button sends at once; otherwise we ask you to check the other system first. The type filter “Failed transfer” shows only these cases; they no longer appear under “Field conflict”.

**Authenticity:** Every message from the email intake carries a rating – “Genuine”, “Check” or “Caution” – with its reasons, for example an unconfirmed origin, a sender domain that is confusingly similar to a known one, a different reply address, a link whose text names another address than its target, or bank details the sender has not given before. WorkDiary does not take over messages rated “Caution” on its own (no ticket, no incoming invoice); they wait here for your decision. The exception is a warning that concerns only bank details: an invoice (forwarded, for example) then takes its usual route, and the payment block holds it back from the payment run as long as its IBAN does not match. Executable or disguised attachments (such as “invoice.pdf.exe” or a name with invisible characters) are blocked, also as a file inside a ZIP archive: they can be neither downloaded nor taken over until someone with the permission “Release blocked mail attachments” releases them; the release is logged and the warning remains. Check new bank details using a telephone number of the sender that you already know, never using the details in the message, and then record **Verified by phone**. Without this record, bank details named for the first time count as known after 30 days, changed ones never. An incoming invoice whose IBAN contradicts what the sender or another address of the same supplier has given before is only included in the payment run once the IBAN has been confirmed on the invoice. WorkDiary only shows the last four digits of the IBAN. Your own domains are those of your inbound mailboxes, your shared mail accounts and the contact address for e-invoices. If your organisation also writes under a second ending (such as “company.com” next to “company.de”), enter it on the “Email intake” page under **Own domains** (organisation admins only); otherwise mails from there count as an imitation. The list rejects free email providers and domains of your customers or suppliers. For entered domains, too, the check still warns when a mail comes from a foreign server or names bank details.
