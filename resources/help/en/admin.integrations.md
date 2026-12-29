---
title: "Managing integrations"
topic: admin.integrations
version: 7
keywords:
    - interfaces
    - connectors
    - plugins
    - time clock terminal
    - kiosk mode
    - NFC badge
    - QR code check-in
    - terminal PIN
    - health check
    - SSO
    - Nextcloud
    - Stripe
    - email mailbox
    - invoice folder
    - fetch older mails
    - shared mailbox
audience:
    - admin
    - buchhaltung
related:
    - admin.plugins
    - admin.lexoffice
---

This help applies to all integration admin pages – such as CalDAV,
WebDAV, Todoist, Zammad, Kimai/Clockify, mail intake, telephony,
team messengers, attendance terminals, shipping and SSO. All
connectors follow the same principles.

**Attendance terminals, kiosk and check-in points:** When registering a
terminal, two addresses are shown exactly once: the ingest address for hardware
terminals and the kiosk address that turns a tablet browser into a terminal.
Both contain the same device token; if it is lost, rotate the token or disable
the terminal. Badges read by the tablet's own NFC chip (Android Chrome) must be
stored as a hex ID without separators. Check-in points are QR codes or NFC
stickers at locations and vehicles: the print view provides the code, and the
same address can be written to a sticker with an NFC app. A code can be
photographed – to prove presence on site, set a radius. The position is then
only checked, not stored.

Badges can be replaced by a **terminal PIN**: administration sets it per person
with a personnel number; only a hash is stored, and after five failed attempts
it is locked for 15 minutes and can be unlocked here.

**Per organization:** Integrations are enabled and configured per
organization. Activation, credentials, health status and error
history always apply to the current organization only – the same
connector can be in a completely different state elsewhere.

**Credentials:** Tokens, passwords and device identifiers are stored
in the respective plugin configuration. Sensitive values are saved
encrypted and never appear in plain text again after saving – neither
in the UI nor in the audit trail.

**Health check and auto-disable:** Every connector is continuously
monitored for connection errors. If errors accumulate beyond the
configurable threshold, the connector is disabled automatically so it
cannot cause follow-up damage. Auto-disabled integrations stay
visible in the overview and are marked accordingly – once you have
fixed the cause (e.g. renewed an expired token) you can re-enable
them. A single faulty plugin never takes the application down with
it: errors are recorded in isolation.

**Incoming data – inbox first:** Imports never apply anything
blindly. Incoming records land in the integration inbox first, are
matched against existing data and are only applied after an
unambiguous match or your manual decision. Unclear cases and
conflicts remain as open inbox items until you resolve or discard
them.

**Time imports and approved months:** A time import does not write
into an approved month. If the external system creates, changes or
deletes a time entry there, the local state stays unchanged and the
case appears as a conflict in the inbox. Once you reopen the month, the
next sync adopts the external state and closes the case; otherwise
acknowledge it with “Keep local”.

**Outgoing changes – outbox:** Changes towards the external system
run through an outbox with automatic retry. If a delivery fails it is
attempted again; detected conflicts (e.g. when the external system
changed in the meantime) are routed back to the inbox for
clarification. Nothing gets lost and nothing is written twice.

If a delivery still fails after the retries, it appears as a case in the
inbox. Use “Send again” there to trigger it anew; the case closes as soon
as the external system confirms. If it is unclear whether the operation
arrived (sent, no response), WorkDiary first asks for an explicit
confirmation: check in the external system first, otherwise the
operation will exist there twice. Connectors with their own check on the
case, such as orgaMAX, keep their actions.

A case of a failed transfer offers neither “Accept remote” nor “Keep
local”: it has no remote state. What remains is “Send again”, “Dismiss”
and the integration’s own actions.

If the delivery job is lost, for example in a crash, WorkDiary also reports
the transfer as a case after 24 hours. It is then no longer sent on its
own. If the queue is only lagging because the server was off, WorkDiary
waits and delivers later.

**Recommendation:** After setting up a new connector, check its
health status, watch the inbox for unexpected conflicts for a few
days, and only then build automated workflows on top of it.

## Email mailboxes

Under Administration → Email intake you connect IMAP mailboxes and Microsoft
365 mailboxes.

- **Fetching by position:** Mails are fetched from the day set under “Fetch
  from”, including mails someone has already read. Each mail is processed once
  and then flagged as read or moved to the processed folder, never deleted.
- **Folders:** With Microsoft 365 you pick the folder from the mailbox list;
  it reloads after the mailbox address changes, and the inbox is called INBOX
  there. With IMAP the list appears after the first save; until then separate
  subfolders with “/”, for example INBOX/Invoices. If a folder is
  missing, the message appears at the mailbox.
- **One mailbox, several folders:** The same mailbox may be entered several
  times, each entry with its own folder and purpose – for example info@ once
  for the inbox and once for the invoice folder. The same folder is allowed
  only once per mailbox.
