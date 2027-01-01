---
title: "DATEV-Buchungsstapel"
topic: finance.datev-bookings
version: 10
keywords:
    - DATEV-Export
    - Steuerberater
    - Buchungsdaten exportieren
    - EXTF
    - Kontenrahmen
    - SKR03
    - SKR04
    - Debitorennummer
    - Buchungsschlüssel
    - Erlöskonto
    - Übergabe an Kanzlei
    - Buchhaltungsexport
    - Steuerprüfung
    - USt-IdNr. fehlt
    - Fremdwährung
    - Kursdifferenz
    - Kursgewinn
    - Kursverlust
audience: []
modules:
    - module.finance
schema: process
related:
    - invoices.manage
    - finance.transfers
    - finance.reconciliation
    - roles.buchhaltung
---

## Zweck und Hintergrund

Der DATEV-Buchungsstapel übergibt gestellte Rechnungen, Gutschriften
und optional freigegebene Spesen eines abgeschlossenen Zeitraums als
prüfbare DATEV-Datei (Format V700) an die Steuerberatung. Grundprinzip:
WorkDiary erzeugt **keine** Buchhaltung, sondern einen sauberen
Übergabe-Stapel. Führt eine externe Faktura-Software (DATEV oder
Lexoffice) die Rechnungen, gehören diese **nicht** in den lokalen
Stapel — sie werden automatisch ausgeschlossen und in der Prüfansicht
ausgewiesen.

## Voraussetzungen

Die Verwaltung hinterlegt einmalig die Buchhaltungs-Konfiguration der
Organisation:

- Berater- und Mandantennummer,
- Kontenrahmen (SKR03 oder SKR04) und Sachkontenlänge,
- Standard-Erlöskonto sowie ein eigenes Konto für steuerfreie
  0-%-Umsätze,
- die Basis des Debitoren-Nummernkreises,
- die Zuordnung der Steuersätze (19 %, 7 %, 0 %) zu den
  DATEV-Buchungsschlüsseln,
- Festschreibekennzeichen (GoBD) und Zeichensatz (üblich ISO-8859-1).

Eine Debitorennummer kann je Kunde gepflegt werden; fehlt sie, wird
sie deterministisch aus Nummernkreis-Basis und Kundennummer
abgeleitet. Stapel anlegen, finalisieren und herunterladen darf die
Rolle **Buchhaltung** (und Administration); die Konfiguration pflegen
Administratoren.

Für die lokale Buchhaltung stehen im Abschnitt **Konten** außerdem das
**Skontokonto** und das **Ausbuchungskonto (Forderungsverluste)**: die
Gegenkonten, wenn ein offener Posten mit Skonto oder Ausbuchung ausgeglichen
wird. Leer gelassen gilt die Vorgabe des Kontenrahmens (SKR03 8736 und 2400, SKR04 4736 und 6930). Bleibt das Ausbuchungskonto auf der Vorgabe, geht der Anteil mit 7 % oder 19 % Umsatzsteuer auf das Forderungsverlustkonto des Satzes (2401 und 2406 bzw. 6931 und 6936); DATEV meldet die Minderung nur dort zusätzlich in Kennziffer 50. Für
Verbindlichkeiten gibt es das **Konto für erhaltene Skonti** (3736 bzw. 5736)
und das **Ausbuchungskonto für Verbindlichkeiten** (sonstiger Ertrag, 2709 bzw.
4839). Gibt es einen lokalen Kontenplan, muss ein eingetragenes
Konto dort angelegt sein; fehlt ein wirksames Konto, weist die Seite darauf
hin.

**Konto für Kursgewinne** und **Konto für Kursverluste** nehmen den Unterschied
auf, wenn eine Rechnung in Fremdwährung zu einem anderen Kurs bezahlt wird (leer =
2660 und 2150 im SKR03, 4840 und 6880 im SKR04).

## Empfohlener Ablauf

1. **Stapel anlegen:** Zeitraum wählen, optional freigegebene Spesen
   einbeziehen — es entsteht ein **Entwurf** mit den buchungsreifen
   Belegen.
2. **Prüfen:** Die Vorschau zeigt je Beleg den Buchungssatz —
   Soll-/Haben-Kennzeichen, Debitoren- und Erlöskonto,
   Buchungsschlüssel, Belegnummer, Bruttobetrag — samt Summe. Fehlende
   Stammdaten erscheinen als **Warnung**, fehlende Buchungsschlüssel
   als blockierender **Fehler**.
