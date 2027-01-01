---
title: "Rechnungen & Belege"
topic: invoices.manage
version: 27
keywords:
    - Leistungsort
    - Katalogleistung
    - Grundstücksleistung
    - Rechnung erstellen
    - Ausgangsrechnung
    - Faktura
    - Rechnung stornieren
    - Gutschrift
    - E-Rechnung
    - XRechnung
    - Peppol
    - Zahlungslink
    - Kupferzuschlag
    - Stripe
    - Mollie
    - SumUp
    - zugehörige Belege
    - Belegkette
    - Rechnung an Lexoffice übertragen
    - Rechnungsnachfrage
    - Leistungsnachweis
    - rechnungsbegründende Unterlagen
    - Behörde
    - Leitweg-ID
    - OZG-RE
audience: []
modules:
    - module.vertrieb
schema: process
related:
    - contacts.manage
    - projects.manage
    - finance.datev-bookings
    - finance.transfers
    - travel-expenses.manage
    - admin.text-blocks
---

## Zweck und Hintergrund

Die Rechnungsübersicht verwaltet lokale Rechnungen und angebundene
Belege. Welcher Weg führend ist, hängt von der Organisation und der
eingesetzten Faktura-Integration ab: Je Zeitraum stellt entweder
WorkDiary die Rechnungen oder genau ein externes System — nie beide
gleichzeitig.

## Voraussetzungen

- Geprüfte Stammdaten: Kunde, Empfängeradresse, Steuerangaben.
- **Leistungszeitraum und Projektbezug** der abzurechnenden Positionen.
- Das Recht, Rechnungen zu erstellen; für Mahnläufe die entsprechende
  Finanzrolle.

## Empfohlener Ablauf

1. Kunde und Zeitraum wählen — der Erstell-Dialog zeigt eine
   **Vorschau** der entstehenden Positionen (Anzahl, Dauer in Uhren-
   und Dezimalformat, Betrag, Nachzügler-Warnung).
2. Einzelne Zeiteinträge bei Bedarf per Häkchen **ausschließen** — sie
   bleiben offen und erscheinen im nächsten Lauf.
3. Entwurf prüfen und ergänzen; je Position sind die
   **Quell-Zeiteinträge** aufklappbar (1,50 h = 1:30 h). Bei einem
   Artikel mit Kupfergewicht fügt das Häkchen **Kupferzuschlag** im
   Positionsdialog den Zuschlag zum aktuellen DEL-Tagespreis als eigene
   Position an.
4. Stellen bzw. versenden — PDF, Versand und externe Synchronisation
   sind Ausgaben desselben dokumentierten Stands.
5. Bei Zahlungsverzug den **Mahnlauf** nutzen: Stufe 1 erzeugt eine
   Zahlungserinnerung als eigenes Mahnschreiben-PDF mit
   Forderungsübersicht, optionaler Mahngebühr und Zahlungsziel; die
   E-Mail enthält Mahnschreiben und Original-Rechnung. Ein neuer Beleg
   entsteht dabei nicht.

**E-Rechnung.** Die XRechnung entsteht in der UBL-Syntax; verlangt ein
Empfänger CII, wählen Sie beim Kunden oder beim Versand das Zustellformat
„XRechnung (XML, CII-Syntax)“. Über Peppol geht immer UBL. Ohne USt-IdNr. —
etwa als Kleinunternehmer nach § 19 UStG — genügt die Steuernummer in den
E-Rechnungs-Stammdaten: Sie wird zusätzlich als Verkäuferkennung eingetragen,
die die Prüfung beim Empfänger verlangt.

## Beispiel aus der Praxis

Zum Monatsende wählt die Buchhaltung „Müller GmbH" und den Vormonat:
Die Vorschau zeigt 14 Positionen und warnt vor zwei Nachzügler-Zeiten.
Ein strittiger Eintrag wird ausgeschlossen und wandert automatisch in
den nächsten Lauf — die Rechnung geht ohne Diskussion raus.

## Typische Fehler

- **Versandte oder übergebene Belege still ändern:** Gestellte,
  gebuchte oder extern übergebene Belege sind unveränderlich — für
  Fehler gibt es den Storno- bzw. Korrekturprozess.
- **Belegnummern oder Beträge nachträglich überschreiben** statt zu
  korrigieren — das zerstört die Nachvollziehbarkeit.
- **Doppelte Rechnungshoheit:** Führt ein externes System die Faktura,
  entstehen lokale Rechnungen bewusst nicht parallel.

## Auswirkungen und nächste Schritte

Gestellte Rechnungen fließen in offene Posten, Mahnwesen und die
Buchhaltungsübergabe. Als Nächstes: Zahllauf und Zahlungszuordnung
prüfen und den DATEV-Buchungsstapel für die Kanzlei erzeugen.

## Freie Rechnung ohne Zeiten

