---
title: "Incoming invoices"
topic: finance.incoming-invoices
version: 20
keywords:
    - several tax rates
    - supplier invoice
    - purchase invoice
    - inbound invoices
    - invoice mailbox
    - incoming invoices
    - receive XRechnung
    - ZUGFeRD
    - Factur-X
    - validate e-invoice
    - assign invoice
    - collective supplier
    - collective customer
    - unrecognised document
    - invoice approval
    - accounts payable
    - payment approval
    - EN 16931
    - handover to Lexware
    - posting category
    - duplicate receipt
    - duplicate invoice
    - invoice folder
    - invoice preview
    - correct recognition
audience: []
modules:
    - module.vertrieb
related:
    - invoices.manage
    - finance.datev-bookings
---

**Incoming invoices** (menu Billing → Incoming invoices) receives invoices,
assigns them to suppliers or customers and takes them through review and
payment approval — without touching the invoice sovereignty of your leading
accounting or invoicing software.

**Intake channels:** Invoices arrive via the invoice mailbox, file upload,
Peppol or the cloud storage. All channels go through the same processing:
duplicate check, security check, reading the e-invoice or recognising it from
PDF or image, validation and deviations. The unchanged original is stored as
a document of type invoice in the DMS.

**Invoice mailbox:** Under Administration → Data & interfaces → Email intake,
open the mailbox via “Edit” (or add a new one) and switch on “Invoice mailbox”
under “Usage” in the dialog. The mailbox list then shows the “Invoices”
badge. Each email is evaluated by invoice, not by attachment:

- An XRechnung (XML) is the original. A PDF of the same invoice sent along is
  attached as a companion file.
- Further attachments such as terms and conditions or delivery notes become
  companion files.
- Embedded logos and signature images are not processed.
- If an email contains no recognisable invoice, the attachment becomes an
  **unrecognised document**: the original is kept and you enter the values
  yourself.
- If the server lacked text recognition when the email arrived, the bulk
  action “Recognise again” in the list of documents to assign repeats the
  recognition of the selected unrecognised documents from the stored
  original. Entered values, transferred and rejected documents stay unchanged.
- If the XML and the visual PDF of the same invoice arrive in one email, the
  XML stays the original and the PDF becomes a companion file, even if the
  XML carries a longer number. If the XML names no seller, VAT ID or bank
  details, the PDF supplies these values; the detail page lists the added
  fields.
- “Check again” repeats the schema and KoSIT check of e-invoices on the
  stored original, for example if the validator was missing on receipt.
  Values, assignment and transfer stay unchanged.
- “Approve” as a bulk action in the “To review” tab approves the selected
  documents. Documents without a party, with an inadmissible status or with
  obstacles at the transfer gate (totals, addressing, possible duplicate) stay
  as they are; the message names the reasons.
- Your own organisation is never the counterparty: senders and mail domains
  of your own mailboxes, user accounts and e-invoice master data count
  neither as a suggestion nor as a similar record, even for forwarded emails.
- Emails without any invoice attachment (for example only a download link)
  go to the assignment inbox in Administration, marked as invoice mailbox.
- An email forwarded as an attachment is unpacked; the invoice inside counts
  like a direct attachment.

**Fetching and existing mails:** Mails are fetched from the day set under
“Fetch from”, by position — including mails someone has already read. Ideally
choose a dedicated folder into which a rule sorts the invoices (separate
subfolders with “/”, for example Inbox/Invoices). “Fetch older mails” in the
mailbox administration fetches older invoices; the same invoice is not created
twice. If an invoice email is in another mailbox, “Take over as incoming
invoice” in the assignment inbox takes over its attachments.

**Recognition:** An e-invoice (XRechnung or ZUGFeRD/Factur-X) provides
binding values. For PDF and photo, the values are recognised and are a
suggestion that you check against the original. If an invoice in domestic
B2B trade is not an e-invoice, a notice appears: this is only permitted
during the transition period, until the end of 2026, or until the end of 2027
for small issuers. The notice blocks nothing; small-amount invoices up to
€250 are exempt.

**Direction:** If you are the buyer, it is an incoming document with a
supplier as counterparty. If you are the seller — for example with invoice
copies from a shop or till, or with credit notes in the self-billing
procedure —, it is an outgoing document with a customer as counterparty.
Outgoing documents never appear in payment proposals, payment runs or
retentions. If an invoice names a foreign buyer, the check reports “not
addressed to us”; a copy of one of your own invoices that is already recorded
is reported as well.

