---
title: "Altsystem (Legacy)"
topic: legacy.overview
version: 12
keywords:
    - Klassische Ansicht
    - altes System
    - Vorgängersystem
    - Altdaten
    - Datenübernahme
    - Datenmigration
    - Notdienstplan
    - Bereitschaftsplan
    - Callcenter-Login
    - Altsystem-Archiv
    - alte Tagebucheinträge
    - Altsystem-Benutzer
    - Zentrale
    - Legacy-Modus
    - Support-Portal
    - Portalkunden
    - Kundenaufträge im Altsystem
    - Mail-Hinweis
related:
    - auth.login
    - admin.tenants
---

Der Legacy-Bereich ist eine Brücke zum Altsystem. Er stellt Daten und
Funktionen der früheren Anwendung weiterhin bereit, bis sie vollständig
in WorkDiary überführt sind. Der Zugang ist nur für Nutzer mit einer
zugeordneten Altsystem-Kennung sowie für Administratoren möglich.

Der Bereich umfasst:

- **Tagebuch**: Wochenansicht sowie Anlegen, Bearbeiten und Löschen von
  Altsystem-Einträgen.
- **Notdienst und Bereitschaft**: Planung und Pflege der Notdienst- und
  Bereitschaftseinträge.
- **Archiv**: Lesezugriff auf archivierte Tagebuch-Einträge inklusive
  Wochenansicht und Einzelansicht; Archivläufe können angestoßen werden.
- **Nutzerverwaltung**: Verwaltung der Altsystem-Benutzer.
- **Callcenter**: Eigener Login mit Notdienstplan für den
  Callcenter-Zugang.
- **Support-Portal**: Aufträge und Zugänge der Kunden aus dem Kundenportal
  des Altsystems.

Lese-Funktionen wie Wochen- und Archivansicht sind stets verfügbar.
Schreibende Aktionen (Anlegen, Bearbeiten, Löschen) sowie die
Passwortänderung im Altsystem sind nur freigeschaltet, wenn der
Schreibzugriff auf das Altsystem aktiviert ist. Für Administratoren gibt
es zudem ein Migrations-Dashboard, um Daten aus dem Altsystem zu
übernehmen.

## Zentrale und Mitarbeiter

Im **Legacy-Modus** – umschaltbar im Benutzermenü (Klick auf Ihren Namen in der
Kopfzeile), sofern Sie Zugang zu beiden Bereichen haben – zeigt die
Hauptnavigation **Wochenansicht**, **Arbeitsliste** und **Zentrale**.

**Zentrale** ist das Lagebild des Altsystems:

- Kacheln **Probleme**, **Offen**, **Bestätigt** und **Erledigt (7d)** sowie
  **Überfällig**, **Heute fällig** und **Nächste 7d**; ein Klick öffnet die
  Arbeitsliste mit dem passenden Filter.
- Der **Wochenplan** mit **Notdienst** und **Bereitschaft**, beginnend mit
  gestern; geblättert wird mit **Vorherige Woche**, **Nächste Woche** und
  **Aktuelle Woche**.
- **Wochenende & Feiertage**, **Neue Einträge (14 Tage)**, **Top
  Verantwortliche (offen)**, **Nächste Feiertage (30 Tage)** und **Offene
  Meldungen**.

Die Dienstpläne sieht jede Person. Die Tagebuchdaten aller Personen sehen
Altsystem-Administratoren, der Plattformbetrieb und die Rolle **Buchhaltung**,
alle anderen nur ihre eigenen. Der Callcenter-Login führt auf dieselbe Seite.

**Neuer Eintrag** steht allen zur Verfügung, deren Benutzerkonto mit einem Konto
des Altsystems verknüpft ist; Einträge für andere Personen legen nur
Altsystem-Administratoren an. Archivierung, Notdienst und Bereitschaft pflegen
Altsystem-Administratoren und der Plattformbetrieb.

**Mitarbeiter** erreichen Sie im Legacy-Modus über das gleichnamige Symbol in
der Kopfzeile; die Seite listet die Benutzer des Altsystems mit **Name** und
**E-Mail**:

- **Neuer Mitarbeiter** legt eine Person mit **Name**, **E-Mail** und
  **Passwort** an; beim Bearbeiten bleibt das Passwort unverändert, wenn das
  Feld leer bleibt.
- Die ersten drei Konten des Altsystems (Administratoren) erscheinen nicht und
  lassen sich hier nicht ändern.
- **Löschen** ist nur möglich, solange zu der Person keine Tagebuch-,
  Notdienst- oder Bereitschaftseinträge bestehen.
- Anlegen, Ändern und Löschen setzen den Schreibzugriff auf das Altsystem
  voraus.

