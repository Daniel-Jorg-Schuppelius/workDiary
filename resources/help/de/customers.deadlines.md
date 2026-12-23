---
title: "Kundenfristen"
topic: customers.deadlines
version: 2
keywords:
    - Kundenfristen
    - Fristen
    - Mandantenfristen
    - Umsatzsteuer-Voranmeldung
    - Dauerfristverlängerung
    - Lohnsteuer-Anmeldung
    - Zusammenfassende Meldung
    - Jahreserklärung
    - Beitragsnachweis
    - Beratungsbesuch
    - Leistungsumfang
    - Offenlegung
    - Hinterlegung
    - Jahresabschluss
    - Bescheid
    - Einspruchsfrist
    - Bekanntgabe
    - Eigene Frist
audience: []
related:
    - contacts.manage
    - work-queue.overview
    - delegations.manage
    - accounting.filings
---

Manche Fristen hängen nicht an einem Vertrag, sondern an Eigenschaften des
Kunden und am Gesetz: die Umsatzsteuer-Voranmeldung eines Kanzleikunden, der
Beitragsnachweis eines Lohnkunden, der Beratungsbesuch eines Pflegekunden.
workDiary rechnet diese **Kundenfristen** aus den Fristmerkmalen und dem
Leistungsumfang des Kunden, erinnert rechtzeitig und hakt sie ab, sobald der
passende Auftrag erledigt ist. Die Oberfläche sagt „Kunde“ – in einer Kanzlei
ist das der Mandant (in workDiary meint „Mandant“ die Organisation).

## Regelsätze

Ein **Regelsatz** enthält die gesetzlichen Regeln einer Branche. Er ist
eingeschaltet, wenn das Branchenprofil ihn mitbringt oder Sie ihn unter
**Kundenfristen › Einstellungen** einschalten.

- **Steuerberatung:** Umsatzsteuer-Voranmeldung (10. Tag nach dem Zeitraum,
  mit Dauerfristverlängerung einen Monat später), Sondervorauszahlung (10.02.
  bei monatlicher Abgabe mit Verlängerung), Lohnsteuer-Anmeldung (10. Tag,
  nie verlängert), Zusammenfassende Meldung (25. Tag, nie verlängert),
  Jahreserklärungen je Steuerart aus dem Leistungsumfang (beraten bis Ende
  Februar des übernächsten Jahres, sonst 31.07.; Übergangsfristen bis 2024)
  und – bei der Leistung **Lohn** – Beitragsnachweis und Fälligkeit der
  Sozialversicherung (drittletzter Bankarbeitstag, Nachweis zwei
  Bankarbeitstage davor). Fällt eine Steuerfrist auf ein Wochenende oder einen
  Feiertag **am Ort des Finanzamts**, gilt der nächste Werktag; bei mehreren
  Krankenkassen gilt der früheste Termin aller Bundesländer.
- **Ambulante Pflege:** Beratungsbesuch nach § 37 Abs. 3 SGB XI – Pflicht nur
  bei Pflegegeld und Pflegegrad 2 bis 5, einmal je Halbjahr; bei Pflegegrad 4
  und 5 auf Wunsch je Quartal. Den Pflegegrad liest workDiary aus der
  Klassifikation des Kunden.

## Fristmerkmale pflegen

Im **Cockpit des Kunden** zeigt die Karte **Kundenfristen** die Merkmale und
die nächsten offenen Fristen. Über **Fristmerkmale** öffnet sich der Dialog:
Er ist vorbelegt wie die geltende Fassung („wie Vorjahr“). Eine Änderung gilt
ab dem gewählten Tag und schließt die bisherige Fassung ab – vergangene
Fristen behalten ihre Grundlage. workDiary rechnet danach nur **offene**
Fristen neu; erledigte, verlängerte und vorab angeforderte bleiben, wie sie
sind. Was vor dem Stichtag der ersten Fassung fällig war, entsteht nicht.

Fehlt das **Bundesland des Finanzamts** oder der Einzugsstellen, rechnet
workDiary mit der Feiertagsregion der Organisation und markiert die Frist.

