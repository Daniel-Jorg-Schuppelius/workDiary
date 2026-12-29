---
title: "Integrationen verwalten"
topic: admin.integrations
version: 7
keywords:
    - Schnittstellen
    - Anbindungen
    - Plugins
    - Stempelterminal
    - Zeiterfassungsterminal
    - Kiosk-Modus
    - NFC-Ausweis
    - QR-Code Check-in
    - Terminal-PIN
    - SSO
    - Nextcloud
    - Stripe
    - E-Mail-Postfach
    - Rechnungsordner
    - Ältere Mails nachholen
    - freigegebenes Postfach
audience:
    - admin
    - buchhaltung
related:
    - admin.plugins
    - admin.lexoffice
---

Diese Hilfe gilt für alle Integrations-Verwaltungsseiten – etwa
CalDAV, WebDAV, Todoist, Zammad, Kimai/Clockify, E-Mail-Eingang,
Telefonie, Team-Messenger, Stempelterminals, Versand und SSO. Alle
Anbindungen folgen denselben Grundprinzipien.

**Stempelterminals, Kiosk und Check-in-Punkte:** Beim Registrieren eines
Terminals erscheinen zwei Adressen genau einmal: die Ingest-Adresse für
Hardware-Terminals und die Kiosk-Adresse, mit der ein Tablet im Browser zum
Terminal wird. Beide enthalten dasselbe Gerätetoken; wer es verliert, rotiert
das Token oder sperrt das Terminal. Ausweise, die am Tablet über dessen eigenen
NFC-Chip gelesen werden (Android-Chrome), müssen als Hex-Kennung ohne
Trennzeichen hinterlegt sein. Check-in-Punkte sind QR-Codes oder
NFC-Aufkleber an Standorten und Fahrzeugen: Die Druckansicht liefert den Code,
dieselbe Adresse lässt sich mit einer NFC-App auf einen Aufkleber schreiben.
Ein Code lässt sich abfotografieren – wer Anwesenheit am Ort belegen will,
hinterlegt einen Umkreis. Die Position wird dann nur geprüft, nicht
gespeichert.

Ausweise lassen sich durch eine **Terminal-PIN** ersetzen: Die Verwaltung setzt
sie je Person mit Personalnummer; gespeichert wird nur ein Hash, nach fünf
Fehlversuchen ist sie 15 Minuten gesperrt und lässt sich hier entsperren.

**Pro Organisation:** Integrationen werden je Organisation aktiviert
und konfiguriert. Aktivierung, Zugangsdaten, Gesundheitsstatus und
Fehlerhistorie gelten immer nur für die aktuelle Organisation – in
einer anderen Organisation kann dieselbe Anbindung einen ganz anderen
Zustand haben.

**Zugangsdaten:** Tokens, Passwörter und Gerätekennungen hinterlegen
Sie in der jeweiligen Plugin-Konfiguration. Sensible Werte werden
verschlüsselt gespeichert und erscheinen nach dem Speichern nicht
mehr im Klartext – weder in der Oberfläche noch im Audit-Protokoll.

**Healthcheck und Auto-Deaktivierung:** Jede Anbindung wird laufend
auf Verbindungsfehler überwacht. Häufen sich Fehler über die
konfigurierbare Schwelle hinaus, wird die Anbindung automatisch
deaktiviert, damit sie keine Folgefehler produziert. Automatisch
deaktivierte Integrationen bleiben in der Übersicht sichtbar und
sind entsprechend markiert – nach Behebung der Ursache (z. B.
abgelaufenes Token erneuert) können Sie sie wieder aktivieren.
Ein einzelnes fehlerhaftes Plugin reißt dabei nie die Anwendung mit:
Fehler werden isoliert aufgezeichnet.

**Eingehende Daten – Inbox-First:** Importe übernehmen nichts blind.
Eingehende Datensätze landen zuerst in der Integrations-Inbox, werden
gegen vorhandene Daten abgeglichen und erst nach eindeutigem Match
oder Ihrer manuellen Entscheidung übernommen. Unklare Fälle und
Konflikte bleiben als offene Inbox-Einträge liegen, bis Sie sie
auflösen oder verwerfen.

**Zeit-Importe und freigegebene Monate:** Ein Zeit-Import schreibt
nicht in einen freigegebenen Monat. Legt das Fremdsystem dort eine Zeit
neu an, ändert oder löscht es eine, bleibt der lokale Stand unverändert
und der Fall steht als Konflikt in der Inbox. Öffnen Sie den Monat
wieder, übernimmt der nächste Abgleich den Fremdstand und schließt den
Fall; andernfalls nehmen Sie ihn mit „Lokal behalten“ zur Kenntnis.

**Ausgehende Änderungen – Outbox:** Änderungen Richtung Fremdsystem
laufen über eine Outbox mit automatischer Wiederholung. Schlägt eine
Übertragung fehl, wird sie erneut versucht; erkannte Konflikte (z. B.
wenn das Fremdsystem zwischenzeitlich geändert wurde) wandern zur
Klärung zurück in die Inbox. So geht keine Änderung verloren und
nichts wird doppelt geschrieben.

