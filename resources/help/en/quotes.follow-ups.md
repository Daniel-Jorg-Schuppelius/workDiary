---
title: "Quote follow-ups"
topic: quotes.follow-ups
version: 3
keywords:
    - chase quote
    - follow up on quote
    - quote reminder
    - open quotes
    - pending quotes
    - win rate
    - hit rate
    - conversion rate
    - quote tracking
    - follow-up date
    - won and lost quotes
audience: []
modules:
    - module.vertrieb
related:
    - quotes.overview
    - contacts.manage
    - admin.text-blocks
---

The follow-up list shows sent quotes whose follow-up date has been reached —
kept separate from the document feed, which is bounded by a date range and
would let an overdue quote slip out of sight.

**Date:** On sending, the follow-up date is prefilled automatically (working
days after dispatch, configurable under *Settings → Quotes*). An existing
date is never overwritten. The date can be postponed at any time, for
example when the customer asks for more time.

**Responsible:** Choose who follows up in the “New offering” dialog and when
setting the follow-up date. Without a choice, the person who created the quote
follows up. The reminder goes to the responsible person, and “Mine only” shows
their quotes.

**Following up:** Recording the contact creates a communication note in the
customer file — that is where it will be looked for later, not in a separate
quote history. The next date can be set right away.

**Reminder:** The nightly deadline scan reports due and overdue follow-ups
through the notification rules. Accepted and rejected quotes no longer
appear in the list.

**Win rate:** Under “Win rate” WorkDiary shows, for the selected period, how
many quotes were won, lost or expired — by count and by net volume, per
customer or per responsible person. Only the latest version per quote number
counts. The decision date applies, for expired quotes the end of validity.
Open quotes are not part of the rate and are shown separately.

**Follow-up email:** **Send email** opens the send dialog with the “Follow-up” text
block. The quote is attached as a PDF. WorkDiary records the email as a communication
note in the customer file and sets the next date if you enter one; without a date the
follow-up is completed.
