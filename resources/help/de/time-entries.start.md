---
title: "Zeiterfassung starten"
topic: time-entries.start
version: 4
keywords:
    - Stoppuhr
    - Timer starten
    - Zeit stoppen
    - Arbeitszeit erfassen
    - Stunden buchen
    - Zeit buchen
    - Stempeluhr
    - einstempeln
    - Arbeitszeiterfassung
    - Zeiterfassungspflicht
    - Stundenerfassung
    - neuer Zeiteintrag
audience: []
schema: process
related:
    - time-entries.edit
    - time-entries.day-close
    - diary-entries.create
    - reports.customer-analysis
---

## Zweck und Hintergrund

Die Zeiterfassung hält fest, wann und woran gearbeitet wurde — als
Grundlage für Zeitkonten, Lohn und die Abrechnung gegenüber Kunden.
Die systematische Erfassung ist für Betriebe verpflichtend; WorkDiary
erfüllt das mit Stempeluhr, Zeitbuchungen und nachvollziehbaren
Korrekturen.

## Voraussetzungen

- **Beginn** (Datum + Uhrzeit) — läuft die Stopuhr, bleibt das Ende
  offen.
- Ein **Projekt** oder **Kunde** für die Zuordnung.
- Eine **Tätigkeitskategorie**.
- Für Zeitkonten: ein hinterlegtes Arbeitszeitmodell.

## Empfohlener Ablauf

1. Starten Sie über **Neu …** → **Zeiteintrag** in der Seitenleiste oder
   über die **Stopuhr** (auch als Dashboard-Kachel).
2. Ordnen Sie die laufende Zeit einem Kunden, Projekt oder Auftrag zu — die
   Zuordnung lässt sich später ändern.
3. Beim Stoppen entsteht die Zeitbuchung; prüfen Sie sie in der
   Wochenansicht und teilen Sie sie bei Bedarf.
4. **Pausen** tragen Sie separat über die Tagesabschluss-Ansicht ein,
   nicht über den Zeiteintrag.

![Heute-Ansicht mit Timer-Zeile, Tagesbilanz und Stempeluhr](media/zeit/heute-erfassung.png)
*Die Heute-Ansicht: Timer starten, Soll/Ist-Bilanz und die Stempeluhr auf einen Blick.*

**Ohne Verbindung:** Die Eingabeleiste auf „Heute“ speichert Buchungen mit Dauer oder Von/Bis auch ohne Netz und überträgt sie beim nächsten Kontakt — mit denselben Regeln wie online. Ist der Tag bis dahin abgeschlossen oder fehlt das Projekt, wird die Buchung nicht still verworfen, sondern erscheint als Konflikt unter „Offline-Änderungen“. Den Timer gibt es offline nicht.

## Beispiel aus der Praxis

Ein Techniker startet morgens die Stopuhr auf „Wartung Serverraum ·
Müller GmbH", fährt mittags zum nächsten Kunden und bucht dort neu.
Abends sitzt jede Stunde am richtigen Auftrag — der Tagesabschluss
ergänzt nur noch die Pause.

## Typische Fehler

- **Ende „schätzen"** statt die Stopuhr laufen zu lassen — Korrekturen
  kosten mehr Zeit als das Stoppen.
- **Pausen in den Zeiteintrag schreiben:** Pausen gehören in den
  Tagesabschluss, sonst stimmen Zeitkonto und Abrechnung nicht.
- **Alles auf einen Sammelkunden buchen:** Ohne echte Zuordnung ist
  die Zeit später nicht abrechenbar.

## Auswirkungen und nächste Schritte

Jede Buchung fließt in Zeitkonten, Auswertungen und die offenen Zeiten
der Abrechnung. Als Nächstes: Buchungen in der Wochenansicht prüfen,
den Tagesabschluss führen und Korrekturen über den vorgesehenen
Korrekturweg statt per Neuanlage erledigen.
