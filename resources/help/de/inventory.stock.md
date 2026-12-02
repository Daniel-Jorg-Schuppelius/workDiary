---
title: "Lagerbestände & Scannen"
topic: inventory.stock
version: 11
keywords:
    - Warenbestand
    - Bestand buchen
    - Wareneingang
    - Entnahme buchen
    - Umlagerung
    - Reservierung
    - Meldebestand
    - Mindestbestand
    - Charge sperren
    - Chargenverwaltung
    - FEFO
    - Barcode scannen
    - Bestandswert
    - Einstandspreis
audience: []
modules:
    - module.lager
related:
    - warehouses.manage
    - inventory.counts
    - inventory.labels
    - articles.master
---

Die Bestandsübersicht zeigt je gewähltem Lagerort die Bestände der
Varianten: verfügbare, physische und reservierte Menge, gleitender
Durchschnittspreis und Bestandswert sowie der Meldebestand. Aktive
Reservierungen und Varianten unter Meldebestand werden gesondert
ausgewiesen.

Mit Buchungsrecht erfassen Sie manuelle Bewegungen (Eingang, Entnahme,
Reservierung, Freigabe) inklusive Eigentumsart und können Mindest- und
Meldebestände je Variante und Lagerort setzen. Entnahmen ins Negative
sind nur möglich, wenn Sie sie ausdrücklich zulassen.

Chargen (Lots) führen Sie in der Chargenliste mit Restbestand; dort lassen
sich Lose teilen und zusammenführen. Die Scan-Ansicht löst einen Code
(Seriennummer, Charge, GTIN oder SKU) auf und bucht direkt eine Aktion
(Eingang, Entnahme, Umlagerung). Alle Bewegungen schreiben in das
fortlaufende Bewegungsjournal und sind nicht rückgängig zu machen;
Korrekturen erfolgen über Gegenbuchungen.

Eine Charge lässt sich in der Chargenliste **sperren** und wieder
**freigeben** — jeweils mit Begründung, beides steht im Audit-Protokoll. Der
Bestand einer gesperrten Charge bleibt im Lager, die Kommissionierliste
schlägt sie aber nicht mehr vor; teilen und zusammenführen geht erst nach der
Freigabe. Beim Zusammenführen wandert der Bestand der Quellcharge über
Gegenbuchungen (Umlagerung Abgang/Zugang) zur Zielcharge; die zusammengeführte
Charge ist danach abgeschlossen und nimmt keinen Zugang mehr an.

**Entnahme je Charge.** Hat das Lager Chargenbestand, bietet das
Buchungsformular die Auswahl „Charge (Entnahme)“: Leer gelassen wird
automatisch nach FEFO entnommen (frühestes Mindesthaltbarkeitsdatum zuerst,
wie auf der Kommissionierliste), sonst genau die gewählte Charge. Für
Zugang, Reservierung und Freigabe hat die Auswahl keine Wirkung.
Chargenpflichtige Artikel lassen sich so entnehmen, solange ihre Chargen die
Menge decken — Bestand ohne Charge wird für sie nicht entnommen; der Zugang
läuft weiter über den Wareneingang. Eine Umlagerung per Scan nimmt die
Chargen mit ins Ziel-Lager; ein gescannter Chargencode bucht genau diese
Charge.

**Sperre im Bestand.** Das Sperren einer Charge bucht ihren Bestand in den
Zustand „gesperrt“: Er bleibt im Lager, zählt aber nicht mehr als verfügbar
und erscheint in der Bestandsübersicht in der Spalte „Gesperrt“. Eine
gesperrte Charge nimmt keinen Wareneingang an; Rückbuchungen und
Wiedereinlagerungen in sie bleiben gesperrt. Die Freigabe bucht den
gesperrten Bestand zurück. Auch das Teilen einer Charge ist eine Buchung:
Die abgeteilte Menge wandert im Bewegungsjournal auf die neue Charge.