Bleibt eine Übertragung auch nach den Wiederholungen ohne Erfolg, steht
sie als Fall in der Inbox. Mit „Erneut senden“ stoßen Sie sie dort neu an;
der Fall schließt sich, sobald das Fremdsystem bestätigt. Ist offen, ob
der Vorgang drüben angekommen ist (gesendet, keine Antwort), verlangt
WorkDiary vorher eine ausdrückliche Bestätigung: Prüfen Sie zuerst im
Fremdsystem, sonst entsteht der Vorgang dort doppelt. Anbindungen mit
eigener Prüfung am Fall, etwa orgaMAX, behalten ihre Aktionen.

Am Fall einer gescheiterten Übertragung gibt es kein „Remote übernehmen“
und kein „Lokal behalten“: Der Fall kennt keinen Fremdstand. Es bleiben
„Erneut senden“, „Verwerfen“ und die eigenen Aktionen der Anbindung.

Geht der Auftrag zur Zustellung verloren, etwa bei einem Absturz, meldet
WorkDiary die Übertragung nach 24 Stunden ebenfalls als Fall. Von selbst
wird sie dann nicht mehr gesendet. Steht nur die Warteschlange zurück, weil
der Server aus war, wartet WorkDiary und stellt später zu.

**Empfehlung:** Prüfen Sie nach dem Einrichten einer neuen Anbindung den
Healthcheck, beobachten Sie einige Tage die Inbox auf unerwartete
Konflikte und richten Sie erst dann automatisierte Abläufe darauf ein.

## E-Mail-Postfächer

Unter Verwaltung → E-Mail-Eingang verbinden Sie IMAP-Postfächer und
Microsoft-365-Postfächer.

- **Abruf nach Stand:** Abgerufen wird ab dem Tag unter „Abruf ab“, auch
  Mails, die schon jemand gelesen hat. Jede Mail wird einmal verarbeitet und
  danach als gelesen markiert bzw. in den Verarbeitet-Ordner verschoben, nie
  gelöscht.
- **Ordner:** Bei Microsoft 365 wählen Sie den Ordner aus der Liste des
  Postfachs; nach einer geänderten Postfachadresse lädt sie neu, der
  Posteingang heißt dort INBOX. Bei IMAP erscheint die Liste nach dem ersten
  Speichern, bis dahin trennen Sie Unterordner mit „/“, etwa INBOX/Rechnungen.
  Fehlt ein Ordner, steht die Meldung am Postfach.
- **Ein Postfach, mehrere Ordner:** Dasselbe Postfach darf mehrfach
  eingetragen sein, jeder Eintrag mit eigenem Ordner und eigenem Zweck – etwa
  info@ einmal für den Posteingang und einmal für den Rechnungsordner.
  Derselbe Ordner ist je Postfach nur einmal erlaubt.
- **Ältere Mails nachholen:** stellt den Startpunkt zurück; die nächsten
  Abrufe arbeiten die Mails in Stapeln ab, nur im Ordner dieses Eintrags.
  Schon übernommene Mails und Dateien werden nicht doppelt angelegt.
- **Microsoft 365:** Ohne Postfachadresse gilt das Postfach des verbundenen
  Kontos. Für ein freigegebenes Postfach tragen Sie dessen Adresse ein; das
  verbundene Konto braucht Vollzugriff darauf. Die nötigen Rechte fordert die
  Anmeldung im Microsoft-365-Plugin an – fehlt eines, verbinden Sie den
  Mail-Versand dort neu. Freigegebene Postfächer kommen über den regelmäßigen
  Abruf, ohne Sofort-Benachrichtigung.
- **Rechnungen:** Mit dem Schalter „Rechnungspostfach“ wird jede PDF-, XML-
  oder Bilddatei einer Mail ein Eingang im Rechnungseingang. Rechnungen aus
  anderen Postfächern übernimmt „Als Eingangsrechnung übernehmen“ in der
  Zuordnungs-Inbox.
- **Echtheitsprüfung:** Tragen Sie unter „Kennung des eigenen Prüfdienstes
  (authserv-id)“ den Namen ein, mit dem Ihr Eingangsserver seine Zeile
  „Authentication-Results“ beginnt. Nur diese Zeile zählt; Prüfzeilen, die
  ein Absender selbst mitschickt, werden übergangen. Ohne Angabe gilt keine
  Mail als bestätigt und keine Bankverbindung wird mit der Zeit bekannt. Für
  Microsoft 365, dessen Prüfzeile keine Kennung trägt, schalten Sie „Oberste
  Prüfzeile ohne Kennung annehmen“ ein. Den Schalter gibt es nur dort: Bei
  IMAP stünde sonst die Zeile eines Absenders oben, wenn Ihr Server keine
  eigene schreibt.
