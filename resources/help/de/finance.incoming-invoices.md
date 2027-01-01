---
title: "Rechnungseingang"
topic: finance.incoming-invoices
version: 20
keywords:
    - Mehrere Steuersätze
    - Eingangsrechnung
    - Lieferantenrechnung
    - Kreditorenrechnung
    - Rechnungspostfach
    - Rechnungseingang
    - XRechnung empfangen
    - ZUGFeRD
    - Factur-X
    - E-Rechnung prüfen
    - Rechnungsprüfung
    - Rechnung zuordnen
    - Sammellieferant
    - Sammelkunde
    - Klärfall
    - Rechnung freigeben
    - Zahlungsfreigabe
    - EN 16931
    - Übergabe an Lexware
    - Buchungskategorie
    - Doppel-Eingang
    - doppelte Rechnung
    - Rechnungsordner
    - Rechnungsvorschau
    - Erkennung korrigieren
audience: []
modules:
    - module.vertrieb
related:
    - invoices.manage
    - finance.datev-bookings
---

Der **Rechnungseingang** (Menü Abrechnung → Rechnungseingang) nimmt
Rechnungen entgegen, ordnet sie Lieferanten oder Kunden zu und führt sie
durch Prüfung und Zahlungsfreigabe — ohne die Rechnungshoheit des führenden
Buchhaltungs- bzw. Faktura-Programms anzutasten.

**Eingangskanäle:** Rechnungen kommen über das Rechnungspostfach, den
Datei-Upload, Peppol oder die Cloud-Ablage herein. Alle Kanäle durchlaufen
dieselbe Verarbeitung: Dublettenprüfung, Sicherheitsprüfung, Lesen der
E-Rechnung bzw. Erkennung aus PDF oder Bild, Validierung und Abweichungen.
Das unveränderte Original liegt als Dokument vom Typ Rechnung im DMS.

**Rechnungspostfach:** Unter Verwaltung → Daten & Schnittstellen → E-Mail-Eingang
öffnen Sie das Postfach über „Bearbeiten“ (oder legen ein neues an) und schalten
im Dialog unter „Verwendung“ den Umschalter „Rechnungspostfach“ ein. In der
Postfachliste erscheint danach das Kennzeichen „Rechnungen“. Jede Mail wird
nach Rechnungen ausgewertet, nicht nach Anhängen:

- Eine XRechnung (XML) ist das Original. Ein mitgeschicktes PDF derselben
  Rechnung hängt als Begleitdatei daran.
- Weitere Anhänge wie AGB oder Lieferscheine werden Begleitdateien.
- Eingebettete Logos und Signaturbilder werden nicht verarbeitet.
- Enthält eine Mail keine erkennbare Rechnung, wird der Anhang ein
  **Klärfall**: Das Original liegt vor, die Werte erfassen Sie selbst.
- Fehlte dem Server beim Eingang die Texterkennung, wiederholt die
  Sammelaktion „Erneut erkennen“ im Reiter „Zuzuordnen“ die Erkennung der
  ausgewählten Klärfälle aus dem abgelegten Original. Erfasste Werte,
  übergebene und abgelehnte Eingänge bleiben unverändert.
- Liegen XML und Sichtrechnung derselben Rechnung in einer Mail, bleibt die
  XML das Original und die PDF wird Begleitdatei, auch wenn die XML eine
  längere Nummer trägt. Nennt die XML keinen Verkäufer, keine USt-IdNr. oder
  keine Bankverbindung, ergänzt die PDF diese Werte; die Detailseite nennt die
  ergänzten Felder.
- „Erneut prüfen“ wiederholt für E-Rechnungen die Schema- und KoSIT-Prüfung
  am abgelegten Original, etwa wenn der Validator beim Empfang fehlte. Werte,
  Zuordnung und Übergabe bleiben unverändert.
- „Fachlich freigeben“ als Sammelaktion im Reiter „Zu prüfen“ gibt die
  ausgewählten Eingänge frei. Eingänge ohne Partei, mit unzulässigem Status
  oder mit Hindernissen am Übergabe-Tor (Summen, Adressierung, möglicher
  Doppel-Eingang) bleiben stehen; die Meldung nennt die Gründe.
- Die eigene Organisation ist nie die Gegenpartei: Absender und Mail-Domains
  der eigenen Postfächer, Nutzerkonten und E-Rechnungs-Stammdaten zählen weder
  als Vorschlag noch als ähnlicher Stammsatz, auch bei weitergeleiteten Mails.
- Mails ganz ohne Rechnungsanhang (etwa nur mit Download-Link) landen in der
  Zuordnungs-Inbox der Verwaltung, gekennzeichnet als Rechnungspostfach.
- Eine als Anlage weitergeleitete Mail wird ausgepackt; die Rechnung darin
  zählt wie ein direkter Anhang.

**Abruf und Bestand:** Abgerufen wird ab dem Tag unter „Abruf ab“ nach Stand —
auch Mails, die schon jemand gelesen hat. Am besten wählen Sie einen eigenen
Ordner, in den eine Regel die Rechnungen sortiert (Unterordner mit „/“, etwa
Posteingang/Rechnungen). Ältere Rechnungen holt „Ältere Mails nachholen“ in
der Postfach-Verwaltung; dieselbe Rechnung wird dabei nicht doppelt angelegt.
Liegt eine Rechnungsmail in einem anderen Postfach, übernimmt „Als
Eingangsrechnung übernehmen“ in der Zuordnungs-Inbox ihre Anhänge.

