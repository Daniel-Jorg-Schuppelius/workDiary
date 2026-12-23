---
title: "Kunden & Lieferanten"
topic: contacts.manage
version: 22
keywords:
    - Kundenhinweis
    - Verbraucher
    - Privatkunde
    - Lieferanschrift
    - Vorschau als Kunde
    - Startpasswort
    - Zugang anlegen
    - Kundenstamm
    - Kundendaten
    - Stammdaten
    - Lieferantenstamm
    - Kunde anlegen
    - Lieferant anlegen
    - Debitor
    - Kreditor
    - Debitorennummer
    - Dubletten zusammenführen
    - Kunden importieren
    - Adressbuch
    - Geschäftspartner
    - CRM
    - Kundenportal
    - Portalzugang
audience: []
modules:
    - module.vertrieb
schema: process
related:
    - admin.number-formats
    - projects.manage
    - invoices.manage
    - admin.import
    - communication.notes
---

## Zweck und Hintergrund

Kunden und Lieferanten sind die zentralen Stammdaten von WorkDiary:
Projekte, Aufträge, Rechnungen, Kommunikation, Reisen und Auswertungen
hängen an ihnen. Saubere Stammdaten entscheiden darüber, ob spätere
Vorgänge — von der Zeitbuchung bis zur DATEV-Übergabe — ohne
Nacharbeit funktionieren.

## Voraussetzungen

- Das Recht, Kunden bzw. Lieferanten zu verwalten (in der Regel
  Verwaltung oder Vertrieb).
- Für Import statt Einzelanlage: der CSV-Import-Wizard der Verwaltung.
- Externe Kennungen (z. B. Debitorennummer, Kennungen aus
  Faktura-Integrationen), wenn Belege übergeben werden sollen.

## Empfohlener Ablauf

1. **Vor der Neuanlage suchen:** Prüfen Sie, ob der Geschäftspartner schon
   existiert — so entstehen keine Dubletten. Vorhandene Dubletten
   lassen sich zusammenführen, dabei wandert die Historie mit.
2. Legen Sie den Kontakt mit Name, Anschrift und Ansprechpartnern an.
   Vergibt laut **Nummernformate** ein Buchhaltungsprogramm die
   Kundennummer, ist das Feld gesperrt: Der Kunde wird beim Anlegen an das
   Programm übertragen und erhält dessen Nummer.
   Den Ansprechpartner erfassen Sie mit Anrede, Titel, Vorname, weiteren
   Vornamen und Nachname; dieselben Felder hat jede Zeile der
   Ansprechpartner-Liste. Die Buchhaltungsprogramme erhalten sie getrennt.
3. Ergänzen Sie Zahlungs- und Abrechnungsdaten sowie externe Kennungen
   vollständig — sie steuern Faktura und Buchhaltungsübergabe.
4. Verknüpfen Sie Projekte, Standorte und Vereinbarungen, sobald sie
   entstehen.
   Ein neuer Standort übernimmt Anschrift, Land und Koordinaten des gewählten Kunden als Vorschlag.

![Kundenliste mit Nummern, Kontaktdaten, Stundensätzen und Projektzahl](media/kunden/kundenliste.png)
*Die Kundenliste: Stammdaten, Stundensatz und verknüpfte Projekte je Geschäftspartner.*

**Behörden und Abgabenempfänger:** Führen Sie Finanzamt, Krankenkassen,
Berufsgenossenschaft oder Gemeinde als Lieferanten, damit die Buchhaltung
Steuern und Beiträge buchen kann, setzen Sie dort **In Auswertungen
ausblenden**. Die Belege bleiben erhalten; die Lieferantenauswertungen
lassen diese Stellen aus. Bei Kunden wirkt dasselbe Häkchen auf die kunden-
und projektbezogenen Berichte.

**Kommunikation:** Anrufe, E-Mails und Zusagen halten Sie als
Kommunikationsnotiz am Kunden oder Lieferanten fest. Die Notizen stehen auf
der Detailseite und in der zentralen Notizliste; eine Datenschutzauskunft zum
Lieferanten führt sie mit Anzahl und Zeitraum auf.

