---
title: "Fahrten, Spesen & Pauschalen"
topic: travel-expenses.manage
version: 10
keywords:
    - Reisekostenabrechnung
    - Spesenabrechnung
    - Reisekosten
    - Fahrtenbuch
    - Kilometergeld
    - Verpflegungsmehraufwand
    - Tagegeld
    - Beleg scannen
    - Quittung erfassen
    - Auslagen erstatten
    - Dienstwagen
    - 1-%-Regel
    - Fahrtbuch
    - Fahrt erfassen
audience: []
modules:
    - module.spesen
related:
    - invoices.manage
    - exports.payroll
    - reports.overview
---

Fahrtenbuch, Spesen und Verpflegungspauschalen dokumentieren
dienstliche Reisen getrennt, aber mit gemeinsamem Zeitraum- und
Belegbezug.

Typischer Ablauf:

1. Fahrt mit Datum, Strecke, Zweck, Fahrzeug und Kilometerständen
   erfassen.
2. Ausgaben mit Kategorie, Betrag, Zahlungsart und Beleg ergänzen.
3. Bei mehrtägigen Reisen die Pauschale aus Reisezeiten und Reiseziel
   berechnen lassen.
4. Angaben prüfen und zur Genehmigung oder Abrechnung weitergeben.

Belege, Kilometerstände und Reisezeiten müssen plausibel sein.
Genehmigte oder abgerechnete Datensätze werden nicht still geändert;
Korrekturen brauchen einen nachvollziehbaren Weg.

## Fahrt erfassen

Eine neue Fahrt legen Sie über **Neu …** in der Seitenleiste an: In der Gruppe
**Planung** öffnet **Fahrtbuch** den Dialog **Neue Fahrt erfassen**. Alle
erfassten Fahrten finden Sie unter **Reisen & Spesen** → **Fahrtenbuch**.

- **Fahrt:** **Datum**, **Fahrzeug** (Fahrzeugtyp mit seinem Kilometersatz),
  **Fuhrpark-Fahrzeug (optional)**, **Fahrtart** sowie **Von (Adresse)** und
  **Nach (Adresse)**.
- **Distanz & Satz:** **Distanz (km, einfach)** ist Pflicht. Bleibt **Satz €/km
  (optional)** leer, gilt der Satz des Fuhrpark-Fahrzeugs, sonst der des
  Fahrzeugtyps. Dazu kommen **Tachostand Beginn (km)**, **Tachostand Ende
  (km)**, **Start (Uhrzeit)** und **Ende (Uhrzeit)**; endet die Fahrt nach
  Mitternacht, tragen Sie einfach die kleinere Uhrzeit ein.
- **Zuordnung:** **Projekt (optional)**, **Kunde (optional)** und **Zweck**. Mit der Kundenwahl ist das Ziel aus der Kundenanschrift vorbelegt, bei der Verpflegungspauschale Ort und Land; eigene Eingaben bleiben stehen.
- **Optionen & Notizen:** **Hin- und Rückfahrt (verdoppelt km)**,
  **Erstattungsfähig** (vorbelegt) und **Notizen**.

**Erfassen** speichert die Fahrt auf Ihren Namen und führt zurück zur Liste.
Sind Start und Ende eingetragen, legt WorkDiary standardmäßig einen nicht
abrechenbaren Zeiteintrag für die Reisezeit an. Ein höherer Tachostand Ende
wird ins Fuhrpark-Fahrzeug übernommen. Steht das Fuhrpark-Fahrzeug im
**Fahrtenbuch-Modus**, sind die km-Stände Pflicht, und die Fahrt wird nach
Tagesende festgeschrieben. Fahrten erfassen kann jede angemeldete Person,
sofern Ihre Organisation das Modul nutzt; eine Fahrt gehört immer der Person,
die sie erfasst hat.

## Verpflegungspauschale: mit oder ohne Übernachtung

Geht eine Reise über Mitternacht, fragt das Formular **Auswärts übernachtet?**.
Vorbelegt ist Ja ab 24 Stunden, sonst Nein. Sie können umstellen.

- **Mit Übernachtung:** je ein Teilsatz für den An- und den Abreisetag, dazwischen
  volle Tage.
- **Ohne Übernachtung,** zum Beispiel bei Nachtarbeit, gilt die günstigere von zwei
  Rechnungen.
- **Jeder Tag für sich:** ein Teilsatz für jeden Tag mit mehr als 8 Stunden, ein voller
  Satz für jeden Tag mit 24 Stunden.
- **Beide Tage zusammen** (nur bei einer Mitternacht): ein Teilsatz ab mehr als
  8 Stunden, ein voller Satz ab 24 Stunden. Er gilt für den Tag mit der längeren
  Abwesenheit.

Beispiele ohne Übernachtung, Sätze für Deutschland: 20 bis 6 Uhr sind 10 Stunden, also
14 Euro. 22 bis 5 Uhr sind 7 Stunden, also nichts. 8 Uhr bis 14 Uhr am nächsten Tag sind
an beiden Tagen mehr als 8 Stunden, also zweimal 14 Euro.