**Work list:** The tabs “To assign” and “To review” show all open documents,
“All” shows the selected period. The menu entry counts the documents to
assign. Accounting receives a notification in the morning as long as
something is left to assign.

**Seller's register number:** If an e-invoice states the seller's register
number (commercial register, BT-30), the detail page shows it with the invoice
data. It is not a tax number and does not count for the assignment; until this
update WorkDiary read it from UBL invoices as the tax number.
Operations corrects older entries once with
`php artisan incoming-invoices:repair-seller-ids`: the command reads tax number and
register number again from the stored original, leaves assignments, decisions
and transfers in place and offers open entries for assignment again. Entries
assigned via the misread tax number are listed for review.

**Assignment:** A document is assigned automatically only if exactly one
party matches an exact identifier of the document: VAT ID, tax number or
IBAN. If several match, the document stays to assign and the check names the
candidates. Your organisation’s own identifiers never count as a match. With
“Assign” you choose yourself:

- an existing party (suggestions are listed first),
- the collective supplier or collective customer,
- a new party, prefilled from the document data,
- “Not an invoice” — the document is rejected with a reason.

You can also correct the direction there. With “Remember sender” the system
assigns future emails from this sender to the same party, as long as the
document itself does not name another party. For unrecognised documents,
enter number, date and amounts with “Enter values”; change recognised or
already entered values with “Correct values”, also directly in the “Invoice
data” card. Assign several documents of the same party together in the list.

**Several tax rates:** If the amount is made up of several tax rates, enter
one line per rate with net and tax in the dialog (“Add tax rate”). The dialog
shows the total and reports when it does not match the gross amount; the
invoice’s net and tax are the totals of the lines. If the document only states
one rate and no amounts (small-amount invoice “incl. 19 % VAT”), rate and gross
amount are enough: net and tax are calculated from it. If the system recognises several tax lines in
the document that add up to the gross amount, the lines are pre-filled.

**Original next to the values:** The detail page shows the original next to
the invoice data, so recognition errors stand out at once: PDFs and photos
(JPEG, PNG, GIF, WebP) as received, TIFF scans as PDF, an XRechnung or the XML
of an e-invoice as a readable invoice. The original stays in place while you
scroll; “Open in a new tab” shows it in full size. The “Correct values” dialog
also shows it next to the fields. If a TIFF scan cannot be converted, a note
appears; then open the original via “Original (XML/PDF)”. Viewing a
confidential document is logged like a download. The values of an e-invoice
cannot be changed; its XML is the original.

With “Also treat the other open documents the same way” you handle all open
documents of the same counterparty in one step, when assigning as well as when
rejecting. Under “Not an invoice” you decide what happens to future documents
from this counterparty: “file automatically as not an invoice” or “do not take
in at all (discard)”. Discarding removes the document, its file and
attachments; the audit entry with checksum, number, seller, sender and reason
remains. WorkDiary creates an inbox rule for this.

**Inbox rules** are automation rules for the trigger “Incoming invoice
received”. You see them via “Rules” in the page menu together with the sender
rules, switch them off and on and delete them; administrators edit conditions
and actions on the automation page. Conditions check, among others, seller
(`seller_name_key`, normalised), VAT ID (`seller_vat_id`), sender
(`sender_email`, `sender_domain`), subject (`mail_subject`), attachment names
(`attachment_names`), file name (`file_name`), country (`country`), gross
amount (`amount_gross`) and recognition (`recognition`); operators include
“is”, “contains”, “starts with”, “ends with” and “matches” (regular
expression). Actions: discard, file as not an invoice, assign to a party. The
first matching rule wins; rules apply on retrieval, on upload and on
re-recognition.

**Not an invoice – delete:** remove advertising, delivery notes or signature
images in one step: with the bin icon in the row, with “Not an invoice –
delete” for the selection, or on the detail page. Record, document and files
are removed and any assignment is lifted first; the audit entry remains. This
only works for open documents: approved, transferred and legally held ones
stay.

WorkDiary remembers a file deleted this way: if the same file comes with a
later email, for example the terms and conditions, it is not accepted again.
“Rules” lists the deleted files with “Allow again”; a manual upload also
allows the file again. The list is paged and can be searched by file name;
an entry whose file has not arrived for two years is dropped automatically.

