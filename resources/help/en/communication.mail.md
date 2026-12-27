---
title: "E-mail in your mailbox"
topic: communication.mail
version: 6
keywords:
    - e-mail
    - mailbox
    - shared mailbox
    - IMAP
    - Microsoft 365
    - inbox
    - draft
    - reply
    - assignment
    - archive
    - workspace
    - send
    - outbox
    - file
    - diagnostics
    - categories
    - search folder
    - address book
    - follow-up
    - invitation
    - rules
    - out of office
    - delegation
    - templates
    - migration
audience: []
modules:
    - module.mailclient
related:
    - communication.chat
    - communication.notes
---

Under "Email" you read and work on your mailboxes directly in
WorkDiary. Only you can see a personal account. A shared mailbox is
visible only to the people entered as members; administrators get no
access without a membership either. Your mail server remains responsible
for receiving and delivering mail; WorkDiary keeps only a limited
working copy.

## Connecting an account

You connect an account via Microsoft 365 or via IMAP and SMTP. With
Microsoft 365 you sign in with the provider; if you later change the
address of a shared mailbox, you need to sign in again. With IMAP,
WorkDiary checks the mail server before it connects. It only connects
encrypted and always verifies the certificate. Internal servers on your
own network require approval by the administration.

WorkDiary synchronises the mails in the background, starting with the
period you choose when connecting. Search covers only mails that have
already been synchronised; the page shows since when mails are
synchronised and when the last retrieval took place. Unread mails appear
regardless of the selected period.

## Reading and attachments

WorkDiary loads the text of a mail the first time you open it. Formatted
mails appear in an isolated area: external images, scripts and forms stay
blocked. "Text only" shows the text version only. You download
attachments when you need them; a file name that pretends to be a
different type is shown as a warning. WorkDiary recognises related mails
by their reply references, not by the subject.

When you open a mail, it counts as read, also with the provider. In a
shared mailbox this state is the same for all members.

## Organising

Flagging, moving, archiving and "Move to trash" take effect directly in
the mailbox at the provider. You can work on single mails or on a
selection from the list. If the provider rejects a change, the display
stays as it was and you receive a notice. WorkDiary never deletes mail
permanently.

## Composing and drafts

You write new mails, replies and forwards in a dialog. The draft is saved
while you write, so you can continue after reloading; the mailbox page
lists open drafts. Only you can see your drafts, also in a shared
mailbox. If you work on the same draft in two windows, WorkDiary warns
you instead of silently overwriting it. Your signature and the
organisation's footer are added when the mail is sent.

## Sending and the outbox

With "Send", WorkDiary saves the draft and hands the mail to your mail
server. A double click does not send twice. You can only send from
mailboxes for which you have the Send right; WorkDiary checks this again
right before handing the mail over. With Microsoft 365 the provider files
the sent mail in "Sent" itself; with IMAP WorkDiary does it.

You open the "Outbox" from the menu of the mailbox page. It shows your
mails that are still on their way or need your decision. If it cannot be
said for certain whether a mail went out, for example after a timeout,
WorkDiary does not send it again on its own. If it appears in "Sent", it
counts as sent. Otherwise you choose "Confirm as sent", "Send again" or
"Mark as done". If only filing in "Sent" fails, you retry just that; the
mail is not sent again.

## Shared mailboxes

Whoever manages a shared mailbox enters members and grants the rights
read, edit, send and manage separately. For each mail you can record who
is responsible and whether it is done; this is independent of read and
unread. Assigned open mails appear in the work queue.

Before you reply, WorkDiary checks whether anything has changed since
you opened the mail, such as a reply from a colleague or a new
assignment. You confirm the notice explicitly before sending.

## Filing to a record

With "File" you store a mail as a communication note on an order, a
project or a customer. WorkDiary suggests suitable targets based on the
sender and on numbers in the text. You add attachments either to the note
or to the documents. The same mail is stored only once per target, even
if it was already booked through the mail intake. Anyone who sees the
note sees the copied text, not your mailbox.

