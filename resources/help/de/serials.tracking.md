---
title: "Seriennummern"
topic: serials.tracking
version: 1
keywords:
    - Seriennummer suchen
    - Gerätenummer
    - Seriennummernverfolgung
    - Rückverfolgbarkeit
    - Gerätepass
    - Echtheitsprüfung
    - Gerät sperren
    - gestohlenes Gerät
    - Rückrufaktion
    - Gerät verschrotten
    - Garantieprüfung
    - Lebenszyklus
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - articles.master
    - manufacturing.orders
---

Seriennummern verfolgen einzelne Geräte über ihren gesamten
Lebenszyklus hinweg. Jede Seriennummer ist je Artikel eindeutig
(Dublettensperre) und durchläuft die Status erzeugt, auf Lager,
reserviert, ausgeliefert, zurückgenommen, gesperrt oder verschrottet.
Sie ist mit Artikel, Variante, Lager und – bei Auslieferung – dem
belieferten Kunden sowie der zugehörigen Lieferung verknüpft.

Die Übersicht lässt sich nach Status und Seriennummer filtern. Die
Detailseite zeigt den Geräte-Pass mit Herkunft, etwaigem
Fertigungsauftrag, Versandbindung und Status – nützlich für Garantie-
und Betrugsprüfung, etwa um zu erkennen, an wen ein Gerät tatsächlich
ausgeliefert wurde. Die Verifikation prüft eine eingegebene
Seriennummer auf Echtheit und aktuellen Status.

Sperren markiert ein Gerät als nicht verfügbar (etwa verloren,
gestohlen oder Rückruf) und kann wieder aufgehoben werden. Verschrotten
ist ein terminaler Status und nicht umkehrbar. Lesen und Verifizieren
sind mit der Bestands-Leseberechtigung möglich; Sperren, Entsperren und
Verschrotten erfordern die Bestandsbuchungs-Berechtigung.

Eindeutig ist eine Seriennummer je Artikel; dieselbe Nummer kann es bei zwei Artikeln geben. Die Verifikation und der öffentliche Geräte-Pass zeigen dann jeden Treffer mit seinem Artikel. Die Scan-Ansicht und der Inventur-Scan buchen eine solche Nummer nicht und bitten um den Code des Artikels oder der Variante. Vergibt ein Artikel Seriennummern nach eigenem Schema, überspringt der Zähler eine Nummer, die schon von Hand erfasst wurde.

**Status:** Neben den genannten Status gibt es „Beim Lieferanten“ (nach der Rücksendung an den Lieferanten) und „Verbaut“ (als Teil in einem Fertigungsauftrag). Entsperren stellt den Status her, den die Seriennummer vor der Sperre hatte – ein ausgeliefertes Gerät bleibt ausgeliefert. Wird eine Wiedereinlagerung gebucht, ist die Nummer frei und nicht mehr mit dem früheren Kunden verbunden. Nimmt eine Gegenbuchung eine Lagerbewegung zurück, zieht die Nummer mit. Verschrotten in dieser Verwaltung ändert nur den Status, nicht den Lagerbestand.

**Seriennummern nacherfassen:** Liegt Ware ohne Nummer im Lager oder steht ihre Nummer noch in einem anderen Lager, tragen Sie sie über „Seriennummern nacherfassen“ ein – eine Nummer je Zeile, mit Variante und Lager. Der Bestand ändert sich dadurch nicht. Sie können höchstens so viele Nummern erfassen, wie Stück dieser Variante im Lager liegen. Auch ein ausgebautes Teil oder ein Stück, das vom Lieferanten zurückkommt, legen Sie so zurück ins Lager. Beim Umlagern per Scan zieht eine einzeln gescannte Seriennummer von selbst mit um.

**Lagerentnahme für einen Kunden:** Entnehmen Sie Ware mit Seriennummern über „Aus Lager entnehmen“ an der Kundenakte, wählen Sie zuerst die Ware aus der Liste „Ware mit Seriennummern“ und geben dann so viele Nummern an wie Stücke. Die Nummern stehen danach als „Ausgeliefert“ beim Kunden; Garantieprüfung, Kundenportal und Rückruf finden sie. Über „Zurückbuchen“ an der Zeile nennen Sie, welche Stücke zurückkommen; die Materialkosten sinken entsprechend. Entfernen Sie die Zeile, gehen alle Nummern zurück, die noch beim Kunden sind. Ältere Entnahmen ohne Nummern lassen sich weiter im Ganzen zurückbuchen.

**Nummer am Wareneingang:** Der Wareneingang bucht das Stück mit seiner Nummer. Wird dieser Eingang durch eine Gegenbuchung zurückgenommen, bleibt die Nummer als „Erzeugt“ ohne Lager stehen.