**Portalzugänge:** Im Abschnitt **Portalzugänge** der Kundenakte laden Sie
Ansprechpartner mit **Zugang einladen** ins Kundenportal ein; der Kontakt legt
sein Passwort über den Link in der Einladung selbst fest. Solange die
Einladung offen oder abgelaufen ist, steht **Einladung erneut senden** bereit.
Bei aktiven Zugängen setzt **Zugang zurücksetzen** den Zugang nach einer
Rückfrage zurück: Das bisherige Passwort gilt sofort nicht mehr, alle
Sitzungen werden beendet, und der Kontakt erhält eine neue Einladung;
eingerichtete Zwei-Faktor-Methoden bleiben bestehen. Hat der Kontakt nur sein
Passwort vergessen, ist das nicht nötig – er setzt es auf der Anmeldeseite des
Portals über **Passwort vergessen?** selbst zurück. **Deaktivieren** meldet
den Zugang sofort ab und sperrt die Anmeldung, **Reaktivieren** hebt das
wieder auf. Welche Bereiche ein Zugang sieht, legt die Portal-Konfiguration
des Kunden fest.

Hat ein Kontakt alle Zwei-Faktor-Methoden und Recovery-Codes verloren, entfernt **Zweiten Faktor zurücksetzen** nach einer Passwortbestätigung und einer Rückfrage alle Methoden und beendet alle Sitzungen. Der Kontakt erhält dazu eine E-Mail und meldet sich danach mit seinem Passwort an; verlangt Ihre Organisation Zwei-Faktor-Authentifizierung, richtet er sie dabei neu ein. Prüfen Sie vorher seine Identität, etwa durch einen Rückruf.

**Zugang anlegen** legt einen Zugang ohne Einladungs-E-Mail an, etwa am Telefon oder im Gespräch: Nach **Name** und **E-Mail** zeigt die Kundenakte einmalig ein zufälliges **Startpasswort**. Übergeben Sie es persönlich oder telefonisch, nie per E-Mail; das Portal versendet es nicht und speichert es nirgends im Klartext. Der Zugang steht bis zur ersten Anmeldung auf **Startpasswort ausstehend**; bei der ersten Anmeldung muss der Kontakt ein eigenes Passwort festlegen. Hat er das Startpasswort verloren, erzeugt **Startpasswort erzeugen** ein neues (das bisherige Passwort gilt sofort nicht mehr, alle Sitzungen enden). Beides verlangt eine Passwortbestätigung von Ihnen und wird protokolliert.

**Portal ansehen** öffnet das Kundenportal in einem neuen Tab so, wie dieser Kontakt es sieht – mit seinen Bereichen, Dokumenten und Rechnungen – und hilft bei Fragen wie „Wo finde ich …?“. Die Vorschau ist eine reine Ansicht: Aktionen sind gesperrt, Sicherheits- und Passwortseiten nicht erreichbar, und sie gilt nicht als Anmeldung des Kontakts. Sie endet mit **Vorschau beenden** in der gelben Leiste oder in der Kundenakte, spätestens nach 60 Minuten, und wird mit Beginn und Ende protokolliert. Dafür braucht es das Recht **Kundenportal in der Sicht eines Kunden ansehen**; ohne Zugang gibt es keine Vorschau – legen Sie zuerst einen an.

**Portal-Sichtbarkeit:** Neben den Bereichen wählen Sie hier den **sichtbaren Zeitraum der Zeiten** – **Standard der Organisation** (Einstellung **Kundenportal** in den Organisationseinstellungen, im Standard drei Kalenderjahre einschließlich des laufenden), eine feste Zahl von Jahren oder **unbegrenzt**. Das ist eine Sichtgrenze im Portal, keine Löschung. Die Freigabe **Auswertungen** zeigt dem Kunden Kennzahlen und Diagramme – nur aus Bereichen, die ebenfalls freigegeben sind (Zeiten in der eingestellten Detailstufe, Rechnungen, Abrechnungskonto, Tickets); wie jede neue Freigabe startet sie „aus“.