Im Erstell-Dialog steht **„Positionen selbst zusammenstellen“** gleichberechtigt
neben der Übernahme aus Zeiten oder Materialverbrauch. Der Entwurf braucht nur
den Kunden (optional Projekt, Endkunde und Zahlungsziel) und startet leer: Er
lässt sich speichern und später ergänzen, aber weder stellen noch versenden,
solange er keine Position hat — das gilt für Ausstellung, E-Mail, Peppol und
Lexoffice-Übergabe gleichermaßen. Ein Doppelklick auf „Entwurf erstellen“
erzeugt keine zweite Rechnung.

**Artikel, Material und Leistungen.** Eine Position ist ein Artikel (mit
optionaler Variante), Material oder Freitext — etwa „Montage pauschal“ oder
eine Sonderanfertigung ohne Fertigungsauftrag. Beschreibung, Artikelnummer,
Einheit und Preis werden als Belegwerte eingefroren; spätere Änderungen im
Artikelstamm ändern den Beleg nicht. Ein fehlender Preis muss bewusst
eingegeben werden (0,00 ist als Gratisposition erlaubt); ein Artikelpreis in
fremder Währung wird nicht still umgerechnet. Artikel- und Freitextpositionen
buchen **keinen Lagerbestand**; Lieferungen laufen über Lager/Auslieferung.

**Fertigungsauslieferungen abrechnen.** Mit aktivem Lagermodul übernimmt
„Auslieferung übernehmen“ erfolgte Auslieferungen des Kunden mit lokalem
Fakturaziel — jede vollständig als eine Position mit quellengebundener Menge
und dem Verkaufspreis der Auslieferung (nicht den Herstellkosten). Eine
Auslieferung kann nur in einem Entwurf zugleich stehen; die Ausstellung
kennzeichnet sie als abgerechnet, Entfernen der Position, Verwerfen des
Entwurfs oder ein Vollstorno geben sie wieder frei, die Herkunft bleibt am
Beleg sichtbar. Teilgutschriften geben nichts frei; der Lagerbestand bleibt bei
allen Rechnungsvorgängen unverändert.

## Pauschalen aus Zeiten

Ist einer Tätigkeitsart eine Leistung mit der Einheit „Pauschale“ zugeordnet —
etwa ein Artikel in der Abrechnungsregel des Projekts oder als Standardleistung
der Organisation —, rechnen Rechnungslauf, Übergabe und Lexoffice-Zeitbeleg
**je Auftrag und Abrechnung eine Position mit Menge 1** zum Preis dieser
Leistung, gleich wie viele Zeiten gebucht sind. Zeiten ohne Auftrag ergeben je
Projekt und Tätigkeitsart eine Pauschale. Sind die Zeiten eines Auftrags auf
verschiedene Tickets gebucht, entsteht je Ticket eine eigene Pauschale. Die
Zeiten hängen als Nachweis an der Position und gelten als abgerechnet.

Die Pauschale gilt je Abrechnung: Kommen zu einem schon abgerechneten Auftrag
später weitere Zeiten hinzu — Nachzügler oder im Lauf ausgeschlossene Einträge —,
entsteht beim nächsten Lauf erneut eine Pauschale zum vollen Preis. Die Vorschau
des Rechnungslaufs, die Übergabe und die Vorschau des Lexoffice-Zeitbelegs
warnen davor und nennen die Aufträge. Soll die Pauschale nicht noch
einmal berechnet werden, schließen Sie die Zeiten in der Vorschau aus oder
stellen Sie sie auf nicht abrechenbar.

Taktung, Anfahrtsminuten der Kundenkondition und die
Auffüllung auf vereinbarte Stunden gelten nicht für Pauschalen. Fehlt der
Leistung ein Preis, steht die Pauschale mit 0,00 € in der Vorschau. Als Pauschale
zählen „Pauschale“, „pauschal“ und „pausch.“, ebenso die Gegenstücke der anderen
Sprachen wie „flat“ oder „forfait“. Jede andere Einheit — leer, „Stunde“, „Tag“,
„Stk“, „km“ oder Freitext — rechnet weiter nach Dauer.

## Online-Zahlung

Ist ein Zahlungsanbieter (Stripe, Mollie oder SumUp) als Plugin
eingerichtet, tragen ausgestellte Rechnungen einen Zahlungslink mit
QR-Code; dieselbe Adresse steht über den Platzhalter {{payment_link}} in
der Mail und im Kundenportal. Der Link führt immer über workDiary: Erst
beim Aufruf entsteht beim Anbieter die Bezahlseite über den dann offenen
Betrag, ein gedruckter Code bleibt also nach Teilzahlungen richtig.