Der Tag ohne eigenen Satz bleibt in der Liste stehen. Tragen Sie dort die Mahlzeiten
ein, die Sie an ihm bekommen haben. Bei einer Reise über zwei Tage kürzen sie den einen
Satz. Beim Umstellen bleiben die Mahlzeiten erhalten.

Ältere Reisen ohne diese Angabe werden wie mit Übernachtung gerechnet. Ist eine davon
noch ein Entwurf, fragt das Formular beim nächsten Bearbeiten. Eingereichte Reisen
bleiben, wie sie sind. Auch eine Reise, die aus einer Fahrt entsteht, hat zuerst keine
Angabe: Ergänzen Sie sie im Dialog, der sich dann öffnet.

## Dreimonatsfrist

Für dieselbe Tätigkeitsstätte gibt es die steuerfreie Pauschale nur drei Monate lang.
Die Kachel **3-Monats-Regel** nennt den letzten Tag.

- Die Frist beginnt erst in einer Woche, in der Sie an mindestens drei Tagen dort waren.
  Bei höchstens zwei Tagen je Woche läuft sie nicht.
- Vier volle Wochen ohne einen Tag dort beginnen sie neu. Der Grund der Pause ist egal.
- WorkDiary warnt, wenn Tage der Reise nach dem Ende liegen. Gesperrt wird nichts.

## Reise stornieren

Stornieren Sie eine eingereichte Reise, wird ihre offene Spese mit storniert. Ist die
Spese schon genehmigt, erstattet, abgerechnet oder korrigiert, bleibt die Reise bestehen.

## Belegpflicht

Verlangt die Kategorie einen Beleg, lässt sich die Auslage erst mit Beleg
einreichen. Danach gilt:

- **Beleg austauschen:** Solange die Auslage eingereicht ist, bleibt immer
  mindestens ein Beleg daran. Laden Sie zuerst den neuen hoch und löschen Sie
  dann den alten.
- **Kategorie wechseln:** Zu einer Kategorie mit Belegpflicht wechseln Sie nach
  dem Einreichen erst, wenn der Beleg hochgeladen ist.
- **Genehmigen:** Die Genehmigung prüft den Beleg noch einmal. Fehlt er, reicht
  ihn die Person nach, oder die Auslage wird abgelehnt.
- **Nach der Genehmigung** lässt sich kein Beleg mehr löschen, auch nicht von
  Administratoren.

Im Entwurf und nach einer Ablehnung bleiben Belege löschbar.
Verpflegungspauschalen brauchen keinen Beleg.

Einreichen lassen sich nur Entwürfe und abgelehnte Spesen, auch für
Administratoren. Die Sammelablehnung überspringt eigene Spesen und nennt den Grund;
der Rest wird abgelehnt.

## Auslage einem Buchhaltungsbeleg zuordnen

Steht dieselbe Ausgabe schon als Eingangsbeleg in der Buchhaltung, ordnen Sie
ihn im Beleg-Dialog der Auslage zu. Vorgeschlagen werden Belege mit gleichem
Bruttobetrag (auf zwei Cent genau), deren Belegdatum höchstens 14 Tage vom
Auslagendatum abweicht. **Zuordnen** bestätigt, dass es derselbe Vorgang ist:
Im Belegfluss zählt dann nur der Beleg. Ein Beleg gehört zu genau einer
Auslage; die Zuordnung lösen Sie im selben Dialog.

Das geht mit Lexoffice und mit jedem Programm, dessen Eingangsbelege WorkDiary
spiegelt (sevDesk, Akaunting, Invoice Ninja). Die Übergabe einer Auslage als
neuer Beleg (unten) gibt es nur für Lexoffice.

## Auslage als Beleg in die Buchhaltung

Eine **genehmigte** Auslage lässt sich im Beleg-Dialog direkt als
Einkaufsbeleg an das führende Buchhaltungssystem übergeben — statt sie dort
ein zweites Mal zu erfassen. Die externe Beleg-ID kommt beim Anlegen zurück;
die Dublette kann gar nicht erst entstehen.

Drei Regeln:

- **Nur genehmigte Auslagen.** Der Push ist unwiderruflich — das Zielsystem
  kennt für Belege weder Ändern noch Löschen. Korrekturen laufen dort als
  Gegenbeleg.
- **Ohne Buchungskategorie kein Push.** Die Zuordnung wird je
  Auslagenkategorie gepflegt (Verwaltung → Auslagenkategorien); eine geratene
  Kategorie wäre schlimmer als die Fehlermeldung.
- **Ab der Übergabe führt der Beleg.** Die Verknüpfung lässt sich nicht mehr
  lösen — der Beleg existiert, ob verknüpft oder nicht.

Die Belegdateien der Auslage werden mit übergeben — ohne Datei ist der Beleg
für die Buchhaltung wertlos.

### Korrektur per Gegenbeleg