**Zugang entfernen:** Einen Zugang, der sich **nie angemeldet** hat (Einladung offen oder abgelaufen, Startpasswort ausstehend), löschen Sie mit **Zugang löschen** endgültig – es gibt keine Nachweise an ihm. Hat sich der Kontakt schon einmal angemeldet, bleibt der Datensatz: Deaktivieren Sie den Zugang und wählen Sie **Zugang entfernen**. Dann fallen Name, Anschrift und Anmeldemittel weg, die E-Mail-Adresse wird für eine neue Einladung frei, und Foto-Bestätigungen, Rückfragen und Anfragen bleiben als Nachweis („Ehemaliger Portalzugang“). Beides verlangt eine Passwortbestätigung und wird am Kunden protokolliert; entfernte Zugänge stehen nur noch in der Summenzeile unter der Liste. Deaktivierte Zugänge schlägt die Löschfristen-Prüfung (Bereich **Portalzugänge**) nach einem Jahr zur Entfernung vor.

## E-Rechnung

Im Kundendialog stehen die Felder der E-Rechnung im Abschnitt **Abrechnung &
Darstellung**:

- **E-Rechnungs-Standardformat**: Vorbelegung für neue Rechnungen und den
  Datei-Import dieses Kunden, etwa **XRechnung (XML)** oder **ZUGFeRD
  (Hybrid-PDF)**; **Kein Standard (PDF)** belässt es beim PDF.
- **Leitweg-ID / Käuferreferenz (BT-10)**: Pflichtangabe der XRechnung – bei
  Behörden die Leitweg-ID, sonst eine Referenz, die der Kunde vorgibt. Sieht die
  Angabe wie eine Leitweg-ID aus oder ist der Kunde öffentlicher Auftraggeber,
  speichert der Dialog sie vereinheitlicht (Großbuchstaben, ohne Leerzeichen)
  und prüft Aufbau und Prüfziffer nach der Formatspezifikation der KoSIT. Eine
  ungültige Leitweg-ID wird trotzdem gespeichert; der Dialog warnt mit dem
  Grund, etwa einer falschen Prüfziffer.
- **Peppol-Teilnehmer-ID**: Empfängerkennung für den Versand über Peppol in der
  Form Kennzahl:Kennung, etwa mit der USt-IdNr. oder der Leitweg-ID; leer heißt
  kein Peppol-Versand an diesen Kunden. Mit der Kennzahl 0204 muss eine gültige
  Leitweg-ID folgen, sonst lehnt der Dialog die Kennung ab – an eine falsche
  Adresse lässt sich nichts zustellen.
- **Empfängerprofil der E-Rechnung**: **Öffentlicher Auftraggeber (Behörde)**
  verschickt nur die XML per E-Mail, verlangt die Leitweg-ID, bettet die
  Unterlagen ein und legt den Leistungsnachweis automatisch bei; **Standard**
  gilt für alle übrigen Kunden, **Vorgabe der Organisation** übernimmt deren
  Einstellung.
- **Leistungsnachweis beilegen**: **Nach Empfängerprofil**, **Immer** oder
  **Nie**; der Nachweis entsteht bei der Ausstellung aus den abgerechneten
  Zeiten.
- **Größte E-Rechnung mit Unterlagen (MB)**: Obergrenze für die E-Rechnung samt
  eingebetteter Unterlagen; leer gilt die Grenze des Profils (Standard 15 MB,
  Behörde 10 MB).
- **Versandweg bei externer Rechnungshoheit**: Führt ein Fakturasystem Nummer
  und Inhalt der Rechnung, stellt entweder das Fakturasystem zu, oder
  WorkDiary versendet die Rechnung mit den Nachweisen – schalten Sie dann den
  automatischen Versand im Fakturasystem ab. Das Feld sehen Sie nur mit dem
  Recht **Finanzkonfiguration verwalten**.