Bestätigt der Anbieter die Zahlung, gilt die Rechnung als bezahlt oder
teilbezahlt — wie bei einem zugeordneten Bankumsatz; eine Erstattung nimmt
das zurück. Mit der lokalen Buchhaltung erscheint die Zahlung im
Buchungseingang (Geldtransit an Forderung, die Gebühr des Anbieters als
Nebenkosten des Geldverkehrs); die spätere Auszahlung des Anbieters buchen
Sie gegen das Geldtransit-Konto. Eine Online-Vorauszahlung aus dem Verleih
bucht schon am Zahlungstag als erhaltene Anzahlung mit Umsatzsteuer; die
Rechnung, die sie anrechnet, löst die Anzahlung auf und weist als
Forderung nur den offenen Rest aus. Den Link auf Rechnung und Mail
schalten Sie in den Organisationseinstellungen unter „Online-Zahlung“ ab;
im Kundenportal bleibt er.

## Stornieren und neu abrechnen

Ein Entwurf wird direkt storniert, eine ausgestellte Rechnung über einen
Stornobeleg mit eigener Nummer. Beide Wege geben alles frei, was die Rechnung
abgerechnet hat, wie der Storno einer Übergabe: gebuchte Zeiten, Material,
Anfahrten, Auslagen, Mietpositionen, Auslieferungen und die Auffüllung auf das
Projekt-Soll. Eine Online-Vorauszahlung aus dem Verleih geht an ihre Buchung
zurück und wird auf die nächste Rechnung angerechnet. Die Positionen der
stornierten Rechnung bleiben unverändert stehen; die nächste Rechnung für den
Zeitraum enthält die Stunden und die Auffüllung wieder. Eine bezahlte Rechnung
korrigiert eine Korrekturrechnung. Sie gibt nichts frei, weil sie auch nur
einen Teil gutschreiben kann.

Eine ausgestellte Rechnung, die nur eine Online-Vorauszahlung teilweise deckt,
stornieren Sie ebenfalls per Stornobeleg: Die Vorauszahlung geht an ihre
Buchung zurück und wird auf die nächste Rechnung angerechnet. Deckt eine
andere Zahlung die Rechnung teilweise – ein Bankumsatz im Zahlungsabgleich
(auch ein anerkanntes Skonto), eine Kassenzahlung, eine Online-Zahlung der
Rechnung oder ein Ausgleich am offenen Posten –, bleibt der Storno gesperrt,
und die Rechnung nennt den Grund. Heben Sie diese Zahlung zuerst auf; ist die
Rechnung vollständig bezahlt, korrigieren Sie sie mit einer Korrekturrechnung.

Mit der lokalen Buchhaltung gleicht der Stornobeleg genau den offenen Posten
der stornierten Rechnung aus, nach einer Vorauszahlung den Rest nach der
Anzahlung; andere offene Posten des Kunden bleiben unberührt. Die Anzahlung
steht danach wieder offen und wird mit der nächsten Rechnung aufgelöst. Buchen
Sie deshalb die Rechnung vor ihrem Stornobeleg, sonst wartet der Stornobeleg
im Buchungseingang mit einem Hinweis. Eine stornierte Rechnung mit Stornobeleg
erscheint dort ebenfalls zum Buchen, denn beide Belege gehören ins Journal.
Der Stornobeleg zählt nicht als Zahlung, auch nicht in den Auswertungen nach
Zahlungseingang (EÜR, Umsatzsteuer nach vereinnahmten Entgelten).

## Zugehörige Belege

Unten auf der Seite listet **Zugehörige Belege** alle Belege, die mit
diesem zusammenhängen: Angebot und seine Versionen, Rechnungen, Abschläge und
Schlussrechnung, Gutschriften und Stornos, Lieferscheine, Fertigungsaufträge
und Übergaben. Hat ein Buchhaltungsprogramm einen Beleg übernommen, steht
sein Gegenstück dort mit der Nummer des Programms. Bezüge, die das Programm
selbst meldet, etwa ein in Lexoffice angelegter Abschlag, erscheinen ebenfalls.
Die Spalte **Bezug** sagt, was der Beleg für diesen ist; „über …“ nennt den
Beleg, über den der Zusammenhang besteht.

## Nummer vom Buchhaltungsprogramm

Vergibt ein Buchhaltungsprogramm die Rechnungsnummern (Seite
**Nummernkreise**), trägt der Entwurf eine Entwurfsnummer, und die Rechnung
zeigt einen Hinweis. **Stellen** – auch der E-Mail-Versand eines Entwurfs –
überträgt die Rechnung an das Programm und übernimmt dessen Nummer, bevor PDF
und Betreff entstehen. Lexoffice und easybill übernehmen die
Auftragsbestätigung bzw. das Angebot als Vorgänger; orgaMAX legt die Rechnung über einen Auftrag an und schreibt sie fest. Gutschrift und Storno
gehen mit Bezug auf die übertragene Rechnung hinüber; bei sevDesk und
easybill muss die Rechnung dafür im Programm sein, orgaMAX übernimmt beide nicht. Lehnt das Programm ab,
bleibt der Beleg Entwurf, und die Meldung nennt den Grund. Abschlags- und
Schlussrechnungen legen Sie in diesem Fall im Programm an.