## Disconnecting, deleting and diagnostics

"Disconnect" stops retrieval and sending and deletes the password and
sign-in; mails still waiting are no longer sent. The working copy is
kept for the time being and removed after 30 days. A disconnected account
can be reconnected or deleted with "Delete permanently"; mails filed to
records are kept. If you change the server or the user of an account,
synchronisation starts over; for a different server you enter the
password again.

Whoever manages a mailbox sees its state under "Diagnostics": the last
and next retrieval and the most recent errors. When someone leaves the
organisation, their personal accounts are disconnected; a shared mailbox
that only this person managed is handed over or paused until someone
takes it on.

## Categories, favourites and search folders

You organise mails with categories per mailbox. With Microsoft 365 the
categories also appear in Outlook and vice versa. On request, the mailbox
list shows all mailboxes and folders at once and filters by category.
You save a search as a search folder and a folder as a favourite; only
you see either. The global search finds mails by subject and sender, but
only in mailboxes you are a member of.

## Tasks and follow-ups

From a mail you create a task or a private follow-up. WorkDiary copies
the subject and text only if you tick them. The mail stays linked while
the task or follow-up is open, so you can find your way back to it. Only
you see a private follow-up.

## Address book and recipients

While writing, WorkDiary suggests recipients from your address book, the
shared address book and, with the respective right, from customers,
suppliers and external participants. Personal contacts are visible only
to the person who created them, not even to the administration. "Share
with everyone" moves a contact to the shared address book; if the person
is already there, you decide whether to complete that entry or create a
separate one. You import contacts from vCard or a CSV file from Outlook
or Google; you see a preview before saving.

If someone requests access to their data under Art. 15 GDPR, entries with
their e-mail address from personal address books are included in the
report as well. You then receive a notification without content.

## Workspace

The bar above the mailbox connects e-mail, today, calendar, contacts,
work queue and notes. From a mail, "Appointment, task, note …" creates
an appointment, a task, a follow-up or a note, or saves the sender to the
address book; the way back to the mail is kept. Mail text is only copied
if you explicitly choose so.

## Invitations and meetings

An invitation appears as an “Invitation” card above the message text,
taken from the calendar attachment with IMAP and from the meeting
request with Microsoft 365. The card shows required and optional
attendees, rooms with their bookings, your own overlaps and, with a
Microsoft 365 calendar connection, the free/busy times of your
colleagues. Online meetings are marked by provider.

“Accept”, “Tentative” and “Decline” open a dialog. It shows what will
happen in your calendar, and you choose the mailbox for the reply. The
reply goes to the organiser as a calendar response; if you send none,
the organiser learns nothing. The appointment is created as a private
appointment in your calendar, series with their exceptions, and with
reminders as for your own appointments. You take over a newer version
from the organiser by replying again; older versions change nothing.
“Apply cancellation” marks the appointment or a single occurrence of a
series as cancelled. If the calendar cannot add all dates of an
invitation, the card names them; please enter them yourself.

Only messages from the organiser whose invitation you answered can
change the appointment. If a change comes from another sender, a
warning appears. If another system manages your calendar or you may not
create your own appointments, only the reply is sent.

## Formatted text and templates

In the compose dialog you can use bold, italic and underline, lists and
links. Links are only possible with “https:” or “mailto:”. Pasted
content is cleaned, and WorkDiary creates the plain-text part of the
message itself.

You insert templates while composing. Personal templates are visible
only to you; shared templates are maintained by anyone with the billing
permission. Attachments of a template are copied into the draft.
Placeholders are filled for the first recipient if that recipient is a
customer you are allowed to see.

You choose priority and read receipt per message. Whether a receipt
arrives is up to the recipient. If someone requests a read receipt from
you, WorkDiary never answers it on its own.

## Send later and undo