**Berechtigung:** Die Seite **Mitarbeiter** öffnen Altsystem-Administratoren
und der Plattformbetrieb; die Administratorrolle der Organisation allein
genügt nicht.

## Support-Portal

**Support-Portal** in der Hauptnavigation des Legacy-Modus zeigt die Aufträge,
die Kunden im Kundenportal des Altsystems erteilt haben:

- Gefiltert wird nach **Jahr** (vorgewählt ist das jüngste Jahr mit Aufträgen),
  **Kunde** und Suchtext; die Kacheln **Neu**, **Gesichtet**, **Termin
  festgelegt**, **Termin verstrichen**, **Erledigt** und **Archiviert** filtern
  die Liste.
- **Bearbeiten** pflegt Kunde, Telefon, Objekt, Auftragstext, **Termin**,
  **Mechaniker**, **Nachricht für den Kunden**, **Notiz intern**, **Dauer** und
  **Status**. Ein neuer Termin setzt den Status auf **Termin festgelegt**, sofern
  nicht erledigt oder archiviert gewählt ist. Die Nachricht sieht der Kunde, die
  Notiz nicht.
- **Auftrag anlegen** erfasst einen Auftrag für einen Kunden, etwa nach einem
  Anruf.
- **Mail-Hinweis** schaltet die Benachrichtigung bei neuen Kundenaufträgen und
  legt den Empfänger fest.
- **Archiv** listet archivierte Aufträge; **Archivieren** verschiebt Aufträge mit
  dem Status **Archiviert** vor einem Stichtag dorthin. Kunden sehen sie danach
  nicht mehr.

**Portalkunden** (ebenfalls ein Symbol in der Kopfzeile) verwaltet die Zugänge
der Kunden mit **Firma**, **Benutzername** und **Passwort** (4 bis 10 Zeichen).
Kunden mit laufenden Aufträgen lassen sich nicht löschen.

Die Anmeldeadresse für die Kunden steht oben auf der Seite **Portalkunden**;
**Kopieren** übernimmt sie in die Zwischenablage.

Kunden melden sich auf der eigenen Anmeldeseite des Kundenportals an, sehen nur
ihre eigenen Aufträge mit Termin und Antworten, erteilen neue Aufträge und
ändern ihr Passwort. Ist der Schreibzugriff auf das Altsystem aus, ist das
Portal nur lesbar.

**Berechtigung:** Support-Portal und Portalkunden öffnen Altsystem-Administratoren
und der Plattformbetrieb.

## Klassische Ansicht

Wer die Masken der alten Portale gewohnt ist, schaltet mit **Klassisch** neben
dem Benutzermenü auf deren Aufbau um – für Tagebuch, Callcenter und Support-Portal
zugleich; **Neu** wechselt zurück. Das alte Menü steht dann in der Kopfzeile der
App an Stelle der neuen Navigation; darunter folgen die alten Begriffe und die
gelbe Fläche, aufgefrischt mit heutiger Schrift, Symbolen und Farbpunkten für den
Status:

- **Tagebuch** zeigt die Woche wie früher: Das Büro sieht je Tag alle Mitarbeiter
  mit den Stunden von 7 bis 21 Uhr, ein Klick auf einen Namen legt einen Eintrag
  an; Mitarbeiter sehen ihre eigene Woche. Bereitschaft und Notdienst färben die
  Spalten, die Farbe neben dem Auftrag zeigt den Status.
- **Überblick** fragt zuerst nach dem Zeitraum (ab heute oder bis heute) und dem
  Status und zeigt dann die Liste.
- Datum und Uhrzeit eines Eintrags wählt man im Kalender des Browsers. Mitarbeiter
  **antworten** (das meldet ein Problem) oder setzen **gelesen** und **erledigt**.
- **Mitarbeiter**, **Bereitschaft**, **Notdienst**, **Archiv**, **Löschen** und
  **Passwort** folgen den alten Masken; **Löschen** verschiebt ältere Einträge
  oder alle Einträge eines Mitarbeiters ins Archiv.
- Das **Callcenter** zeigt den Notdienstplan von gestern bis in fünf Tagen, den
  heutigen Tag gelb.
- Das **Support-Portal** zeigt den Status als Farbpunkt mit Text; der Termin
  besteht aus Datum und Stunde.

Die gelbe Fläche füllt den Bildschirm. Lange Tabellen scrollen in ihrem Kasten:
Listen behalten ihre Kopfzeile, das Wochenraster die Spalte mit Datum und Stunde.
Passwort und Abmelden erreicht man über das Benutzermenü.

Ohne Konto in der App (Kundenportal, Callcenter) sitzt der Umschalter oben rechts.
Daten und Rechte sind dieselben. Die Wahl gilt für den Browser, die Vorgabe legt
der Betrieb fest. Urlaub und die Archivliste gibt es nur in der neuen Ansicht.