## Nachfragen zu Rechnungen

Antwortet ein Kunde per E-Mail auf eine Rechnung, erfasst WorkDiary beim
Abruf des Postfachs eine **Nachfrage zur Rechnung**: in der Historie der
Rechnung, als Kommunikationsnotiz beim Kunden und im Abschnitt
**Nachfragen** auf der Rechnungsseite. Erkannt wird die Antwort auf die von
WorkDiary versandte Rechnungsmail sowie eine Rechnungs- oder Belegnummer in
Betreff oder Text – auch für Belege, die Lexoffice, sevDesk, easybill oder
ein anderes angebundenes Programm gestellt hat. Bei einer Nummer muss der
Absender zum Vorgang gehören (Kunde, Ansprechpartner, Portalkonto oder
Empfänger der Rechnungsmail); sonst landet die Mail markiert in der
Zuordnungs-Inbox, ebenso bei mehreren Nummern. Jede Nachricht wird nur
einmal erfasst, Abwesenheitsnotizen nie.

Die Arbeitsliste **Rechnungsnachfragen** (Schaltfläche im Belegfluss) zeigt
offene und beantwortete Nachfragen aller Rechnungen und Belege; **Als
beantwortet markieren** schließt eine Nachfrage, **Wieder öffnen** holt sie
zurück. Beides steht in der Historie der Rechnung.

## Rechnungsbegründende Unterlagen und Leistungsnachweis

Stunden- und Leistungsnachweise gehen eingebettet in der E-Rechnung mit – in
der XRechnung, im ZUGFeRD-PDF und über Peppol. So verlangen es Behörden und
das Finanzamt: Ein loser Mail-Anhang oder ein Link gehört nicht zur Rechnung.
Die Karte **Rechnungsbegründende Unterlagen** auf der Rechnungsseite bietet im
Entwurf drei Wege:

- **Leistungsnachweis erzeugen** baut aus den abgerechneten Zeiten ein PDF: je
  Position Datum, Person, Uhrzeit, Dauer und Tätigkeit, dazu die Freigaben
  unterschriebener Stundenzettel. Auf Wunsch kommen die unterschriebenen
  Stundenzettel und eine CSV-Tabelle dazu (Organisation, Abschnitt
  **E-Rechnung: Unterlagen und Empfänger**).
- **Unterlage hinzufügen** nimmt eine eigene Datei: PDF, PNG, JPEG, CSV, XLSX
  oder ODS ohne Passwortschutz. Andere Formate nehmen Rechnungsempfänger nicht an.
- **Link hinzufügen** ist nur für Portale gedacht, etwa die „Großen Anlagen“
  der OZG-RE. Steuerlich ersetzt ein Link keinen eingebetteten Anhang.

Dateinamen vergibt WorkDiary selbst (`nachweis-1-…`), damit sie eindeutig
sind. Mit **Stellen** werden die Unterlagen festgeschrieben; ein erzeugter
Nachweis entsteht dabei neu mit der endgültigen Rechnungsnummer. Danach lassen
sich Unterlagen weder ändern noch entfernen. Wer per PDF versendet, bekommt die
Unterlagen als eigene Dateien in derselben Mail.

Die E-Rechnung nennt den Leistungszeitpunkt im strukturierten Teil: das
Leistungsdatum oder den Zeitraum der Positionen, sonst das Rechnungsdatum. Die
Leistungsbeschreibung bleibt in den Positionen; der Nachweis ergänzt sie.

### Behördenkunden

Im Kundenstamm stellen Sie das **Empfängerprofil der E-Rechnung** auf
„Öffentlicher Auftraggeber (Behörde)“. Dann gilt:

- Die Leitweg-ID (Käuferreferenz) ist Pflicht. Verfehlt sie Aufbau oder
  Prüfziffer, warnt die Prüfung vor dem Versand; das gilt auch für Kunden, die
  per Peppol mit der Kennzahl 0204 adressiert sind.
- Per E-Mail geht nur die XRechnung, ohne PDF daneben; der Versanddialog bietet
  nur diese Formate an. Elektronischer Versand stellt einen Entwurf zuerst,
  damit die XML die festgeschriebenen Unterlagen trägt.
- Der Leistungsnachweis wird beim Stellen automatisch beigelegt, wenn die
  Rechnung Zeiten trägt.
- Die E-Rechnung mit Unterlagen darf höchstens 10 MB groß sein; die
  E-Rechnungs-Prüfung meldet, wenn es mehr wird. Je Kunde lässt sich die
  Grenze ändern, ebenso, ob ein Nachweis immer oder nie beiliegt.

