---
title: "Zahlungsabgleich"
topic: finance.reconciliation
version: 7
keywords:
    - Bankabgleich
    - Kontoabgleich
    - Kontoauszug importieren
    - Zahlungseingang zuordnen
    - Zahlungen zuordnen
    - Rechnung als bezahlt
    - Bankumsätze
    - CAMT
    - MT940
    - Skonto
    - Teilzahlung
    - RF-Referenz
    - Fremdwährung
    - Kursdifferenz
    - Eingangsrechnung bezahlt
audience: []
modules:
    - module.finance
related:
    - finance.transfers
    - roles.buchhaltung
    - glossary.core
---

Der **Zahlungsabgleich** liest Bankauszüge im Format **CAMT.053** (bevorzugt)
oder **MT940** (Fallback) ein, normalisiert die Bankumsätze in einem
**Prüfbereich** und schlägt offene Rechnungen bzw. freigegebene Spesen zur
Zuordnung vor. **Der Import allein ändert keinen Beleg** – erst die
**Bestätigung** setzt `Rechnung → bezahlt` (mit Zahldatum) bzw. markiert eine
Spese als erstattet.

## Ablauf

1. **Importieren:** Bankdatei hochladen (optional ein eigenes Bankkonto
   wählen; sonst wird es automatisch über die IBAN zugeordnet). Identische Dateien
   werden über den Datei-Hash als Dublette abgewiesen; bereits bekannte Umsätze
   werden beim erneuten Import übersprungen.
2. **Prüfen:** Im Auszug-Detail zeigt jeder Umsatz einen Status
   (Offen/Zugeordnet/Beiseitegelegt/Nicht zuordenbar) und – sofern offen –
   **Zuordnungsvorschläge** mit Trefferwert und Begründung
   (Rechnungsnummer, Betrag, Skonto, IBAN-Treffer, Datumsnähe).
3. **Bestätigen:** Mit *Bestätigen* wird die Zuordnung angelegt und die Wirkung
   auf den Beleg gesetzt. Alternativ *Beiseitelegen* (z. B. Bankgebühr) oder
   *Nicht zuordenbar*.
4. **Zurücknehmen:** Eine bestätigte Zuordnung ist **reversibel** – sie wird
   aufgehoben und die Belegwirkung (bezahlt/erstattet) nur dann zurückgenommen,
   wenn dieser Umsatz die Zahlung war. **Der Bankumsatz selbst wird nie
   verändert.**

Die Liste zeigt die Auszüge im Zeitraum der Kopfzeile; Auszüge mit offenen
Umsätzen bleiben immer sichtbar. Die Kacheln **Offen** und **Zugeordnet** filtern
auf Auszüge mit solchen Umsätzen.

## Praxisfälle

- **Beleg suchen:** Passt kein Vorschlag, öffnet **Beleg suchen** am offenen
  Umsatz die Liste aller offenen Rechnungen, freigegebenen Spesen und
  Kundenkonten. Sie wählen den Beleg, den Betrag (kleiner = Teilzahlung,
  größer = Überzahlung), auf Wunsch die Art und eine Notiz.
- **Umsatz ohne Beleg:** Bankgebühr, Zinsen, Privatentnahme oder Verrechnung
  buchen Sie mit lokaler Buchhaltung über **Auf Sachkonto buchen** direkt Bank
  an Sachkonto, auf Wunsch mit Steuerkennzeichen (der Umsatz ist der
  Bruttobetrag) und Kostenstelle. Der Umsatz gilt danach als beiseitegelegt
  und gebucht. Daneben bleiben **Auf Klärungskonto buchen** und die interne
  Umbuchung.
- **Skonto:** Eine Unterzahlung innerhalb der Skonto-Toleranz gilt als
  vollständige Zahlung mit Skontoabzug. Trägt die Rechnung eine eigene
  Skontokondition, gelten deren Betrag und Frist, sonst die Skonto-Toleranz der
  Organisation (Standard 3 %).
