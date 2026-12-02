---
title: "Fertigungsaufträge"
topic: manufacturing.orders
version: 7
keywords:
    - Produktionsauftrag
    - Stückliste
    - Rezeptur
    - Materialbedarf
    - MRP
    - Material reservieren
    - Rückmeldung
    - Ausschuss
    - Fremdfertigung
    - Lohnfertigung
    - Zollpapiere
    - Proformarechnung
    - Handelsrechnung
    - Lieferschein
    - Versandlabel
    - Sendungsstatus
    - Versand stornieren
    - zugehörige Belege
    - Belegkette
    - Lieferscheinnummer
audience: []
modules:
    - module.lager
related:
    - manufacturing.work-centers
    - procurement.orders
    - articles.master
    - inventory.stock
---

Fertigungsaufträge bilden die Herstellung eines Erzeugnisses auf Basis
seiner Stückliste oder Rezeptur ab. Wählbar sind nur als fertigbar
markierte Artikel; aus Zielmenge, Variante und Stückliste leitet das
System den Materialbedarf ab. Mit der Freigabe wird ein Snapshot der
Stückliste festgehalten, sodass spätere Änderungen den laufenden Auftrag
nicht mehr verändern.

Der Ablauf folgt einer Statusmaschine: Entwurf, freigegeben, in Arbeit,
wartend, gesperrt, abgeschlossen oder storniert. Material wird über
„Reservieren" gegen den Bestand gesperrt, der Start protokolliert die
Ausführung, Teilrückmeldungen erfassen produzierte, gute, Ausschuss- und
Nacharbeitsmengen. Fertigerzeugnisse werden über „Ausliefern" als
Bestand eingebucht; dafür müssen Variante und Lager gesetzt sein.

Über die Detailseite lässt sich der Auftrag einem Arbeitsplatz mit
geplanter Belegungsdauer zuordnen oder als Fremdfertigung an einen
Lieferanten vergeben (erzeugt eine Bestellung). Die Planungssicht zeigt
für ein Erzeugnis die mehrstufige Materialbedarfsauflösung (MRP) sowie
Qualitätskennzahlen je Artikel. Stornieren ist nicht umkehrbar; Anlegen,
Rückmelden und Ausliefern erfordern das Recht **Lagerbewegungen buchen**.

**Bewerteter Materialverbrauch:** Der gebuchte Materialverbrauch — über die Reservierung oder, ohne sie, direkt aus dem Lager — geht nach dem Bewertungsverfahren des Artikels ab: FIFO und FEFO verbrauchen die Bewertungsschichten, der gleitende Durchschnitt mindert sein Buch. Die Lagerbewegung nennt den Auftrag als Beleg, und die Ist-Materialkosten der Position sind die Kosten dieser Entnahme; sie fließen in die Nachkalkulation. Material aus Fremdbestand bleibt unbewertet.

**Bewerteter Eingang des Fertigerzeugnisses:** Die Gutmenge einer Rückmeldung geht mit ihren Herstellkosten ins Lager — tatsächlicher Materialverbrauch plus Arbeitszeit zum internen Satz, geteilt durch die Gutmenge. Bei Teilrückmeldungen bucht jede Rückmeldung den Zuwachs seit der letzten, sodass alle Eingänge zusammen die Herstellkosten des Auftrags ergeben. Arbeitszeit, die erst nach der letzten Rückmeldung erfasst wird, bleibt außerhalb des Bestandswerts.

## Abschließen, warten, sperren

Ein laufender Auftrag zeigt in der Kopfzeile nur die Aktionen, die sein
Status erlaubt:

- **Abschließen**: beendet einen Auftrag *in Arbeit*. Das geht erst, wenn
  eine **Gutmenge** zurückgemeldet ist; sonst erscheint ein Hinweis. Der
  Abschluss hält das Abschlussdatum fest, friert den **Fertigungsnachweis**
  ein und gibt nicht verbrauchte Materialreservierungen frei. Danach ist der
  Auftrag unveränderlich und zählt in der **Nachkalkulation** des Artikels.
- **Auf Warten setzen**: unterbricht den Auftrag, etwa bis Material
  eintrifft.
- **Sperren**: hält den Auftrag an, etwa bei einem Qualitätsproblem.
- **Wieder aufnehmen**: setzt einen wartenden oder gesperrten Auftrag
  zurück auf *in Arbeit*. Der Prozedurlauf vom Start läuft weiter.

Abschließen, Warten, Sperren und Wiederaufnehmen erfordern das Recht
**Lagerbewegungen buchen**.

## Versand an der Auslieferung

Mit einer aktiven Versandanbindung (siehe „Versandanbindungen DHL, UPS und
FedEx“) erstellen Sie an einer Auslieferung mit Kunde über **Versand** einen
Versandauftrag samt Label. Die Auslieferung zeigt danach den Status, etwa
**Versand: Label erstellt**, mit Paketdienst und Sendungsnummer. Fahren Sie mit
der Maus über den Status, sehen Sie, wann er zuletzt beim Paketdienst
abgeglichen wurde. Neben dem Status stehen:

- **Label herunterladen**: lädt das Versandlabel erneut herunter.
- **Sendungsstatus abrufen**: fragt den aktuellen Stand sofort beim
  Paketdienst ab – nicht mehr bei **Zugestellt** oder **Storniert**. Offene
  Sendungen gleicht WorkDiary außerdem regelmäßig von selbst ab.