Unter **Leistungsumfang** stehen die Leistungen des Kunden (Eintragsart und
Produktgruppe, Pflicht oder Wahl, Periodenart, gültig ab/bis). Der Regelsatz
Steuerberatung liest daraus die Jahreserklärungen und die Lohnleistung; der
Leistungsplan zeigt sie je Periode.

Mit dem Stift ändern Sie eine Leistung: Produktgruppe, Pflicht oder Wahl,
Periodenart, Gültigkeit und Notiz – auch nachträglich. Ein leeres „Gültig bis“
öffnet eine beendete Leistung wieder. Die Eintragsart lässt sich nur ändern,
solange nichts an der Leistung hängt. **Löschen** ist für Tippfehler gedacht
und nur möglich, solange kein Auftrag, keine Angabe im Leistungsplan
(„entfällt“, „Unterlagen da am“) und keine erledigte oder bearbeitete Frist
aus der Leistung stammt; eine gelebte Leistung **beenden** Sie stattdessen.
Nach jeder Änderung rechnet workDiary die offenen Fristen des Kunden neu.

## Fristen bearbeiten

Ein Klick auf eine Frist öffnet sie mit Verlauf. Sie lässt sich als
**erledigt** vermerken, **verlängern** (neuer Termin und Grund), als **vorab
angefordert** kennzeichnen (das Finanzamt verlangt die Erklärung früher, § 149
Abs. 4 AO), **entfallen** lassen oder **wieder öffnen**. Ein abgeschlossener
Auftrag mit Periode erledigt die passende Frist von selbst – etwa ein Auftrag
**Beratungsbesuch** 2026-H1 den Besuch des ersten Halbjahrs oder ein Auftrag
**Lohn** März die Lohnsteuer-Anmeldung und die Beitragstermine März. Meldet
der Kunde die Lohnsteuer vierteljährlich oder jährlich an, erledigt kein
Monatsauftrag diese Frist: Erledigen Sie sie von Hand oder über einen Auftrag
**Voranmeldung** mit der Produktgruppe Lohnsteuer für das Quartal.

## Offenlegung des Jahresabschlusses

Der Regelsatz Steuerberatung führt die **Offenlegung** des Jahresabschlusses
für Kunden, die dazu verpflichtet sind: Kapitalgesellschaften und
Personenhandelsgesellschaften ohne natürliche Person als Vollhafter (§ 264a
HGB, etwa die GmbH & Co. KG). Die Frist endet **ein Jahr nach dem
Abschlussstichtag** (§ 325 Abs. 1a HGB), auch wenn dieser Tag ein Samstag,
Sonntag oder Feiertag ist – workDiary verschiebt sie nicht. Ein Stichtag
29.02. endet am 28.02. des Folgejahres. Kleinstkapitalgesellschaften
**hinterlegen** statt offenzulegen (§ 326 Abs. 2 HGB); die Frist heißt dann
„Hinterlegung“ und ist dieselbe.

In den Fristmerkmalen stehen dafür **Offenlegungspflichtig**,
**Größenklasse** und **Abschlussstichtag** (TT.MM, leer 31.12.). Bleibt
„Offenlegungspflichtig“ leer, erkennt workDiary eine Kapitalgesellschaft nur,
wo es sicher ist – an einer Handelsregisternummer der Abteilung B (HRB) oder
an der Rechtsform am Ende des Namens (GmbH, UG (haftungsbeschränkt), AG, SE,
KGaA) – und nur, wenn der Kunde die Leistung **Jahresabschluss** hat. Eine
GmbH & Co. KG erkennt workDiary nicht von selbst: Wählen Sie dort
„Personenhandelsgesellschaft nach § 264a HGB“. Die Offenlegung vermerken Sie
von Hand als erledigt.

## Bescheide und Einspruchsfrist

**Bescheid erfassen** in der Übersicht oder im Cockpit des Kunden öffnet
einen Dialog: Steuerart (die Produktgruppen der Organisation), Zeitraum,
Datum des Bescheids, Tag der **Aufgabe zur Post bzw. Bereitstellung**
(leer: Datum des Bescheids) und eine Notiz. workDiary rechnet daraus:

