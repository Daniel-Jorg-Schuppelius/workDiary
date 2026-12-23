---
title: "Suche und Tätigkeitsrecherche"
topic: search.overview
version: 5
keywords:
    - Volltextsuche
    - globale Suche
    - Suchfunktion
    - Eintrag finden
    - Was wurde beim Kunden gemacht
    - Tätigkeiten finden
    - Suchoperatoren
    - Phrasensuche
    - Begriff ausschließen
    - Tippfehler
    - Such-Synonyme
    - Schlagwörter filtern
audience: []
related: []
---

Die Suche beantwortet vor allem eine Frage: **Was wurde wann bei welchem Kunden
gemacht?** Sie durchsucht Zeiteinträge (auch Fernwartungs-Notizen und
Stundenzettel-Positionen), Aufträge mit Kommentaren, Stundenzettel-Notizen,
Tickets, Protokolle, offene Punkte, Kommunikationsnotizen und Wissensartikel —
jeweils mit Projekt, Endkunde und Kunde als Kontext. Darunter stehen
Stammdaten und Belege: Kunden, Lieferanten, Leads, Projekte, Aufgaben,
Verträge, Objekte, Rechnungen, Eingangsrechnungen, Bestellungen, Spesen,
Artikel, Personen, Dokumente, Formulare und Anhänge — jeweils nur mit
freigeschaltetem Modul und Leserecht.
Dazu kommen Daten aus Plugins: Belege der Buchhaltungsprogramme,
Shop-Bestellungen aus Etsy und Billbee (für die Administration); übernommene
Aufgaben nennen ihr Plugin, etwa „GitHub Issues“.

„Alle Treffer dieser Gruppe" zeigt eine Gruppe allein mit bis zu 200 Treffern.
Zeitraum, Person und Kunde gelten auch dort: Rechnungen filtern nach
Rechnungsdatum, Aufgaben nach Bearbeiter, Leads nach Verantwortlichem. Kennt
ein Bereich den gewählten Personen- oder Kundenfilter nicht — etwa Lieferanten
oder Artikel —, entfällt er, statt ungefiltert zu erscheinen.

## So wird gesucht

- Alle Wörter müssen vorkommen, egal wo: „smtp exchange" findet den Zeiteintrag
  „Sendeconnector auf SMTP umgestellt" im Projekt „Exchange-Migration".
- Gesucht wird am Wortanfang: „exch" findet „Exchange" und „Exchangeserver".
- Wörter in Anführungszeichen („smtp relay") müssen direkt hintereinander stehen.
- Ein Minus schließt aus: „drucker -toner".
- Füllwörter wie „wann haben wir … gemacht" werden ignoriert.
- Kommt ein Wort nirgends vor, sucht die Suche ähnlich geschriebene Wörter mit
  und zeigt das an. „Ähnliche Schreibweisen" nimmt Varianten auch für bekannte
  Wörter mit — hilfreich bei Tippfehlern in den Notizen selbst.
- Synonyme pflegt die Administration unter System › Organisation ›
  Such-Synonyme.

## Übersicht und Filter

„Kunden & Endkunden" zeigt, bei wem es Treffer gibt und in welchem Zeitraum; ein
Klick filtert darauf. In der Filterleiste stehen Quelle, Zeitraum, Person, Kunde
(inklusive seiner Endkunden), Endkunde und Sortierung. Ohne Suchbegriff, aber
mit Kunde, Endkunde oder Projekt erscheinen die neuesten Tätigkeiten.

„Schlagwörter in den Treffern" zählt die Schlagwörter der gefundenen Einträge;
ein Klick grenzt auf eines ein, das Kreuz am Filter hebt es wieder auf. Wer
Sammlungen sehen darf, findet außerdem **Sammlung** in der Filterleiste — sie
schließt ihre Untersammlungen ein. Beide Filter reichen auch ohne Suchbegriff.
Gezählt werden nur Einträge, die Sie öffnen dürfen; Schlagwörter vertraulicher
Inhalte anderer erscheinen deshalb nicht.

## Text in Dateien

Dokumente und die Anhänge abgelegter Mails werden auch über ihren Inhalt
gefunden: PDF (gescannte Seiten über Texterkennung), Bilder, Text- und
Word-Dateien. Mail-Anhänge stehen im Bereich **Anhänge** — Dateien an
E-Mail-Notizen aus dem Mail-Eingang oder dem Postfach ebenso wie die Anhänge
einer abgelegten `.eml`- oder `.msg`-Datei. Sie erscheinen nur, wenn Sie die
Notiz bzw. den Vorgang sehen dürfen.

- Gelesen wird im Hintergrund, kurz nach dem Ablegen.
- Gesperrte Anhänge (Echtheitsprüfung der Mail) werden nicht gelesen.
- Liegt ein Mail-Anhang auch als Dokument im Dokumentenmodul, erscheint er
  nur einmal — als Dokument.
- Für Dokumente und Mail-Anhänge gelten dieselben Grenzen: Dateien über 50 MB
  werden nicht gelesen; bei mehr als 100 Seiten zählt nur der Text, der schon
  im PDF steht, ohne Texterkennung. Die Administration kann beide Werte
  anpassen.

## Einstiege

Das Suchfeld im Auftragsbuch findet neben Inhalt und Antwort auch Titel,
Adresse, Kunde, Projekt, Gerät, Art, Schlagwort, Person, Kommentar, eigene
Felder und die Nummer des Auftrags (zum Beispiel „#123“).

Kundenseite, Endkundenseite und Projekt haben ein eigenes Suchfeld bzw. einen
Knopf. Ein erkannter Anrufer öffnet die Suche direkt mit seinem Kundenfilter.
Mit aktivem KI-Modul fasst „KI-Antwort" die Treffer zusammen.

Die Trefferliste respektiert Modul- und Berechtigungsgrenzen — angezeigt wird
nur, was die eigene Rolle auch öffnen darf.