**Erkennung:** Eine E-Rechnung (XRechnung oder ZUGFeRD/Factur-X) liefert
verbindliche Werte. Bei PDF und Foto werden die Werte erkannt und sind ein
Vorschlag, den Sie am Original prüfen. Ist eine Rechnung im inländischen
B2B-Verkehr keine E-Rechnung, erscheint ein Hinweis: Das ist nur
übergangsweise zulässig, bis Ende 2026 bzw. für kleine Aussteller bis Ende
2027. Der Hinweis sperrt nichts; Kleinbetragsrechnungen bis 250 € sind
ausgenommen.

**Richtung:** Sind Sie Käufer, ist es ein Eingangsbeleg mit einem Lieferanten
als Gegenpartei. Sind Sie Verkäufer — etwa bei Rechnungskopien aus Shop oder
Kasse oder bei Gutschriften im Gutschriftverfahren —, ist es ein
Ausgangsbeleg mit einem Kunden als Gegenpartei. Ausgangsbelege erscheinen nie
in Zahlungsvorschlag, Zahllauf oder Einbehalten. Nennt eine Rechnung einen
fremden Käufer, meldet die Prüfung „nicht an uns adressiert“; die Kopie einer
bereits erfassten eigenen Rechnung wird ebenfalls gemeldet.

**Arbeitsliste:** Die Reiter „Zuzuordnen“ und „Zu prüfen“ zeigen alle offenen
Eingänge, „Alle“ den gewählten Zeitraum. Der Menüeintrag zählt die
zuzuordnenden Eingänge. Die Buchhaltung erhält morgens eine Benachrichtigung,
solange etwas zuzuordnen ist.

**Registernummer des Verkäufers:** Nennt eine E-Rechnung die Registernummer
des Verkäufers (Handelsregister, BT-30), zeigt die Detailseite sie bei den
Rechnungsdaten. Sie ist keine Steuernummer und zählt nicht für die Zuordnung;
bis zu diesem Update las WorkDiary sie aus UBL-Rechnungen als Steuernummer.
Ältere Eingänge berichtigt der Betrieb einmalig mit
`php artisan incoming-invoices:repair-seller-ids`: Der Befehl liest Steuer- und
Registernummer aus dem abgelegten Original neu, lässt Zuordnungen, Entscheidungen
und Übergaben stehen und bietet offene Eingänge erneut der Zuordnung an.
Eingänge, die über die falsch gelesene Steuernummer zugeordnet wurden, nennt der
Lauf zur Prüfung.

**Zuordnung:** Automatisch zugeordnet wird nur, wenn genau eine Partei über
ein exaktes Merkmal des Belegs trifft: USt-IdNr., Steuernummer oder IBAN.
Treffen mehrere, bleibt der Eingang zuzuordnen und die Prüfung nennt die
Kandidaten. Die eigenen Kennungen Ihrer Organisation zählen nie als Treffer.
Über „Zuordnen“ wählen Sie selbst:

- eine bestehende Partei (Vorschläge stehen oben),
- den Sammellieferanten bzw. Sammelkunden,
- eine Neuanlage, vorbefüllt aus den Belegdaten,
- „Keine Rechnung“ — der Eingang wird mit Begründung abgelehnt.

Dabei lässt sich auch die Richtung korrigieren. Mit „Absender merken“ ordnet
das System künftige Mails dieses Absenders derselben Partei zu, solange der
Beleg selbst keine andere Partei nennt. Bei Klärfällen tragen Sie über
„Werte erfassen“ Nummer, Datum und Beträge ein; erkannte oder schon erfasste
Werte ändern Sie über „Werte korrigieren“, auch direkt in der Karte
„Rechnungsdaten“. Mehrere Eingänge derselben Partei ordnen Sie in der Liste
gemeinsam zu.

**Mehrere Steuersätze:** Setzt sich der Betrag aus mehreren Steuersätzen
zusammen, tragen Sie im Dialog je Satz eine Zeile mit Netto und Steuer ein
(„Steuersatz hinzufügen“). Der Dialog zeigt die Summe und meldet, wenn sie
nicht zum Brutto passt; Netto und Steuer der Rechnung sind die Summen der
Zeilen. Nennt der Beleg nur einen Satz und keine Beträge
(Kleinbetragsrechnung „inkl. 19 % USt“), genügen Satz und Brutto: Netto und
Steuer werden herausgerechnet. Erkennt das System im Beleg mehrere Steuerzeilen,
die zusammen das Brutto ergeben, sind die Zeilen vorbelegt.

**Original neben den Werten:** Die Detailseite zeigt das Original neben den
Rechnungsdaten, damit Erkennungsfehler sofort auffallen: PDF und Fotos (JPEG,
PNG, GIF, WebP) wie eingegangen, TIFF-Scans als PDF, eine XRechnung bzw. das
XML einer E-Rechnung als lesbare Rechnung. Beim Scrollen bleibt das Original
stehen; „In neuem Tab öffnen“ zeigt es groß. Auch der Dialog „Werte
korrigieren“ zeigt es neben den Feldern. Lässt sich ein TIFF-Scan nicht
umwandeln, erscheint ein Hinweis; das Original öffnen Sie dann über „Original
(XML/PDF)“. Das Ansehen eines vertraulichen Dokuments wird wie der Download
protokolliert. Die Werte einer E-Rechnung lassen sich nicht ändern, ihr XML
ist das Original.

