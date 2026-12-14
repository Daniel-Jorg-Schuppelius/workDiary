---
title: "Text blocks"
topic: admin.text-blocks
version: 1
keywords:
    - text block
    - standard text
    - introduction
    - closing text
    - payment terms
    - quote text
    - invoice text
    - dunning text
    - email text
    - follow-up email
    - placeholder
    - salutation
    - closing formula
audience:
    - admin
    - buchhaltung
related:
    - admin.invoice-mail-templates
    - quotes.overview
    - invoices.manage
    - finance.dunning
---

Text blocks are the recurring texts of your documents and emails: introduction,
terms, closing, line texts and accompanying texts. You maintain them once per
language; when a document is created, the default blocks are already in place.

## Creating a text block

1. Enter a **name**. The **key** is derived from it and cannot be changed later.
2. Choose the **position**: introduction, terms, closing, line text, email text or
   follow-up.
3. Tick the **document types** the text applies to, for example quote and order
   confirmation.
4. Fill in the text in at least one language. The customer's document language
   decides. If the block lacks it, the text in your organisation's language applies.
5. Tick **Default** if the block should prefill new documents. Several default
   blocks of one position are placed below each other, following the **order**.
   WorkDiary never prefills line texts by itself; you choose them in the line dialog.

**Preview** shows the text with sample values in every language, plus a sample
document as PDF.

## Placeholders

Placeholders are written in double curly brackets, such as `{{salutation}}` for the
salutation or `{{due_date}}` for the due date. The dialog lists which ones exist for
each document type. WorkDiary rejects an unknown placeholder when you save. Whatever
is empty in the document is left out of the text.

## What happens on the document

- The draft keeps the text with its placeholders. Use **Edit texts** to adapt it for
  this one document, also with a different block.
- The wording becomes fixed when the invoice is issued, the quote is sent, the order
  confirmation is confirmed or the delivery note is delivered.
- A change to a block applies from the next document onwards. Existing documents keep
  their text, drafts included.
- Cancellation documents carry no text blocks.

If an accounting program assigns the document number, introduction, terms and closing
are transferred along. The number is not known at that moment; a placeholder for the
document number stays empty there.

## Emails, follow-ups and dunning

- **Email text** prefills the accompanying text in the send dialog.
- In the mail templates, `{{block:key}}` inserts a block in the language of the email.
- **Follow-up** is the text of the follow-up email sent from the follow-up list.
- For **dunning**, a block can apply to a single **dunning level**; it then replaces
  the general ones.
- Blocks of the document type **Handover to accounting** appear in the billing statement
  of a handover.

## Suggestions, export and import

An industry profile brings text blocks as suggestions. They are active but not
default; a profile never overwrites your own blocks. Under **Data transfer** you can
export the blocks and read them in again. They are matched by their key.

A block named in a mail template cannot be deleted, only deactivated. Managing text
blocks requires the same permission as the mail templates.