3. **Finalisieren:** Erst jetzt entsteht die DATEV-Datei; eine
   SHA-256-Prüfsumme wird festgehalten und die Belege gelten als
   übergeben. Ein finalisierter Stapel ist **unveränderlich**.
4. **Herunterladen** und der Kanzlei bereitstellen.

![DATEV-Buchungsstapel mit Kennzahlen, Konfiguration und Stapel-Anlage](media/buchhaltung/datev-stapel.png)
*Die Stapelübersicht: Kennzahlen, Konfiguration, EXTF-Stammdaten und „Stapel anlegen“.*

## Beispiel aus der Praxis

Anfang des Monats erzeugt die Buchhaltung den Stapel für den Vormonat:
Zwei Belege warnen wegen fehlender Debitorennummer — nach der Pflege
am Kunden verschwinden die Warnungen, der Stapel wird finalisiert und
die CSV samt Prüfsumme an die Kanzlei gegeben.

## Typische Fehler

- **Dieselbe Rechnung zweimal übergeben wollen:** Finalisierte Belege
  sind gesperrt — Korrekturen laufen über Gutschrift/Korrekturbeleg im
  nächsten Stapel.
- **Warnungen ignorieren:** Fehlende Stammdaten fallen sonst erst in
  der Kanzlei auf.
- **Belege im Stapel erwarten:** PDFs/Fotos sind nicht Teil des
  Stapels; sie bleiben am Vorgang und gehen separat an die Kanzlei.

## Auswirkungen und nächste Schritte

Berücksichtigt werden gestellte, teilbezahlte und bezahlte Rechnungen mit Belegdatum
im Zeitraum; Gutschriften werden als umgekehrte Buchung gebildet. Nach
der Übergabe: Zahlungsabgleich pflegen und den nächsten Zeitraum erst
nach dessen Abschluss exportieren.

## Rechnungen in Fremdwährung

Der Stapel wird in der Buchwährung geführt. Eine Rechnung in Fremdwährung geht zum
Monatskurs ihres Rechnungsmonats hinaus; Originalbetrag und Kurs stehen in der
Vorschau. Fehlt der Kurs, entsteht kein Stapel – tragen Sie ihn unter
**Umrechnungskurse** nach.

**Kursdifferenzen aus Zahlungen einbeziehen** ergänzt je Zahlung, die im
Zahlungsabgleich einer bereits übergebenen Rechnung zugeordnet ist, eine Zeile
für den Kursgewinn oder Kursverlust. Maßgeblich ist das Buchungsdatum der
Zahlung. Wird die Zuordnung später aufgehoben, nimmt der nächste Stapel mit
Stornos die Zeile als Generalumkehr zurück. Die Zahlung selbst bucht Ihre Kanzlei
wie gewohnt aus dem Bankauszug. Für Eingangsrechnungen entsteht hier keine
Zeile; ihre Kursdifferenzen bucht die lokale Buchhaltung.

## Übermittlung und Begleitbericht

Nach dem Finalisieren hält **Übermittlung erfassen** fest, was mit dem Stapel geschieht: **übermittelt** an die Kanzlei, dort **bestätigt** oder **abgelehnt**. Ein abgelehnter Stapel wird nach der Klärung erneut übermittelt; Korrekturen an Belegen laufen weiterhin über den nächsten Stapel. Jeder Schritt steht mit Zeitpunkt, Person und optionalem Vermerk im Verlauf des Stapels, die Liste zeigt den aktuellen Stand. Vermerke bitte ohne personenbezogene Angaben, denn der Verlauf ist unveränderlich.

Der **Begleitbericht (PDF)** fasst den Stapel für die Kanzlei zusammen: Zeitraum, Berater- und Mandantennummer, Zahl der Buchungssätze und Generalumkehr, Summe, Prüfsumme der Datei, Summen je Erlöskonto und je BU-Schlüssel sowie den Verlauf.

## DATEV-Übergabe aus dem Journal