Im Abschnitt **Portal & Sonstiges** steht neben der USt-IdNr. die
**Registernummer (Handelsregister)**, etwa „Amtsgericht Musterstadt HRB
12345“. Die E-Rechnung nennt sie als Registerkennung des Kunden (BT-47).
Schuldet der Kunde die Steuer (§ 13b UStG) und hat er keine USt-IdNr., genügt
die Registernummer für die E-Rechnung.

**Lieferanschrift:** Geht Ware an eine andere Anschrift als die Rechnung,
tragen Sie diese im aufklappbaren Abschnitt **Lieferanschrift** ein (Straße,
Adresszusatz, PLZ, Ort, Land). Bleibt der Abschnitt leer, ist die
Rechnungsanschrift die Lieferanschrift; leeren Sie alle Felder, entfällt eine
vorhandene Lieferanschrift. Listen, Belegkopf und Buchhaltungsprogramm behalten
die Rechnungsanschrift. Bei einer innergemeinschaftlichen Lieferung nennt die
E-Rechnung die Lieferanschrift mit Lieferland; eine ausgestellte Rechnung
behält die beim Ausstellen gültige, Storno und Korrekturrechnung nehmen die des
Originals. Die Detailseite zeigt sie unter **Kontakt**, beim Zusammenführen ist
sie ein eigenes Feld, und Datenauskunft, CSV-Import und -Export führen sie mit
(Spalten `shipping_street`, `shipping_supplement`, `shipping_zip`,
`shipping_city`, `shipping_country`; Kopfzeilen wie „Lieferstraße“,
„Liefer-PLZ“, „Lieferort“, „Lieferland“). Die Kunden-API und das MCP-Werkzeug
`create_customer` nehmen Registernummer und Lieferanschrift an; ein Update über
die API ändert nur die gesendeten Felder von Rechnungsanschrift, Bankverbindung
und Lieferanschrift. Die CSV-Liste der Kundenübersicht führt Registernummer und
Lieferanschrift mit; ihre Kopfzeilen versteht der CSV-Import.

**Zusammenführen:** Rechnungsanschrift und Bankverbindung stehen beim
Zusammenführen je als ein Feld. Der verbleibende Datensatz behält seine;
angehakt gilt die des gelöschten. Die andere bleibt als weitere Anschrift bzw.
Bankverbindung erhalten (etwa für die Datenauskunft), eine gleichlautende
entfällt.

Wie Unterlagen in die E-Rechnung kommen und was bei Behördenkunden gilt,
beschreibt das Hilfethema **Rechnungen & Belege**.

## Verbraucher und Leistungsort

Ist der Kunde eine Privatperson oder ein anderer Nichtunternehmer, setzen Sie im
Abschnitt **Portal & Sonstiges** den Haken **Verbraucher (kein Unternehmen)**.
Zusammen mit der Leistungsort-Art der Leistung bestimmt er den Steuerfall (§ 3a
UStG): An Verbraucher im Drittland sind Katalogleistungen – Beratung,
Datenverarbeitung, Rechte, Werbung, Vermietung beweglicher Gegenstände und
ähnliche – im Inland nicht steuerbar; die übrigen Leistungen tragen deutsche
Umsatzsteuer. Ohne Haken gilt der Kunde wie bisher als Unternehmen,
Bestandskunden ändern sich nicht. Ein Verbraucher schuldet nie selbst die
Steuer: Die Haken **Verbraucher** und **Leistungsempfänger schuldet die
Umsatzsteuer** lassen sich nicht zugleich setzen.

Die Detailseite zeigt den **Leistungsempfänger** (Verbraucher oder Unternehmen);
beim Zusammenführen ist er ein eigenes Feld. Datenauskunft, CSV-Import und
-Export (Spalte `is_consumer`, Kopfzeile etwa „Verbraucher“), die Kunden-API und
das MCP-Werkzeug `create_customer` führen ihn mit; ein Update über die API ohne
das Feld lässt es unverändert. Eine ausgestellte Rechnung behält den beim
Ausstellen gültigen Stand, Storno und Korrekturrechnung den des Originals. Wo
die Leistungsort-Art gepflegt wird, beschreibt das Hilfethema **Rechnungen &
Belege**.

