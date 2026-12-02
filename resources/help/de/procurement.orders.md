---
title: "Beschaffung & Bestellungen"
topic: procurement.orders
version: 6
keywords:
    - Einkauf
    - Bestellung anlegen
    - Lieferantenbestellung
    - Wareneingang buchen
    - Teillieferung
    - Lieferavis
    - ASN
    - Bestellvorschläge
    - Meldebestand
    - nachbestellen
    - Mindestbestellmenge
    - Bestellung stornieren
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - articles.master
    - manufacturing.orders
    - contacts.manage
---

Bestellungen erfassen den Einkauf von Artikeln bei einem Lieferanten
gegen ein Ziellager. Sie finden sie unter **Vertrieb & Abrechnung** →
**Beschaffung & Kataloge** → **Bestellungen**. Mit **Bestellung anlegen**
entsteht zunächst ein Entwurf mit **Lieferant**, **Lager**, optional
**Liefertermin** und **Notiz**. Über **Position hinzufügen** füllen Sie
die Bestellzeilen (**Artikel**, **Menge**, optional **Einzelpreis**) und
lösen anschließend mit **Bestellen** die Bestellung aus. Bestellbar sind
Artikel mit dem Merkmal **Einkaufbar**. Der Status durchläuft „Entwurf“,
„Bestellt“, „Teilweise geliefert“, „Geliefert“ oder „Storniert“.

Der **Wareneingang** wird gegen die einzelne Bestellzeile gebucht und
erhöht den Lagerbestand bewertet; Teil- und Überlieferungen werden
unterstützt, die Spalten **Bestellt** und **Geliefert** zeigen den Stand.
Alternativ können Sie zu einer Bestellung mit **Lieferavis erfassen** die
angekündigten Mengen festhalten und den Wareneingang später daraus mit
**Wareneingang buchen** übernehmen. Der Reiter **Erwartete Eingänge**
öffnet die Ansicht „Erwartete Wareneingänge“; sie listet offene
Bestellzeilen bestellter Bestellungen, sortiert nach Liefertermin.

Der Reiter **Bestellvorschläge** ermittelt nach **Lager wählen** den
**Bedarf** aus Meldebestand und offenen Anforderungen und schlägt Mengen
(**Vorschlag**) unter Berücksichtigung von Mindestbestellmenge und
bevorzugtem Lieferanten vor. **Bestellungen erzeugen** legt daraus je
Lieferant Entwürfe an, die Sie vor dem Bestellen prüfen sollten.
Anlegen, Bestellen und Buchen erfordern das Recht **Lagerbewegungen
buchen**; das **Stornieren** einer Bestellung ist nicht umkehrbar.

## Nachweis-Ampel

Verlangt der Lieferant Pflichtnachweise (etwa Freistellungsbescheinigung oder Versicherung), zeigt die Bestellung im Kopf ihre **Ampel**: grün, wenn alles gültig ist, gelb bei bald ablaufenden, rot bei fehlenden oder abgelaufenen Nachweisen. Der Klick führt zur Nachweisübersicht. Ob ein roter Stand die Übermittlung sperrt, regelt weiter die Einstellung der Nachweise.

## Antwort des Händlers über GAEB

Neben der openTRANS-Bestätigung liest **Antwort des Lieferanten einlesen** auch GAEB-Handelsdateien. Eine **X97** (Auftragsbestätigung auf die Bestellung X96) legt bestätigte Menge, Preis und Termin je Zeile ab und meldet Abweichungen, ohne die Bestellung zu ändern. Ein **X94** (Preisangebot auf die Preisanfrage X93) übernimmt die angebotenen Einzelpreise in die Bestellung, solange sie Entwurf ist. Zugeordnet wird über die Artikelnummer des Lieferanten; die Datei muss zur Nummer der Bestellung passen. Die Preisanfrage selbst (**Preisanfrage (GAEB X93)**) und das Feld für das Angebot stehen im Bestellentwurf.

## Bestelleinheit und Wareneingang

Hat der Artikel weitere Einheiten, wählen Sie beim Hinzufügen der Position die **Bestelleinheit** (etwa Rolle statt Meter). Menge und Einzelpreis gelten dann je Bestelleinheit, ebenso bestellte und gelieferte Menge der Zeile. Der Wareneingang rechnet in die Basiseinheit um: Das Lager erhält die Menge in Basiseinheit, der Einstandspreis wird je Basiseinheit geführt, und das Lagerjournal zeigt die Eingabe in der Bestelleinheit. Die Verpackungseinheit eines Lieferantenartikels bleibt eine Rundungsgröße der Bestellvorschläge in Basiseinheit.

Artikel mit der Eigenschaft „Mindesthaltbarkeit erforderlich“ verlangen beim Wareneingang Charge und Mindesthaltbarkeitsdatum; eine schon bekannte Charge bringt ihr Datum mit.

**Lieferavis buchen und stornieren:** Der Wareneingang eines Lieferavis lässt sich genau einmal buchen. Ein gebuchtes Avis lässt sich nicht mehr stornieren, weil sein Wareneingang im Bestand steht; einen Fehler korrigieren Sie über eine Gegenbuchung im Lager. Stornieren lässt sich nur ein offenes Avis.

**Bestellung in Fremdwährung:** Der Wareneingang einer Bestellung in anderer Währung als der des Bewertungsbuchs wird zum Monatskurs des Buchungstags umgerechnet; Preis in Bestellwährung und Kurs stehen an der Lagerbewegung (Lagerjournal). Fehlt der Kurs des Monats, wird der Wareneingang abgewiesen, bis er in der Buchhaltung unter „Buchungsregeln“ → „Umrechnungskurse“ gepflegt ist — 1:1 wird nie gebucht. Den Kurs können Sie auch direkt am Wareneingang nennen: Bei einer Position in Fremdwährung steht dort das Feld **Kurs** (Einheiten der Bestellwährung je 1 Einheit der Buchwährung), vorbelegt mit dem Monatskurs, wenn einer gepflegt ist. Der genannte Kurs gilt vor dem Monatskurs – so buchen Sie den Wareneingang auch ohne Finanzmodul. Dasselbe Feld steht beim Wareneingang aus dem Lieferavis, einmal je Währungspaar; der Kurs gilt dort für alle Positionen dieses Paars.

## Nachweisarten und Bestellvorschlag

Unter **Pflichtnachweise → Nachweisarten** pflegen Sie eigene Nachweisarten der Organisation: Bezeichnung, Regel-Gültigkeit, Vorwarnung, Verhalten bei fehlendem Nachweis und ob die Art Pflicht ist. Mit Tags gilt die Pflicht nur für Lieferanten, die eines davon tragen (Gewerk, Leistungsart). Die Arten des Katalogs sind Vorlage und lassen sich als eigene Art übernehmen; eigene Arten werden deaktiviert statt gelöscht.

Die Pflege verlangt das Recht **Nachweisarten der Lieferanten verwalten** (Standard: Admin und Geschäftsführung). Lieferanten bearbeiten allein reicht nicht, weil eine Nachweisart das Auslösen von Bestellungen bei allen Lieferanten der Organisation sperren kann.

Der **Bestellvorschlag** rundet auf die Verpackungseinheit des Lieferantenartikels. Gibt es am Artikel eine Einheit mit genau diesem Faktor, bestellt der Vorschlag in dieser Einheit und rechnet den Preis je Bestelleinheit um.