Mit „Auch die anderen offenen Eingänge genauso behandeln“ erledigen Sie alle
offenen Belege derselben Gegenpartei in einem Schritt, beim Zuordnen wie beim
Ablehnen. Unter „Keine Rechnung“ legen Sie fest, was mit künftigen Belegen
dieser Gegenpartei geschieht: „automatisch als keine Rechnung ablegen“ oder
„gar nicht aufnehmen (verwerfen)“. Verwerfen entfernt Beleg, Dokument und
Dateien; es bleibt der Audit-Eintrag mit Prüfsumme, Nummer, Verkäufer,
Absender und Grund. WorkDiary legt dafür eine Posteingangsregel an.

**Posteingangsregeln** sind Automationsregeln zum Auslöser „Rechnungseingang
eingegangen“. Sie sehen sie über „Regeln“ im Menü der Seite, zusammen mit den
Absenderregeln, schalten sie aus und ein und löschen sie; Bedingungen und
Aktionen bearbeiten Administratoren auf der Automationsseite. Bedingungen
prüfen unter anderem Verkäufer (`seller_name_key`, normalisiert), USt-IdNr.
(`seller_vat_id`), Absender (`sender_email`, `sender_domain`), Betreff
(`mail_subject`), Anhangsnamen (`attachment_names`), Dateiname (`file_name`),
Land (`country`), Brutto (`amount_gross`) und Erkennung (`recognition`);
Operatoren sind unter anderem „ist“, „enthält“, „beginnt mit“, „endet mit“ und
„entspricht“ (regulärer Ausdruck). Aktionen: verwerfen, als keine Rechnung
ablegen, einer Partei zuordnen. Die erste passende Regel gewinnt; Regeln
greifen beim Abruf, beim Upload und bei der Nacherkennung.

**Keine Rechnung – löschen:** Werbung, Lieferscheine oder Signaturbilder
entfernen Sie in einem Schritt: über das Papierkorb-Symbol in der Zeile, über
„Keine Rechnung – löschen“ für die Auswahl oder auf der Detailseite. Beleg,
Dokument und Dateien werden entfernt, eine Zuordnung wird vorher aufgehoben;
es bleibt der Audit-Eintrag. Das geht nur für offene Eingänge: fachlich
freigegebene, übergebene und per Legal Hold gehaltene bleiben stehen.

Eine so gelöschte Datei merkt sich WorkDiary: Liegt dieselbe Datei einer
späteren Mail bei, etwa die AGB, wird sie nicht wieder aufgenommen. Unter
„Regeln“ stehen die gelöschten Dateien mit „Wieder zulassen“; ein Upload von
Hand lässt die Datei ebenfalls wieder zu. Die Liste blättert und lässt sich
nach dem Dateinamen durchsuchen; ein Eintrag, dessen Datei zwei Jahre lang
nicht mehr eingegangen ist, entfällt von selbst.

**An Rechnung anhängen:** Eine Mahnung oder ein anderes Schreiben zu einer
Rechnung hängen Sie im Dialog „Zuordnen“ über den Weg „An Rechnung anhängen“
an die Rechnung; sie darf schon freigegeben oder übergeben sein. Der Beleg
steht danach unter den Anhängen der Rechnung, der eigene Eingang entfällt. Ist
die Rechnung noch nicht eingegangen, tragen Sie ihre Nummer ein: Der Beleg
wartet im Reiter „Wartet auf Rechnung“ und hängt sich an, sobald ein Eingang
diese Nummer trägt. Bei Belegen aus dem Postfach nennt die Karte „Eingang“
Absender, Betreff, Empfangszeit, Postfach und Anhänge der E-Mail.

Den Text der E-Mail lesen Sie in der Karte „Original“ über den Umschalter
„E-Mail“; für ältere Eingänge laden Sie ihn in der Karte „Eingang“ über
„E-Mail aus dem Postfach nachladen“ nach, solange das Postfach die Nachricht
noch hat. Sieben Jahre nach der Entscheidung über den Beleg leert das System den
Text der E-Mail samt Betreff, Absendername und Anhangsnamen; der Beleg selbst
sowie Absenderadresse, Empfangszeit und Postfach bleiben. Ein geleerter Text
wird nicht wieder nachgeladen. Die Frist stellt der Betreiber ein
(`INVOICING_MAIL_TEXT_RETENTION_DAYS`, 0 = nie).
Im Änderungsprotokoll des Belegs stehen Betreff, Absendername und
Anhangsnamen nicht; in älteren Protokollzeilen schwärzt sie derselbe Lauf
und hält das im Schwärzungsnachweis fest. Das gilt auch für gelöschte
Eingänge („Keine Rechnung“, Ablehnen mit Löschung): Dort läuft dieselbe Frist
ab der letzten Protokollzeile, in der Regel der Löschung.

