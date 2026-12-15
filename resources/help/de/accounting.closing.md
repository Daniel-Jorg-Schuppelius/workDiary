---
title: "Abschluss und Auswertungen"
topic: accounting.closing
version: 8
keywords:
    - Monatsabschluss
    - Jahresabschluss
    - Periode sperren
    - Periode wiedereröffnen
    - Festschreibung
    - BWA
    - EÜR
    - USt-Vorschau
    - Liquiditätsplanung
    - Plan-Ist-Vergleich
    - Z3-Export
    - Betriebsprüfung
    - DATEV-Steuerprüfung
    - Automatikkonto
    - BU 40
    - USt-IdNr. fehlt
    - Kursdifferenzen
audience:
    - admin
    - geschaeftsfuehrung
    - buchhaltung
related:
    - accounting.overview
    - accounting.posting
---

**Perioden** werden in zwei Stufen geschlossen: *vorläufig* ist ein Signal —
inhaltlich fertig, Korrektur noch möglich; *endgültig* ist eine Sperre — die
Periode nimmt keine Buchung mehr an. Vor dem endgültigen Abschluss prüft ein
Preflight offene Entwürfe und unausgeglichene Buchungen.

**Wiedereröffnen** braucht ein eigenes Recht, eine Begründung und landet in der
Nachweiskette. Ohne diese drei wäre der Abschluss nur eine Sichtbarkeit.

**Auswertungen** (Finanzberichte) lesen ausschließlich festgeschriebene
Buchungen — ein Entwurf ist eine Absicht, keine Zahl. Umsatzsteuer- und
EÜR-Auswertung sind prüfbare **Vorschauen**: Der MVP übermittelt nichts an
ELSTER.

**Was die Vorschauen zählen:** Die EÜR-Vorschau zählt Geld, das geflossen ist;
die Umsatzsteuer-Vorschau hält es bei Ist-Versteuerung mit der Umsatzsteuer
ebenso. Eine Zahlung zählt anteilig mit den Konten ihres Belegs. Skonto,
Ausbuchung, Gutschrift und Stornobeleg zählen nicht als Einnahme, denn dabei
fließt kein Geld; ein Einbehalt zählt, sobald er ausgezahlt ist, und die
Auszahlung einer Gutschrift mindert die Einnahmen. Barverkäufe, Gebühren und Anzahlungen zählen mit ihrer eigenen Buchung. Verrechnen Sie eine
Forderung mit einer Verbindlichkeit, zählen Einnahme und Ausgabe. Bei Ist-Versteuerung folgen auch die Kennziffern der Umsätze mit Steuer (etwa
81 und 86) den Zahlungen. Steuerfreie und nicht steuerbare Umsätze (etwa 41, 43
und 48), die Vorsteuer und die Steuer, die Sie als Leistungsempfänger schulden,
stehen weiter im Zeitraum der Belegbuchung, wie es die Anleitung zur
Voranmeldung verlangt. Eine Ausbuchung wegen Uneinbringlichkeit mindert die Kennziffer ihres Umsatzes
bzw. der Vorsteuer und steht zusätzlich, als positiver Betrag, in Kennziffer 50
bzw. 37.

**Ungeklärte Fälle** nennt, was Sie von Hand prüfen: Zahlungen, deren Beleg nicht
gebucht ist oder die eine Forderung aus den Startsalden ausgleichen, Beträge auf
einem Konto mit dem Merkmal **Klärung** und Konten ohne **EÜR-Zeile**. Der Export
enthält dieselben Fälle.

**Ohne lokale Buchhaltung:** Bucht die Organisation in einem
Buchhaltungsprogramm, öffnen sich diese Berichte zwar, zeigen aber oben
einen Hinweis: Sie werten nur Buchungen in WorkDiary aus und bleiben deshalb
leer oder unvollständig. Umsätze und offene Posten aus dem
Buchhaltungsprogramm stehen in der Abrechnungs-Auswertung, im Belegfluss und
in der Kachel **Offene Posten**.

