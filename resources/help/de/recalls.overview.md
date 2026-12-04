---
title: "Rückrufaktionen"
topic: recalls.overview
version: 2
keywords:
    - Produktrückruf
    - Rückruf starten
    - fehlerhaftes Produkt
    - Seriennummern
    - betroffene Kunden
    - Kunden anschreiben
    - Rücklaufquote
    - Behördenmeldung
    - Produktsicherheit
    - Rückverfolgung
    - Bestand sperren
    - Sicherheitswarnung
audience: []
modules:
    - module.lager
related:
    - serials.tracking
    - claims.overview
    - customer-portal.overview
---

Eine Rückrufaktion ermittelt, welche Kunden ein fehlerhaftes Produkt
erhalten haben, informiert sie und verfolgt den Rücklauf. Rückrufe finden
Sie unter „Schaden & Rückruf"; jede Aktion erhält eine Nummer (RUF-…).

## Eingrenzen und aktivieren

Ein Rückruf gilt einer Artikelvariante. Eingegrenzt wird über
Fertigungsaufträge, einen Lieferzeitraum und Seriennummern; gesetzte
Angaben gelten zusammen, leere grenzen nicht ein. Im Entwurf zeigt die Akte
die betroffenen Auslieferungen als Vorschau. Beim Aktivieren entsteht je
Auslieferung (bei Seriennummern je Nummer) eine Position; auf Wunsch wird
der noch nicht ausgelieferte Bestand der Eingrenzung gesperrt. Ein Abbruch
hebt genau diese Sperren wieder auf. Betrifft ein anderer Rückruf dasselbe
Stück, bleibt es für ihn gesperrt.

## Rückruf eines Bauteils

Ein Rückruf kann auch einem Bauteil gelten. Ist das Bauteil mit
Seriennummer in einem Fertigungsauftrag verbaut, nennt die Akte zusätzlich
die Geräte aus diesem Auftrag: ausgelieferte Geräte werden Positionen,
Geräte im Lager werden auf Wunsch gesperrt. Die Spalte „Betroffen, weil“
sagt, welches Bauteil mit welcher Nummer der Grund ist. Machte ein Auftrag
mehrere Geräte, gelten alle als betroffen, weil offen ist, in welchem das
Bauteil steckt. Die Eingrenzung nach Seriennummern meint dann die Nummern
der Bauteile. Verbaute Teile ohne Seriennummer findet der Rückruf nicht.

## Kunden informieren und Rücklauf

„Kunden anschreiben" sendet jedem betroffenen Kunden eine E-Mail mit
Produkt und Seriennummern und legt einen Versandnachweis an. Kunden ohne
gültige E-Mail-Adresse bleiben offen und werden gemeldet. Im Kundenportal
erscheint ein Hinweis auf den Rückruf. Je Position eröffnen Sie eine
Reklamation für die Rücksendung; die Akte zeigt je Stand die Anzahl und die
Rücklaufquote.

## Behördenmeldung

Die Meldeangaben (Gefahr, Risikostufe, Maßnahme, Länder, Behörde,
Aktenzeichen, Kontakt) erfassen Sie im Dialog „Behördenmeldung". Der
Meldebogen als PDF enthält zusätzlich Mengen, informierte Kunden und
Rücklauf und dient als Vorlage für die Meldung beim Behördenportal.