**Durcharbeiten:** In den Reitern „Zuzuordnen“ und „Zu prüfen“ öffnet
„Durcharbeiten“ den ersten Eingang. Der Kopf zeigt den Stand („3 von 17“) und
führt mit „Weiter“ zum nächsten. Nach dem Zuordnen, Entscheiden oder Löschen
folgt der nächste Eingang von selbst; solange ein Eingang noch im Reiter
steht, etwa nach dem Erfassen der Werte, bleibt er geöffnet. Am Ende der
Schlange kommen übersprungene Eingänge erneut, danach die Liste.

Abgelehnte Belege stehen im Reiter „Abgelehnt“ und lassen sich dort endgültig
löschen. Nach der eingestellten Frist (Standard 30 Tage) schlägt die
Aufbewahrung ihre Vernichtung vor; gelöscht wird erst nach Freigabe.

**Erkennung von PDF und Scan:** WorkDiary liest Beschriftungen und Werte auch
dann, wenn sie in getrennten Spalten oder in einer Kopfzeile über der
Wertezeile stehen. Fehlt ein Rechnungsdatum, gilt „Ort, Datum“ im Briefkopf
oder ein nacktes „Datum“; ein Lieferdatum wird nur als Vorschlag im Dialog
„Werte erfassen“ vorbelegt und gekennzeichnet. Mahnungen, Lieferscheine,
Auftragsbestätigungen, Angebote und Versandmarken erkennt der Eingang als
solche: Die Liste zeigt „Sieht aus wie“, der Zuordnen-Dialog belegt „Keine
Rechnung“ vor, Mahnungen nennen die angemahnten Rechnungen mit Link.
Administratoren messen die Erkennung mit `incoming-invoices:measure-recognition`
gegen die gespeicherten Belegtexte.

**KI-Rückfall:** Ist unter **Verwaltung → KI-Dienste** eine Verbindung
eingerichtet und die Fähigkeit „Rechnungseingang: Belegfelder auslesen“
freigegeben, ergänzt die KI nur noch fehlende Kernfelder (Nummer, Datum,
Fälligkeit, Beträge, Steuersatz, Käuferreferenz) — geprüft auf Format und
Plausibilität, nie für E-Rechnungen und nie ohne Ihre Prüfung. Ohne
Verbindung arbeitet die Erkennung unverändert. Fehlt einem Beleg der
Textindex (etwa nach einem Ausfall der Textwerkzeuge), liest
`search:extract-texts --retry-failed` ihn nach.

**Belegvorlagen:** Über „Vorlage“ auf der Belegseite ziehen Sie auf dem
gerenderten Beleg je Feld ein Rechteck über Beschriftung und Wert
(Rechnungsnummer, Datum, Fälligkeit, Beträge, USt-IdNr.). Die Beschriftung
wird zum Anker: Der Wert wird daneben gelesen, auf welcher Seite und in
welcher Höhe er auch steht, denn Summenblöcke wandern mit der Zahl der
Positionen. Ohne Beschriftung bleibt die Zone an fester Stelle. Das Kästchen bleibt, wie Sie es gezeichnet haben, und wandert beim
Anwenden an den gefundenen Anker; den Anker schalten Sie je Zone ab, wenn die
Lage fest bleiben soll. Je Zone wählen Sie den Bereich (feste, erste, letzte
oder jede Seite) und können für Sonderfälle ein Zeilenmuster hinterlegen
(regulärer Ausdruck auf den Text im Kästchen, Zeile für Zeile; die erste
Klammergruppe ist der Wert, etwa um aus einem größeren Kästchen einen
bestimmten Wert zu holen). Der Editor zeigt die
ersten drei Seiten und die letzte. Im Speichern-Block wählen Sie, welche
Vorlage Sie bearbeiten, oder legen eine neue an; die Zonenliste ist der neue
Stand dieser Vorlage, entfernte Zonen sind nach dem Speichern weg, und die
Vorlage merkt sich die Kopfform des Belegs als weitere Variante. Der Probelauf prüft die gezeichneten Zonen
gegen die offenen Belege derselben Form, ohne zu speichern. Der Lieferant der
Vorlage wird jedem getroffenen Beleg zugeordnet und ist der Verkäufer.
Gespeichert wird die Vorlage mit einem Fingerabdruck aus Kopf und Fuß der
ersten Seite; sie füllt nur Rechnungen, nie Mahnungen oder Lieferscheine
desselben Absenders, und nur plausible Werte (kein Prozentsatz als Betrag,
kein Datum als Nummer). Jede Korrektur in „Werte erfassen“ lernt mit: Der
eingegebene Wert wird auf dem Beleg gesucht und samt Beschriftung als Zone
gemerkt; nach dem zweiten übereinstimmenden Treffer gilt die gelernte Zone
als bestätigt und schlägt die Heuristik. Die Seite „Belegvorlagen“ (über
„Regeln“) listet alle Vorlagen mit Feldern, Treffern und zuletzt getroffenem
Beleg; dort benennen Sie um, setzen den Lieferanten, öffnen den Zonen-Editor,
starten einen Probelauf, führen doppelte Vorlagen zusammen und löschen. Zonen
gibt es nur für PDF-Belege. Fehlt einem Beleg jede Rechnungsnummer, vertritt
die Auftrags- bzw. Bestellnummer sie mit Hinweis.

