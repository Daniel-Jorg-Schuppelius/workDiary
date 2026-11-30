---
title: "Vertragsverwaltung"
topic: contracts.overview
version: 3
keywords:
    - Vertragsmanagement
    - Verträge
    - Kündigungsfrist
    - Vertragslaufzeit
    - Vertragsverlängerung
    - automatische Verlängerung
    - Wartungsvertrag
    - Mietvertrag
    - Rahmenvertrag
    - Fristenerinnerung
    - Indexierung
    - Kündigungstermin
audience: []
modules:
    - module.contracts
related:
    - asset-finance.overview
    - documents.manage
---

Das Modul führt allgemeine Verträge (Miete, Wartung, Software, Rahmenverträge) mit Laufzeit, Kündigungsfrist, Verlängerungs- und Indexierungslogik als eigene Akte.

**Fristen im Blick:** Kündigungs- und Verlängerungstermine erzeugen Erinnerungen über die Benachrichtigungsregeln (mehrstufige Eskalation, optional Kalender-Kanal). So läuft kein Vertrag unbemerkt in die Verlängerung.

**Obligationen:** Wiederkehrende Pflichten (Zahlungen, Prüfungen, Meldungen) werden je Vertrag geführt und erscheinen im Kalender (Menü „Kalender“), zusammen mit Vertragsende, Verlängerung und Indexprüfung.

**Erledigen oder Serie beenden:** „Erledigt“ hakt eine Pflicht ab; bei einer wiederkehrenden Pflicht entsteht dabei sofort die nächste Fälligkeit. Soll eine wiederkehrende Pflicht künftig entfallen, wählen Sie **Serie beenden**: Die Pflicht wird ohne Folgepflicht geschlossen und erscheint nicht mehr im Kalender.

**Pflicht ändern oder löschen:** Über den Stift an einer offenen Pflicht ändern Sie Titel, Fälligkeit, Vorwarnzeit, Wiederholung, Verantwortliche und Notiz; die Art bleibt. Verschieben Sie Fälligkeit oder Vorwarnzeit, nachdem schon erinnert wurde, erinnert workDiary für den neuen Termin erneut; die bisherigen Erinnerungen bleiben im Nachweis, das Verschieben steht im Verlauf des Vertrags. Eine versäumte Pflicht gilt mit einer Fälligkeit ab heute wieder als offen (Nachfrist). Löschen lässt sich eine offene Pflicht nur, solange nichts an ihr hängt: keine versandte Erinnerung, kein Merker für die nächste Periode und kein erledigter Vorgänger derselben Serie. Sonst schließen Sie die Pflicht im selben Dialog ohne Erledigung. Abo-Termine aus dem Reselling führt das Abo; sie lassen sich hier nicht ändern.

**Altpflichten „Beratungsbesuch alle drei Monate“:** Weist der Arbeitsvorrat auf solche Pflichten aus der früheren Pflegevertrags-Vorlage hin, führt der Hinweis auf die gefilterte Vertragsliste. **Altpflichten schließen** schließt dort alle betroffenen Pflichten in einem Schritt und ohne Folgepflicht – auch an beendeten Verträgen; die Frist rechnet seitdem der Regelsatz ambulante Pflege der Kundenfristen.

**Verknüpfung:** Leasing-/Finanzierungsverträge aus der Asset-Verwaltung können einem Vertrag zugeordnet werden; Dokumente hängen wie überall als Anhänge an der Akte.

**Notiz zur Obligation:** Zu jeder Vertragsobligation (Frist, Pflicht) können Sie eine Notiz hinterlegen, etwa was zu tun ist oder wer zu informieren ist.