- **Ton-Ampel:** Der Knopf „Ton-Ampel“ schaltet die Einschätzung neuer
  Mails ein (Vorgabe aus). Jede Mail erhält grün, gelb oder rot mit einem
  Satz Begründung – für die einzelne Mail, nie für den Kunden. Eingeschätzt
  wird mit der KI-Fähigkeit „Mail-Eingang: Ton-Ampel“ über die KI-Weiche, mit
  einem Aufruf je Mail. Ohne passende Verbindung, bei einem Ausfall oder
  ausgeschöpftem Zeitbudget entscheiden Stichwörter wie „Kündigung“ oder
  „Anwalt“; ohne Treffer bleibt die Mail ohne Ampel. Rot meldet die
  Benachrichtigung „Eingegangene Mail mit roter Ton-Ampel“ sofort an die
  Rollen der Benachrichtigungsregel (Vorgabe Admin und Buchhaltung, die den Eingang öffnen dürfen), ohne
  Absender und Betreff. Gelbe Mails stehen in der Tageskurzfassung aller, die die Zuordnungs-Inbox
  sehen. Der
  Mailtext wird dafür nicht gespeichert, automatische Antworten und Mails mit
  roter Echtheit erhalten keine Ampel.

## Welche Anbindungen es gibt

Die Auswahl wächst; die folgende Aufstellung nennt die verfügbaren
Anbindungen nach Zweck, damit Sie nicht raten müssen, wo etwas hingehört:

- **Buchhaltung und Faktura:** lexoffice, orgaMAX, sevDesk, easybill,
  BuchhaltungsButler, InvoicePlane, Invoice Ninja, Akaunting, Firefly III sowie der
  Peppol-Zugangspunkt für den
  Versand elektronischer Rechnungen.
- **DATEV-Online:** Buchungsstapel per EXTF-Import und Belegbilder direkt
  an DATEV Unternehmen online; die Anmeldung erfolgt mit DATEV.
- **Online-Zahlung:** Stripe, Mollie und SumUp für den Zahlungslink auf
  Rechnung, Mail und im Kundenportal; welcher Anbieter gilt, legen Sie in
  den Organisationseinstellungen fest.
- **Telefonie und Nachrichten:** sipgate und FRITZ!Box für ein- und
  ausgehende Anrufe, die Telefonauskunft für Namen zu unbekannten
  Rufnummern (als Vorschlag, über einen selbst gewählten Auskunftsdienst),
  seven.io für SMS an kritische Empfänger.
- **Versand:** DHL, FedEx und UPS für Etiketten und Sendungsverfolgung.
- **Dateien und Sicherungen:** Nextcloud, WebDAV, Dropbox, Google Drive,
  SharePoint und S3 als Ablage- oder Sicherungsziel, Paperless-ngx als Belegquelle,
  Seafile als Belegquelle und Sicherungsziel.
- **Kalender, Kontakte und Post:** Microsoft Graph, Google Kalender, CalDAV,
  CardDAV sowie Calendly für gebuchte Termine.
- **Projekte und Zeiten:** Todoist, Jira, Asana, OpenProject, GitHub, GitLab,
  Gitea/Forgejo, Redmine, Vikunja, Kanboard, Plane, Taiga, Leantime, Toggl,
  Clockify, Kimai, SendHelp, Zammad, FreeScout, GLPI.
- **Handel und Warenwirtschaft:** JTL-Wawi, Billbee, Etsy, WooCommerce, Shopware, PrestaShop.

Eine Anbindung, die hier fehlt, gibt es nicht — fragen Sie im Zweifel nach, statt
Zugangsdaten an einer Stelle zu hinterlegen, die dafür nicht gedacht ist.

**Serientermine aus Kalendern:** Wiederkehrende Termine aus CalDAV, Google
Calendar oder Microsoft 365 erscheinen in der Inbox als Einzeltermine im
Importfenster, verschobene und abgesagte Termine richtig. Eine Serie lässt
sich als Gruppe auf einmal als Termine anlegen oder verwerfen.

## GitHub und GitLab: Erledigung und Zeit zurückschreiben

Aufgaben aus GitHub- und GitLab-Issues bleiben quellsystem-geführt. Zwei
Rückwege schalten Sie in der Plugin-Karte einzeln ein:

- **Erledigung zurückschreiben** (GitHub und GitLab): Wird die Aufgabe in
  WorkDiary erledigt, schließt WorkDiary das Issue mit einer Notiz; beim
  Wiedereröffnen öffnet es das Issue wieder.
- **Gebuchte Zeit zurückschreiben** (nur GitLab): Jede Zeit, die Sie zu einer
  verknüpften Aufgabe erfassen, bucht WorkDiary einmal als Zeitaufwand auf das
  Issue. Ein laufender Timer wird mit seiner Dauer beim Stoppen gebucht.
  Ändern oder löschen Sie den Zeiteintrag danach, ändert WorkDiary die Buchung
  in GitLab nicht: GitLab meldet keine Kennung der einzelnen Buchung zurück.
  Korrigieren Sie den Zeitaufwand dann in GitLab im Zeiterfassungsbericht des
  Issues. Der Token braucht den Scope `api`.

GitHub kennt keine Zeiterfassung an Issues, deshalb gibt es dort nur den
Rückweg für die Erledigung.