Stimmt an einer übergebenen Auslage etwas nicht, korrigieren Sie sie im
Beleg-Dialog **per Gegenbeleg** – mit Pflichtgrund. Übergeben wird eine
Einkaufsgutschrift über denselben Betrag, die den ursprünglichen Beleg in der
Buchhaltung aufhebt. Gleichzeitig entsteht eine neue Auslage als **Entwurf**
mit Bezug auf die alte; sie durchläuft Genehmigung und Übergabe wie jede andere.

War die ursprüngliche Auslage genehmigt, aber noch nicht erstattet, wird sie
storniert – sonst würden beide ausgezahlt. War sie schon erstattet, weist der
Entwurf darauf hin, dass nur die Differenz zu erstatten ist.

## Beleg scannen statt abtippen

Statt Betrag, Datum und Händler von Hand einzugeben, können Sie den Beleg
**fotografieren oder als PDF hochladen**. Die Erkennung liest die üblichen
Felder aus und füllt das Formular vor.

Das Ergebnis ist ein **Vorschlag**, keine fertige Buchung: Prüfen Sie Betrag,
Datum, Steuersatz und Händler, bevor Sie speichern. Schlecht belichtete
Fotos, Thermopapier und handschriftliche Belege werden erfahrungsgemäß am
häufigsten falsch gelesen.

Der Originalbeleg bleibt unverändert am Vorgang hängen — die Erkennung
ersetzt ihn nicht, sie erspart nur das Abtippen.

## Fahrtenbuch: Unterschrift, Korrektur und 1-%-Vergleich

Im Fahrtenbuch-Modus schließt die fahrende Person eine Fahrt **mit ihrer
Unterschrift** ab; die Fahrt ist danach festgeschrieben. Auch eine Fahrt, die
schon zum Tagesende festgeschrieben wurde, lässt sich noch unterschreiben.
Wird eine Fahrt mitten in der Kette per Stornofahrt korrigiert und ändert sich
dabei der End-km-Stand, beginnt die nächste Fahrt automatisch dort — als
Folgekorrektur, das Original bleibt stehen.

Der **1-%-Vergleich** unter dem Fahrtenbuch-Nachweis stellt je Fahrzeug und Jahr
die Fahrtenbuchmethode der 1-%-Regel gegenüber. Dafür braucht das Fahrzeug den
Bruttolistenpreis und die Entfernung Wohnung–Arbeit; sonstige Jahreskosten
(Leasing, Versicherung, Steuer) tragen Sie dort ein, Energie kommt aus den
Tank- und Ladebelegen. Optional sperrt eine Einstellung neue Fahrten, solange
die Pflichtprüfung eines Fahrzeugs überfällig ist.

**Lenk- und Ruhezeiten.** Wendet Ihre Organisation die Lenkzeitregeln an,
tragen Sie an der Fahrt einen zweiten Fahrer ein (Mehrfahrerbetrieb) oder
markieren Überfahrten, bei denen das Fahrzeug auf Fähre oder Zug mitfährt.
Der zweite Fahrer bekommt dadurch keine Lenkzeit, seine Zeit im Fahrzeug gilt
aber nicht als Ruhezeit; im Mehrfahrerbetrieb genügen 9 Stunden Ruhe binnen
30 Stunden. Eine Überfahrt mit Fähre oder Zug unterbricht die Ruhezeit nicht.

**Belegpflicht und Erstattung:** Verlangt die Kategorie einen Beleg, bleibt die Auslage ohne Beleg ein Entwurf; laden Sie ihn über „Belegdatei“ hoch und reichen Sie dann ein. Beim Markieren als erstattet fragt ein Dialog nach der Erstattungsreferenz (etwa dem Verwendungszweck der Überweisung); sie erscheint im Spesen-Export.

**Erstattungsreferenz und Fahrzeug:** Beim Erstatten einer Spese oder Pauschale tragen Sie eine Referenz ein, etwa den Verwendungszweck der Überweisung. Im Fahrtenbuch halten Sie zu privaten oder fremden Fahrzeugen Kennzeichen oder Bezeichnung fest.

## Belegbetrag, Steuer und Weiterberechnung

- **Der Belegbetrag führt:** Maßgeblich ist der Bruttobetrag des Belegs. Das
  Netto rechnet WorkDiary aus Brutto und Steuersatz, die Steuer ist Brutto
  minus Netto. Ändern Sie den Steuersatz, bleibt das Brutto stehen. Das Netto
  führt nur, wenn Sie allein das Netto ändern oder kein Brutto erfasst ist.
- **Weiterberechnung an den Kunden:** Eine Auslage geht mit ihrem Nettobetrag
  als Position auf die Rechnung; die Umsatzsteuer rechnet die Rechnung.
  Kleinunternehmer berechnen den Bruttobetrag weiter.
- **Fremdwährung:** Lautet die Auslage auf eine andere Währung als die
  Rechnung, rechnet WorkDiary zum Monatskurs um. Fehlt der Kurs, wird keine
  Auslage übernommen; die Meldung nennt Währung und Monat. Die Kurse pflegen
  Sie in der Buchhaltung bei den Buchungsregeln unter „Umrechnungskurse“.