## Beispiel aus der Praxis

Ein IT-Dienstleister legt die „Müller GmbH" an, hinterlegt
Rechnungsanschrift, Zahlungsziel und die Debitorennummer aus der
Kanzlei. Als später der erste DATEV-Stapel erzeugt wird, ist kein
einziger Beleg wegen fehlender Stammdaten blockiert.

## Typische Fehler

- **Dubletten anlegen**, weil vor der Neuanlage nicht gesucht wurde —
  Auswertungen und Historie zersplittern.
- **Historische Beziehungen löschen:** Nicht mehr verwendete Kontakte
  besser deaktivieren oder archivieren; Belege und Zeiten bleiben so
  nachvollziehbar.
- **Abrechnungsdaten „nebenbei" ändern:** Änderungen wirken auf
  zukünftige Vorgänge; bereits erzeugte Belege behalten bewusst ihren
  dokumentierten Stand.

## Auswirkungen und nächste Schritte

Stammdatenänderungen wirken nur nach vorn — abgeschlossene Übergaben
bleiben unverändert. Als Nächstes: Projekte am Kunden anlegen, die
Abrechnungsdaten für Rechnungen prüfen und bei größeren Beständen den
CSV-Import statt der Einzelanlage nutzen.

## Lieferant: Steuerdaten und Gutschriftsverfahren

Am Lieferanten werden **USt-IdNr.** und **Steuernummer** gepflegt. Rechnet Ihre Organisation die Leistungen eines Lieferanten selbst ab, tragen Sie das Datum der **Vereinbarung über das Gutschriftsverfahren** ein; erst dann lassen sich Gutschriften an ihn ausstellen. Die Lieferantenseite zeigt die Vereinbarung und die letzten Gutschriften.

## Rechnungen & Belege in der Akte

Die Karte **Rechnungen & Belege** zeigt neben den Rechnungen aus WorkDiary die
Belege der angebundenen Buchhaltungsprogramme im Zeitraum der Kopfzeile:
Lexoffice, sevDesk, easybill, orgaMAX, Invoice Ninja, Akaunting, JTL-Wawi und
InvoicePlane beim Kunden und beim Lieferanten. Ein
Programm erscheint, solange sein Belegabruf für Ihre Organisation eingerichtet
ist; die Spalte „Quelle“ nennt es. Zugeordnet werden die Belege beim Abruf über
die Kontaktverknüpfung, die Kundennummer oder den Lieferantennamen; fehlt die
Verknüpfung, sagt die leere Karte das. Wo das Programm ein PDF liefert
(sevDesk-Rechnungen und -Gutschriften, easybill, orgaMAX-Rechnungen), lädt
**Original-PDF** es direkt.
Eingangsbelege dieser Programme lassen sich außerdem als Materialkosten des
Kunden und im Einkauf von Abos und Lizenzen zuteilen.

## Lieferanten an die Buchhaltung übertragen

Führt WorkDiary die Stammdaten, gehen Lieferanten wie Kunden an das
Buchhaltungsprogramm: Lexoffice, sevDesk, easybill und orgaMAX. Übertragen
wird beim Anlegen, wenn das Programm laut **Nummernformate** die
Lieferantennummer vergibt, und nach Änderungen an einem bereits verknüpften
Lieferanten. easybill und orgaMAX vergeben auf Wunsch die Lieferantennummer;
sevDesk legt einen Kontakt der Kategorie „Lieferant“ an und führt keine eigene
Lieferantennummer, die Nummer bleibt dann die aus WorkDiary. orgaMAX nimmt
Lieferanten nur an, wenn in der orgaMAX-Verwaltung die Capability
„Lieferanten“ aktiv ist und „WorkDiary führt“ gilt; sonst führt orgaMAX die
Lieferanten und WorkDiary ordnet sie nur zu.