Führt WorkDiary das Hauptbuch, entsteht der DATEV-Buchungsstapel aus den
Festbuchungen des Journals (Karte **DATEV-Übergabe** im **Periodenabschluss**).
Jede Buchung wird zu Buchungssätzen gegen eine Ankerzeile – meist das
Forderungs-, Verbindlichkeits- oder Geldkonto –, sodass DATEV sie genau einmal
bucht. Eine Zeile mit Steuerkennzeichen geht mit dessen **DATEV-BU-Schlüssel**
brutto hinaus; die Steuerzeilen entfallen, weil DATEV die Steuer selbst bucht.
Bei Steuerschuld des Empfängers (§ 13b, innergemeinschaftlicher Erwerb) bleibt
der Betrag netto, DATEV bucht Umsatz- und Vorsteuer. Auf einem Automatikkonto
(Feld **DATEV-Automatik** am Konto) errechnet DATEV die Steuer aus dem Konto,
der Stapel setzt dort keinen Schlüssel. Passt die Automatik nicht zur Buchung,
hebt der Schlüssel 40 sie auf, und die Steuer bleibt ein eigener Satz. Skonto
mit Steuerberichtigung geht ebenso als ein Satz hinaus.

## Umsätze ohne Steuer

Weist eine Rechnung keine Steuer aus, bucht der Stapel nach ihrem Steuerfall —
wie die Buchhaltung: innergemeinschaftliche Lieferung (SKR03 8125 / SKR04 4125),
sonstige Leistung ins übrige Gemeinschaftsgebiet (8336/4336), Steuerschuld des
Leistungsempfängers im Inland (8337/4337), Ausfuhr (8120/4120), nicht steuerbarer
Umsatz im Drittland (8338/4338). Das sind DATEV-Automatikkonten; der Stapel setzt
dort keinen BU-Schlüssel. Steuerfreie Umsätze im Inland bleiben auf dem
eingestellten Konto für steuerfreie Erlöse.

## Steuerprüfung vor dem Finalisieren

Die Vorschau eines Entwurfs zeigt die **Steuerprüfung** des Stapels mit Sprung
zum Beleg. **Fehler** sperren **Finalisieren**: ein Satz mit Steuersatz, aber
ohne BU-Schlüssel auf einem Konto, das kein Automatikkonto ist; eine
steuerfreie innergemeinschaftliche Lieferung oder Steuerschuld des Empfängers
im übrigen Gemeinschaftsgebiet ohne USt-IdNr. des Kunden; ein stillgelegtes
Konto des lokalen Kontenplans. **Hinweise** nennen Sätze, deren Steuersatz vom
Kennzeichen des Automatikkontos abweicht, und die inländische Steuerschuld des
Empfängers ohne USt-IdNr. Als Automatikkonten gelten die Konten mit
Vorgabe-Kennzeichen im lokalen Kontenplan, ohne lokalen Kontenplan die der
Vorlage zum eingestellten Kontenrahmen. Ist ein Fehler im Einzelfall richtig,
gibt ihn eine Person mit **Steuerprüfung vor dem DATEV-Export freigeben** mit
Begründung frei; die Freigabe steht im Protokoll des Stapels und gilt auch,
wenn derselbe Beleg in einem neuen Entwurf steht. Die Prüfung ändert den
Stapel nicht.

## Belegdatum, Wirtschaftsjahr und Steuersätze im Stapel

- **Belegdatum:** Jeder Satz trägt das Datum seines Belegs (Rechnungsdatum,
  Ausgabedatum, Zahltag der Kursdifferenz), nicht den ersten Tag des
  Stapelzeitraums.
- **Wirtschaftsjahr:** Der Kopf der Datei nennt das Wirtschaftsjahr aus der
  Einrichtung der Buchhaltung, auch wenn es vom Kalenderjahr abweicht. Ein
  Stapel reicht nicht über das Ende eines Wirtschaftsjahres; legen Sie je
  Wirtschaftsjahr einen eigenen Stapel an.
- **Mehrere Steuersätze:** Eine Rechnung mit mehreren Steuersätzen steht mit
  einer Zeile je Satz im Stapel.
- **Teilbezahlte Rechnungen** gehören wie gestellte und bezahlte Rechnungen
  in den Stapel.
- **Storno:** Ein Stornobeleg steht auf der Gegenseite seiner Rechnung. Ist
  die stornierte Rechnung schon über eine Generalumkehr zurückgenommen, meldet
  die Prüfung den Satz, damit sie nicht doppelt storniert wird.
- **Spesen:** Eine Auslage bucht auf das Aufwandskonto ihrer Kategorie mit dem
  Vorsteuerschlüssel zum Steuersatz, Gegenkonto sind die Verbindlichkeiten
  gegenüber Mitarbeitern. Ohne Zuordnung der Kategorie gilt das
  Standard-Aufwandskonto des Kontenrahmens.