**Attach to invoice:** attach a reminder or other letter concerning an invoice
to that invoice in the “Assign” dialog via the path “Attach to invoice”; the
invoice may already be approved or transferred. The document then appears
among the invoice’s attachments and its own inbox entry is removed. If the
invoice has not arrived yet, enter its number: the document waits in the
“Waiting for invoice” tab and attaches itself as soon as a document carries
this number. For documents from the mailbox, the “Receipt” card names sender,
subject, time of receipt, mailbox and attachments of the email.

You can read the text of the email in the “Original” card via the “Email”
switch; for older documents, reload it in the “Receipt” card via “Reload email
from mailbox” as long as the mailbox still has the message. Seven years after the
decision on the document, the system clears the email text together with
subject, sender name and attachment names; the document itself and the sender
address, time of receipt and mailbox remain. A cleared text is not reloaded.
The operator sets the period (`INVOICING_MAIL_TEXT_RETENTION_DAYS`, 0 = never).
The audit log of the document does not contain subject, sender name and
attachment names; in older log entries the same run redacts them and records
this in the redaction record. This also applies to deleted documents (“Not an
invoice”, rejecting with deletion): there the same period runs from the last
log entry, usually the deletion.

**Work through:** in the “To assign” and “To review” tabs, “Work through”
opens the first document. The header shows the position (“3 of 17”) and
“Next” leads to the following one. After assigning, deciding or deleting, the
next document follows by itself; as long as a document is still in the tab,
for example after entering values, it stays open. At the end of the queue
skipped documents come up again, then the list.

Rejected documents are listed in the “Rejected” tab, where you can delete them
permanently. After the configured period (default 30 days) retention proposes
their destruction; deletion happens only after approval.

**Recognition of PDFs and scans:** WorkDiary reads labels and values even when
they sit in separate columns or in a header row above the value row. If there
is no invoice date, “Place, date” in the letterhead or a bare “Date” counts; a
delivery date is only suggested and marked in the “Enter values” dialog.
Reminders, delivery notes, order confirmations, quotes and shipping labels are
recognised as such: the list shows “Looks like”, the assignment dialog
preselects “Not an invoice”, and reminders name the invoices concerned with a
link. Administrators measure recognition with
`incoming-invoices:measure-recognition` against the stored document texts.

**AI fallback:** If a connection is set up under **Administration → AI
services** and the capability “Incoming invoices: read document fields” is
enabled, AI only fills in missing core fields (number, date, due date,
amounts, tax rate, buyer reference) — checked for format and plausibility,
never for e-invoices and never without your review. Without a connection,
recognition works as before. If a document lacks its text index (for
example after the text tools failed), `search:extract-texts --retry-failed`
reads it again.

**Document templates:** Via “Template” on the document page you draw, per
field, a rectangle over label and value on the rendered document (invoice
number, date, due date, amounts, VAT ID). The label becomes the anchor: the
value is read next to it, whichever page and height it is at, because totals
blocks move with the number of line items. Without a label the zone stays at
a fixed position. The rectangle stays as you drew it and moves to the found anchor when
applied; switch the anchor off per zone if the position should stay fixed.
Per zone you choose the scope (fixed, first, last or any page) and may add a
line pattern for special cases (a regular expression on the text inside the
rectangle, line by line; the first capture group is the value, for instance
to pick one value out of a larger rectangle). The
editor shows the first three pages and the last one. In the save block you
choose which template you are editing or create a new one; the zone list is
the new state of that template, removed zones are gone once saved, and the
template remembers the document’s header form as a further variant. The trial run checks the
drawn zones against the open documents of the same form without saving. The
template’s supplier is assigned to every matched document and is the seller.
The template is saved with a fingerprint of the header and footer of the
first page; it fills invoices only, never reminders or delivery notes of the
same sender, and only plausible values (no percentage as an amount, no date
as a number). Every correction in “Enter values” learns as well: the entered
value is located on the document and remembered as a zone together with its
label; after the second matching hit a learned zone counts as confirmed and
overrides the heuristics. The “Document templates” page (via “Rules”) lists
all templates with fields, hits and the last matched document; there you
rename, set the supplier, open the zone editor, start a trial run, merge
duplicate templates and delete. Zones exist for PDF documents only. If a
document has no invoice number at all, the order number stands in for it
with a notice.

