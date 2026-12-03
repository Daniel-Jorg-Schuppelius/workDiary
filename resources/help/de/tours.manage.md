---
title: "Touren planen"
topic: tours.manage
version: 3
keywords:
    - Routenplanung
    - Tourenplanung
    - Tourvorschlag
    - Route optimieren
    - Fahrtroute
    - Stopps planen
    - Einsatzreihenfolge
    - Disposition
    - Kartenansicht
    - Anfahrtsplanung
    - Kundenbesuche planen
    - Liefertour
    - Fahrten ins Fahrtenbuch
audience: []
modules:
    - module.planung
related:
    - contacts.manage
    - planning.shifts
    - travel-expenses.manage
---

Touren bündeln Stopps und Einsätze in einer geplanten Reihenfolge. Die
Kartenansicht unterstützt Prüfung und Optimierung der Route.

**Koordinaten:** Aufträge brauchen Koordinaten, damit sie planbar sind. Sie
entstehen aus der Adresse des Auftrags beim Verlassen der Adressfelder;
ohne eigene Adresse gilt die Kundenadresse. Stopps ohne Koordinaten bleiben
in der Tour, stehen am Ende und sind so gekennzeichnet. Ist der Adress-Dienst
gerade nicht erreichbar, können Sie trotzdem speichern; workDiary versucht es
danach im Hintergrund erneut.

**Vorschlag statt Automatik:** „Vorschlag berechnen“ ermittelt eine
Reihenfolge mit Ankunfts- und Abfahrtszeiten je Stopp. Berücksichtigt
werden Fahrzeit, Uhrzeitfenster der Aufträge, das Arbeitsfenster aus
Schicht oder Verfügbarkeit, Pflichtpausen und Qualifikationen. Der
Vorschlag zeigt den Vergleich zum bisherigen Stand, Wartezeiten, Pausen und
Aufträge, die nicht einplanbar sind, mit Grund. Erst „Übernehmen“ schreibt
Reihenfolge und Zeiten in die Tour; „Verwerfen“ verlangt einen Grund. Jeder
Vorschlag bleibt im Verlauf der Tour nachvollziehbar.

**Startzeit und Startpunkt:** Die Startzeit der Tour und der Startpunkt
(Zuhause, Betriebsstätte oder eine Adresse) bestimmen die Ankunftszeiten.

**Fahrten ins Fahrtenbuch:** Ab einer gestarteten Tour lassen sich die
Abschnitte als Fahrten übernehmen. Straßenkilometer kommen aus der
berechneten Route; ohne Route gilt die Luftlinie, die Fahrt ist dann so
gekennzeichnet. Bei einem Fahrzeug im Fahrtenbuch-Modus wird der Tachostand
abgefragt, die Stände der Fahrten folgen lückenlos aufeinander. Die
Übernahme ist je Tour nur einmal möglich.

**Unterwegs:** Die Fahreransicht der Tour zeigt den nächsten Stopp mit
Navigation, „Tour starten“, je Stopp „Angekommen“, „Erledigt“ oder „Nicht
angetroffen“ und „Tour beenden“; die Zeitpunkte werden zum Ist der Stopps.
„Rest neu planen“ an einer laufenden Tour lässt erledigte Stopps stehen und
plant nur die offenen ab dem letzten erledigten neu.

**Plan und Ist:** Die Auswertung „Touren Plan-Ist“ stellt geplante und
tatsächliche Ankunft und Verweildauer je Stopp gegenüber, mit Abweichungen je
Fahrer und Auftragsart; daraus entstehen Erfahrungswerte für die
Servicedauer künftiger Vorschläge.

Änderungen an laufenden Touren sollten mit den Beteiligten abgestimmt
werden.