- **Versand stornieren**: nur im Status **Entwurf** oder **Label erstellt** und
  nach einer Rückfrage. Das Label wird ungültig. Danach können Sie einen neuen
  Versandauftrag erstellen, und die Packstücke der Auslieferung lassen sich
  wieder bearbeiten.

Versandauftrag erstellen, Sendungsstatus abrufen und Versand stornieren setzen
das Recht **Lagerbewegungen buchen** voraus.

## Zollpapiere für Sendungen außerhalb der EU

An jeder Auslieferung mit Empfänger erstellt „Zollpapiere“ eine
Handelsrechnung (bei Verkauf) oder eine Proformarechnung (Geschenk, Muster,
Rücksendung, Reparatur und andere Gründe) als PDF. Der Dialog zeigt, ob das
Ziel außerhalb der EU liegt, und speichert den gewählten Versandgrund an der
Auslieferung. Das Dokument führt Warenbeschreibung, Zolltarifnummer,
Ursprungsland, Menge, Nettogewicht und Wert; Bruttogewicht und Anzahl der
Packstücke kommen aus den erfassten Packstücken. Zolltarifnummer,
Ursprungsland und Nettogewicht pflegen Sie am Artikel, die EORI-Nummer des
Absenders in den Einstellungen der Organisation. Fehlt eine Angabe, nennt der
Dialog sie und erstellt kein Dokument. Die Zollpapiere ersetzen keine
elektronische Ausfuhranmeldung.

Die Seite **Lieferscheine** listet alle Auslieferungen im gewählten Zeitraum —
mit Lieferschein-PDF, Versand per E-Mail, Zollpapieren und Versandstand, ohne
Umweg über den einzelnen Fertigungsauftrag. Filter „Ohne Versand“ zeigt, was
noch auf ein Label wartet.

Jede Auslieferung erzeugt einen Lieferschein als eigenen Beleg mit einer
Nummer aus dem Kreis „Lieferschein“ (**Nummernkreise**). Vergibt ein
Buchhaltungsprogramm die Nummer und lehnt die Übertragung ab, bleibt die
Lagerbuchung bestehen und der Lieferschein Entwurf; **Ausliefern** auf seiner
Seite versucht es erneut. Lieferscheine von vor dieser Umstellung behalten
ihre Nummer `LS-…`.

## Zugehörige Belege

Unten auf der Seite listet **Zugehörige Belege** alle Belege, die mit
diesem zusammenhängen: Angebot und seine Versionen, Rechnungen, Abschläge und
Schlussrechnung, Gutschriften und Stornos, Lieferscheine, Fertigungsaufträge
und Übergaben. Hat ein Buchhaltungsprogramm einen Beleg übernommen, steht
sein Gegenstück dort mit der Nummer des Programms. Bezüge, die das Programm
selbst meldet, etwa ein in Lexoffice angelegter Abschlag, erscheinen ebenfalls.
Die Spalte **Bezug** sagt, was der Beleg für diesen ist; „über …“ nennt den
Beleg, über den der Zusammenhang besteht.

## Auslieferung ohne Kunde und Storno

Eine Auslieferung ohne Kunden braucht keine Berechnung; ihr Fakturastatus steht auf **Nicht erforderlich**. Ein stornierter Auftrag schließt seine offenen Fehlmaterial-Bedarfe – sie laufen nicht mehr in die Bestellvorschläge.

**Nachreservieren und Mehrverbrauch:** „Material reservieren“ legt für eine noch offene Sollmenge eine weitere Reservierung an, sobald Bestand da ist. Der Verbrauch einer Materialposition bedient sich aus allen offenen Reservierungen des Auftrags, die älteste zuerst. Verbrauchen Sie mehr als reserviert, geht der Rest als Entnahme aus dem freien Bestand ab; reicht er nicht, wird nichts gebucht. Abschluss und Storno geben alle offenen Reservierungen des Auftrags frei. Reservierungen, die frühere Abschlüsse oder Stornos stehen ließen, gibt Ihr Administrator mit dem Befehl `manufacturing:reservations:release-stale` frei (zuerst mit `--dry-run` ansehen).

**Seriennummern bei der Auslieferung:** „Ausliefern“ öffnet einen Dialog mit den Seriennummern, die für diese Variante im Lager des Auftrags „Auf Lager“ stehen. Sie kreuzen Nummern an, tippen sie ein oder scannen sie. Verlangt der Artikel Seriennummern, wählen Sie genau so viele wie die Menge, und die Menge ist eine ganze Zahl; sonst ist die Auswahl freiwillig. Die gewählten Nummern gelten danach als an den Kunden ausgeliefert – Packstücke, Rücksendung im Kundenportal, Garantieprüfung und Rückruf kennen sie. Sind weniger Nummern erfasst als Ware im Lager liegt, erfassen Sie die fehlenden im selben Dialog über „Seriennummern nacherfassen“. Geräte, die vor dieser Regel ausgeliefert wurden, stehen noch „Auf Lager“; der Dialog warnt, wenn mehr Nummern erfasst sind als Stück da sind. Vergleichen Sie dann die Nummer am Gerät.

**Verbaute Seriennummern:** Verlangt ein Material Seriennummern, öffnet „Verbrauch buchen“ einen Dialog mit derselben Auswahl. Die gewählten Nummern stehen danach auf „Verbaut“ und beim Material des Auftrags. Die Auswahl ist freiwillig, damit die Fertigung weiterläuft; fehlen Nummern, nennt die Meldung, wie viele.
