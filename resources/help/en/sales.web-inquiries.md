---
title: "Website inquiries"
topic: sales.web-inquiries
version: 1
keywords:
    - Website inquiry
    - Inquiry form
    - Contact form
    - Embedding
    - iframe
    - Confirmation of receipt
    - Decline
    - Privacy notice
    - Intake form
    - Link
audience: []
modules:
    - module.vertrieb
related:
    - sales.leads
    - sales.lead-intakes
    - admin.text-blocks
---

With an **inquiry form**, prospects contact you from your website; every
submission becomes a **lead** with the source “Website”. No third-party service
(captcha, form provider) is needed.

## Creating a form

**Settings → Rules & processes → Website inquiry forms** (permission “Manage
website inquiry forms”). Every form asks for first name, last name, company,
email, phone, message and consent; you add your own fields with the field
editor, without file and signature fields.

- **Target team:** all members are notified about new inquiries; without a
  team, the person who created the form. The lead carries the team.
- **Text blocks:** confirmation of receipt and decline come from the text blocks
  of the types “Website inquiry: confirmation of receipt” and “Website inquiry:
  decline”; without a choice the default text applies.
- **Privacy notice:** without it the form cannot be activated. The text is shown
  above the consent and stored with every inquiry.
- **Allowed embedding domains:** one https address per line. Only these pages
  may embed the form; without an entry it can only be opened directly.

The list offers the **link** and the **embed code** (iframe) for copying. The
address contains a long random key.

## Protection against bots

The form works without cookies. A field invisible to humans, a minimum time of
three seconds between opening and sending (an encrypted timestamp, valid once
per page view) and a limit per address and per form keep bots away. Detected
bots see the same thank-you page — no lead is created.

## Receipt

The lead takes over name, company, email, phone and message; all details
including the form fields stay frozen as **details at receipt**. If customers
or leads with the same address already exist, the lead shows a notice. The
**confirmation of receipt** to the sender only names the form and the company,
never the sender’s own details, and is sent at most twice a day per address.

## Accepting or declining

The lead offers **Accept** and **Decline**:

- **Accept** opens the intake file (or creates it) and sets the lead to
  “Qualified”.
- **Decline** opens the email from the text block as a preview; you review and
  change the text before sending. Afterwards the lead is discarded, the email
  is recorded in the communication notes and the deletion period runs: once it
  expires, the details including the frozen inquiry are removed.

## Intake form via link

In the intake file, **Create link** creates a time-limited link (default
14 days, at most 60), optionally sent straight to the lead by email. The address
is shown once for copying; only its fingerprint is stored. A new link revokes
the old one, **Revoke** blocks it immediately.

The prospect only sees the **released fields** of the active check packages, no
internal fields and no details of other leads. Each entry is saved when the
field is left. Documents are uploaded as PDF, JPG or PNG (at most 10 MB per
file); uploaded files are not shown to the prospect again. The **ID copy** only
exists with the AML package, and internally only people with the permission for
ID details can see it. Sensitive details already recorded are not shown again.

**Complete** ends the link; the responsible person receives a notification
without content. Review and decision remain internal. Revoked, expired or
completed links only show an empty page.

## Privacy

The access request under Art. 15 GDPR includes the details at receipt and the
details from the intake form; anonymising the lead deletes both and the links.