- **Cent-Toleranz:** Rundungsdifferenzen bis zur Cent-Toleranz der
  Organisation (Standard 0,02) verhindern keinen Vorschlag. Beide Toleranzen
  stellen Sie in den Einstellungen der Organisation unter **Bankabgleich** ein.
- **Spesen:** Lastschriften werden nur privat verauslagten, freigegebenen
  Spesen zur Erstattung vorgeschlagen; Firmenkarte, Barkasse und Überweisung
  sind Firmenmittel.
- **Teilzahlung/Überzahlung:** werden als eigene Zuordnungsart geführt; bei
  Teilzahlung bleibt die Rechnung offen.
- **Saldenkette:** Eröffnungssaldo + Summe der Umsätze wird gegen den
  Schlusssaldo geprüft; Differenzen werden als Warnung ausgewiesen.
- **Eingangsrechnungen:** Abbuchungen schlägt WorkDiary auch für freigegebene
  Eingangsrechnungen vor, in der Frist mit dem Skonto des Lieferanten. Die
  Zahlung steht danach auf der Seite der Eingangsrechnung, und der
  Zahlungsvorschlag rechnet sie an.
- **Beleg in Fremdwährung:** Lautet die Rechnung auf eine andere Währung als die
  Zahlung, zählt beim Bestätigen der **Belegbetrag**: der Betrag in der Währung
  der Rechnung, den die Zahlung ausgleicht. Vorbelegt ist der offene Betrag.
  Eine Zahlung, die zum jüngsten hinterlegten Kurs passt, erscheint als
  Vorschlag „Betrag passt zum Kurs“ und gilt als vollständig; wie weit sie
  abweichen darf, steht in den Einstellungen der Organisation unter
  **Bankabgleich** als **Kursabweichung (%)**. Den Kursgewinn oder Kursverlust
  bucht die Buchhaltung mit der Zahlung.
- **Umsatz in Fremdwährung:** Lautet der Bankumsatz selbst auf eine andere Währung
  (Fremdwährungskonto), lässt er sich einem Beleg zuordnen, aber nicht buchen.
  **Auf Sachkonto buchen**, **Auf Klärungskonto buchen** und die
  Kontierungsvorschläge nehmen ihn nicht an, weil der Betrag sonst 1:1 in der
  Buchwährung stünde. Buchen Sie den umgerechneten Betrag von Hand.

## Datenschutz

Bankdaten mit Personenbezug (Name, IBAN, Verwendungszweck der Gegenpartei)
liegen **verschlüsselt** vor. Das Matching läuft ausschließlich über
unverschlüsselte Ableitungen (Hash der IBAN, herausgelöste Rechnungsnummern,
Beträge, Daten). Jede Zuordnungsaktion wird revisionssicher in einer
Hash-Kette protokolliert.

## Berechtigungen

- **Bankdatei importieren** und **Zuordnungen bestätigen/zurücknehmen:**
  Rolle *Buchhaltung* (sowie Administration).
- **Eigene Bankkonten verwalten:** nur Administration.

## RF-Zahlungsreferenz

Ist die RF-Zahlungsreferenz in den Einstellungen der Organisation eingeschaltet, trägt jede Rechnung eine
RF-Gläubigerreferenz (ISO 11649) aus ihrer Nummer — im Zahlungshinweis und
im Girocode als strukturierte Referenz. Überweist der Kunde mit dieser
Referenz, erkennt der Zahlungsabgleich die Rechnung daran, auch in
Vierergruppen geschrieben.

## Vorläufige Auszüge und Anschluss an den Vorauszug