**Zuordnung korrigieren und Sammelaktion:** Die Sammelaktion verlangt eine
Wahl; „Neu aus Belegdaten (je Gegenpartei)“ legt je Gegenpartei einen
Stammsatz aus dem ersten Beleg an oder nimmt eine bestehende Partei mit
gleicher USt-IdNr. oder gleichem Namen, der Sammelkontakt steht hinten und
fragt mit den Gruppen der Auswahl zurück. Eine Zuordnung heben Sie im Dialog
über „Zuordnung aufheben“ oder als Sammelaktion auf, solange der Beleg nicht
übergeben ist; umhängen ist erneutes Zuordnen, auch in den Reitern „Zu
prüfen“ und „Alle“. Unter „Regeln“ zeigt „Am Sammelkontakt geparkt“ die
Belege am Sammellieferanten oder Sammelkunden nach Gegenpartei; „Anlegen und
umhängen“ erzeugt oder übernimmt die Partei und hängt die offenen Belege um.
Ist ein Buchhaltungsprogramm angebunden (Lexware Office, easybill, sevDesk,
orgaMAX), sucht der Dialog dort nach E-Mail und Name und bietet Treffer als
„Aus Buchhaltung übernehmen“ an: Der Stammsatz entsteht aus dem Kontakt und
wird samt Kontaktnummer verknüpft. sevDesk liefert dabei weder E-Mail noch
Anschrift, orgaMAX-Lieferanten keine USt-IdNr. Vor „Neu aus Belegdaten“
warnt der Dialog vor ähnlichen Stammsätzen; eine bestehende Partei mit
derselben USt-IdNr. sperrt die Neuanlage. Führt die Buchhaltung die
Stammdaten, sagt der Dialog, dass der neue Stammsatz nicht übertragen wird.

**Sammellieferant und Sammelkunde:** Für Einmallieferanten und Einmalkunden
gibt es je Organisation einen Sammelkontakt. Der Name der echten Partei
bleibt am Beleg. Ein Sammelkontakt wird nie als eigener Kontakt an ein
Buchhaltungssystem übertragen, lässt sich nicht zusammenführen, erhält keinen
Portalzugang und keine eigene Rechnung. Bei Reverse Charge (§ 13b),
innergemeinschaftlichen Fällen und Drittland ist er gesperrt — dort braucht
es einen echten Firmenkontakt.

**IBAN-Prüfung:** Weicht die IBAN der Rechnung von allen hinterlegten
Bankverbindungen des Lieferanten ab, weist die Seite darauf hin, und die
Zahlung verlangt eine Bestätigung. Rechnungen an den Sammellieferanten
verlangen diese Bestätigung immer. Eine Rechnung ändert nie die Stammdaten.

**Dubletten:** Identischer Dateiinhalt wird je Organisation nur einmal
erfasst — auch kanalübergreifend (ein Upload nach vorherigem Mail-Eingang
bleibt eine Dublette).

**Möglicher Doppel-Eingang:** Kommt dieselbe Rechnung als andere Datei ein
zweites Mal herein — etwa als PDF per Mail und als XRechnung über Peppol —,
erkennt der Rechnungseingang das an der Rechnungsnummer zusammen mit der
Steuerkennung des Ausstellers bzw. der zugeordneten Partei. Der spätere
Eingang wird nicht an die Buchhaltung übergeben, bis Sie „Kein Doppel“
bestätigen oder ihn ablehnen. Eine Nummer allein reicht nicht: „1001“ gibt es
bei vielen Lieferanten.

**Validierung und Konsistenz:** Jede E-Rechnung wird gegen das XML-Schema und,
sofern eingerichtet, gegen die KoSIT-Prüfregeln (EN 16931) validiert; ob die
Prüfungen verfügbar waren, wird ausgewiesen. Zusätzlich warnt die
Abweichungsprüfung sichtbar — nie stillschweigend — bei widersprüchlichen
Summen (Netto + Steuer ≠ Brutto) und bei Steuerausweis ohne Steuerkennung des
Ausstellers.

**Prüfworkflow:** Ein Eingang wird freigegeben, mit Rückfrage versehen oder
abgelehnt (Ablehnung nur mit Begründung). Erst nach fachlicher Freigabe ist
die Zahlungsfreigabe möglich. Jede Entscheidung wird mit Person und Zeitpunkt
protokolliert.

**Übergabe an die Buchhaltung:** Ist Lexware Office, sevDesk oder DATEV
Unternehmen online angebunden und die Übergabe dort eingeschaltet, geht ein Eingang los,
sobald seine Gegenpartei feststeht. Die fachliche Freigabe bleibt
Voraussetzung der Zahlung, nicht der Übergabe. Vorher prüft das System: kein
Klärfall ohne Werte, nicht abgelehnt, an uns adressiert, keine Kopie einer
eigenen Rechnung, stimmige Summen und kein Sammelkontakt bei Reverse Charge,
innergemeinschaftlichen Fällen oder Drittland.

- Lexware Office erhält den Beleg als „zu prüfen“ mit dem Original, bei einer
  XRechnung zusätzlich mit dem mitgeschickten PDF. Liegt dort schon ein Beleg
  mit derselben Nummer beim selben Kontakt, wird er nur verknüpft.
- Beträge gehen nur mit einer Buchungskategorie mit — am Lieferanten bzw.
  Kunden oder als Vorgabe in den Plugin-Einstellungen —, in Euro und mit den
  Steuersätzen 0, 5, 7, 16 oder 19 %, je Satz eine Position — aus der
  E-Rechnung bzw. den erfassten Steuersätzen. Sonst geht der Beleg ohne
  Beträge hinaus, und die Buchhaltung ergänzt sie in Lexware.
