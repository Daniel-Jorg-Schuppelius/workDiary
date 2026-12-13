---
title: "Zahlungsabgleich"
topic: finance.reconciliation
version: 5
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
- **Fremdwährung:** Umsätze in abweichender Währung werden nur erkannt und zur
  manuellen Klärung markiert. **Auf Sachkonto buchen**, **Auf Klärungskonto
  buchen** und die Kontierungsvorschläge nehmen sie nicht an, weil der Betrag
  sonst 1:1 in der Buchwährung stünde. Buchen Sie den umgerechneten Betrag von
  Hand und legen Sie den Umsatz mit **Beiseitelegen** beiseite.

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