**Correcting assignments and bulk action:** The bulk action requires a
choice; “New from document data (per counterparty)” creates one master record
per counterparty from the first document or uses an existing party with the
same VAT ID or name, the collective contact comes last and asks back with the
groups of the selection. Remove an assignment in the dialog via “Remove
assignment” or as a bulk action as long as the document has not been handed
over; moving is simply assigning again, also in the “To review” and “All”
tabs. Under “Rules”, “Parked at the collective contact” lists the documents at
the collective supplier or customer by counterparty; “Create and move” creates
or uses the party and moves the open documents. If an accounting program is
connected (Lexware Office, easybill, sevDesk, orgaMAX), the dialog searches it
by email and name and offers matches as “Adopt from accounting”: the master
record is created from the contact and linked together with the contact
number. sevDesk returns neither email nor address, orgaMAX suppliers no VAT ID.
Before “New from document data” the dialog warns about similar master records;
an existing party with the same VAT ID blocks the creation. If accounting
leads the master data, the dialog says that the new record is not transferred.

**Collective supplier and collective customer:** For one-off suppliers and
customers, each organisation has one collective contact. The name of the
real party stays on the document. A collective contact is never transferred
to an accounting system as a contact of its own, cannot be merged, receives
no portal access and no invoice of its own. For reverse charge (section 13b),
intra-community cases and third countries it is blocked — these need a real
company contact.

**IBAN check:** If the IBAN on the invoice differs from all stored bank
details of the supplier, the page points this out and payment requires a
confirmation. Invoices to the collective supplier always require this
confirmation. An invoice never changes master data.

**Duplicates:** Identical file content is captured only once per
organisation — across channels as well (an upload after a previous email
intake remains a duplicate).

**Possible duplicate receipt:** If the same invoice arrives a second time as a
different file — for example as a PDF by email and as an XRechnung via Peppol
— incoming invoices recognise this by the invoice number together with the
issuer’s tax identifier or the assigned party. The later receipt is not handed
over to accounting until you confirm “Not a duplicate” or reject it. A number
alone is not enough: “1001” exists at many suppliers.

**Validation and consistency:** Every e-invoice is validated against the XML
schema and, if set up, against the KoSIT rules (EN 16931); whether the checks
were available is shown. In addition, the deviation check warns visibly —
never silently — about inconsistent totals (net + tax ≠ gross) and tax shown
without the issuer’s tax identifier.

**Review workflow:** A document is approved, put on query or rejected
(rejection only with a reason). Payment approval is only possible after
approval. Every decision is logged with person and time.

**Handover to accounting:** If Lexware Office, sevDesk or DATEV Unternehmen
online is connected and the handover is switched on there, a document is handed over as
soon as its counterparty is known. Approval remains the prerequisite for
payment, not for the handover. Beforehand the system checks: no unrecognised
document without values, not rejected, addressed to us, not a copy of one of
your own invoices, consistent totals and no collective contact for reverse
charge, intra-community cases or third countries.

- Lexware Office receives the voucher as “to be checked” with the original,
  for an XRechnung also with the PDF sent along. If a voucher with the same
  number already exists there for the same contact, it is only linked.
- Amounts are only sent with a posting category — on the supplier or
  customer, or as a default in the plugin settings —, in euros and with the
  tax rates 0, 5, 7, 16 or 19 %, one item per rate — from the e-invoice or
  the entered tax rates. Otherwise the voucher is sent without amounts and
  accounting adds them in Lexware.
- DATEV Unternehmen online receives the original as a document image.
- sevDesk receives the voucher as a draft with the original; accounting
  confirms it there. sevDesk only accepts an XRechnung or ZUGFeRD file from
  bookkeeping version 2.0; under 1.0 the PDF sent along is transferred. If a
  voucher with the same number already exists there for the same contact, it
  is only linked; without a number the handover suggests a voucher with the
  same date and amount. If the contact is missing, the handover looks for an
  unambiguous name match and otherwise creates one if WorkDiary leads the
  master data. One item is created per tax rate (0, 7 or 19 %) with the
  booking account for the direction from the plugin settings. Without a
  booking account, in a foreign currency, with other rates and for reverse
  charge, intra-community cases or exports the handover waits with a note:
  record the voucher in sevDesk, and the next handover links it via the
  invoice number.
- If the invoice number is missing, the handover searches Lexware by contact,
  voucher date and amount. A match is not linked automatically: you choose
  “Link with this voucher” or “Different voucher – create new”.