- DATEV Unternehmen online erhält das Original als Belegbild.
- sevDesk erhält den Beleg als Entwurf mit dem Original; die Buchhaltung
  bestätigt ihn dort. Eine XRechnung oder ZUGFeRD-Datei nimmt sevDesk erst
  ab der Buchhaltungsversion 2.0 an, unter 1.0 geht das mitgeschickte PDF
  hinüber. Liegt dort schon ein Beleg mit derselben Nummer beim selben
  Kontakt, wird er nur verknüpft; ohne Nummer schlägt die Übergabe einen
  Beleg mit gleichem Datum und Betrag vor. Fehlt der Kontakt, sucht die
  Übergabe einen eindeutigen Namenstreffer und legt sonst einen an, wenn
  workDiary die Stammdaten führt. Je Steuersatz (0, 7 oder 19 %) entsteht
  eine Position mit dem Buchungskonto der Richtung aus den
  Plugin-Einstellungen. Ohne Buchungskonto, bei Fremdwährung, bei anderen
  Sätzen und bei Reverse Charge, innergemeinschaftlichen Fällen oder Ausfuhr
  wartet die Übergabe mit Hinweis: Erfassen Sie den Beleg dann in sevDesk,
  die nächste Übergabe verknüpft ihn über die Rechnungsnummer.
- Fehlt die Rechnungsnummer, sucht die Übergabe in Lexware nach Kontakt,
  Belegdatum und Betrag. Ein Treffer wird nicht automatisch verknüpft: Sie
  wählen „Mit diesem Beleg verknüpfen“ oder „Anderer Beleg – neu anlegen“.
- DATEV lässt sich per Schnittstelle nicht nach vorhandenen Belegen
  durchsuchen. Schicken Sie dieselben Rechnungen deshalb nicht zusätzlich per
  DATEV-Upload-Mail; der Schutz vor Doppeln liegt dort allein beim
  Rechnungseingang.
- Ein dort angelegter Beleg lässt sich per Schnittstelle nicht mehr löschen.
- Senden Sie dieselben Rechnungen nicht zusätzlich an die Beleg-E-Mail-Adresse
  von Lexware: Dort erkannte Belege haben anfangs keine Nummer und entgehen
  der Dublettenprüfung.

Der Stand je Ziel steht auf der Detailseite; die Reiter „Übergabe offen“ und
„Übergabe fehlgeschlagen“ sammeln, was hängt. Fehlgeschlagene Übergaben
wiederholt das System stündlich bis zu fünfmal, „Erneut versuchen“ stößt sie
jederzeit an. Ohne angebundenes Buchhaltungssystem vermerkt „An Buchhaltung
übergeben“ die Übergabe nach der fachlichen Freigabe als Nachweis; ein zweiter
Aufruf ändert nichts.

**XML-Download:** Das Rechnungs-XML lässt sich jederzeit aus dem Original
extrahieren (bei ZUGFeRD aus dem PDF-Anhang). Jeder Abruf wird mit Prüfsumme
als Nachweis protokolliert.

## Steuerfall

Bei Eingangsrechnungen zeigt die Karte **Eingang** den **Steuerfall**:
Vorsteuer aus der Rechnung, Steuerschuld des Leistungsempfängers nach § 13b
UStG (Abs. 1 für sonstige Leistungen aus dem übrigen Gemeinschaftsgebiet,
Abs. 2 etwa für Bauleistungen, Gebäudereinigung, Schrott, Mobilfunkgeräte und
Werklieferungen ausländischer Unternehmer) oder innergemeinschaftlicher Erwerb.
WorkDiary ermittelt ihn aus der Steuerkategorie der E-Rechnung (`AE`
Steuerschuld des Empfängers, `K` innergemeinschaftlicher Erwerb) und dem Land
des Lieferanten, sonst aus der Vorgabe **Steuerfall seiner Eingangsrechnungen**
am Lieferanten – solange die Rechnung keine Steuer ausweist. Über **Steuerfall
ändern** setzen Sie ihn von Hand; **Automatisch** nimmt die Ermittlung zurück.
Der Steuerfall gilt für die nächste Buchung in der lokalen Buchhaltung: Steht
die Rechnung dort schon als Entwurf oder Buchung, verwerfen Sie zuerst den
Entwurf bzw. stornieren die Buchung. Einen ermäßigten Satz – etwa 7 % beim
Erwerb von Büchern – erfassen Sie im Dialog **Werte erfassen**; ohne Satz gilt
der Regelsatz.

## Eingebettete Unterlagen

Trägt eine eingehende E-Rechnung rechnungsbegründende Unterlagen – etwa einen
Leistungsnachweis als PDF –, legt WorkDiary sie als Begleitdateien am Eingang ab
und zeigt sie in der Karte **Eingebettete Unterlagen**. Jede Datei durchläuft
dieselbe Virenprüfung wie das Original; WorkDiary vergleicht den angegebenen
Typ mit dem Inhalt und markiert Abweichungen und passwortgeschützte PDFs.
Unterlagen über der Grenze (Organisation, Vorgabe 15 MB je Datei, 50 MB
zusammen) werden nur mit Namen vermerkt. Führt die Rechnung einen Link auf eine
extern abgelegte Unterlage, zeigt WorkDiary ihn an, ruft ihn aber nie selbst
ab; Plattformen halten solche Dateien oft nur 60 Tage bereit.

