---
title: "Mahnwesen"
topic: finance.dunning
version: 3
keywords:
    - Mahnung schreiben
    - Zahlungserinnerung
    - Mahnlauf
    - Mahnstufe
    - Mahngebühr
    - Verzugszinsen
    - überfällige Rechnungen
    - offene Posten
    - säumige Kunden
    - Zahlungsverzug
    - Forderungsmanagement
    - Karenztage
audience:
    - admin
    - buchhaltung
modules:
    - module.finance
related:
    - invoices.manage
    - finance.reconciliation
    - finance.open-times
    - admin.text-blocks
---

Das Mahnwesen verfolgt **offene Rechnungen** in bis zu drei Stufen. Es gibt
zwei Wege: die **Einzelmahnung** aus der Rechnung heraus und den
**Mahnlauf**, der alle fälligen Posten auf einmal aufnimmt.

## Was eine Mahnung ist — und was nicht

Eine Mahnung ist ein **Schreiben**, kein Beleg. Sie erzeugt **keine
Buchung** und keinen neuen Rechnungsbeleg; sie ändert nur den Mahnstatus
der bestehenden Rechnung. Das ist wichtig für den Abgleich: der offene
Betrag bleibt derselbe, auch nach der dritten Stufe.

**Verzugszinsen werden ausgewiesen, nicht gebucht.** Ist in der
Organisation ein Zinssatz größer null hinterlegt, rechnet das System
taggenau ab Fälligkeit (Basis 365 Tage) und weist den Betrag im Schreiben
aus. Ob und wann er tatsächlich gefordert wird, entscheidet die
Buchhaltung — deshalb entsteht daraus keine Forderung im Konto.

## Stufen und Karenz

Karenztage, Gebühr und Zahlungsfrist je Stufe kommen aus der
Organisationseinstellung. Die Karenz verhindert, dass eine Rechnung am Tag
nach Fälligkeit gemahnt wird, während die Überweisung noch unterwegs ist.

## Bevor Sie mahnen

Prüfen Sie den **Bankabgleich**. Die häufigste vermeidbare Mahnung geht an
jemanden, der längst bezahlt hat — der Eingang war nur noch nicht
zugeordnet.

## Texte der Mahnung

Einleitung und Schluss des Mahnschreibens sowie der Mailtext kommen aus den
Textbausteinen der Belegart **Mahnung**. Ein Baustein kann für eine einzelne Mahnstufe
gelten. Im Mahndialog einer Rechnung stehen die Texte zum Ändern bereit; der Mahnlauf
nimmt die Standardbausteine der jeweiligen Stufe. Ohne Bausteine bleibt der bisherige
Standardtext.

## Mahnsperre

Eine Rechnung mit **Mahnsperre** wird weder einzeln noch im Mahnlauf gemahnt.
Die Sperre entsteht auf drei Wegen: von Hand mit Grund an der Rechnung, über
**Als strittig kennzeichnen** am offenen Posten und durch eine **Ausbuchung**
der Forderung als uneinbringlich. Die beiden letzten hebt WorkDiary selbst
wieder auf, sobald das Kennzeichen zurückgenommen bzw. die Ausbuchung storniert
ist; eine von Hand gesetzte Sperre heben nur Sie auf. Eine ausgebuchte
Forderung können Sie weiter über ein Inkassobüro beitreiben, nur nicht über die
Mahnstufen.
