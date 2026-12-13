---
title: "Geräte- & Maschinenverleih"
topic: rental.overview
version: 10
keywords:
    - Vermieter
    - Ferienwohnung
    - Mietverhältnis
    - Vermietung
    - Mietgeräte
    - Mietpark
    - Werkzeugverleih
    - Baumaschinenvermietung
    - Mietvertrag
    - Kaution
    - Gerät reservieren
    - Rückgabe
    - Übergabeprotokoll
    - Verfügbarkeitskalender
    - Mietpreisliste
    - Telematik
audience: []
modules:
    - module.rental
related:
    - claims.overview
---

Das Modul führt den Verleih von Geräten, Maschinen und Werkzeugen als
nachvollziehbare Verleihakten — von Reservierung und Übergabe über
Laufzeit und Rücknahme bis zu Kaution und Abrechnung.

**Gerätepool:** Ein Verleihprofil macht ein Asset leihfähig und trägt
Gerätegruppe, Pufferzeiten (Transport/Rüsten/Reinigung), Zubehör und die
Standard-Preisliste. Das Asset bleibt im Asset-Modul führend.

**Verfügbarkeit:** Der Kalender zeigt Reservierungen, Verleihzeiträume,
Wartungs-, Reinigungs- und Transportfenster. Doppelbuchungen, gesperrte
oder prüfüberfällige Geräte werden vor Reservierung und Übergabe sichtbar
verhindert (gemeinsames Sperrmodell). Es gilt der Zeitraum der Kopfzeile, mit
einem Reiter je Monat; ein Belegungsfenster tragen Sie über **Belegungsfenster
eintragen** ein.

**Verleihakte:** Jeder Vorgang erhält eine eigene Nummer (VER-…), Kunde,
Zeitraum, Übergabe-/Rückgabeort und Verantwortliche. Die angewendete
Preislisten-Version wird als Snapshot eingefroren — spätere Preisänderungen
bewerten alte Fälle nicht um.
Der Ansprechpartner ist mit der Kundenwahl aus dem Kunden vorbelegt und bleibt änderbar.

**Übergabe & Rücknahme:** Getrennte Protokolle dokumentieren Zustand,
Zubehör, Zählerstand/Betriebsstunden, Fotos und Unterschrift. Die
Rücknahme trägt die Folgeentscheidung: Reinigung, Reparatur/Sperre oder
kontrollierte Übergabe an die Reklamation.

**Protokollpositionen:** Das Übergabe- und das Rücknahmeformular erfassen
neben dem Gesamtzustand eine Checkliste, das Zubehör, einzelne
Zustandspositionen und bei der Rücknahme den Verbrauch. Prüfpunkte und
Zubehör kommen aus dem Verleihprofil; beim Zubehör entfernen Sie den Haken,
wenn ein Teil fehlt. Die Akte zeigt die Positionen unter „Positionen
anzeigen“, das Kundenportal ebenfalls, dort ohne interne Bemerkungen.

**Mindestzustand:** Im Verleihprofil legen Sie Heimatstandort, Mindestzustand
und den aktuellen Zustand fest. Jede Rücknahme übernimmt den Zustand aus dem
Protokoll. Liegt er unter dem Mindestzustand, lässt sich das Gerät nicht
reservieren oder als Tauschgerät einsetzen, bis Sie den Zustand nach der
Instandsetzung im Profil anpassen.

**Reinigung:** „Reinigung erforderlich“ im Rücknahmeprotokoll legt ein
Reinigungsfenster an; solange ist das Gerät nicht vergebbar. Mit „Reinigung
erledigt“ in der Akte geben Sie es vor Ablauf des Fensters frei.

**Vormerkungen:** Besteht im Zeitraum eine Vormerkung eines anderen Vorgangs,
zeigt die Akte einen Hinweis mit den betroffenen Vorgängen. Die Reservierung
bleibt möglich.

**Abrechnung:** Mietpositionen entstehen aus dem Konditionen-Snapshot oder
manuell, werden freigegeben und lokal fakturiert oder an das führende
Fakturasystem übergeben. Die Kaution läuft als eigener Finanzvorgang —
Einbehalt braucht eine Pflichtbegründung.

**Einsatzort und Geofence:** Kommen Gerätepositionen per Import (etwa aus
einem Telematik-Export), prüft WorkDiary während eines Verleihs, ob das Gerät
am Einsatzort ist: am Standort des Verleihs mit dem in den Einstellungen
festgelegten Radius, sonst in den Geofences des Kunden. Verlässt es ihn,
werden die verantwortliche Person und die Teamleitung benachrichtigt.

## Wohnungen und Ferienwohnungen

Das Branchenprofil **Vermieter** empfiehlt das Verleihmodul. Unter **Wohnungen & Belegung** legen Sie Wohnungen für Dauervermietung, Ferienvermietung oder beides an. Die Belegungsübersicht nutzt den globalen Header-Zeitraum und zeigt auch freie Wohnungen.

Dauervermietungen enthalten Mieter, Mietbeginn, optional den letzten Miettag, Kaltmiete, Nebenkosten und Kaution. Ein bestätigtes Mietverhältnis blockiert die Wohnung bis einschließlich Mietende; ohne Enddatum unbefristet. Beim Auszug setzen Sie das Ende. Stornieren hebt die gesamte Belegung auf.