In der Zusammenfassung stehen zusätzlich Leistungszeitraum oder Leistungsdatum
und eine Objektkennung, wenn die Rechnung sie trägt. Für Eingänge, die vor
dieser Funktion empfangen wurden, löst der Befehl
`php artisan incoming-invoices:extract-documents --dry-run` die Unterlagen
nach (erst als Trockenlauf, dann ohne die Option).

## Sammel-PDF und GiroCode

**Sammel-PDF:** Enthält eine hochgeladene oder per Mail empfangene PDF ohne
E-Rechnungsdaten mehrere Seiten, prüft WorkDiary im Hintergrund, ob darin
mehrere Rechnungen stecken. Zeichen für eine neue Rechnung sind eine andere
Rechnungsnummer, ein neuer Absender (USt-IdNr. oder IBAN), „Seite 1 von …“,
ein Summenblock auf der Vorseite und ein anderer Briefkopf. Bis Sie
entscheiden, warten Übergabe an die Buchhaltung und Zahlung. Über
**Grenzen prüfen** sehen Sie jede Seite als Vorschaubild und markieren, wo eine
neue Rechnung beginnt; **Aufteilen** legt je Rechnung einen eigenen Eingang mit
eigener Teil-PDF an. **Ist eine Rechnung** behält den Eingang, wie er ist.

Das Original bleibt unverändert im DMS und zeigt seine Teile; jeder Teil
verweist mit Seitenbereich auf das Original. Jeder Teil durchläuft die
Dublettenprüfung: dieselbe Datei noch einmal oder dieselbe Rechnungsnummer
desselben Absenders fällt auf, ebenso ein erneuter Upload der ganzen
Sammel-PDF. Solange Teile bestehen,
lässt sich das Original nicht löschen. Geprüft werden PDFs bis 60 Seiten;
aufteilen lassen sich nur offene Eingänge, die noch nicht übergeben sind.

**GiroCode:** Trägt eine Rechnung einen GiroCode (EPC-QR-Code), liest
WorkDiary ihn im Hintergrund — auf den ersten drei und der letzten Seite. Nennt
der Beleg selbst keine IBAN, wird die IBAN aus dem Code übernommen, wenn ihre
Prüfziffer stimmt. Die Karte **GiroCode** zeigt Empfänger, IBAN, Betrag und
Verwendungszweck und vergleicht sie mit der Rechnung: Betrag und Empfängername
weichen nur mit Hinweis ab. Weicht die IBAN im Code von der Rechnung oder von
den Bankverbindungen des Lieferanten ab, warnt der Zuordnungsdialog, und der
Zahlungsvorschlag sperrt die Rechnung, bis jemand mit Freigaberecht die
Abweichung bestätigt — eine geänderte Bankverbindung ist ein bekanntes
Betrugsmuster. Die Bestätigung wird protokolliert und gilt nur, solange sich
IBAN und Lieferant nicht ändern. Fehlt auf dem Server das Lesewerkzeug
(zbarimg), zeigt die Karte „GiroCode nicht lesbar“.

**Nachweis und neue Bankverbindungen:** Nach dem Aufteilen bleibt der
Sammel-Eingang mit dem Status „Aufgeteilt“ als Nachweis erhalten; er steht in
keiner Arbeitsliste und wird weder übergeben noch gezahlt. Das Original lässt
sich nicht löschen, solange Teile bestehen. Höchstens 30 Rechnungen je
Sammel-PDF werden getrennt, und die Teile zusammen dürfen nicht viel größer
werden als das Original. Eine IBAN aus dem GiroCode wird nur übernommen,
solange der Eingang noch nicht freigegeben ist. Ist für den Lieferanten keine
Bankverbindung hinterlegt, gilt sie als neue Bankverbindung und muss vor der
Zahlung bestätigt werden; in den Lieferantenstamm kommt sie nur, wenn jemand
sie dort ausdrücklich einträgt. Jede Bestätigung gilt nur für die bestätigte
IBAN — ändert sie sich, sperrt der Zahlungsvorschlag erneut.

Stand beim Eingang das Lesewerkzeug `zbarimg` nicht bereit, zeigt die Karte
„GiroCode nicht lesbar“ mit dem Knopf „Erneut lesen“; nach der Installation
holt der Deploy die Lesung für offene Eingänge nach (`php artisan incoming-
invoices:read-girocodes`).

## Pflichtangaben

Für Rechnungen, die als PDF oder Bild eingehen, zeigt die Detailseite die
Karte **Pflichtangaben (§ 14 UStG)**: eine Prüfliste der Angaben nach § 14
Abs. 4 UStG — Name und Anschrift von Aussteller und Empfänger, Steuernummer
oder USt-IdNr. des Ausstellers, Ausstellungsdatum, Rechnungsnummer, Menge und
Art der Leistung, Leistungszeitpunkt, Entgelt nach Steuersätzen sowie
Steuersatz und Steuerbetrag oder der Hinweis auf eine Steuerbefreiung. Je
Angabe steht „gefunden“, „nicht gefunden“ oder „unsicher“ mit dem gelesenen
Wert. Unsicher ist etwa eine USt-IdNr. mit falscher Prüfziffer, eine
Empfängeranschrift, die von Ihren Verkäuferdaten für E-Rechnungen abweicht,
oder ein Wert, den die KI ergänzt hat. Den Hinweis auf die
Aufbewahrungspflicht (nur bei Leistungen an Privatpersonen) prüft die Liste
nicht.

