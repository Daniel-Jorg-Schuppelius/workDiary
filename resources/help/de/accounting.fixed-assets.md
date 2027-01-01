---
title: "Anlagenregister und Abschreibung"
topic: accounting.fixed-assets
version: 2
keywords:
    - AfA
    - Anlagevermögen
    - Anlagenverzeichnis
    - Anlagenbuchhaltung
    - lineare Abschreibung
    - degressive AfA
    - Sonderabschreibung 7g
    - GWG
    - geringwertige Wirtschaftsgüter
    - Buchwert
    - Anlagenabgang
    - Abschreibungsplan
audience:
    - admin
    - geschaeftsfuehrung
    - buchhaltung
modules:
    - module.finance
related:
    - accounting.closing
    - accounting.posting
    - accounting.overview
---

Das **Anlagenregister** ist die buchhalterische Sicht auf langlebige
Wirtschaftsgüter: Anschaffungs-/Herstellungskosten, Nutzungsdauer,
Restwert und die beteiligten Konten. Es beantwortet die Frage „was ist
diese Maschine zum Stichtag noch wert" — nicht „wo steht sie und wann
war die letzte Wartung". Das steht in der Geräteakte.

**Gerät und Anlage sind zwei Dinge.** Die Verknüpfung zu einem Gerät ist
möglich, aber nicht nötig: eine Betriebsvorrichtung kann ohne Geräteakte
bilanziert werden, und ein Gerät kann geringwertig und damit sofort
abgeschrieben sein. Wer beides gleichsetzt, bekommt entweder Anlagen ohne
Buchwert oder Geräte, die es buchhalterisch nicht gibt.

## Was hier eingetragen wird

1. **Anschaffung**: Datum, Kosten, Währung. Die laufende Nummer vergibt das
   System.
2. **Nutzungsdauer in Monaten** und das **Abschreibungsverfahren**. Beides
   bestimmt, wie sich der Wert über die Jahre verteilt.
3. **Restwert**, wenn am Ende der Nutzungsdauer ein Erinnerungswert oder ein
   erwarteter Verkaufserlös stehen bleibt.
4. **Konten** für Anlagevermögen und Abschreibung — sie steuern, wohin die
   AfA-Buchung läuft.

## Wie die Abschreibung entsteht

Die AfA-Zeilen werden **berechnet, nicht getippt**. Der Abschluss schlägt
sie je Anlage und Geschäftsjahr vor; gebucht wird ausschließlich über die
Buchungs-Inbox.

**Das Register bucht nichts von selbst.** Das ist Absicht: eine Abschreibung
ist eine Entscheidung im Jahresabschluss, kein Nebeneffekt einer
Stammdatenpflege. Wer eine Anlage anlegt, verändert damit noch keinen
Saldo.

## Degressive AfA und Sonder-AfA

Die **degressive AfA** schreibt jedes Jahr einen festen Prozentsatz vom
Buchwert ab. Sie ist nur für Anschaffungen in den gesetzlichen Zeiträumen
zulässig; der Dialog nennt den höchsten Satz für Ihr Anschaffungsdatum und
die Nutzungsdauer. Sobald die lineare Verteilung des Restwerts höher ist,
wechselt der Plan von selbst zur linearen AfA.

Die **Sonderabschreibung nach § 7g** tragen Sie je Geschäftsjahr als Betrag
auf der Anlage ein — im Anschaffungsjahr und den vier Folgejahren, zusammen
höchstens 40 % der Anschaffungskosten. Danach verteilt sich der Restwert auf
die restliche Nutzungsdauer. Ob Ihr Betrieb die Voraussetzungen erfüllt
(Gewinngrenze), prüft die App nicht; klären Sie das mit Ihrer Steuerberatung.
Ein Jahr, dessen AfA bereits gebucht ist, lässt sich nicht mehr ändern.

## Abgang

Ein Abgang (Verkauf, Verschrottung, Diebstahl) wird mit Datum vermerkt. Die
Anlage verschwindet **nicht** aus dem Register — der Verlauf bleibt lesbar,
sonst wäre ein späterer Abgleich mit der Bilanz nicht möglich.

## Anlagenklassen und Anlage aus einem Beleg

Unter „Anlagenklassen“ legen Sie Vorgaben an, etwa „Fuhrpark“ oder
„Software“: Nutzungsdauer, Methode und Konten. Wählen Sie beim Anlegen einer
Anlage eine Klasse, füllt WorkDiary die Felder, die Sie leer lassen, aus der
Klasse. Bestehende Anlagen behalten ihre Werte, wenn Sie eine Klasse später
ändern.

In einer Eingangsrechnung und in einer genehmigten Auslage erfassen Sie mit
„Als Anlage erfassen“ direkt eine Anlage. Bezeichnung, Datum und Nettobetrag
sind vorbelegt, die Anlage verweist auf den Beleg. Aus einem Beleg entsteht
höchstens eine Anlage.

## Abgang und Abschreibung des Abgangsjahres

Ein Abgang lässt sich nicht für ein Jahr eintragen, dessen Abschreibung schon
vorbereitet oder gebucht ist. Stornieren Sie zuerst diese Abschreibung; danach
rechnet der Plan die Abschreibung bis zum Abgangsmonat. In der
Einnahmenüberschussrechnung zählt der Restbuchwert beim Abgang als
Betriebsausgabe.