**Export der Berichte:** PDF, CSV und Excel der Finanzberichte, der BWA und
des Budgets setzen neben dem Leserecht das Recht **Auswertungen exportieren**
voraus; ohne das Recht fehlen die Exportknöpfe. Administratoren dürfen immer
exportieren.

**Übergabe**: Der Z3-Prüfungsexport enthält Kontenplan, Journal,
Buchungszeilen, offene Posten und Perioden; die DATEV-Übergabe entsteht aus den
Festbuchungen, nicht erneut aus den Belegen.

**Kursdifferenzen:** Der Bericht unter **Finanzberichte** nennt je Zahlung den
Belegbetrag, den Kurs des Belegs, den Kurs der Zahlung und die Kursdifferenz, dazu
Kursgewinne, Kursverluste und Saldo je Währung im gewählten Zeitraum. Der Export
enthält zusätzlich den gebuchten Wert. Offene Posten zum
Stichtag bewertet er nicht; das bleibt Aufgabe des Jahresabschlusses.

**BWA, Budget und Liquidität:** Aus denselben festgeschriebenen Buchungen
entstehen die **betriebswirtschaftliche Auswertung** (Erlöse, Kosten und
Ergebnis nach Gruppen), der **Budget-Abgleich** je Konto und Kostenstelle — die
Vorjahreswerte lassen sich als Ausgangspunkt übernehmen — sowie die
**Liquiditätsvorschau**. Alle drei sind Auswertungen, keine zweite
Datenhaltung: Was Sie dort sehen, steht so im Journal. Korrekturen erfolgen
deshalb immer an der Buchung, nie am Bericht.

**Umlagen, Budgetfreigabe und Planpositionen:** Umlageschlüssel verteilen die
Aufwendungen einer Vorkostenstelle anteilig auf andere Kostenstellen; die BWA
zeigt das wahlweise „nach Umlage“, die Buchungen bleiben unverändert. Ein
freigegebenes Budget ist gegen Änderungen gesperrt, bis ein Nachtrag mit
Begründung es wieder öffnet; überschreitet eine Buchung das Monatsbudget, weist
die Buchung darauf hin, gebucht wird trotzdem. In der Liquiditätsvorschau
ergänzen Sie **Planpositionen** (etwa Steuervorauszahlungen oder Kreditraten);
jeden Montag hält die App den Wochenstand fest, und „Plan/Ist“ vergleicht ihn
später mit den tatsächlichen Kontobewegungen.

**Steuerprüfung vor dem DATEV-Export:** **Prüfen und exportieren** bei der
DATEV-Übergabe zeigt zuerst die Befunde des Zeitraums, jeweils mit Sprung zur
Buchung. **Fehler** sperren den Export: eine Erlös- oder Aufwandszeile ohne
Steuerkennzeichen, obwohl die Buchung Umsatz- oder Vorsteuer ausweist; eine
innergemeinschaftliche Lieferung oder Steuerschuld des Empfängers im übrigen
Gemeinschaftsgebiet ohne USt-IdNr. des Partners; eine Buchung auf einem
stillgelegten Konto. **Hinweise** sind zur Durchsicht: Buchungssätze, auf denen
der Export die Automatik des Kontos mit BU 40 aufhebt (mit Anzahl und Konto),
ein Steuersatz, der vom Kennzeichen des Automatikkontos abweicht, und die
inländische Steuerschuld des Empfängers ohne USt-IdNr. Die Prüfung liest die
Automatikkonten des Kontenplans und ändert nichts an der Datei. Ein Fehler
verschwindet, sobald die Buchung oder die Stammdaten berichtigt sind. Ist er in
Ihrem Fall richtig, gibt ihn eine Person mit dem Recht **Steuerprüfung vor dem
DATEV-Export freigeben** mit Begründung frei; die Freigabe steht in der
Nachweiskette der Buchhaltung und gilt nur für die angezeigten Fehler.