**Altbestand bereinigen.** Bis Oktober 2026 trugen Entnahmen keine Charge;
der Bestand einer Charge kann deshalb über dem liegen, was von ihr noch da
ist. Ihr Administrator prüft das mit dem Befehl `inventory:lots:repair`:
ohne Zusatz ein Probelauf mit einer Tabelle je Charge (Buchsaldo, Restmenge
der Bewertungsschichten, Differenz); mit `--apply` bucht er bei FIFO- oder
FEFO-Bewertung die Differenz nach „ohne Charge“ um, der Gesamtbestand bleibt
gleich. Chargen unter gleitendem Durchschnitt prüft er nicht — dort führt die
Bewertung keine Chargenschichten; gesperrte Chargen bucht er erst nach der
Freigabe um.

**Bewertungsbuch abgleichen.** Bis November 2026 gingen manche Zugänge ohne Wert ins Lager (manueller Eingang, Inventurmehrbestand, Chargen-Eingang beim gleitenden Durchschnitt); das Bewertungsbuch kann deshalb unter dem Bestand liegen. Ihr Administrator prüft das mit dem Befehl `inventory:valuation-check`: eine Tabelle je Variante und Lager mit Eigenbestand, Menge im Bewertungsbuch und Differenz, ohne Werte. Mit `--align` trägt er die fehlende Menge ohne Lagerbewegung nach — zum Einkaufspreis der Variante, sonst zum Durchschnitt des Lagers. Dieser Wert ist geschätzt; das Audit des Lagers hält Menge und Stückwert fest. Bei FIFO und FEFO geht die nachgetragene Menge als älteste zuerst ab. Der Befehl meldet außerdem ein Bewertungsbuch über dem Bestand, einen Durchschnitt von null oder darunter bei positivem Bestand und ein Buch in einer anderen Währung als der Standardwährung der Organisation. Mit `--repair` (zuerst mit `--dry-run` ansehen) senkt er ein Buch über dem Bestand auf den Bestand — bei FIFO und FEFO gehen die überzähligen Schichtreste in der Folge des Verfahrens ab — und leitet einen Durchschnitt von null oder darunter aus dem Lagerjournal her, wenn das Journal dieselbe Menge ergibt wie das Buch. Beides steht im Audit des Lagers, gelöscht wird nichts. Was sich nicht eindeutig herleiten lässt, nennt der Befehl nur. Bei FIFO und FEFO senkt `--repair` die Schichten der Charge, der die Menge fehlt, wenn Chargenbestand und Schichtrest sie eindeutig nennen; sonst gehen die Schichten in der Folge des Verfahrens ab, und das Ergebnis sagt es. Der Probelauf zeigt dasselbe Urteil.

## Einheiten, Lagerjournal und Einstellungen

**Erfassen in einer Einheit des Artikels.** Hat ein Artikel weitere Einheiten mit Umrechnungsfaktor (etwa 1 Rolle = 100 m), bieten Buchungsformular und Scan-Ansicht neben der Menge die Auswahl **Einheit**. Gebucht wird immer in der Basiseinheit; die eingegebene Menge und die Einheit bleiben an der Bewegung stehen. Gerundet wird kaufmännisch auf vier Nachkommastellen. Eine Menge, die in der Basiseinheit null ergibt, und eine am Artikel nicht gepflegte Einheit werden abgewiesen.

**Lagerjournal.** Der Reiter **Lagerjournal** listet alle Bewegungen mit Zeitpunkt, Lagerort, Bewegungsart, Menge in Basiseinheit und der Spalte **Erfasst als** (Eingabemenge und Einheit). Suche, Lagerort und der Zeitraum oben grenzen die Liste ein.

**Mindesthaltbarkeit.** Trägt ein Artikel die Eigenschaft „Mindesthaltbarkeit erforderlich“, nimmt das Lager seinen Zugang nur über den Wareneingang der Bestellung mit Charge und Mindesthaltbarkeitsdatum an. Manueller Zugang und Scan-Eingang werden abgewiesen. Eine schon bekannte Charge bringt ihr Datum mit. Die MHD-Meldung nennt Chargen mit Bestand im Lagerjournal, deren Datum in den Vorlauf fällt — gleich nach welchem Verfahren bewertet wird; aufgebrauchte Chargen meldet sie nicht.

