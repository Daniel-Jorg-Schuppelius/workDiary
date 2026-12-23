---
title: "Automatic mail filing"
topic: communication.mail-filing
version: 1
keywords:
    - filed automatically
    - mail filing
    - dry run
    - undo
    - subject reference
    - distribute attachments
    - ZIP
    - sender rule
    - intake mailbox
audience: []
related:
    - communication.notes
    - admin.integration-inbox
    - diary-entries.edit
---

The mail intake can file mails with the right order by itself when the match is
certain. Filing takes the same path as by hand: a communication note on the
order, the attachments in the order's document archive and matching items of
the request list marked as received.

## When a mail is filed

A match is certain in two cases:

- **Reference in the subject.** Mails from an order (request, reminder, reply
  to a note) carry a reference in square brackets at the end of the subject,
  such as “[#a1B2c3D4e5-0f1e2d3c]”. It stays when the customer replies. The
  reference is checked: a copied or altered reference and the reference of
  another organisation are not recognised.
- **Sender.** The sender belongs to exactly one customer, and this customer has
  exactly one open order or exactly one that is waiting for documents.

Never filed are mails without a green authenticity check, automatically
generated mails (out-of-office replies, delivery reports), mails from invoice,
call or ticket mailboxes and mails from personal mailboxes of the mail client.

A mail only turns green once the “Identifier of your own verification service
(authserv-id)” is entered for the incoming mailbox. Without it, every mail
stays at “Check”, and automatic filing files nothing.

## Switching it on

In the administration of the mail intake, **Automatic filing** opens the
settings:

1. **Level**: “Off” (default), “Dry run” or “On”. In a dry run the intake files
   nothing, but the log shows what it would have filed. Observe in a dry run
   first.
2. **Threshold**: 85 to 100. A reference counts 100, a sender with exactly one
   open order 90, with exactly one waiting order 85.
3. You can choose a different level per **mailbox**. “Off” for the
   organisation switches all mailboxes off.

## Log “Filed automatically”

The list under **Communication notes → Filed automatically** shows time,
customer, order, recipient, reason, authenticity and tone. Open filings are
always listed, acknowledged and undone ones within the period of the header.
The person responsible for the order, otherwise the customer's account owner,
finds each filing in the work queue and marks it with **Seen**.

## Undo

**Undo** restores the state before the filing: the case is open again in the
intake, note and documents are deleted, the items are open again. If you choose
the right customer, WorkDiary books the mail there as a note; on request it
remembers the sender for this customer. You need the permission “See and undo
automatic mail filings of all people” for this.

## Distributing attachments

On a mail in the intake and on a communication note, **Distribute attachments**
opens a dialog: for each attachment you choose customer, order or item of a
request list and the document type, or you leave it. ZIP archives are opened,
at most 100 files and 50 MB per archive. Archives inside an archive stay
closed. The origin names the mail and the path in the archive. Attachments
blocked by the authenticity check can only be distributed after release.
