---
title: "Auftrag bearbeiten"
topic: diary-entries.edit
version: 6
keywords:
    - Auftrag ändern
    - Auftragsdetails
    - Fallakte
    - Auftragsstatus ändern
    - Auftrag abschließen
    - Auftrag erledigen
    - Anhang hochladen
    - Kommentar hinzufügen
    - Pflichtklassifikation
    - Dateigröße Anhang
    - Status erledigt
    - Unterlagen anfordern
    - Wartet auf Kunde
    - Freundlich erinnern
    - Auftrag parken
    - Wiedervorlage
    - Startklar
audience: []
related:
    - diary-entries.create
    - protocols.create
---

Tippen Sie auf den Auftragstitel in der Auftragsbuch-Liste, um die Detailansicht
(Fallakte) zu öffnen. Direkt-Bearbeitung erfolgt über die einzelnen
Sektionen (Kommentare, Anhänge, Zeiten, Protokolle).

Beachten Sie:

- Pflichtklassifikationen müssen vor dem Statuswechsel auf **Erledigt**
  ausgefüllt sein.
- Kommunikationsnotizen werden chronologisch unterhalb des Auftrags
  geführt und bleiben für die gesamte Lebensdauer sichtbar.
- Anhänge dürfen bis zu **25 MB** groß sein; größere Dateien müssen über
  externes Storage referenziert werden.
- Die **Geplante Dauer (HH:MM)** ändern Sie im Bearbeitungsdialog im Abschnitt
  **Zeitraum**. Leeren Sie das Feld, gilt wieder die Servicedauer eines disponierten Auftrags, sonst die Länge des Zeitfensters
  bzw. die Dauer des Termins.

**Lebenszyklus:** Eine angenommene Aufgabe geben Sie über **Annahme zurückgeben**
mit Begründung zurück; der Auftrag steht dann wieder auf „Geplant“. **Pausieren**
und **Stornieren** beenden laufende Stoppuhren auf dem Auftrag und buchen die
Zeit. **Abschließen** setzt voraus, dass keine Stoppuhr mehr läuft – die Meldung
nennt, wer noch aktiv ist. Ein Storno archiviert offene Protokolle und bricht
laufende Prozedurläufe ab; unterschriebene Protokolle bleiben. Bei der Abnahme
wird die Person festgehalten, die beim Kunden unterschrieben hat; trägt das
Protokoll keine Kundenunterschrift, fragt der Dialog nach dem Namen.

**Berechnet:** Stellen Sie eine Rechnung aus, die Zeiten eines abgenommenen
Auftrags abrechnet, oder übergeben Sie diese Zeiten an Ihr Buchhaltungsprogramm,
wechselt der Auftrag von selbst auf „Berechnet“ und nennt den Beleg. Wird der
Beleg storniert, steht der Auftrag wieder auf „Abgenommen“. Gibt es den Beleg
schon vor der Abnahme, stellt die Abnahme den Auftrag gleich auf „Berechnet“. Die
Eingabe von Hand bleibt möglich.

**Material:** Ebenso berechnet eine Materialrechnung oder die Übergabe von
Material den Auftrag, wenn das Material auf einem Stundenzettel mit Zeiten dieses
Auftrags steht.

**Verlauf filtern:** Über dem Verlauf wählen Sie Zeitraum, einen oder mehrere
Typen, eine Person und „Nur kundenrelevant“.

## Unterlagen und Startklar

Im Abschnitt **Unterlagen und Wiedervorlage** führen Sie die Liste der Unterlagen, die Sie für den
Auftrag vom Kunden erwarten. **Aus Datenblatt** übernimmt die Unterlagen, die für
diesen Kunden und diese Leistung hinterlegt sind (sonst die Vorlagen der
Organisation); **Vorjahr übernehmen** kopiert die Liste des letzten Auftrags
gleicher Art. Jede Position steht auf „erwartet“, „angefordert“, „eingegangen“
oder „entfällt“; beim Eingang halten Sie Datum und auf Wunsch das Dokument fest.