Vergibt ein Buchhaltungsprogramm die Nummer, bleiben die Unterlagen in
WorkDiary: An Lexoffice, sevDesk, easybill oder orgaMAX überträgt WorkDiary
sie nicht. Wer die E-Rechnung aus dem Programm verschickt, hängt sie dort von
Hand an; die Integrations-Inbox erinnert daran. Am Übergabenachweis steht dafür
**Leistungsnachweis** zum Herunterladen.

## Sicherheitseinbehalte freigeben

Hinterlegte Einbehalte stehen auf der Rechnungsseite in der Karte
**Sicherheitseinbehalte** mit Art, Betrag, Freigabetermin und Status. An der
ausgestellten Rechnung öffnet das Schloss-Symbol den Dialog **Freigeben**;
eine Notiz hält den Anlass fest. Mit der Freigabe wird der Betrag ein normaler
offener Posten, zählt wieder zum Zahlbetrag und wird gemahnt. Ein durch
Bürgschaft abgelöster Einbehalt ist bereits ausgezahlt: Seine Freigabe beendet
nur den Sicherungszweck, es entsteht keine neue Forderung, und das
Bürgschaftsregister meldet die Urkunde zur Rückgabe. Freigeben darf, wer das
Abrechnungsrecht hat.

## Freigabe und Steuerfall des Entwurfs

Mit **Freigabepflicht** gilt die Freigabe dem geprüften Stand: Ändern Sie danach
Positionen, Konditionen, Kunde, Datum oder Rechnungstext, ist die Freigabe
aufgehoben und muss erneut erteilt werden — nicht von der Person, die die
Rechnung angelegt hat. Das Protokoll hält die Aufhebung fest.

Den **Steuerfall** (Reverse Charge, Ausfuhr, steuerfrei) übernimmt jeder Entwurf
aus den Kundendaten, auch der freie Entwurf. Ändern sich die Kundendaten danach —
etwa durch das Merkmal „Leistungsempfänger schuldet die Umsatzsteuer“ oder eine
neue USt-IdNr. —, zieht die nächste Bearbeitung des Entwurfs den Fall nach.
Stellen Sie einen Entwurf mit veraltetem Steuerfall, passt workDiary ihn an und
hält die Ausstellung an: Prüfen Sie die Summen und stellen Sie erneut.

**Positionen ohne eigene Steuerkategorie** folgen dem Steuerfall der Rechnung,
auch wenn sie einen Satz aus Abrechnungsplan, Angebot oder Pro-forma mitbringen:
Bei einem Fall ohne Steuer (Reverse Charge, nicht steuerbar, Ausfuhr,
steuerfrei, § 19) stehen sie auf 0 %, nach einem Wechsel in die Steuerpflicht
auf dem Satz des Steuerfalls. Ein anderer Satz bei Steuerpflicht, etwa ein
ermäßigter, bleibt stehen. Ändern sich dadurch die Summen, meldet workDiary das
bzw. hält die Ausstellung an. Positionen mit eigener Steuerkategorie behalten
ihren Satz; ausgestellte Rechnungen ändern sich nie.

Bei **Reverse Charge** braucht die E-Rechnung die USt-IdNr. des Kunden (Regel
BR-AE-02); bei § 13b UStG im Inland genügt ersatzweise seine Registernummer. Die
Prüfung vor dem Versand meldet, wenn die nötige Angabe fehlt. Die Registernummer steht als
Registerkennung des Käufers (BT-47) in der E-Rechnung. Alle Positionen stehen dann mit 0 % und dem Hinweis
„Steuerschuldnerschaft des Leistungsempfängers“ in der XRechnung.

Mit dem Steuerfall zieht der Entwurf den **Hinweistext** mit: Steht der
automatische Hinweis des alten Falls (etwa zu Reverse Charge oder zur Ausfuhr)
unverändert im Rechnungstext, ersetzt ihn der Hinweis des neuen Falls oder er
entfällt. Haben Sie den Hinweis von Hand geändert, bleibt Ihr Text stehen —
workDiary meldet das, und Sie prüfen den Hinweis selbst.

## Leistungsort der Leistungen

Neben dem Kunden bestimmt die **Leistungsort-Art** der Leistung den Steuerfall
(§ 3a UStG). Sie steht dort, wo die Leistung festgelegt ist: an der
**Abrechnungsregel** des Projekts, sonst an deren **Artikel** bzw. am
Leistungsartikel der Position, sonst in der Vorgabe der Organisation
(Organisationseinstellungen, Reiter **Rechnungen**). Ab Werk ist alles
**Allgemein** – ohne Pflege ändert sich kein Steuerfall.

- **Allgemein:** wie bisher; an Verbraucher im Drittland deutsche Umsatzsteuer
  (§ 3a Abs. 1 UStG), an Unternehmen im Drittland „nicht steuerbar“.