**Lager-Einstellungen.** Mit dem Recht zur Lagerkonfiguration öffnen Sie in der Bestandsübersicht die **Lager-Einstellungen**. Dort wählen Sie das **Bewertungsverfahren** der Organisation (gleitender Durchschnitt, FIFO oder FEFO) und den **Reservierungszeitpunkt** der Fertigung (bei Freigabe oder beim Start). Beim Wechsel zu FIFO oder FEFO erhält vorhandener Bestand eine Anfangsschicht zum bisherigen Durchschnittspreis. Zurück zum gleitenden Durchschnitt geht es erst, wenn kein Bestand mehr in Schichten liegt, weil der Durchschnitt in dieser Zeit nicht fortgeschrieben wurde.

## Rechte, Reservierungen und Artikelnummern

**Getrennte Rechte.** Buchen, Inventur zählen, Inventurdifferenzen freigeben, Reservierungen ändern und externe Buchungen kompensieren sind eigene Rechte. Wer bisher buchen durfte, behält Zählen, Reservieren und Kompensieren; Ihr Administrator kann die Rechte je Rolle trennen.

**Reservierung ändern.** Mit dem Recht für Reservierungen öffnet das Stiftsymbol einer aktiven Reservierung einen Dialog mit reservierter, entnommener und offener Menge. Dort setzen Sie die Priorität (kleinere Zahl = höhere Priorität) und geben eine Teilmenge frei, etwa um sie einem anderen Auftrag zuzuteilen.

**Vier-Augen-Freigabe.** In den Lager-Einstellungen lässt sich die Vier-Augen-Freigabe für Inventurdifferenzen einschalten, mit einem Grenzwert für den Bestandswert der Differenz je Zeile. Ab dem Grenzwert gibt nicht frei, wer gezählt hat. Grenzwert und Freigebende stehen im Audit-Protokoll.

**SKU und GTIN.** Die Lager-Einstellungen zeigen, wer Artikelnummer, Varianten-SKU und GTIN führt. Gewählt wird das auf der Seite „Nummernkreise“ beim Kreis „Artikel“. Führt eine Warenwirtschaft die Nummern, sind die Felder im Artikelstamm gesperrt und kommen mit dem Abgleich.

**Negativbestand mit vier Augen:** Verlangt die Organisation in den Lager-Einstellungen eine Vier-Augen-Freigabe für Entnahmen in den Negativbestand, wird eine Entnahme mit „Negativen Bestand zulassen“ zum Antrag im Genehmigungs-Eingang. Gebucht wird erst, wenn eine andere Person mit dem Recht „Negative Bestände freigeben“ zustimmt; Antragsteller und Freigebende stehen im Audit-Protokoll.

**Bestand je Eigentumsart:** Entnahme und Reservierung prüfen den Bestand der gewählten Eigentumsart. Kundenware, Kommissions-, Lieferanten- oder Projektbestand im selben Lager deckt keine Entnahme aus Eigenbestand – und umgekehrt. Nach einer Entnahme in den Negativbestand gleicht der nächste Zugang zuerst die Unterdeckung aus; bewertet wird danach nur die Menge, die tatsächlich im Lager bleibt, zum Einstandspreis dieses Zugangs. Gleicht ein Zugang eine Unterdeckung aus, zeigt das Lagerjournal an seiner Bewegung die Bewertungsdifferenz: ausgeglichene Menge × (Einstandspreis des Zugangs − Kostenstand der früheren Entnahmen); gebucht wird sie nicht. Das Bewertungsbuch eines Lagers führt je Artikel eine Währung: Solange Bestand im Buch steht, behält es sie, ein leeres Buch führt die Standardwährung der Organisation. Ein Zugang in anderer Währung wird zum Monatskurs des Buchungstags umgerechnet.

**Eigentümer von Kundenmaterial:** Im Buchungsformular wählen Sie bei Kundenmaterial den Kunden als Eigentümer. Entnahme und Reservierung mit Eigentümer prüfen nur dessen Ware — die Ware eines anderen Kunden deckt sie nicht —, und eine Entnahme in den Negativbestand ist mit Eigentümer nicht möglich. Ohne Eigentümer zählt das Kundenmaterial im Lager wie bisher insgesamt. Das Lagerjournal nennt den Eigentümer an der Bewegung.