With “Send later” you choose a send time in your local time, at most one
year ahead. Until then the message waits in the outbox and the draft is
locked; you cancel the sending in the outbox. If a scheduled message is
more than 24 hours overdue, for example after an outage, WorkDiary no
longer sends it on its own; the outbox shows it for your decision. If
you lose the Send permission, your scheduled messages are not sent
either.

After “Send” you have 10 seconds to click “Undo”. After that the
message is with the mail server, and there is no recall.

## Rules and quick actions

You set up rules in the mailbox page menu under “Rules and quick
actions”. A rule works on its own after every sync on new messages in
the inbox, from the moment it is saved. A quick action is personal and
only runs when you click it on a message.

Conditions check sender, recipient, subject and whether there is an
attachment; all or at least one of them must match. As an effect a rule
files the message to a customer or project record, creates a task,
forwards it, sets a category, assigns it in a shared mailbox, flags,
moves or archives it. Forwarding requires the Send permission. “No
further rule afterwards” ends the chain, as does a rule that moves the
message.

The dry run shows the matches among the last 200 messages in the
inbox without changing anything. Each rule shows whether it runs in
WorkDiary or at the provider; rules at the provider can only be read
here and are not available for IMAP. A message is filed only once per
record, whether by rule or quick action. Nothing is ever forwarded to
the mailbox's own address, and a rule skips your own sent messages. A
rule runs with your permissions; without access it pauses, and errors
appear in the “Runs” column.

## Out of office

You set the automatic out-of-office reply for a personal Microsoft 365
mailbox under “Out of office” in the mailbox page menu. When you first
switch it on, Microsoft asks once for your consent to the mailbox
settings. From WorkDiary an out-of-office period always has a start and
an end; what you see is the actual state at the provider. If someone
changed the reply in Outlook in the meantime, you get a notice instead
of a silent overwrite. An active holiday automation is shown as well.

On the categories page you can take over the colours of your Outlook
categories with Microsoft 365.

## Delegations

Under “Delegations” in the mailbox page menu you grant a delegation for
a shared mailbox or your calendar. In a mailbox the delegate receives at
most Read, Edit and Send, never Manage; in the calendar you choose the
scope. An end date is required, at most 366 days ahead, and the
delegation applies until the end of the chosen day. “End” takes effect
immediately for both sides. A delegation in the HR area grants no
rights to mail or calendar.

## Migration and export

Under “Migration and export” in the mailbox page menu you take over data
from your previous program: messages (.eml, .msg, .mbox or ZIP), contacts
(vCard or CSV), calendar (ICS), tasks (CSV from Outlook or ICS) and notes
(TXT or ZIP). A preview first shows all entries; you deselect what should
not be taken over, save the selection and start the import. Entries that
already exist are skipped: messages by their message ID, appointments and
tasks from ICS by their UID, contacts by email or name.

Messages go straight into the chosen folder at the provider. Microsoft
365 offers no way to do this; there you take over messages via IMAP or
in Outlook. If the connection drops, the run pauses, and “Resume”
continues at the same point. Failed entries are listed with their
reason; “Retry failed entries” repeats only those.

An .mbox file holds a whole folder, for example from Thunderbird or a
Google export; each message in it becomes an entry of its own.
Thunderbird keeps folders as files without an extension in the profile
folder (such as “Inbox”): copy the file and add “.mbox” to its name. A
message that is too large or damaged is listed with its reason in the
preview; the others are still imported. WorkDiary does not read PST
files; save the messages in Outlook as .msg or .eml first.

Tasks become private follow-ups. From an .ics file WorkDiary takes the
tasks (VTODO) with due date and completion status; priority and
categories are added to the text of the note. A due time of 23:59:59
counts as “due on that day”. Import appointments in the same file under
“Appointments”. Outlook itself does not export tasks as .ics; such files
come from tools like Outlook CalDav Synchronizer or from Thunderbird.

The export packs the messages of a folder in the selected period as .eml
files into a ZIP. You export contacts and calendar via the address book
and the calendar subscription. Uploaded files are stored encrypted and
deleted 30 days after completion, unfinished runs after 14 days without
change.