- **Kleinbetragsrechnung:** Bis 250 € brutto genügen nach § 33 UStDV Name und
  Anschrift des Ausstellers, Ausstellungsdatum, Menge und Art der Leistung
  sowie Entgelt und Steuer in einer Summe mit dem Steuersatz bzw. dem
  Befreiungshinweis. Bei Reverse Charge, innergemeinschaftlichen Lieferungen
  und Beträgen in fremder Währung gilt die volle Liste.
- **Gutschrift:** Ist der Beleg als „Gutschrift“ überschrieben, haben Sie die
  Leistung erbracht; die Liste prüft die Rollen entsprechend und verlangt das
  Wort „Gutschrift“.
- **Übergang zur E-Rechnung (§ 27 Abs. 38 UStG):** Bei inländischen
  Rechnungen über 250 € mit Leistung im Jahr 2027 weist die Liste darauf hin,
  dass eine Papier- oder PDF-Rechnung dann nur zulässig ist, wenn der
  Aussteller im Vorjahr höchstens 800 000 € Umsatz hatte oder die Rechnung
  per EDI kommt. Ab Leistungen im Jahr 2028 warnt sie. Ohne Leistungsdatum
  zählt das Rechnungsdatum.
- Die Liste ist ein Hinweis und sperrt nichts: Freigabe, Übergabe und
  Zahlung laufen unabhängig davon. Ob der Vorsteuerabzug trägt, entscheiden
  Sie bzw. Ihre Steuerberatung.

Die Liste entsteht beim Eingang aus dem Text, den die Erkennung ohnehin
liest. Fehlt der Text, stoßen Sie die Prüfung mit **Pflichtangaben prüfen**
an; sie läuft im Hintergrund mit den Grenzen der Texterkennung im DMS
(Seitenzahl, Dateigröße). Erhält das Dokument eine neue Fassung, läuft die
Prüfung beim nächsten Öffnen neu. E-Rechnungen (XRechnung, ZUGFeRD) haben
keine solche Liste; ihre Angaben prüft die Validierung.

## Echtheit der Herkunfts-Mail

Kam eine Rechnung per Mail — über das Rechnungspostfach oder „Als
Eingangsrechnung übernehmen“ in der Zuordnungs-Inbox —, übernimmt sie das
Echtheitsurteil der Mail. Die Liste kennzeichnet gelbe und rote Urteile, die
Detailseite zeigt die Karte **Echtheit der Herkunfts-Mail** mit den Gründen.
Teile einer aufgeteilten Sammel-PDF erben das Urteil.

- **Rot** sperrt die Zahlung: Der Zahlungsvorschlag nimmt die Rechnung nicht
  auf, ein Zahllauf mit ihr lässt sich nicht freigeben, und vor der
  Ausführung prüft WorkDiary erneut. Mit dem Recht „Zahllauf freigeben“
  heben Sie die Sperre über **Für die Zahlung freigeben** auf — am besten
  nach einem Rückruf beim Absender unter einer Ihnen bekannten Nummer. Der
  Grund ist Pflicht; Person, Zeitpunkt und Grund stehen im Protokoll der
  Echtheitsprüfung und im Änderungsprotokoll. Die Freigabe gilt nur für
  dieses Urteil: Ändert es sich, ist die Rechnung wieder gesperrt.
- **Gelb** ist nur ein Hinweis; die Zahlung ist nicht gesperrt.
- Hochgeladene Rechnungen und Rechnungen, die vor diesem Update eingegangen
  sind, tragen kein Urteil.

## Eingangsrechnungen in der lokalen Buchhaltung

- **Werte nach der Freigabe:** Ist eine Eingangsrechnung zur Zahlung
  freigegeben oder steht sie als Entwurf oder Buchung in der Buchhaltung, sind
  ihre Werte gesperrt. Verwerfen Sie zuerst den Entwurf oder stornieren Sie
  die Buchung.
- **Prüfung vor dem Hauptbuch:** Ein Eingang, den die Übergabe anhält – etwa
  ein Doppel, ein Widerspruch in den Summen oder ein Klärfall –, lässt sich
  auch in der lokalen Buchhaltung nicht buchen. Die Buchungs-Inbox nennt den
  Grund.
- **Belegarten:** Gebucht werden Rechnungen und Gutschriften. Mahnungen,
  Lieferscheine und Angebote erscheinen nicht in der Buchungs-Inbox.
- **Gutschrift des Lieferanten:** Sie bucht gegenläufig zur Rechnung und
  mindert Aufwand und Vorsteuer. Der Zahlungsvorschlag überweist sie nicht.
- **Lieferant am Posten:** Der offene Posten einer Eingangsrechnung nennt den
  Lieferanten; die offenen Posten lassen sich je Lieferant auswerten.
- **Steuersatz ohne Aufschlüsselung:** Nennt die Rechnung nur Netto und
  Steuer, leitet die Buchhaltung den Steuersatz daraus ab.