**Fremdbestand in der Übersicht:** Unter jeder Variante zeigt die Bestandsübersicht den Fremdbestand in eigenen Zeilen „davon …“ – je Eigentumsart und bei Kundenmaterial je Eigentümer, mit verfügbarer, physischer und reservierter Menge. Die Mengen sind in den Zahlen der Variante enthalten; Fremdbestand ist unbewertet. Ein ausgeglichener Bestand erscheint nicht.

**Materialverbrauch am Stundenzettel:** Material, das mit einem lagergeführten Artikel verknüpft ist, bucht beim Erfassen am Stundenzettel oder auf „Heute“ den Abgang aus dem Lager mit der Kennzeichnung „Standard“ (bei mehreren das erste nach Name). Die Bewegung steht im Lagerjournal mit der erfassten Menge und Einheit; eine Änderung bucht die Differenz, das Löschen bucht zurück. Es gelten die Regeln dieser Seite: Negativbestand nur mit Recht und gegebenenfalls vier Augen, Chargen nach Mindesthaltbarkeit, Seriennummern nur über das Lager. Material, das Sie bisher zusätzlich hier entnommen haben, entnehmen Sie künftig nur noch am Stundenzettel — sonst zählt der Abgang doppelt.

**Variante beim Materialverbrauch:** Hat der Artikel mehrere aktive Varianten, bucht der Verbrauch die am Stundenzettel gewählte Variante, ohne Wahl die Standardvariante. Ein Wechsel der Variante bucht die alte zurück und die neue ab.

**Bewertung der Entnahme:** Entnahmen aus Eigenbestand — im Buchungsformular, per Scan, nach einer Vier-Augen-Freigabe, beim Materialverbrauch der Fertigung und bei der Erfüllung einer Reservierung — sind nach dem Bewertungsverfahren des Artikels bewertet wie Auslieferung und Materialverbrauch: FIFO und FEFO verbrauchen die Bewertungsschichten, der gleitende Durchschnitt mindert das Durchschnittsbuch zum aktuellen Durchschnittspreis. Entnahmen aus Fremdbestand (Kunde, Kommission, Lieferant, Projekt) bleiben unbewertet. Die Lagerentnahme in der Kundenakte bucht ebenfalls nach dem Verfahren des Artikels; das Löschen der Zuordnung bucht bei FIFO und FEFO als neue Schicht zum Stückkostenwert der Entnahme zurück, beim gleitenden Durchschnitt ins Durchschnittsbuch.

**Bewertung des Eingangs:** Ein Eingang in Eigenbestand — im Buchungsformular und per Scan — ist bewertet wie der Wareneingang einer Bestellung. Im Feld **Einstandspreis je Einheit** erfassen Sie den Preis je eingegebener Einheit (etwa je Karton), mit Komma oder Punkt; gebucht wird er je Basiseinheit. Leer gilt der Einkaufspreis der Variante (ohne eigenen der des Artikels), ohne Einkaufspreis der aktuelle Durchschnitt des Lagers und ohne jeden Bewertungsstand null. Der Preis gilt in der Währung, in der die Bewertung den Artikel im Lager führt, sonst in der der Organisation; ein Einkaufspreis in anderer Währung wird zum Monatskurs des Buchungstags umgerechnet. Fehlt der Kurs, wird der Eingang abgewiesen: Pflegen Sie den Kurs in der Buchhaltung unter „Buchungsregeln“ → „Umrechnungskurse“ oder erfassen Sie den Einstandspreis. Das Lagerjournal zeigt den Wert jeder Bewegung, bei umgerechneten Eingängen mit Preis in Belegwährung und Kurs. Bei FIFO und FEFO legt der Eingang eine Bewertungsschicht an, beim gleitenden Durchschnitt rechnet er den Durchschnitt neu. Eingänge in Fremdbestand bleiben unbewertet. Der Wareneingang einer Bestellung in eine Charge folgt ebenfalls dem Verfahren: beim gleitenden Durchschnitt geht er ins Durchschnittsbuch, bei FIFO und FEFO wird er eine Schicht mit Charge und Mindesthaltbarkeitsdatum.