- **Katalogleistung** (§ 3a Abs. 4 UStG), etwa Beratung, Datenverarbeitung,
  Rechte, Werbung, Vermietung beweglicher Gegenstände: an Verbraucher im
  Drittland „nicht steuerbar“ (O) mit eigenem Hinweis, sonst wie „Allgemein“.
- **Grundstücksleistung** (§ 3a Abs. 3 Nr. 1 UStG), etwa Bau-, Ausbau- und
  Reinigungsarbeiten an Gebäuden: Liegt das Grundstück im Inland, trägt die
  Rechnung deutsche Umsatzsteuer – auch für Kunden im EU-Ausland und im
  Drittland; schuldet der Kunde nach § 13b UStG die Steuer, bleibt es dabei.
  Liegt es im Ausland, ist die Leistung „nicht steuerbar“ (O). Das Grundstück
  liegt am Einsatzort des Auftrags; ohne Angabe gilt das Inland.

Waren (Materialrechnungen) betrifft die Leistungsort-Art nicht. Bei Rechnungen
aus Zeiten zählt die Regel der abgerechneten Zeiten, bei freien Positionen der
Leistungsartikel; Positionen ohne Artikel, Anfahrten und Positionen mit eigener
Steuerkategorie folgen der Rechnung. Ergeben die Positionen verschiedene
Steuerfälle, meldet der Entwurf das, die Rechnung lässt sich nicht stellen, und
die Prüfung vor dem Versand weist sie ab (mit „nicht steuerbar“ nach Regel
BR-O-11): Teilen Sie die Rechnung, je Steuerfall eine. Storno und
Korrekturrechnung übernehmen den Steuerfall des Originals. Einen Entwurf prüft
die E-Rechnungs-Prüfung mit dem Steuerfall, den das Stellen festschreiben wird,
etwa „nicht steuerbar“ (O) statt Nullsatz (Z); dasselbe gilt für die Hinweise im
Entwurfs-PDF. Gestellte Rechnungen behalten ihren festgeschriebenen Steuerfall.

**Ort des Grundstücks.** Trägt eine Position eine Grundstücksleistung (über ihren
Artikel oder die Abrechnungsregel), zeigt der Dialog **Konditionen** das Feld
**Ort des Grundstücks** (Land als ISO-Kürzel, etwa AT). Es geht dem Einsatzort des
Auftrags vor und hilft vor allem bei Rechnungen ohne Auftrag; leer gilt der
Einsatzort, ohne ihn das Inland. Mit dem Stellen ist das Land festgeschrieben,
Stornorechnung und Korrekturrechnung übernehmen es; E-Rechnung, PDF und
Buchhaltung folgen dem festgeschriebenen Steuerfall.

Rechnungen aus **Abrechnungsplan, Verleih, Zähler, Reselling, Abschlag und
Retainer** bestimmen den Steuerfall beim Anlegen ebenso nach dem Leistungsort
ihrer Positionen bzw. der Leistung des Projekts; das erste Stellen hält deshalb
nicht mehr mit „Steuerfall geändert“ an. **Angebot und Auftragsbestätigung**
rechnen Positionen ohne eigenen Steuersatz mit dem Satz nach dem Leistungsort
ihrer Leistungsartikel, sonst der Leistung des Projekts — wie die Rechnung, die
daraus entsteht.

## Befreiungsgründe in der E-Rechnung

Jede Steuerkategorie ohne Steuer trägt in der XRechnung und im ZUGFeRD-PDF ihren
Befreiungsgrund, bei gemischten Rechnungen je Steueraufriss: Reverse Charge (AE),
innergemeinschaftliche Lieferung (K), Ausfuhr (G) und „nicht steuerbar“ (O) mit
Text und Code; Kategorie Z bleibt ohne Grund. „Steuerfrei“ (E) nennt § 19 UStG nur
für Kleinunternehmer. Für andere Steuerbefreiungen legen Sie in der
**Steuerregelmatrix** eine Regel mit der Satzart „Befreit“ an und tragen den
Befreiungstatbestand als Beleg-Hinweistext ein, etwa „Steuerfreie Heilbehandlung
(§ 4 Nr. 14 UStG)“; ohne Regel steht nur „Steuerfreier Umsatz“, und die Prüfung vor
dem Versand warnt.

**EU-Unternehmen:** Waren (Materialrechnungen) an Unternehmen in der EU mit gültiger
USt-IdNr. gehen als steuerfreie innergemeinschaftliche Lieferung (K) ohne Reverse
Charge, mit dem Hinweis „Steuerfreie innergemeinschaftliche Lieferung (§ 4 Nr. 1
Buchstabe b i. V. m. § 6a UStG)“, Lieferland und Lieferdatum in der E-Rechnung;
Buchhaltung, Kennziffer 41 und Zusammenfassende Meldung bleiben wie bisher. Eine
Steuerregel der Satzart „Innergemeinschaftliche Lieferung“ ersetzt den Hinweis.
Leistungen an diese Unternehmen bleiben Reverse Charge (AE). Gestellte Rechnungen
behalten ihren Fall; ein Entwurf mit Reverse Charge zieht beim nächsten Bearbeiten
oder Stellen nach.