Lieferanten aus der Zeit vor der Anbindung erreicht das nicht. Sie überträgt
**An Buchhaltung übertragen** in der Lieferantenakte einzeln, an das erste
aktive Programm, das Lieferanten annimmt; der Betrieb kann alle auf einmal mit
`php artisan accounting:push-contacts <programm> --suppliers` übertragen. Ein
schon verknüpfter Lieferant wird dabei aktualisiert, nicht doppelt angelegt;
archivierte Lieferanten und der Sammellieferant bleiben außen vor. Führt die
Buchhaltung die Stammdaten, gibt es den Knopf nicht und der Lauf überträgt
nichts.

## Stammdaten aus dem Buchhaltungsprogramm

Steht die Stammdatenhoheit auf „Buchhaltung führt“, überträgt WorkDiary keine
Kontakte. Stattdessen kommen Kunden und Lieferanten aus dem Programm: Lexoffice
und orgaMAX über ihren eigenen Kontaktabgleich, sevDesk und easybill stündlich
nach diesen Regeln:

- Ein schon verknüpfter Kontakt übernimmt den Stand des Programms (Name,
  USt-IdNr., Steuernummer, Anschrift, E-Mail und Telefon; bei easybill auch
  den Ansprechpartner).
- Ein sicherer Treffer, etwa über die USt-IdNr., wird verknüpft.
- Alles Unklare erscheint als Klärfall in der **Zuordnungs-Inbox**; neu
  angelegt wird nichts.

sevDesk liefert die Rolle über die Kontaktkategorie: „Kunde“ und „Lieferant“
werden übernommen, Partner, Interessenten und Ansprechpartner einer Firma
nicht. Anschrift ist die sevDesk-Adresse der Kategorie, die WorkDiary beim
Übertragen verwendet, sonst die einzige Adresse; bei E-Mail, Telefon, Mobil,
Fax und Webseite gilt der als Hauptweg markierte, sonst der einzige. Bei
mehreren ohne diese Kennzeichen bleibt der Wert in WorkDiary unverändert, das
Land ebenso. easybill unterscheidet über Kunden- und Lieferantennummer; ein
Kontakt mit beiden Nummern ist Kunde und Lieferant. Archivierte
easybill-Kontakte bleiben draußen.

## Kunden- und Lieferanten-Cockpit

Die Akte bündelt, was andere Module zum Kontakt wissen: beim Kunden offene
Tickets, Verträge mit der nächsten Frist, Vereinbarungen,
Gewährleistungsfristen, Bürgschaften, Umfragen mit NPS, Domains sowie Abos und
Lizenzen; beim Lieferanten Bestellungen, Pflichtnachweise, Verträge und
Fristen. Ein Abschnitt erscheint nur, wenn das Modul freigeschaltet ist, Sie
das Recht dazu haben und es Einträge gibt; die Zahlen entsprechen der
jeweiligen Liste. Shop-Bestellungen aus Etsy und Billbee sieht die
Administration. Lieferanten haben wie Kunden eigene Felder und Dokumente.

Beim Lieferanten kommen die **Kataloge** (Name, Zahl der Artikel, letzter Import; mit dem Leserecht des Lagers) und die **Leistung** hinzu: die Scorecard der letzten zwölf Monate mit Gesamt-Score, Termintreue, Reklamationsquote, Preisentwicklung, ISMS-Qualität, Regressverhalten und Durchlaufzeit — jede Zeile öffnet die Scorecard mit demselben Zeitraum. Leasing- und Finanzierungsverträge mit dem Lieferanten als Leasinggeber stehen mit dem Recht auf die Leasingakten in der Akte. Am Kunden erscheinen zusätzlich die gebuchten und angefragten **Termine** (Calendly, Terminbuchung) für alle, die die Seite „Terminanfragen“ öffnen dürfen.

**Buchhaltung führt:** Führt laut Datenführerschaft die Buchhaltung die Stammdaten von Kunden und Lieferanten, zeigt das Formular einen Hinweis. Ändern lässt sich weiter alles, doch der nächste Abgleich überschreibt lokale Änderungen — dauerhaft ändern Sie die Daten im Buchhaltungsprogramm.

