---
title: "Urlaub & Krankheit"
topic: absences.manage
version: 5
keywords:
    - Abwesenheit
    - Urlaubsantrag
    - Urlaub beantragen
    - Urlaub genehmigen
    - Krankmeldung
    - krankmelden
    - Krankschreibung
    - Arbeitsunfähigkeit
    - AU-Bescheinigung
    - Fehlzeiten
    - Vertretung
    - Abwesenheitsverwaltung
    - Lohnfortzahlung
    - Fortsetzungserkrankung
audience: []
related:
    - planning.shifts
    - time-accounts.flex
    - reports.overview
---

Abwesenheiten beeinflussen Dienstplanung, Soll-/Ist-Vergleich und
Monatsfreigabe. Urlaub folgt einem Antrags- und Genehmigungsprozess;
Krankmeldungen werden mit Zeitraum und erforderlichen Nachweisen
dokumentiert.

Mitarbeitende erfassen den vollständigen Zeitraum. Zuständige prüfen
Überschneidungen, Vertretung und Restanspruch und genehmigen, lehnen ab
oder fordern eine Korrektur an.

Gesundheitsdaten sind besonders schutzbedürftig. Erfassen Sie nur notwendige
Angaben, beschränken Sie Anhänge auf erforderliche Nachweise und beachten Sie die
vorgegebenen Zugriffs- und Aufbewahrungsregeln.

**Eigener Antrag:** Über den eigenen Urlaub entscheidet niemand selbst, auch
keine Administration – außer es gibt in der Organisation sonst niemanden mit
dem Genehmigungsrecht; das Audit-Protokoll vermerkt diese Selbstfreigabe.

## Krankmeldung und Lohnfortzahlung

Im Dialog **Krankmeldung erfassen** wählen Sie zuerst die **Art**:
**Erstbescheinigung** für eine neue Arbeitsunfähigkeit oder
**Folgebescheinigung**, wenn eine Bescheinigung verlängert wird – dann wählen
Sie die **Vorausgehende Krankmeldung**.

Bei der Art **Erstbescheinigung** sehen Administratoren und Personen mit dem
Recht **Krankmeldungen verwalten** zusätzlich das Feld **Fortsetzungserkrankung
von**. Wählen Sie dort die frühere Krankmeldung derselben Person, wenn die
Krankenkasse bestätigt, dass es sich um dieselbe Krankheit handelt. Die
Krankheitstage zählen dann auf denselben Anspruch auf Lohnfortzahlung. Ohne
diese Bestätigung bleibt **Keine — neue Krankheit** ausgewählt.

So rechnet WorkDiary die Lohnfortzahlung nach § 3 EntgFG:

- Der Anspruch beträgt in der Standardeinstellung sechs Wochen, also 42
  Kalendertage Arbeitsunfähigkeit. Gezählt werden nur Krankheitstage, nie die
  Arbeitstage zwischen zwei Krankmeldungen.
- Krankmeldungen, die sich überschneiden, nahtlos aneinander anschließen oder
  Folgebescheinigungen sind, bilden einen Krankheitsfall – auch wenn während
  einer laufenden Krankheit eine neue hinzukommt.
- Eine neue Krankheit, die erst nach Arbeitstagen beginnt, startet mit vollem
  Anspruch.
- Bei einer Fortsetzungserkrankung entsteht für dieselbe Krankheit ein neuer
  Anspruch, wenn die Person – in der Standardeinstellung – sechs Monate lang
  nicht wegen dieser Krankheit arbeitsunfähig war oder seit Beginn der ersten
  Arbeitsunfähigkeit zwölf Monate vergangen sind.

Den Stand zeigt die Arbeitsliste im Bereich **Krank** unter **Lohnfortzahlung**
mit genutzten und verbleibenden Tagen. **Voraussichtliches Ende** erscheint nur,
solange die Krankmeldung läuft; ist der Anspruch verbraucht, steht dort das
Datum, seit dem er ausgeschöpft ist. Die Auswertung **Krankheiten** zeigt den
Stand je Person. Alle Angaben sind eine Orientierung, keine Rechtsberatung.

Tage mit Krankmeldung haben wie Urlaub kein Soll: **Arbeitszeitkonto**, **Arbeitsbilanz**, **Anwesenheit** und **Plan/Ist** zählen sie nicht als Minus. Stornierte Krankmeldungen zählen nirgends mit, auch nicht in Zeitkonten.

**Korrektur anfordern:** Solange noch keine Freigabe erfasst ist, geben
Zuständige einen ausstehenden Antrag mit **Korrektur anfordern** (Pfeil
zurück in der Zeile) und einem Hinweis zurück. Der Antrag steht dann auf
**Korrektur angefordert**; die antragstellende Person erhält eine
Benachrichtigung und einen Eintrag im Arbeitsvorrat, sieht den Hinweis im
Dialog **Urlaubsantrag bearbeiten**, ändert den Antrag und reicht ihn mit
**Speichern** neu ein. Bis dahin lässt er sich weder genehmigen noch
ablehnen; zurückziehen kann die Person ihn mit **Stornieren**.

**Nach der ersten Freigabe:** Bei zweistufiger Genehmigung zeigt der Antrag
nach der ersten Freigabe **Erste Freigabe erteilt**. Ab dann lässt er sich
nicht mehr ändern oder löschen, denn die Freigabe gilt genau diesem Zeitraum.
Für einen anderen Zeitraum stornieren Sie den Antrag und stellen einen neuen.