Ferienanfragen entscheiden Sie unter **Verleih-Anfragen**. Die Annahme einer Wohnungsanfrage reserviert sofort verbindlich. Die Standard-Preisliste liefert den Preis pro Nacht als Tagessatz und gegebenenfalls die Endreinigung. Gästezahl, Mindestaufenthalt, Anreise- und Abreisezeiten werden geprüft.

Für das Kundenportal müssen die Wohnung und der Bereich **Verleih-Anfragen** für den Kunden freigegeben sein. Monatsmieten und Kautionen der Dauervermietung sind im MVP Verwaltungsdaten; eine automatische Mietabrechnung oder Nebenkostenabrechnung erfolgt nicht.

Das Profil bringt außerdem drei Abläufe mit (**Wohnungsübergabe**, **Wohnungsabnahme**, **Gästewechsel Ferienwohnung**), das **Wohnungsübergabeprotokoll** mit Zählerständen und Schlüsseln, Vertragsvorlagen für den Wohnraummietvertrag mit und ohne Indexmiete sowie für Mietbedingungen einer Ferienwohnung mit Fristen wie der jährlichen Betriebskostenabrechnung, und eigene Felder der Wohnung (Wohnfläche, Zimmer, Etage, Haustiere, Energieausweis). Ein angefragtes Mietverhältnis können Sie bestätigen, ablehnen oder stornieren, ein bestätigtes nur noch stornieren. Stornierte und abgelehnte Mietverhältnisse bleiben unverändert.

## Direktbuchung mit Online-Vorauszahlung

Ist unter „Organisation und Einstellungen“ eine **Vorauszahlung bei
Direktbuchung** gesetzt (oder am Mietobjekt ein eigener Satz), führt die
Direktbuchung im Kundenportal zur Bezahlseite des Zahlungsanbieters:

- Der Betrag ist der eingestellte Anteil am Bruttopreis der
  Standard-Preisliste. Die Umsatzsteuer darin folgt dem Leistungsort der
  Standardleistung der Organisation, wie die spätere Rechnung der Akte (etwa
  „Grundstücksleistung“ für Ferienwohnungen oder „Katalogleistung“ für
  vermietete Geräte); dieselbe Steuer bucht die Buchhaltung mit der Zahlung.
- Die Akte wird sofort reserviert und hält das Gerät bis zur
  **Zahlungsfrist**. Unter **Verleih-Anfragen** steht die Buchung bis dahin
  auf **Zahlung ausstehend**.
- Mit dem Zahlungseingang (Meldung des Anbieters oder Rückkehr des Kunden)
  wird die Buchung **angenommen**; erst jetzt erhalten Sie die Benachrichtigung.
- Ohne Zahlung bis zur Frist verfällt die Buchung (**verfallen**), die Akte wird
  storniert und das Gerät ist wieder frei. Geht eine Zahlung erst danach ein,
  bestätigt WorkDiary nichts, sondern meldet sie Ihnen zur Erstattung oder
  Neubuchung.
- Die Akte zeigt die bezahlte Vorauszahlung. Bei der Übergabe der Mietpositionen
  an die Rechnung wird sie der Rechnung zugeordnet und deckt sie mit. Ein
  Storno dieser Rechnung gibt sie wieder frei; die nächste Rechnung rechnet sie
  an.
- Führt ein Buchhaltungsprogramm die Rechnungen, gilt die Vorauszahlung mit
  der Übergabe der Mietpositionen als angerechnet: Die Akte nennt den Betrag,
  den Sie dort auf die Rechnung anrechnen, das Protokoll der Übergabe ebenso,
  und eine spätere Übergabe zählt ihn nicht noch einmal.
- Führt WorkDiary die Buchhaltung, bucht der Buchungseingang die
  Vorauszahlung am Zahlungstag als erhaltene Anzahlung mit Umsatzsteuer: Die
  Steuer entsteht mit dem Zahlungseingang (Mindest-Istversteuerung), nicht
  erst mit der Rechnung. Die Rechnung in WorkDiary, die sie anrechnet, löst
  die Anzahlung auf — ihre Forderung ist nur der offene Rest, und die
  Umsatzsteuer der Anzahlung wird mit der Steuer der Rechnung verrechnet, so
  dass sie nur einmal entsteht. Ein Stornobeleg dreht die Auflösung zurück;
  die Anzahlung steht wieder offen, bis die nächste Rechnung sie anrechnet.
  Eine Erstattung nach dem Buchen bringt Zahlung und Rechnung in den
  Buchungseingang zurück (stornieren und neu buchen). Die Kontenzuordnung
  braucht dafür die Rolle „Erhaltene Anzahlungen“ (in den Vorlagen SKR03 und
  SKR04 enthalten).

**Mindestzustand bei der Übergabe:** Der Mindestzustand des Verleihprofils gilt auch bei der Übergabe. Ist der Zustand seit der Reservierung gesunken, lehnt WorkDiary die Übergabe ab, bis das Gerät instand gesetzt und der Zustand im Profil gepflegt ist.

## Kaution erlassen

Eine angeforderte, noch nicht erhaltene Kaution lässt sich mit Begründung **erlassen**. Sie steht danach auf **Verzichtet**; die Begründung steht im Protokoll des Mietvorgangs.