**Währung und Kurs am Eingang:** Steht der Einstandspreis in einer anderen Währung als das Bewertungsbuch, wählen Sie im Buchungsformular die **Währung des Preises** und nennen im Feld **Kurs** die Einheiten dieser Währung je 1 Einheit der Buchwährung (etwa 1,0823 USD je 1 EUR). Der genannte Kurs gilt vor dem Monatskurs der Buchhaltung und steht mit dem Preis in Belegwährung an der Lagerbewegung; bleibt das Feld leer, gilt der Monatskurs. Ohne Kurs aus Feld und Buchhaltung wird der Eingang abgewiesen, 1:1 wird nie gebucht. So buchen Sie einen Eingang in Fremdwährung auch ohne Finanzmodul. Ohne gewählte Währung gilt die des Bewertungsbuchs.

**Reservierungen umverteilen:** Im Dialog „Reservierung ändern“ geben Sie offene Menge an eine andere Reservierung desselben Artikels, Lagers und Eigentums ab, etwa an einen Auftrag mit höherer Priorität. Eine jüngere Reservierung verdrängt eine ältere nie still; die Umverteilung steht im Audit-Protokoll, und die Materialposition eines Fertigungsauftrags folgt ihr.

**Manuelle Freigabe:** Die Bewegung „Freigabe“ gibt nur Menge frei, die Sie mit der Bewegung „Reservierung“ ohne Reservierungsdatensatz reserviert haben — im selben Lager, Lagerplatz und in derselben Eigentumsart (bei Kundenmaterial desselben Eigentümers). Was darüber hinausgeht, weist die Buchung ab und nennt die frei reservierte Menge. Menge, die eine Reservierung hält (etwa ein Fertigungsauftrag), geben Sie in der Liste „Reservierungen“ über das Stiftsymbol der Reservierung frei.

**Bestandswert je Verfahren:** Durchschnittspreis und Bestandswert der
Übersicht folgen dem Bewertungsverfahren des Artikels: beim gleitenden
Durchschnitt aus dem Durchschnittsbuch, bei FIFO und FEFO aus den offenen
Bewertungsschichten (Wert der Restmengen, Durchschnitt = Wert ÷ Menge). Dieselben
Werte nutzt die ABC-Einteilung der zyklischen Inventur.

**Bewertung von Umlagerung und Korrektur:** Eine Umlagerung nimmt den Wert mit. Das Quelllager gibt nach seinem Verfahren ab, das Ziellager erhält denselben Wert: bei FIFO und FEFO je verbrauchter Schicht eine Schicht mit Stückwert, Zugangsdatum und Mindesthaltbarkeit, beim gleitenden Durchschnitt rechnet das Ziellager seinen Durchschnitt neu. Der Bestandswert über alle Lager bleibt gleich. Korrekturen des freien Eigenbestands sind ebenfalls bewertet — Inventurdifferenzen, die Gegenbuchung eines Konflikts mit dem Fremdsystem und die Übernahme-Inventur beim Wechsel von einer Warenwirtschaft: Mehrbestand wie ein manueller Eingang (Einkaufspreis, sonst Durchschnitt), Minderbestand nach dem Verfahren. Die Gegenbuchung einer bewerteten Entnahme geht zu deren Stückwert wieder ein. Reservierungen, Sperren, Quarantäne und Fremdbestand ändern den Bestandswert nicht.

**Verfahrenswechsel mit Altbestand:** Beim Wechsel vom gleitenden Durchschnitt zu FIFO oder FEFO gilt das Durchschnittsbuch: Die Anfangsschicht übernimmt dessen Menge und Durchschnitt. Restschichten aus Chargeneingängen früherer Stände werden auf null gesetzt (im Audit des Lagers festgehalten, nichts wird gelöscht). Beim Wechsel zurück zum gleitenden Durchschnitt übernimmt das Buch einen negativen Eigenbestand mit dem letzten bekannten Einstand; der nächste Zugang gleicht die Unterdeckung zuerst aus.
