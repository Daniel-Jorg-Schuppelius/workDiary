---
title: "SEPA-Zahlungsausgang"
topic: finance.sepa
version: 5
keywords:
    - Sammelüberweisung
    - Zahllauf
    - Überweisungsdatei
    - SEPA-XML
    - Lieferanten bezahlen
    - Rechnungen bezahlen
    - Skonto ziehen
    - Lastschrift
    - Lastschriftmandat
    - Lastschrifteinzug
    - Gläubiger-ID
    - Mandatsreferenz
audience: []
modules:
    - module.finance
related:
    - finance.incoming-invoices
    - invoices.manage
    - contacts.manage
---

Der Zahllauf bündelt freigegebene Eingangsrechnungen zu einer
SEPA-Sammelüberweisung. workDiary erzeugt dabei eine **Datei, keinen
Zahlungsauftrag**: Ausgelöst wird die Zahlung im Banking-Programm mit dessen
eigener Autorisierung.

**Zahlungsvorschlag:** Die Liste enthält alle zur Zahlung freigegebenen,
noch offenen Eingangsrechnungen. Je Rechnung wird das wirtschaftlichste
Ausführungsdatum vorgeschlagen — der Skontotermin, solange er erreichbar
ist, sonst der Fälligkeitstag. Der Zahlbetrag ist dann bereits um das Skonto
gemindert. Jede Position ist abwählbar; eine Rechnung ohne IBAN, mit ungültiger
IBAN oder ohne Namen des Zahlungsempfängers wird als gesperrt angezeigt und nicht
in den Lauf genommen. Was der Zahlungsabgleich schon
als bezahlt kennt, wird nicht noch einmal vorgeschlagen: Eine Teilzahlung mindert
den Betrag, eine vollständig bezahlte Rechnung entfällt. Rechnungen in
Fremdwährung sind gesperrt, weil die SEPA-Überweisung auf Euro lautet; überweisen
Sie sie im Banking-Programm.

**GiroCode und Sammel-PDF:** Weicht die IBAN im GiroCode einer Rechnung von
der Rechnung oder vom Lieferantenstamm ab, ist die Position gesperrt, bis
jemand mit Freigaberecht die Abweichung über **IBAN bestätigen** bestätigt;
auch die Freigabe eines Laufs prüft das noch einmal. Entsteht die Abweichung
erst, nachdem der Lauf zusammengestellt ist, steht **IBAN bestätigen** an der
Position des Laufs; die Position muss dafür nicht entfernt werden. Eine
Sammel-PDF, deren Rechnungsgrenzen noch nicht entschieden sind, wird nicht
gezahlt.

**Drei Schritte:** zusammenstellen (Entwurf) → freigeben → exportieren. Die
Freigabe ist ein eigenes Recht: Wer den Lauf zusammenstellt, muss ihn nicht
freigeben dürfen. Nach dem Export ist der Lauf unveränderlich; ein Storno ist
nur davor möglich und gibt die Rechnungen wieder frei. Vor der Freigabe prüft
workDiary, ob sich eine gültige Datei erzeugen lässt; andernfalls bleibt der Lauf
Entwurf, und die Meldung nennt den Grund. Umlaute und Sonderzeichen in Namen und
Verwendungszweck werden für die Bank umgeschrieben (aus „ä“ wird „ae“).

**Kürzung:** Einzelne Positionen lassen sich im Entwurf auf einen geringeren
Betrag setzen — etwa bei einem Mängeleinbehalt gegenüber dem Lieferanten. Ein
geringerer Zahlbetrag verlangt einen Grund; Rechnungsbetrag und Zahlbetrag
stehen danach nebeneinander.

**Nachweis:** Die erzeugte Datei wird als vertrauliches Dokument archiviert
und ihr SHA-256-Hash am Lauf festgehalten. Ein zweiter Abruf liefert
dieselbe Datei — nie eine neue mit abweichender Message-ID, die die Bank als
zweite Zahlung verstehen könnte.