- DATEV cannot be searched for existing vouchers through the interface.
  Therefore do not also send the same invoices via the DATEV upload mail;
  protection against duplicates there rests solely with incoming invoices.
- A voucher created there can no longer be deleted via the interface.
- Do not also send the same invoices to Lexware’s voucher email address:
  vouchers recognised there have no number at first and escape the duplicate
  check.

The status per target is shown on the detail page; the tabs “Handover open”
and “Handover failed” collect what is stuck. The system retries failed
handovers hourly up to five times; “Try again” starts them at any time. Without a
connected accounting system, “Hand over to accounting” records the handover
as evidence after approval; a second call changes nothing.

**XML download:** The invoice XML can be extracted from the original at any
time (for ZUGFeRD from the PDF attachment). Every download is logged with a
checksum as evidence.

## Tax case

For incoming invoices the **Receipt** card shows the **tax case**: input tax
from the invoice, reverse charge under § 13b UStG ((1) for services from
another EU country, (2) e.g. for construction services, building cleaning,
scrap, mobile phones and work deliveries by foreign businesses) or
intra-Community acquisition. WorkDiary determines it from the tax category of
the e-invoice (`AE` reverse charge, `K` intra-Community acquisition) and the
supplier's country, otherwise from the preset **Tax case of its incoming
invoices** on the supplier – as long as the invoice shows no tax. **Change tax
case** sets it manually; **Automatic** returns to the determination. The tax
case applies to the next posting in local accounting: if the invoice is already
there as a draft or entry, first discard the draft or reverse the entry. Enter
a reduced rate – e.g. 7 % when acquiring books – in the **Enter values**
dialog; without a rate the standard rate applies.

## Embedded documents

If an incoming e-invoice carries supporting documents – such as an activity
report as PDF –, WorkDiary stores them as companion files of the incoming
invoice and shows them in the card **Embedded documents**. Every file goes
through the same virus check as the original; WorkDiary compares the declared
type with the content and flags differences and password-protected PDFs.
Documents above the limit (organisation, default 15 MB per file, 50 MB in
total) are only recorded by name. If the invoice carries a link to an
externally stored document, WorkDiary shows it but never fetches it itself;
platforms often keep such files for 60 days only.

The summary also shows the service period or date of supply and an object
identifier when the invoice carries them. For invoices received before this
feature, the command
`php artisan incoming-invoices:extract-documents --dry-run` extracts the
documents afterwards (first as a dry run, then without the option).

## Combined PDF and GiroCode

**Combined PDF:** If an uploaded or emailed PDF without e-invoice data has
several pages, WorkDiary checks in the background whether it contains several
invoices. Signs of a new invoice are a different invoice number, a new sender
(VAT ID or IBAN), “Page 1 of …”, a totals block on the previous page and a
different letterhead. Until you decide, transfer to accounting and payment
wait. **Check boundaries** shows every page as a preview image and lets you
mark where a new invoice starts; **Split** creates one incoming invoice with
its own partial PDF per invoice. **Is one invoice** keeps the incoming invoice
as it is.

The original stays unchanged in the document management and shows its parts;
each part refers to the original with its page range. Every part goes through
the duplicate check: the same file again or the same invoice number from the
same sender is detected, as is a new upload of the whole combined PDF. As long
as parts exist, the original cannot be
deleted. PDFs of up to 60 pages are checked; only open incoming invoices that
have not been transferred can be split.

**GiroCode:** If an invoice carries a GiroCode (EPC QR code), WorkDiary reads it
in the background — on the first three and the last page. If the document
itself states no IBAN, the IBAN from the code is taken over when its check
digits are correct. The **GiroCode** card shows beneficiary, IBAN, amount and
payment reference and compares them with the invoice: amount and beneficiary
name only raise a hint. If the IBAN in the code differs from the invoice or
from the supplier’s bank accounts, the assignment dialog warns and the payment
proposal blocks the invoice until someone with release permission confirms the
difference — changed bank details are a known fraud pattern. The confirmation
is logged and only applies as long as IBAN and supplier stay the same. If the
reading tool (zbarimg) is missing on the server, the card shows “GiroCode not
readable”.