- die **Bekanntgabe** am vierten Tag nach der Aufgabe zur Post (§ 122 Abs. 2
  und 2a AO; für Bescheide, die bis 31.12.2024 abgesandt wurden, am dritten
  Tag). Fällt sie auf Samstag, Sonntag oder einen Feiertag, ist sie der
  nächste Werktag;
- das **Ende der Einspruchsfrist** einen Monat nach der Bekanntgabe (§ 355
  Abs. 1 AO), am Tag gleicher Zahl oder – fehlt er – am Monatsende, auf den
  nächsten Werktag verschoben.

Feiertage gelten am Ort des Finanzamts aus den Fristmerkmalen, sonst die
Region der Organisation (die Frist ist dann markiert). Die Einspruchsfrist
steht als Frist im selben Register wie alle Kundenfristen – mit Kalender,
Arbeitsvorrat, Erinnerung und Frühwarnung. An der Frist zeigt workDiary den
Rechenweg, etwa „Aufgabe 27.11.2025 · Bekanntgabe 01.12.2025
(Viertagesregel) · Ende 02.01.2026 statt 01.01.2026 wegen Neujahr“. Auf
Wunsch entsteht ein **Prüfauftrag** „Bescheid prüfen“ am Kunden für die
zuständige Person, fällig zu Beginn der Vorwarnung.

Erkennt die **Mail-Ablage** in einem abgelegten Anhang einen Bescheid,
bietet ihr Protokoll **Bescheid erfassen** vorbelegt an. workDiary liest dafür
nur den schon im Hintergrund erkannten Text und erfasst nie von selbst.

## Eigene Fristen

**Eigene Frist** legt eine Frist frei an: Kunde, Titel, Termin, Vorwarnung in
Tagen (leer: Vorgabe der Organisation), zuständige Person und Notiz. Sie
steht ebenfalls im Register. Das Neurechnen der Regelsätze lässt Bescheide
und eigene Fristen unberührt.

## Übersicht, Erinnerung und Vertretung

- **Kundenfristen** listet alle Fristen mit Ampel (überfällig, in der
  Vorwarnzeit, im Plan), Filtern nach Regelsatz, Fristart, Zuständigkeit
  und Status sowie Export als CSV oder Excel. Gezeigt werden die Fristen im
  Zeitraum der Kopfzeile; offene Fristen von davor bleiben stehen. Die Kacheln
  **Überfällig** und **Bald fällig** zählen ab heute.
- Die **zuständige Person** erhält eine gebündelte Erinnerung, sobald Fristen
  in die Vorwarnzeit rücken (Vorgabe 7 Tage, je Regelsatz einstellbar), und
  eine weitere bei Überfälligkeit. Fristen bis zum Wochenende und überfällige
  stehen in ihrem **Arbeitsvorrat** und im **Kalender**.
- Während einer **Vertretung** sieht die Vertretung diese Fristen und
  Erinnerungen mit dem Hinweis „In Vertretung für …“. Beim Austritt oder der
  endgültigen Übergabe geht die Zuständigkeit an die Nachfolge.

Sehen dürfen Kundenfristen Personen mit dem Recht **Kundenfristen ansehen**;
Merkmale, Leistungsumfang und alle Fristen pflegt, wer **Kundenfristen und
Fristmerkmale pflegen** hat. Die zuständige Person bearbeitet ihre eigenen
Fristen auch mit dem Leserecht.

## Fristen im Kundenportal

In den Einstellungen der Kundenfristen wählen Sie unter **Im Kundenportal
zeigen**, welche Fristarten Kunden unter **Was steht an** sehen. Vorgabe ist
keine. Kunden sehen nur ihre eigenen offenen Fristen der gewählten Arten und nur
mit der Bereichsfreigabe „Was steht an“; Bescheide und eigene Fristen erscheinen
dort nicht.

## Was workDiary nicht tut

Es übermittelt nichts an ELSTER, DATEV oder Pflegekassen und führt keine
Buchhaltung für Kunden. Vereinbarte Fristen bleiben Vertragspflichten, Fristen
an Geräten bleiben Prüfpläne.

workDiary legt keinen Jahresabschluss beim Unternehmensregister offen und
legt keinen Einspruch ein; einen Bescheid erfasst es nur, wenn Sie es tun.