**Mandate und Einzug:** Für den Lastschrifteinzug führt das Mandatsregister
Mandatsreferenz, Unterschriftsdatum und Art (einmalig/wiederkehrend). Ein
Mandat wird nie gelöscht, sondern widerrufen — der Widerruf ist der Nachweis,
ab wann nicht mehr eingezogen werden durfte. Nach 36 Monaten ohne Einzug
gilt ein Mandat als verfallen. Die Vorlauffrist beträgt fünf Bankarbeitstage
bei der Erst- und zwei bei der Folgelastschrift. Der Einzug braucht die
Gläubiger-Identifikationsnummer der Organisation (Einstellung „Gläubiger-Identifikationsnummer“ in der
Einstellungs-Registry).

**Zusatzmodul:** Die Dateierzeugung gehört zum kostenpflichtigen
Banking-Format-Modul. Ohne das Modul bleiben Zahllauf und Mandatsregister
bedienbar, nur der Export fehlt.

Eine Lastschrift kann sich auf eine offene Rechnung des Mandatskunden beziehen:
„Per Lastschrift einziehen“ auf der Rechnung öffnet den Einzug mit Betrag und
Verwendungszweck vorbelegt. Mit Rechnungsbezug zählt die Liquiditätsvorschau
den Betrag nur einmal — im Zahllauf statt zusätzlich als offene Forderung.

## Verfall nach 36 Monaten

Nach dem SEPA-Regelwerk erlischt ein Mandat, wenn 36 Monate lang kein Einzug eingereicht wurde. Die Frist beginnt mit dem letzten Einzug; wurde ein Mandat nie genutzt, beginnt sie mit dem Unterschriftsdatum. Der Zahlungslauf nimmt ein solches Mandat schon nicht mehr; der tägliche Fristenlauf setzt es zusätzlich auf **Abgelaufen** und vermerkt das im Protokoll. Für weitere Einzüge holen Sie ein neues Mandat ein.

## Bindung an den Lauf, Skonto und Einzug

- **Zahlbare Belege:** Der Zahlungsvorschlag enthält nur Belege, die zu zahlen
  sind. Gutschriften des Lieferanten, Mahnungen und andere Belegarten ohne
  Zahlbetrag fehlen.
- **Ausgelassene Positionen:** Nimmt der Lauf eine gewählte Rechnung nicht
  auf, nennt die Meldung sie mit Grund: nicht zur Zahlung freigegeben, kein
  zahlbarer Beleg oder schon in einem Lauf, dessen Zahlung aussteht.
- **Gebunden bis zur Zuordnung:** Eine Rechnung in einem exportierten Lauf
  bleibt gebunden, bis ihre Zahlung im Zahlungsabgleich zugeordnet ist. So
  lange bietet der Zahlungsvorschlag sie nicht erneut an. Danach ist der Rest
  einer Teilzahlung wieder zahlbar. Auch die Liquiditätsvorschau zählt den
  Lauf bis zu dieser Zuordnung.
- **Skonto am Ausführungstag:** Ob das Skonto gilt, entscheidet der
  Ausführungstag des Laufs, nicht der Tag der Zusammenstellung. Ist die
  Skontofrist am Ausführungstag abgelaufen, ist die Position angehalten:
  Passen Sie den Betrag an oder entfernen Sie die Position.
- **Lastschrift zu einer Rechnung:** Eingezogen wird höchstens der offene
  Betrag, nur in Euro und nicht neben einem laufenden Einzug derselben
  Rechnung. Steht die Rechnung schon in einem Lastschriftlauf, nennt die
  Meldung dessen Status und Ausführungstag.
- **Mandat:** Mit der Datei gilt der Einzug am Mandat: Der nächste Einzug ist
  eine Folgelastschrift, und die 36 Monate laufen ab diesem Tag. Ein
  Einmalmandat trägt genau einen Einzug. Ist ein Mandat widerrufen, verfallen
  oder verbraucht, entsteht keine Datei, bis Sie die Position entfernen oder
  den Lauf stornieren.
