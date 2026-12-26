---
title: "Kundenrundschreiben"
topic: circulars.overview
version: 2
keywords:
    - Rundmail
    - Serienmail
    - Massenmail
    - Sammelmail
    - Newsletter
    - Kundeninformation
    - Kundenmitteilung
    - Preisanpassung mitteilen
    - Kunden anschreiben
    - Serienbrief
    - Opt-out
    - Pflichtmitteilung
audience: []
related:
    - contacts.manage
    - invoices.manage
    - admin.contact-areas
---

Rundschreiben sind Geschäftsmitteilungen an einen gefilterten Kundenkreis —
Preisanpassung, Wartungsfenster, geänderte Notdienstzeiten. Kein Newsletter:
kein Zählpixel, keine umgeschriebenen Links.

**Empfängerkreis:** Der Kreis wird über die vorhandenen Kundenfilter
bestimmt (Suche, Ort, Postleitzahl-Anfang, nur Kunden mit aktivem Projekt).
Vor dem Versand steht die Empfängerzahl mit der vollständigen Liste — eine
Mail an alle Kunden soll nicht versehentlich ausgelöst werden können.

**Werbe-Opt-out:** Kunden mit gesetztem Schalter *Keine Sammelmails* werden
übersprungen. Als *Pflichtmitteilung* markierte Rundschreiben erreichen sie
trotzdem; das ist rechtlich gebotenen Informationen vorbehalten.

**Nachweis:** Je Empfänger entsteht eine Zeile — auch für Übersprungene, mit
Grund (etwa fehlende E-Mail-Adresse). Zusätzlich wird die Mitteilung als
Kommunikationsnotiz in der Kundenakte abgelegt; auf Wunsch erscheint sie
auch im Kundenportal.

**Platzhalter:** `:firma`, `:kunde` und `:ansprechpartner` werden je
Empfänger ersetzt. Fehlt ein Wert, bleibt die Stelle leer — es wird nichts
erfunden.

## Vorlagen und Anhang

Einem Rundschreiben kann beim Anlegen eine **Datei** beiliegen, die jede Mail mitbringt. **Als Vorlage speichern** (Menü des Rundschreibens) legt eine Kopie mit Text, Filtern, Schaltern und Anhängen an. Vorlagen stehen über der Liste; **Aus Vorlage anlegen** öffnet den Dialog vorbelegt, und die Anhänge der Vorlage kommen mit. Eine Vorlage selbst wird nie versendet.

## Verteiler, Bereich und Formatierung

Ein **Verteiler** ist ein benannter Empfängerkreis: Kundenfilter, ausdrücklich aufgenommene und ausgeschlossene Kunden und auf Wunsch ein Bereich der Ansprechpartner. Verteiler stehen über der Liste mit ihrer aktuellen Empfängerzahl. Beim Anlegen eines Rundschreibens übernimmt die Auswahl eines Verteilers dessen Stand; spätere Änderungen am Verteiler ändern ein angelegtes Rundschreiben nicht. Ein Verteiler nimmt nur Kunden auf, nie Lieferanten oder andere Kontakte.

**Bereich:** Ist ein Bereich gewählt (etwa *Buchhaltung*), geht die Mail an den Ansprechpartner mit diesem Bereich; hat ein Kunde keinen, an den Hauptkontakt. Die Vorschau zeigt je Kunde die Adresse, an die tatsächlich gesendet wird.

**Formatierung:** Der Text wird im Editor gestaltet (Absätze, Hervorhebungen, Listen, Links). Beim Speichern wird er bereinigt; jede Mail enthält zusätzlich einen reinen Textteil. Jeder Empfänger erhält eine eigene Mail — keine Blindkopie, damit der Nachweis je Empfänger stimmt.
