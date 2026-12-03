---
title: "Konflikte mit Fremdsystemen (Bestand)"
topic: inventory.conflicts
version: 5
keywords:
    - Bestandsabweichung
    - Synchronisationsfehler
    - Sync-Fehler
    - Abgleich fehlgeschlagen
    - Übertragungsfehler
    - Warenwirtschaft
    - Gegenbuchung
    - Bestand abgleichen
    - Datenabgleich
audience:
    - admin
    - geschaeftsfuehrung
    - teamleitung
modules:
    - module.lager
related:
    - inventory.stock
    - warehouses.manage
---

Führt ein externes System die Bestandshoheit (etwa eine Warenwirtschaft),
spiegelt WorkDiary jede lokal gebuchte Lagerbewegung dorthin. Diese Seite
zeigt die Fälle, in denen die Spiegelung endgültig gescheitert ist — sie
sind der Ort für die fachliche Nacharbeit.

**Übertragung mit Idempotenz:** Jede Bewegung erzeugt höchstens einen
Zustellauftrag in einer persistenten Warteschlange. Wird derselbe Vorgang
mehrfach angestoßen, entsteht trotzdem nur eine Übertragung — Doppelbuchungen
im externen System sind damit ausgeschlossen. Vorübergehende Fehler werden
automatisch erneut versucht.

**Wann ein Konflikt entsteht:** Schlägt die Zustellung einer Bewegung
endgültig fehl — etwa weil das externe System sie ablehnt —, entsteht ein
Konflikt. Die lokale Buchung bleibt bestehen, aber der externe Bestand
weicht ab. Jeder Konflikt erscheint hier mit Bezug zur zugrunde liegenden
Bewegung und wartet auf eine bewusste Entscheidung.

**Auflösen:** Pro Konflikt gibt es zwei Wege. *Lokal beibehalten* akzeptiert
die Abweichung ausdrücklich und schließt den Konflikt ohne weitere Buchung —
sinnvoll, wenn der lokale Stand fachlich korrekt ist. *Kompensieren* gleicht
die lokale Bewegung durch eine betragsgleiche Gegenbuchung im selben Bestand
aus. Es wird niemals nachträglich gelöscht oder technisch zurückgerollt; das
Lagerjournal bleibt lückenlos und jede Entscheidung wird mit Person und
Zeitpunkt festgehalten.

**Rechte & Filter:** Der Reiter „Konflikte“ in der Lager-Reiterleiste
zeigt die Zahl der offenen Konflikte. Zum Ansehen genügt das
Bestands-Leserecht, aufgelöst wird mit dem Buchungsrecht, weil die
Kompensation eine echte Lagerbuchung ist. Die Liste lässt sich nach
offenen bzw. allen Konflikten filtern.

Offene Konflikte sollten zeitnah geprüft werden: Solange sie bestehen,
weichen lokaler und externer Bestand voneinander ab — mit Folgen für
Verfügbarkeiten, Bestellvorschläge und Bewertung.

**Bewertung der Kompensation:** Die Gegenbuchung im freien Eigenbestand ist bewertet. Eine kompensierte Entnahme geht zu ihrem Stückwert wieder ein, sodass der Bestandswert wie vorher steht; ohne Kostenwert gilt der Einkaufspreis, sonst der Durchschnitt. Ein kompensierter Zugang geht nach dem Bewertungsverfahren ab. Gegenbuchungen in anderen Zuständen und in Fremdbestand bleiben ohne Wert.

**Seriennummer in der Kompensation:** Trägt die Bewegung eine Seriennummer, trägt sie auch die Gegenbuchung. Ist das Stück seit einem zurückgenommenen Abgang wieder eingegangen, wird die Gegenbuchung abgewiesen – die Seriennummer stünde sonst doppelt im Bestand. Behalten Sie in diesem Fall den lokalen Stand bei oder korrigieren Sie den Bestand von Hand.

**Seriennummern:** Gehört zur Bewegung eine Seriennummer, folgt ihr Status der Gegenbuchung: Ein verschrottetes oder zurückgesandtes Stück steht danach wieder „Auf Lager“. Nimmt die Gegenbuchung eine ganze Auslieferung zurück, gilt das für alle ihre Nummern; bei einem Teil der Auslieferung bleiben sie „Ausgeliefert“, weil offen ist, welches Stück zurückkam.

**Hängende Übertragungen:** Geht der Auftrag einer Übertragung verloren oder ist kein passendes Plugin da, entsteht nach spätestens einem Tag ebenfalls ein Konflikt. Unter dem Status steht, ob die Übertragung sicher nicht ankam oder ob das unklar ist. Ist es unklar, sehen Sie bitte vor einer Gegenbuchung im Fremdsystem nach – sonst fehlt die Menge dort doppelt oder steht doppelt.

**Mehrere Seriennummern:** Eine Bewegung über mehrere Stücke (Fertigmeldung, Auslieferung, Verbrauch) kennt ihre Nummern; die Gegenbuchung nimmt sie gemeinsam zurück. Wird ein Zugang zurückgenommen, müssen alle seine Stücke noch im Lager liegen – ein schon ausgeliefertes, verbautes oder umgelagertes Stück wird nicht ein zweites Mal ausgebucht. Danach gibt es nur noch die Nummer („Erzeugt“); kommt das Stück doch, nimmt der Wareneingang sie wieder an. Bei Buchungen aus älteren Programmständen sind die Nummern einer Bewegung nicht festgehalten.
