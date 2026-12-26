---
title: "Auftrag anlegen"
topic: diary-entries.create
version: 7
keywords:
    - Zu vergeben
    - neuer Auftrag
    - Auftrag erfassen
    - Auftragseintrag
    - neuer Eintrag
    - Störungsmeldung
    - Wartungsauftrag
    - Serviceauftrag
    - Montageauftrag
    - Arbeitsauftrag
    - Auftragsbuch
    - Eintragstyp
    - Einsatz anlegen
    - Geplante Dauer
audience: []
schema: process
related:
    - protocols.create
    - time-entries.start
    - projects.manage
    - reports.entry-type-analysis
---

## Zweck und Hintergrund

Auftragseinträge sind das Auftragsbuch von WorkDiary: Jede Wartung,
Störung oder Montage bekommt einen Eintrag mit Kunde, Typ und Status.
Der Eintrag ist der Anker für Protokolle, Zeiten und die spätere
Abrechnung — und seine Statusübergänge bilden den Auftrags-Lebenszyklus
nachvollziehbar ab.

## Voraussetzungen

- Ein angelegter **Kunde** (Pflicht), optional ein **Projekt**.
- Passende **Eintragstypen** (z. B. Wartung, Störung, Montage) — sie
  pflegt die Verwaltung.
- Das Recht, Auftragseinträge anzulegen.

## Empfohlener Ablauf

1. Öffnen Sie **Neu …** → **Auftrag** in der Seitenleiste oder die
   Schnellaktion auf dem Dashboard.
2. Erfassen Sie **Kunde** (Pflicht) und ggf. **Projekt**.
3. Wählen Sie den **Eintragstyp** und beschreiben Sie den **Inhalt** in ein bis
   zwei Sätzen.
4. Verlangt der Eintragstyp eine **Adresse**, ist sie mit der Anschrift des
   gewählten Kunden vorbelegt — passen Sie sie nur bei abweichendem
   Einsatzort an. Das **Datum** im Abschnitt **Termin & Servicezeit** steht
   auf dem heutigen Tag, bei festem Zeitraum auf dem Tag des Beginns; bleibt
   es leer, gilt beim Speichern derselbe Vorschlag.
5. Optional: Im Abschnitt **Zeitraum** die **Geplante Dauer (HH:MM)** angeben,
   z. B. 1:30. Bleibt das Feld leer, gilt die Servicedauer eines disponierten Auftrags, sonst die Länge des Zeitfensters bzw. die
   Dauer des Termins. Sie ist der Plan in **Plan/Ist**, in der
   **Auftragstypanalyse** und in der **Personal-Kapazität**.
6. Statusübergänge laufen anschließend über das **Detail-Modal** — kein
   Massen-Update aus der Liste.

![Arbeitsliste des Auftragsbuchs mit Statuszählern und Einträgen](media/auftraege/arbeitsliste.png)
*Die Arbeitsliste: Statuszähler oben, darunter die Aufträge mit Status und Aktionen.*

## Stapel „Zu vergeben“

Ist der Stapel in der Organisation eingeschaltet, liegen offene Aufträge ohne
Zuständige unter **Zu vergeben** — ohne geparkte Aufträge und ohne Aufträge in
Prüfung. Die Reihenfolge: Frist, dann Startklar, dann seit wann der Auftrag
beginnen kann. **Nächsten nehmen** macht Sie für den ersten Auftrag zuständig,
den Sie nehmen dürfen; zwei Personen bekommen nie denselben. Ist einer
Eintragsart ein Team zugeordnet, nehmen nur dessen Mitglieder. Über **Zurück in
den Stapel** geben Sie einen Auftrag mit Grund zurück; Nehmen und Zurückgeben
stehen im Verlauf. Den Stapel schaltet ein, wer die Organisation bearbeitet
(**Stapel einstellen**); ausgeschaltet bleibt die Verteilung, wie sie ist.

## Beispiel aus der Praxis

Eine Störungsmeldung kommt telefonisch herein: Der Innendienst legt in
unter einer Minute einen Eintrag vom Typ „Störung" mit Kunde und
Kurzbeschreibung an. Der Techniker findet den Auftrag auf seiner Liste,
startet die Zeit darauf und hängt später das Protokoll an.

## Typische Fehler

- **Sammel-Statuswechsel erwarten:** Übergänge laufen bewusst einzeln
  über das Detail-Modal — das hält die Audit-Spur sauber und
  verhindert Sammel-Rücksetzer.
- **Kunde „Diverses" verwenden:** Ohne echten Kundenbezug fehlen
  später Auswertung und Abrechnung.
- **Inhalt als Roman:** Ein bis zwei Sätze reichen — Details gehören
  ins Protokoll.

## Auswirkungen und nächste Schritte

Mit dem Eintrag existiert der Anker für alles Weitere: Zeit darauf
buchen, bei Bedarf ein Protokoll erzeugen und den Status bis zum
Abschluss führen. Die Typen-Auswertung zeigt später, womit der Betrieb
seine Zeit wirklich verbringt.