- **Fetch older mails:** moves the start date back; the next polls process the
  mails in batches, only in the folder of this entry. Mails and files already
  taken over are not created twice.
- **Microsoft 365:** Without a mailbox address, the mailbox of the connected
  account applies. For a shared mailbox enter its address; the connected
  account needs full access to it. The sign-in in the Microsoft 365 plugin
  requests the required permissions – if one is missing, reconnect mail
  sending there. Shared mailboxes arrive through the regular polling, without
  instant notification.
- **Invoices:** With the “Invoice mailbox” switch, every PDF, XML or image
  file of a mail becomes a receipt in incoming invoices. “Take over as
  incoming invoice” in the assignment inbox takes over invoices from other
  mailboxes.
- **Authenticity check:** Under “Identifier of your own verification service
  (authserv-id)”, enter the name with which your incoming server begins its
  “Authentication-Results” line. Only this line counts; result lines that a
  sender includes itself are skipped. Without an entry, no message counts as
  confirmed and no bank details become known over time. For Microsoft 365,
  whose result line carries no identifier, switch on “Accept the topmost
  result line without identifier”. This switch exists only there: with IMAP,
  a sender’s line would otherwise be at the top if your server writes none of
  its own.
- **Tone light:** The “Tone light” button switches on the assessment of new
  e-mails (off by default). Each e-mail gets green, yellow or red with a
  one-sentence reason – for that e-mail only, never for the customer. The
  assessment uses the AI capability “Mail intake: tone light” through the AI
  routing, with one call per e-mail. Without a matching connection, on a
  failure or when the time budget is used up, keywords such as “termination”
  or “lawyer” decide; without a match the e-mail gets no tone light. Red is
  reported at once by the notification “Incoming e-mail with a red tone light”
  to the roles of the notification rule (by default admin and accounting, who may open the inbox),
  without sender or subject. Yellow e-mails appear in the daily summary of everyone who can see the
  assignment inbox. The
  e-mail text is not stored for this; automatic replies and e-mails with red
  authenticity get no tone light.

## Which integrations exist

The range keeps growing; the list below names the available integrations by
purpose, so you do not have to guess where something belongs:

- **Accounting and invoicing:** lexoffice, orgaMAX, sevDesk, easybill,
  BuchhaltungsButler, InvoicePlane, Invoice Ninja, Akaunting, Firefly III, and the
  Peppol access point for sending
  electronic invoices.
- **DATEV Online:** booking batches via EXTF import and document images
  directly to DATEV Unternehmen online; you sign in with DATEV.
- **Online payment:** Stripe, Mollie and SumUp for the payment link on
  invoices, in emails and in the customer portal; you choose the provider
  in the organization settings.
- **Telephony and messaging:** sipgate and FRITZ!Box for incoming and outgoing
  calls, the phone directory for names behind unknown numbers (as a
  suggestion, via a lookup service of your choice), seven.io for text messages
  to critical recipients.
- **Shipping:** DHL, FedEx and UPS for labels and tracking.
- **Files and backups:** Nextcloud, WebDAV, Dropbox, Google Drive, SharePoint
  and S3 as storage or backup targets, Paperless-ngx as a document source,
  Seafile as document source and backup target.
- **Calendar, contacts and mail:** Microsoft Graph, Google Calendar, CalDAV,
  CardDAV, and Calendly for booked appointments.
- **Projects and time:** Todoist, Jira, Asana, OpenProject, GitHub, GitLab,
  Gitea/Forgejo, Redmine, Vikunja, Kanboard, Plane, Taiga, Leantime, Toggl,
  Clockify, Kimai, SendHelp, Zammad, FreeScout, GLPI.
- **Commerce and ERP:** JTL-Wawi, Billbee, Etsy, WooCommerce, Shopware, PrestaShop.

An integration missing from this list does not exist — when in doubt, ask
rather than storing credentials somewhere not intended for them.

**Recurring events from calendars:** Recurring events from CalDAV, Google
Calendar or Microsoft 365 appear in the inbox as single events within the
import window, with moved and cancelled events handled correctly. A series
can be created as appointments or dismissed at once as a group.

## GitHub and GitLab: pushing back completion and time

Tasks from GitHub and GitLab issues remain owned by the source system. You
enable two return paths separately on the plugin card:

- **Push back completion** (GitHub and GitLab): when the task is completed in
  WorkDiary, WorkDiary closes the issue with a note; reopening the task reopens
  the issue.
- **Push back booked time** (GitLab only): each time entry you record for a
  linked task is booked once by WorkDiary as time spent on the issue. A running
  timer is booked with its duration when it stops. If you change or delete the
  time entry afterwards, WorkDiary does not change the booking in GitLab:
  GitLab does not return an ID for the individual booking. Correct the time
  spent in GitLab in the issue's time tracking report. The token needs the
  `api` scope.

GitHub has no time tracking on issues, so only the completion path exists there.