Die Ampel **Startklar** zeigt Grün, wenn alles da ist, Gelb, wenn noch etwas
fehlt, und Rot, wenn eine als wichtig markierte Unterlage fehlt. Ohne Liste gibt
es keine Ampel. Die Ampel sperrt nichts: Beginnen können Sie immer. Im
Auftragsbuch stehen startklare Aufträge oben, der Filter **Startklar** grenzt
ein. Das **Datenblatt Unterlagen** je Kunde öffnen Sie im Kunden-Cockpit oder in der
Liste **Wartet auf Kunde** (Recht „Datenblatt der erwarteten Unterlagen pflegen“).

## Unterlagen anfordern und erinnern

**Unterlagen anfordern** öffnet eine Mail an den Kunden mit dem Textbaustein und
der Liste der fehlenden Positionen. Nach dem Versand stehen die Positionen auf
„angefordert“, und der Auftrag erscheint in der Liste **Wartet auf Kunde**. Den
Status des Auftrags ändert das nur, wenn Sie „Auftrag auf ‚Wartet auf Kunde‘
setzen“ wählen.

Die Liste **Wartet auf Kunde** zeigt je Auftrag, was fehlt, seit wie vielen Tagen
gewartet wird und wann zuletzt erinnert wurde, die ältesten zuerst. Antwortet der
Kunde (Mail, Upload im Portal, Rückfrage), steht an der Zeile **Antwort da –
ansehen**; die Zeile bleibt, bis die Unterlagen eingegangen sind oder Sie das
Warten beenden. **Freundlich erinnern** sendet eine Mail ohne Frist, auf Wunsch
für alle wartenden Aufträge eines Kunden zusammen; am Auftrag bleibt je Auftrag
ein Nachweis. Nach wie vielen Tagen der Arbeitsvorrat eine Erinnerung vorschlägt,
stellen Sie in der Liste ein (Vorgabe 14 Tage). Erinnert wird nur, wenn Sie es
auslösen.

## Auftrag parken

**Parken** legt einen offenen Auftrag mit Grund und Notiz bis zu einem Tag oder
bis zum Eingang einer bestimmten Unterlage beiseite. Bis dahin fehlt er im
Auftragsbuch und im Arbeitsvorrat; **Geparkte zeigen** blendet ihn ein. Am
gewählten Tag (ab Mitternacht Ihrer Zeitzone) oder beim Eingang kommt er als
**Wiedervorlage fällig** zurück, und die zuständige Person wird benachrichtigt.
**Parken beenden** holt ihn jederzeit zurück. Der Status bleibt beim Parken
unverändert.

## Zur Freigabe vorlegen

Im Abschnitt **Kundenfreigaben** legen Sie dem Kunden ein Dokument des Auftrags
zur Freigabe vor, etwa die fertige Steuererklärung. **Zur Freigabe vorlegen**
öffnet einen Dialog mit **Dokument**, **Hinweis an den Kunden** und **Weg**.
Vorgelegt wird die aktuelle Fassung mit ihrer Prüfsumme (SHA-256); vertrauliche
Dokumente und Personalakten lassen sich nicht vorlegen. Eine neue Vorlage
desselben Dokuments ersetzt die offene Vorlage und braucht eine neue Freigabe.

- **Kundenportal**: Der Kunde sieht die Vorlage unter **Freigaben**, öffnet die
  Fassung und gibt frei oder stellt eine Frage. Vor der Freigabe prüft workDiary
  die Prüfsumme erneut. Eine Frage erscheint als Rückfrage am Auftrag.
- **E-Mail**: Die Fassung geht als Anhang mit der Auftragskennung im Betreff an
  den Kunden. Antwortet er, steht die Antwort am Abschnitt; enthält sie Wörter
  wie „Freigabe“, steht dort **Sieht nach Freigabe aus**. Freigegeben ist erst,
  wenn Sie **Als Freigabe erfassen** wählen.

Nach der Freigabe stehen Person und Zeitpunkt am Auftrag und im Verlauf des
Dokuments, und die Vorlegende wird benachrichtigt. Ist an der Eintragsart ein
Status nach Kundenfreigabe eingestellt, geht der Auftrag über den erlaubten
Statusweg dorthin; ist der Schritt nicht erlaubt, bleibt er, und der Verlauf
nennt den Grund. **Zurückziehen** beendet eine offene Vorlage.
