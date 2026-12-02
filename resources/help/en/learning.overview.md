---
title: "Learning platform"
topic: learning.overview
version: 8
keywords:
    - e-learning
    - LMS
    - online course
    - create a course
    - quiz
    - exam
    - question bank
    - certificate
    - gradebook
    - skills matrix
    - online training
    - LearnDash import
    - course catalogue
audience: []
related:
    - training.overview
    - safety.overview
    - learning.standards
    - learning.subtitles
---

The learning platform answers **how people learn and are assessed**. *What*
someone owes by when stays in training management — the two interlock without
duplicating each other.

## Building courses

All courses are in the **Learning** → **Course catalogue** menu, as a list or
as tiles and with the filters **Type**, **Category**, **Tags** and **Status**.
With the **Create and edit learning courses** permission you add a new course
there via **Create course**.

A course consists of sections and learning units. A unit is either content, a
quiz, an assignment, a classroom event or external material. Content is built
from blocks (text, heading, callout, checklist, image, gallery, file, video,
audio, embed, code, accordion, table, knowledge article, procedure,
comprehension question, divider) — free-form HTML is deliberately not
available.

**Every block works without sight, hearing or a mouse.** Images and every
gallery image need an alternative text, audio needs a transcript, and table
columns need headers. Accordions and the answer to a comprehension question
open with the keyboard. A comprehension question is not graded: in the editor,
correct answers start with `*`. The procedure block shows the valid version of
a procedure; it is started from a diary entry.

**Embeds require an allowed host.** The application's security policy would
otherwise block foreign pages silently inside the course, so the editor
rejects a non-allowed host visibly and immediately. Allowed hosts are
maintained in the settings.

**A video can carry a required share.** In the field "Minimum watched (%)"
you define how much of an uploaded video must have been watched before the
unit can be completed. Only sections that were actually played count —
skipping ahead and jumping do not, and the same passage counts once. The
status is shown below the video ("Watched: 40 % – required: 80 %");
"Mark as done" stays locked until then. Only the share reached per person and
video is stored, no playback trace. A required share cannot be set for
external embeds because their progress cannot be measured; access without a
user account does not play videos and cannot complete such units.

When a video is selected, the editor states the **expected storage**: the
original plus the converted renditions. Everything counts towards the storage
quota — so the order of magnitude is known before the upload, not only at the
quota.

The unit kinds **Procedure**, **Survey** and **External** point to a target
outside the course; you choose the reference when creating the unit, where it
is mandatory. A procedure unit counts as done as soon as the person completes
a run of the chosen procedure template (as executing or assigned person). A
survey unit opens the chosen questionnaire; submitting it completes the unit.
An external unit names an address, and the person confirms "done" — optionally
only with an uploaded proof, which the participant list of the course offers
for download. These units cannot be ticked off by hand; they are not available
in the customer portal or with access without a user account.

A course can have **prerequisites** (all, or one is enough): they block the
start, not the assignment — mandatory enrolments are exempt. An **exam without
course** is a course of type “exam” with exactly one quiz unit; whoever passes
is credited with the configured target course — with the same feedback into
certificate, instruction record and qualification.

With **Fixed order**, a course releases each unit only once the previous one is
completed; locked units show “After the previous unit”. A release date on the
unit applies in addition.

Coming from LearnDash, take over the **export ZIP** (**Course catalogue** → "LearnDash import"): courses, lessons, topics and quizzes are created as drafts, questions land in the catalog with their category. Images and media are not copied (placeholders to fill in), lesson videos only from allowed hosts. Completed courses are recorded as "imported" enrollments for people with a matching e-mail — without certificate and without instruction record, because an imported completion is no proof of its own. The dry run shows beforehand what would be created.

The editor uploads large files in parts. If the connection drops, saving again resumes from the first missing part; parts that are never completed are deleted after one day.

## Releasing freezes the content

Releasing creates a course version holding a snapshot of the entire content.
Ongoing participations stay on their version — the material does not change
under someone who is halfway through. After release the content is locked;
corrections go through a follow-up version.

If the course is linked to a training course, the release also writes the
course version there. The later record then carries the same version number.