## Hinweise und „Neu seit Ihrem letzten Besuch“

**Hinweise** halten fest, was alle beim Kontakt mit einem Kunden oder Lieferanten wissen müssen, etwa „Bitte nur schriftlich“ oder „Keine Arbeiten vor Ausgleich der offenen Rechnung“. Es gibt drei Stufen: **Stopp**, **Achtung** und **Info**. Ein Hinweis steht oben in der Akte und auf den Vorgängen des Kunden (Auftrag, Angebot, Rechnung, Ticket, Projekt). Ist ein Ablaufdatum gesetzt, erscheint der Hinweis ab dem Folgetag nirgends mehr; abgelaufene Hinweise finden Sie in der Akte unter „Abgelaufen“ und können sie dort verlängern oder löschen. Im Kundenportal erscheinen Hinweise nie.

Anlegen, ändern und löschen dürfen Personen mit dem Recht „Hinweise an Kunden und Lieferanten pflegen“; lesen darf, wer den Kunden bzw. Lieferanten sehen darf. Den Text speichert WorkDiary verschlüsselt.

Beim ersten Öffnen der Akte am Tag zeigt ein Dialog die Hinweise und, beim Kunden, was seit Ihrem letzten Besuch neu ist. Gibt es weder Hinweise noch Neues, erscheint kein Dialog. Einen **Stopp**-Hinweis bestätigen Sie mit „Verstanden“; bis dahin öffnet sich der Dialog bei jedem Aufruf erneut. Die Bestätigung gilt für den Tag und die Fassung des Hinweises: Ändert jemand Stufe, Text oder Ablauf, ist sie neu fällig. Wer wann bestätigt hat, steht im Bearbeitungsdialog des Hinweises. Ein Hinweis sperrt nichts; Sperren gehören an den Vorgang (Mahnsperre, Liefersperre).

**Neu seit Ihrem letzten Besuch** zeigt am Kunden-Cockpit und im Auftrag neue und abgeschlossene Aufträge, zugeordnete Mails, Kommunikationsnotizen, neue Dokumente, Antworten und Eingänge aus dem Kundenportal sowie Änderungen aus dem Verlauf, nach Bereich gruppiert; lange Bereiche sind zugeklappt. Bezugspunkt ist Ihr letzter Besuch vor heute, ohne Besuch der Abschluss des letzten Auftrags (im Auftrag: derselben Art), sonst 90 Tage. Sie können stattdessen 7, 30 oder 90 Tage wählen. Es erscheint nur, was Sie sehen dürfen; Ihre eigenen Einträge sind ausgeblendet.

## Ansprechpartner je Bereich und Geburtstage

Jedem Ansprechpartner können Sie einen oder mehrere **Bereiche** zuordnen, etwa Buchhaltung, Lohn oder Rechnungen. Den Katalog pflegen Personen mit dem Recht „Bereiche der Ansprechpartner und den Schalter für Geburtstage pflegen“ auf der Einstellungsseite unter **Ansprechpartner je Bereich**; das Branchenprofil Steuerberatung bringt Vorschläge mit. Ein Bereich wird abgeschaltet, nicht gelöscht.

Unterlagen anfordern und erinnern, Rechnungsversand, Mahnungen und Rundschreiben gehen an den Ansprechpartner des passenden Bereichs; gibt es dort niemanden mit gültiger E-Mail-Adresse, an den Hauptkontakt. Das Cockpit zeigt je Bereich, wer erreicht wird.

**Geburtstage** sind aus, bis die Organisation sie auf derselben Seite einschaltet. Dann lässt sich ein Geburtsdatum am Ansprechpartner und am Kunden als Person erfassen. Die Kachel „Geburtstage diese Woche“ und der Kalender zeigen den Tag ohne Jahr, und nur Personen, die den Kunden bzw. Lieferanten sehen dürfen. In Kalender-Abos erscheinen Geburtstage nicht. Wer am 29. Februar Geburtstag hat, erscheint in anderen Jahren am 28. Februar. Abschalten löscht alle gespeicherten Geburtsdaten der Organisation.
