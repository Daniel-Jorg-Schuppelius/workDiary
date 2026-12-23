---
title: "Automatische Mail-Ablage"
topic: communication.mail-filing
version: 1
keywords:
    - automatisch abgelegt
    - Mail-Ablage
    - Probelauf
    - Zurücknehmen
    - Kennung im Betreff
    - Anhänge verteilen
    - ZIP
    - Absender-Regel
    - Eingangspostfach
audience: []
related:
    - communication.notes
    - admin.integration-inbox
    - diary-entries.edit
---

Der Mail-Eingang kann Mails selbst am richtigen Auftrag ablegen, wenn der
Treffer sicher ist. Die Ablage nimmt denselben Weg wie von Hand: eine
Kommunikationsnotiz am Auftrag, die Anhänge im Dokumentenarchiv des Auftrags
und passende Positionen der Anforderungsliste als eingegangen.

## Wann eine Mail abgelegt wird

Sicher ist ein Treffer in zwei Fällen:

- **Kennung im Betreff.** Mails aus einem Auftrag (Anforderung, Erinnerung,
  Antwort auf eine Notiz) tragen am Ende des Betreffs eine Kennung in eckigen
  Klammern, etwa „[#a1B2c3D4e5-0f1e2d3c]“. Antwortet der Kunde, bleibt sie
  erhalten. Die Kennung ist geprüft: eine abgeschriebene oder veränderte
  Kennung und die Kennung einer anderen Organisation werden nicht erkannt.
- **Absender.** Der Absender gehört zu genau einem Kunden, und dieser Kunde hat
  genau einen offenen Auftrag oder genau einen, der auf Unterlagen wartet.

Nie abgelegt werden Mails ohne grüne Echtheitsprüfung, automatisch erzeugte
Mails (Abwesenheitsnotizen, Zustellberichte), Mails aus Rechnungs-, Gesprächs-
oder Ticketpostfächern und Mails aus persönlichen Postfächern des Mailclients.

Grün wird eine Mail erst, wenn am Eingangspostfach die „Kennung des eigenen
Prüfdienstes (authserv-id)“ eingetragen ist. Ohne diese Angabe bleibt jede Mail
bei „Prüfen“, und die automatische Ablage legt nichts ab.

## Einschalten

In der Verwaltung des Mail-Eingangs öffnet **Automatische Ablage** die
Einstellungen:

1. **Stufe**: „Aus“ (Vorgabe), „Probelauf“ oder „An“. Im Probelauf legt der
   Eingang nichts ab, das Protokoll zeigt aber, was er abgelegt hätte.
   Beobachten Sie zuerst im Probelauf.
2. **Schwelle**: 85 bis 100. Eine Kennung zählt 100, ein Absender mit genau
   einem offenen Auftrag 90, mit genau einem wartenden Auftrag 85.
3. Je **Postfach** können Sie eine andere Stufe wählen. „Aus“ für die
   Organisation schaltet alle Postfächer ab.

## Protokoll „Automatisch abgelegt“

Die Liste unter **Kommunikationsnotizen → Automatisch abgelegt** zeigt Zeit,
Kunde, Auftrag, Empfänger, Grund, Echtheit und Ton-Ampel. Offene Ablagen stehen
immer in der Liste, gesehene und zurückgenommene im Zeitraum der Kopfzeile.
Die zuständige Person des Auftrags, sonst die Kundenverantwortung, findet jede
Ablage im Arbeitsvorrat und markiert sie mit **Gesehen**.

## Zurücknehmen

**Zurücknehmen** stellt den Stand vor der Ablage her: Der Fall steht wieder
offen im Eingang, Notiz und Dokumente werden gelöscht, die Positionen sind
wieder offen. Wählen Sie dabei den richtigen Kunden, bucht WorkDiary die Mail
dort als Notiz; auf Wunsch merkt es sich den Absender für diesen Kunden. Das
Recht „Automatische Mail-Ablagen aller Personen sehen und zurücknehmen“
brauchen Sie dafür.

## Anhänge verteilen

An einer Mail im Eingang und an einer Kommunikationsnotiz öffnet **Anhänge
verteilen** einen Dialog: Je Anhang wählen Sie Kunde, Auftrag oder Position
einer Anforderungsliste und die Dokumentart, oder Sie lassen ihn liegen.
ZIP-Archive werden geöffnet, höchstens 100 Dateien und 50 MB je Archiv.
Archive im Archiv bleiben zu. Die Herkunft nennt die Mail und den Pfad im
Archiv. Anhänge, die die Echtheitsprüfung gesperrt hat, lassen sich erst nach
der Freigabe verteilen.