**Evidence and new bank details:** After splitting, the combined incoming
invoice stays as evidence with the status “Split”; it appears in no work list
and is neither transferred nor paid. The original cannot be deleted as long as
parts exist. At most 30 invoices are separated per combined PDF, and the parts
together must not become much larger than the original. An IBAN from the
GiroCode is only taken over while the incoming invoice has not been approved.
If no bank account is stored for the supplier, it counts as new bank details
and must be confirmed before payment; it only enters the supplier master data
if someone enters it there explicitly. Every confirmation applies only to the
confirmed IBAN — if it changes, the payment proposal blocks again.

If the reading tool `zbarimg` was not available on receipt, the card shows
“GiroCode not readable” with the button “Read again”; after installation the
deploy catches up on open documents (`php artisan incoming-invoices:read-
girocodes`).

## Mandatory invoice details

For invoices that arrive as a PDF or image, the detail page shows the card
**Mandatory invoice details (§ 14 UStG)**: a checklist of the details required
by § 14(4) UStG — name and address of issuer and recipient, tax number or VAT
ID of the issuer, issue date, invoice number, quantity and type of the supply,
time of supply, consideration by tax rate, and tax rate and tax amount or the
note on a tax exemption. Each detail is marked “found”, “not found” or
“uncertain” together with the value read. Uncertain is, for example, a VAT ID
with a wrong check digit, a recipient address that differs from your seller
data for e-invoices, or a value added by the AI. The list does not check the
note on the retention obligation (only for supplies to private individuals).

- **Small-amount invoice:** Up to €250 gross, § 33 UStDV only requires name
  and address of the issuer, issue date, quantity and type of the supply, and
  consideration and tax in one sum with the tax rate or the exemption note.
  For reverse charge, intra-community supplies and amounts in a foreign
  currency, the full list applies.
- **Credit note:** If the document is headed “Gutschrift” (self-billing),
  you rendered the supply; the list checks the roles accordingly and requires
  the word “Gutschrift”.
- **Transition to e-invoicing (§ 27(38) UStG):** For domestic invoices above
  €250 with a supply in 2027, the list points out that a paper or PDF invoice
  is then only permitted if the issuer's turnover in the previous year was at
  most €800,000 or the invoice comes via EDI. For supplies from 2028 it warns.
  Without a supply date, the invoice date counts.
- The list is a hint and blocks nothing: approval, transfer and payment run
  independently. Whether the input tax deduction holds is up to you or your
  tax adviser.

The list is created on receipt from the text that recognition reads anyway.
If there is no text, start the check with **Check mandatory details**; it
runs in the background within the limits of text recognition in the DMS
(number of pages, file size). If the document gets a new version, the check
runs again the next time it is opened. E-invoices (XRechnung, ZUGFeRD) have
no such list; validation checks their details.

## Authenticity of the source email

If an invoice came by email — via the invoice mailbox or “Take over as
incoming invoice” in the assignment inbox — it takes over the authenticity
verdict of the email. The list marks yellow and red verdicts, and the detail
page shows the card **Authenticity of the source email** with the reasons.
Parts of a split combined PDF inherit the verdict.

- **Red** blocks payment: the payment proposal does not include the invoice,
  a payment run containing it cannot be released, and WorkDiary checks again
  before execution. With the right “Release a payment run” you lift the block
  via **Release for payment** — ideally after calling the sender back on a
  number you already know. A reason is required; person, time and reason are
  recorded in the authenticity check log and in the change log. The release
  only applies to this verdict: if it changes, the invoice is blocked again.
- **Yellow** is only a hint; payment is not blocked.
- Uploaded invoices and invoices received before this update carry no
  verdict.

## Incoming invoices in local accounting

- **Values after release:** Once an incoming invoice is released for payment
  or sits in accounting as a draft or an entry, its values are locked. Discard
  the draft or reverse the entry first.
- **Check before the general ledger:** An incoming document that the handover
  holds back – for example a duplicate, a contradiction in the totals or a
  clarification case – cannot be posted in local accounting either. The
  posting inbox names the reason.
- **Document kinds:** Invoices and credit notes are posted. Reminders,
  delivery notes and quotes do not appear in the posting inbox.
- **Supplier credit note:** It is posted in the opposite direction to an
  invoice and reduces expense and input tax. The payment proposal does not
  transfer it.
- **Supplier at the item:** The open item of an incoming invoice names the
  supplier; open items can be evaluated per supplier.
- **Tax rate without breakdown:** If the invoice only states net and tax,
  accounting derives the tax rate from them.