Course options control the flow: a **release schedule** (days after enrollment
and/or a fixed date — the later one applies) locks a unit until that day at
every completion point — player, portal, external access and offline sync —
not only in the display. A **minimum dwell time** counts from first opening the
unit or via learning time. **Preview units** are readable in the portal without
enrollment (text only). **Categories** from the settings order the catalog, **tags** add a cross axis and stay
editable after release;
**availability window** applies only to self-enrollment — management may
still assign. The **enrollment limit** also applies to assignments by
management; only mandatory enrollments bypass it.
Assignments carry **file rules** (extensions, count, size — never looser than
the system) and optionally an **auto-approve** with full points, which excludes
the four-eyes principle.

A unit’s release schedule can also name a **predecessor unit** and a **classroom session** of the course. With a predecessor, the unit opens only once that unit is completed (note “After …”). With a classroom session, it opens on the session’s day and moves along if the session is rescheduled. Of days, date and session, the latest applies.

In **participant management**, **Move to version …** moves all open enrolments to the current course version. The preview shows, per starting version, which units stay unchanged, have changed, are new or are removed. Progress is kept for every unit both versions contain; new mandatory units are open afterwards. The change is recorded with its reason in the history of each enrolment; completed enrolments stay on their version.

## Learning time is working time

Safety instruction must take place **during working hours** (section 12 (1)
ArbSchG). Every course therefore carries a time policy:

- **During working hours only** (default for mandatory courses): starting
  outside is refused.
- **Always counts as working time**: for instructed further training.
- **Outside only with approval**.
- **Voluntary, unpaid**: only for genuine extras — blocked for courses tied
  to mandatory training.

Learning time **inside** working hours is not counted twice; it is already
recorded through attendance. Learning time **outside** creates an attendance
span so that rest periods, maximum working hours and night work are checked.

## Quizzes

An attempt freezes the questions asked. If a question changes later, an old
result remains explainable — which is exactly what an auditor asks after an
incident. Attempts are never deleted; a correction is placed next to the
original value instead of replacing it.

Essays are graded by a human. The AI drafts courses and questions and answers
learner questions within the course context — **it must not grade or
decide**.

Questions live in the organisation's **question bank** (menu “Learning” →
“Question bank”) with category and short name; a quiz points to bank
questions and the same question may appear in several quizzes. In addition to
the fixed list, **draw rules** pick a number of random questions from a
category per attempt (“5 from fire safety”). Removing a question from a quiz
keeps it in the bank; only unused questions can be deleted — and a taken
attempt always keeps its own copy of the questions.

The quiz flow is configurable per quiz: all questions on one page or one
question per page, allow going back and skipping, required answers, result
texts per percentage range and a hint per question. Answers are saved as you
change them — nothing is lost after a connection drop; once the time limit has
passed only what was saved in time counts. The question overview shows
answered and flagged questions.

Graders can open the **attempt record** (questions of the frozen copy, given
answers, points, corrections) — every view is logged. Each quiz has
**statistics** (attempts, pass rate, time taken, error rate per question — rates
only from the minimum group onwards). From the participant list an **extra
attempt** can be granted despite attempt limit or waiting period, exactly once
and with a reason.

The **gradebook** per course shows learners × components. Without components it adds the points of quizzes and assignments; if trainers define **components** (quiz, assignment, manual grade) they can assign weights — all adding up to 100 or none at all. Manual grades are additive: a correction is a new entry, the latest counts. The **report card** (PDF) and the CSV export come from the same calculation; while something is still open the report card is marked as preliminary.

You maintain the **grading scale** in the learning platform settings: one
level per line in the form "label = minimum percent", or a template (school
grades 1–6, letters A–F, passed/failed) that you adjust afterwards. The
highest level whose minimum percent is reached applies; without a scale,
gradebook, CSV and report card show the percentage only.