**CAMT.052** (Tagesauszug), **CAMT.054** (Umsatzmeldung), **MT942** (Zwischenmeldung) sowie die eigenen Zahlungsaufträge **PAIN.001/PAIN.008** werden als **vorläufig** eingelesen. Ihre Umsätze stehen zur Vorschau im Auszug, werden aber weder abgeglichen noch gebucht und zählen nicht in Liquidität und Kennzahlen. Kommt der verbindliche Kontoauszug (**CAMT.053** oder **MT940**) desselben Kontos, gelten die vorläufigen Auszüge bis zu seinem Ende als **ersetzt**; abgeglichen wird nur der verbindliche Auszug.

Jeder verbindliche Auszug wird zusätzlich gegen seinen **Vorauszug** desselben Kontos geprüft: Der Eröffnungssaldo muss dem Schlusssaldo des Vorgängers entsprechen, und dazwischen dürfen keine Bankarbeitstage fehlen. Die Liste zeigt das als **Anschluss an Vorauszug** (stimmt, Lücke, weicht ab, erster Auszug). Eine Lücke heißt meist, dass ein Auszug noch nicht importiert ist; wird er nachgereicht, wird der Anschluss des Folgeauszugs neu geprüft.

## Richtung, Rest eines Umsatzes und Gutschriften

- **Richtung:** Ein Geldeingang gleicht Ausgangsrechnungen und Kundenkonten
  aus, eine Belastung Eingangsrechnungen und Auslagen. Eine Zuordnung in der
  falschen Richtung weist WorkDiary mit einer Meldung ab.
- **Teil-, Abschlags- und Schlussrechnungen** stehen wie jede Rechnung in den
  Vorschlägen und unter **Beleg suchen**.
- **Gutschrift auszahlen:** Erstatten Sie einem Kunden das Guthaben einer
  Gutschrift (Korrekturrechnung), ordnen Sie die Belastung dieser Gutschrift
  zu. Vorschläge und **Beleg suchen** bieten ausgestellte Gutschriften an,
  solange noch ein Betrag auszuzahlen ist. Die Auszahlung darf in Teilen
  erfolgen, zusammen höchstens bis zum Betrag der Gutschrift. Ein Geldeingang
  lässt sich keiner Gutschrift zuordnen.
- **Rest eines Umsatzes:** Die Zuordnungen eines Umsatzes dürfen zusammen
  seinen Betrag nicht übersteigen. Bleibt ein Rest, bleibt der Umsatz offen
  und zeigt den noch nicht zugeordneten Betrag. Ordnen Sie den Rest einem
  weiteren Beleg zu, oder buchen Sie ihn mit lokaler Buchhaltung über **Rest
  auf Sachkonto buchen**, etwa die Gebühr in einem Rückläufer. **Auf
  Klärungskonto buchen** gibt es nur für einen Umsatz ohne Zuordnung.
- **Nach einer Klärungsbuchung:** Ordnen Sie einen Umsatz, der auf dem
  Klärungskonto liegt, später einem Beleg zu, bucht die Buchhaltung das Geld
  vom Klärungskonto und nicht noch einmal von der Bank. Solange die
  Klärungsbuchung nicht festgeschrieben ist, wartet die Zahlung in der
  Buchungs-Inbox.
- **Rückläufer:** Hat ein Rückläufer eine Zahlung zurückgenommen, bleibt ihre
  Zuordnung als Nachweis stehen und lässt sich nicht lösen, solange die
  Kompensation des Rückläufers besteht.
- **Überlappende Auszüge:** Enthält eine Datei Umsätze, die ein früherer
  verbindlicher Auszug desselben Kontos schon kennt, werden sie nicht erneut
  angelegt. Der Auszug nennt ihre Zahl; die Salden gelten für die ganze Datei.
  Eine Datei, die nur aus bekannten Umsätzen besteht, wird abgewiesen.
  Verglichen wird je Konto nach Tag, Betrag, Richtung, Währung, Referenz,
  Gegenkonto und Verwendungszweck. Zwei gleiche Umsätze in einer Datei bleiben
  zwei.