**Drittland:** Waren an Kunden außerhalb der EU gehen als Ausfuhr (G) mit dem
Grund „Steuerfreie Ausfuhrlieferung“. Leistungen an Unternehmen außerhalb der
EU sind im Inland nicht steuerbar (§ 3a Abs. 2 UStG) und stehen in
E-Rechnung, Rechnungs-PDF und Buchhaltung als „nicht steuerbar“ (O): ohne
USt-IdNrn., mit der Steuernummer der Organisation und nicht neben anderen
Kategorien. Fehlt die Steuernummer, hält die Prüfung vor dem Versand an.
Rechnungen, die vorher mit Kategorie G ausgestellt wurden, bleiben beim
Nachdruck unverändert.

Die Prüfung vor dem Versand meldet außerdem: fehlende USt-IdNr. des Kunden bei
innergemeinschaftlicher Lieferung, fehlende USt-IdNr. der Organisation bei Lieferung
ins EU-Ausland und Ausfuhr, „nicht steuerbar“ neben anderen Kategorien, eine
Position ohne Steuerkategorie mit Steuersatz über 0 % und eine steuerpflichtige
Position (S) mit 0 % (Regel BR-S-05); steht nur der Entwurf noch auf 0 %, obwohl
sein Steuerfall wieder steuerpflichtig ist, warnt sie, denn das Stellen gibt den
Positionen ohne eigene Kategorie den Satz des Steuerfalls. Bei „nicht steuerbar“
stehen keine USt-IdNrn. in der E-Rechnung, es genügt die Steuernummer. Bei
innergemeinschaftlicher Lieferung nennt die E-Rechnung die abweichende
Lieferanschrift des Kunden (Kundendialog, Abschnitt **Lieferanschrift**), ohne sie
seine Anschrift, als Lieferanschrift mit Lieferland (Regel BR-IC-12); die XRechnung
braucht dort PLZ und Ort, sonst hält die Prüfung vor dem Versand an. Die
Lieferanschrift wird beim Ausstellen eingefroren; Storno und Korrekturrechnung
nehmen die des Originals. Die Registerangabe der Organisation (**Branding**, Feld
**Handelsregister**) steht als Registerkennung des Verkäufers (BT-30) in der
E-Rechnung, ebenfalls eingefroren. Positionen „nicht steuerbar“ stehen ohne
Steuersatz in der E-Rechnung.

## Befreiungshinweis im Rechnungs-PDF

Positionen ohne Steuer brauchen auch auf der Rechnung selbst einen Hinweis
(§ 14 Abs. 4 Nr. 8, § 14a UStG). Das PDF druckt unter dem Steuerausweis je
Steuerkategorie denselben Text wie der Befreiungsgrund der E-Rechnung, etwa
„Steuerfreie innergemeinschaftliche Lieferung“ bei K oder
„Steuerschuldnerschaft des Leistungsempfängers“ bei einer einzelnen Position mit
AE. Enthält der Rechnungstext den Hinweis schon — oder den automatischen Hinweis
dieser Kategorie aus dem Steuerfall —, entfällt die Zeile. Reverse Charge des
ganzen Belegs und § 19 UStG stehen wie bisher in einer eigenen Zeile.
Rechnungen, die vor dieser Erweiterung ausgestellt wurden, druckt workDiary
unverändert nach. Gutschrift und Stornorechnung übernehmen die Steuerkategorie
jeder Position des Originals.

Wählen Sie an einer Position oder im Abrechnungsplan eine Kategorie ohne Steuer
(AE, Z, E, G, K, O), setzt das Formular den Steuersatz auf 0 %; gespeichert wird
in jedem Fall 0 %.

## Empfänger und USt-IdNr. auf der Rechnung

Eine ausgestellte Rechnung druckt den Empfänger so, wie er beim Ausstellen
feststand: Name, Firma, Anschrift und USt-IdNr. des Kunden werden mit der
Ausstellung eingefroren. Ändern Sie danach die Kundendaten, bleiben Nachdruck,
PDF-Anhang, XRechnung, ZUGFeRD und GAEB-Export unverändert; erst neue Rechnungen
übernehmen die neue Anschrift. Ein Entwurf zeigt immer die aktuellen
Kundendaten. Stornobeleg und Korrekturrechnung frieren den Empfänger beim
eigenen Ausstellen ein. Die elektronische Zustelladresse (Peppol-Kennung oder
E-Mail) und Mahnschreiben folgen dagegen den aktuellen Kundendaten, weil sie
heute zugestellt werden.