The **qualification dossier** (Learning → Qualification dossier) can be
narrowed down by team, single person, project and site; the selections work
together. Selecting a single person is only available in the named dossier
(with a stated reason). A project comprises its individual members and the members of its
teams; a person is deployed at a site if they clocked in or out at one of the
site's checkpoints within the period or hold an access medium for the site. People who were employed at
the start of the period and have since left appear in the dossier marked
"left on …" — what counts is the status on the reference date. The entry and
exit dates decide; without an exit date, the day the account was locked.
Customers' portal accounts are not part of the dossier. With a stated
reason the dossier is also available as a **ZIP**: the dossier as PDF and
JSON, every certificate as its own PDF file and an index file (CSV) that maps
every line to its file. With more than 300 certificates, narrow the
selection.

Refinements per question: answer options can carry **their own points** (“Label {3}”, negative allowed) — the chosen option then counts instead of all-or-nothing; a **self-assessment** is a scale without a correct answer, the chosen level is the score; an **essay** accepts text, a file or both — the file is available in grading. Per quiz, passing can additionally be required **in points**, and the subset per attempt can be set **as a percentage** of the available questions.

**Import questions** in the question catalogue reads questions from a CSV or Excel file. The columns **kind** (type, as a short code such as single or as its label) and **prompt** are required; **options** holds the answer lines one below the other in a single cell, written as in the editor. **title**, **category** (missing categories are created), **points**, **explanation** and **hint** are optional. The same question (type and question text) is skipped on a second run; hotspot questions need an image and cannot be imported from a file.

A **time limit per question** paces the exam: questions come one at a time without going back. When a question’s time runs out, the answer is saved and the next question is shown; the sum is also the overall time limit. As a **reasonable accommodation**, participant management sets a **time extension** in percent per person, with the reason recorded in the history. It applies to the overall limit and to the time per question.

If the last permitted attempt is failed and no attempt waiver is open, the person and their team lead receive the notification **Exam finally failed**. The enrolment stays open so that an attempt waiver remains possible.

## Records

A passed course takes effect in exactly one place: certificate with
verification code, instruction record in the safety register, fulfilled
training obligation and extended qualification. No second record world is
created.

Certificates can be verified through a link. The verification page shows
course, date, validity and issuer — the name only abbreviated.

**Revoking a certificate:** The participant list of a course shows the
certificate number next to the person. With the right **Manage learning** you
revoke a wrongly issued certificate there via "Revoke certificate" — the
reason is mandatory. The revocation cannot be undone: verification page,
machine-readable credential, printout and qualification dossier show it from its
point in time, the person is notified with the reason, and a mirrored
mandatory credential of the subcontractor ends on the same day. Instruction
record and qualification remain in their registers and are corrected there.
You revoke the **access link** of an external person in the same place via
"Revoke access link"; it stops working immediately.

Learning data belongs to the person: the **data subject report** (data
protection module) lists enrollments, quiz attempts, certificates, learning
time and bookings as counts with a date range — never question texts or
answers. The **retention review** proposes finished enrollments without a
certificate for deletion once the regional period has passed (attempts and
learning time go with them); certificates stay longer because they serve as
proof and are then reduced to initials — the verification link keeps working.

Next to the verification address and code, the certificate carries a **QR code** that leads straight to the verification page on a phone.

## Competencies

The **competency matrix** (Learning → Competencies) shows the level
each person has reached for every competency. Levels arise in two ways: a
course linked to a competency grants its level on completion — repeating it
never lowers the level, and for courses with a validity period the level is
only granted for that period. An **assessment** by learning management, on the
other hand, may also lower a level.

A **required level** can be set per role. If a person falls below it, the
matrix marks the gap; expired levels do not count. Competencies block nothing —
blocking remains with qualifications.

## Who learns

Besides employees, customers can learn through the portal and external
participants without a user account. External people receive a time-limited
one-time link; their record is the same as an internal one.

The participants of a course are managed from the course record under
“Participants”: enrol people from the organisation or external persons, change
due date and access with a reason, cancel (never mandatory enrolments) and
create the access link for externals — a new link invalidates the old one. A
confirmed booking sends the link automatically.

The **learning platform settings** (**Course catalogue**, management right) hold
the switch for points and leaderboard, the allowed embed hosts and the
**trainer view**: when enabled, people with authoring or grading rights see only
courses they own or are assigned to as trainers — course catalogue, grading cockpit,
quiz statistics and course analytics follow the same rule. Management still
sees everything.

