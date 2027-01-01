---
title: "Kassenbuch"
topic: finance.cashbook
version: 2
keywords:
    - Barkasse
    - Handkasse
    - Kassenbericht
    - Bareinnahmen
    - Barausgaben
    - Kassensturz
    - Tagesabschluss
    - Kassenabschluss
    - Barzahlung
    - Kassendifferenz
    - Kassenbuchung stornieren
audience:
    - admin
    - geschaeftsfuehrung
modules:
    - module.kasse
related:
    - invoices.manage
---

Das **Kassenbuch** dokumentiert Bareinnahmen und -ausgaben GoBD-konform
(MVP-414). workDiary ist kein Kassensystem (kein POS, keine TSE-Pflicht).

- **Unveränderlich**: Buchungen erhalten eine fortlaufende Belegnummer und
  eine Hash-Kette; Ändern und Löschen sind technisch ausgeschlossen.
- **Storno statt Löschen**: Korrekturen sind Gegenbuchungen mit
  Pflicht-Begründung; das Original bleibt erhalten.
- **Tagesabschluss**: Kassensturz mit Soll/Ist/Differenz; danach sind alle
  Buchungen bis zum Abschlussdatum festgeschrieben.
- **Barzahlung**: eine Einnahme kann eine Rechnung referenzieren — volle
  Deckung setzt die Rechnung auf „bezahlt".
- Das Kassenbuch ist Teil des **GoBD-Z3-Exports** (kassenbuch.csv).

## Kassenbuch und lokale Buchhaltung

Führt die Organisation die lokale Buchhaltung, erscheinen Kassenbelege in der
Buchungs-Inbox. Dafür gilt:

- **Netto und Steuer getrennt:** Eine Bareinnahme oder Barausgabe mit
  Steuersatz bucht den Nettobetrag auf das Erlös- oder Aufwandskonto und die
  Steuer auf das Steuerkonto.
- **Barzahlung einer Rechnung:** Nennt die Einnahme eine Rechnung, gleicht sie
  deren Forderung aus und bucht keinen zweiten Erlös. Ist die Rechnung noch
  nicht gebucht, wartet der Kassenbeleg in der Buchungs-Inbox mit dem Hinweis,
  zuerst die Rechnung zu buchen.
- **Storno:** Die Gegenbuchung eines Kassenbelegs bucht dieselben Konten wie
  ihr Ursprungsbeleg mit umgekehrtem Vorzeichen; der Storno einer Einnahme
  nimmt also den Erlös zurück.
- **Rückdatierte Ausgabe:** Eine Ausgabe mit früherem Datum wird abgewiesen,
  wenn der Kassenbestand dadurch an einem späteren Tag negativ würde.
- **Einlage und Entnahme:** Bargeld von der Bank oder zur Bank buchen Sie als
  interne Umbuchung am Kassenbeleg; der Beleg ist dann mit dem Bankumsatz
  gekoppelt und wird nicht einzeln gebucht.