Mit dem Empfänger friert die Ausstellung auch die **Angaben der
Organisation** ein: Firmenname, Anschrift, Steuernummer, USt-IdNr.,
Kontaktdaten, Bankverbindung (Bankblock und QR-Code zur Überweisung), die
Kleinunternehmerregelung und die **Belegsprache**. Nachdruck, XRechnung und
ZUGFeRD einer ausgestellten Rechnung bleiben so, wie sie ausgestellt wurden —
auch nach einem Bankwechsel, einer neuen Anschrift oder einer anderen
Belegsprache des Kunden; Entwürfe und neue Rechnungen nehmen den heutigen
Stand. Die Texte der E-Rechnung stehen in der Belegsprache, nicht in der
Sprache Ihrer Oberfläche. Mahnschreiben nennen die heutige Bankverbindung.

Hat der Kunde seine USt-IdNr. inzwischen nicht mehr hinterlegt, übernehmen
Stornorechnung und Korrekturrechnung zu Reverse Charge oder
innergemeinschaftlicher Lieferung die USt-IdNr. der Originalrechnung, ebenso
eine fehlende Registernummer; die Prüfung vor dem Versand hält dann nicht mehr an.

Ist beim Kunden eine USt-IdNr. hinterlegt, steht sie im Kopf der Rechnung
(„Ihre USt-IdNr.“). Bei innergemeinschaftlicher Lieferung und Reverse Charge ist
sie Pflichtangabe (§ 14a UStG). Rechnungen, die vor dieser Erweiterung
ausgestellt wurden, druckt workDiary ohne die Zeile nach.

Den Ausweis der Arbeitskosten nach § 35a EStG schreibt die Ausstellung ebenfalls
fest: Eine spätere Änderung der Organisationsregel oder der Kundenart ändert eine
ausgestellte Rechnung nicht mehr.

Bei der Regel **Bei Privatkunden ausweisen** gilt ein Kunde mit dem Merkmal
**Verbraucher** als Privatkunde. Ohne das Merkmal entscheidet wie bisher, ob
der Kunde weder Firma noch USt-IdNr. führt — Bestandskunden behalten so den
Ausweis.

## Einleitung, Bedingungen und Schluss

Ein neuer Rechnungsentwurf übernimmt die Standardbausteine für Rechnungen
(**Einstellungen**, Gruppe **Finanzen & Lohn**, **Textbausteine**). Die Karte **Belegtexte** auf der Rechnungsseite zeigt den
Wortlaut mit den heutigen Werten; unter **Texte bearbeiten** ändern Sie ihn für diese
Rechnung. Beim Ausstellen füllt WorkDiary Platzhalter wie Rechnungsnummer,
Leistungszeitraum und Fälligkeit und friert den Text ein. Er steht im PDF und als
Bemerkung in der E-Rechnung.

## Stornobeleg, Abschlag und Zahlung bei lokaler Buchhaltung

- **Stornobeleg in einem Schritt:** Der Storno einer ausgestellten Rechnung
  stellt den Stornobeleg sofort aus, mit Nummer und Datum. Es bleibt kein
  Entwurf zurück, der sich ändern oder löschen ließe. Scheitert das
  Ausstellen, bleibt die Rechnung unverändert.
- **Abschlag nach der Schlussrechnung:** Eine Abschlagsrechnung, die in einer
  Schlussrechnung abgesetzt ist, lässt sich weder stornieren noch korrigieren.
  Stornieren Sie zuerst die Schlussrechnung.
- **Bezahlt markieren:** Führt die lokale Buchhaltung die Rechnung
  (Rechnungsdatum ab dem Buchungsbeginn), steht **Bezahlt markieren** nicht
  zur Verfügung. Die Zahlung erfassen Sie im Zahlungsabgleich oder im Kassenbuch, damit der
  offene Posten im Hauptbuch ausgeglichen wird. Ältere Rechnungen markieren
  Sie weiter von Hand.
- **Gutschrift erstatten:** Das Guthaben einer Korrekturrechnung zu einer
  bezahlten Rechnung zahlen Sie per Überweisung aus und ordnen die Belastung
  im Zahlungsabgleich der Gutschrift zu.
- **Sicherheitseinbehalt:** Ein prozentualer Einbehalt folgt der
  Rechnungssumme, bis die Rechnung ausgestellt ist. Übersteigen die Einbehalte
  die Rechnungssumme, lässt sich die Rechnung nicht ausstellen. Wird ein
  Einbehalt freigegeben oder fällig und tragen die erfassten Zahlungen den
  vollen Betrag nicht, gilt die Rechnung nicht mehr als bezahlt.
- **E-Rechnung:** Eine Korrekturrechnung wird als Gutschrift (Typ 381) mit
  positiven Beträgen ausgegeben und nennt wie der Stornobeleg die
  Ursprungsrechnung.