In the player every learner keeps **private notes** on a unit or the course —
visible only to themselves, not even to administrators, and absent from the
activity search; "My courses" collects them. A **question to the trainer** goes
to the responsible person and the course trainers: as a ticket with the
helpdesk module, otherwise by e-mail — both are notified as well. Two dashboard
tiles (hidden by default) show your own open courses and the grading backlog;
the activity search finds released courses — learners their own, authors all.

The **Course catalogue** can be shown as a list or as tiles (the choice is stored per person) and carries a **star rating** from course feedback — only from five answers, so nothing can be traced back to individuals. The portal additionally shows the **price** from the linked article. In the player, **focus mode** hides the sidebar; "Duplicate" creates a new draft from a course — learning material yes, enrollments and records no.

External participants with a due date receive two **deadline reminders** by email: one within the lead time of the deadline check and one on the day before the deadline, each with a fresh access link. If the due date changes, the reminders start again.

As the fifth assignment route, the automation **Enrol in course** enrols people in a chosen course — for **Employee created** the new person, for **Equipment checked out** the person receiving the equipment. The enrolment carries the source “Rule”.

The **learning streak** can be switched on in the settings: under “My training”, each person sees on how many days in a row they completed a unit — only for themselves, without comparison to others. **Print configuration** (course catalogue, menu) creates a PDF with date and **configuration version**: the organisation’s switches, the learning time rule per course and the retention periods, for example as an annex to a works agreement. Every change to the settings increases the version and is recorded with before and after values in the audit log.

## Learning paths

A learning path sets a sequence of courses with deadlines – intended for
onboarding. It is not a second catalogue of mandatory training: mandatory
training and its targets remain in training management. You find learning
paths under **Learning** → **Learning paths**.

**Create path** (at the top of the page): **Course code** (the path's short
code) and **Title** are required, **Target role** and **Duration (days)** are
optional. The list below shows **Course code**, **Title**, **Target role** and
the number of **Stations**; clicking the title opens the path.

In the path:

- **Add station**: choose a **Course** and optionally enter **Due in (days)**.
  New stations are appended at the end; **Remove station** deletes a station
  from the path.
- **Assign path**: choose an active person in your organisation. For every
  station a regular enrolment in the course is created, all at the same time;
  an existing enrolment is left untouched. The usual assignment notifications
  apply to new enrolments.

**Deadlines:** a station's deadline counts from the day of assignment, not
from the end of the previous station – if someone gets stuck at one station,
the rest of the path does not shift. If a station has no deadline of its own,
the path's **Duration (days)** applies; if that is missing too, the enrolment
has no due date.

**Assign by target role** (button in the list) assigns every path with a
target role to all active people with that role. As target role you enter the
role identifier as it also appears in the requirement matrix. The run can be
repeated as often as you like: anyone already enrolled is not enrolled twice.
The message states the paths checked and the enrolments newly created.

**Limits:** courses that have not been released yet are skipped when
assigning. If a course in the path has reached its enrolment limit, the
assignment stops with a message.

**Permission:** **Manage learning (assignments, groups, catalogue)**.

## Analytics and codetermination

Course analytics show rates and outliers, not personal profiles. Rates appear
from five enrolments onwards so that individuals cannot be inferred. The export
as PDF, CSV or Excel keeps the same threshold and requires the permission
**Export reports**; administrators can always export. Points,
badges and the leaderboard are off by default; the leaderboard additionally
shows only those who explicitly agree.

Notifications follow the organisation rules: assignment, due soon, overdue
(with escalation), submission received, grading available, certificate,
promotion from the waiting list, booking decision and learning-time
approval. The AI has three entry points — outline draft and question draft
in the editor, tutor in the player — and only suggests; adoption and grading
are done by hand. Points and badges appear under “My training”; the
leaderboard lists only people who opted in themselves.

**Guest access with media:** External participants without a user account see all content blocks as in the player — images, files, audio and videos load through their access, links to internal pages are omitted. Videos with a required share still cannot be completed there.
