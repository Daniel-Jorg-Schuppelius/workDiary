---
title: "E-Mail im Postfach"
topic: communication.mail
version: 6
keywords:
    - E-Mail
    - Postfach
    - gemeinsames Postfach
    - IMAP
    - Microsoft 365
    - Posteingang
    - Entwurf
    - Antworten
    - Zuständigkeit
    - Archiv
    - Arbeitsplatz
    - Senden
    - Postausgang
    - Zuordnen
    - Diagnose
    - Kategorien
    - Suchordner
    - Adressbuch
    - Wiedervorlage
    - Einladung
    - Regeln
    - Abwesenheit
    - Vertretung
    - Vorlagen
    - Umstieg
audience: []
modules:
    - module.mailclient
related:
    - communication.chat
    - communication.notes
---

Unter „E-Mail“ lesen und bearbeiten Sie Ihre Postfächer direkt in
WorkDiary. Ein persönliches Konto sehen nur Sie. Ein gemeinsames Postfach
sehen nur die Personen, die als Mitglied eingetragen sind; auch
Administratoren erhalten ohne Mitgliedschaft keinen Einblick. Ihr
Mailserver bleibt für Empfang und Zustellung zuständig; WorkDiary hält nur
einen begrenzten Zwischenstand.

## Konto verbinden

Ein Konto verbinden Sie über Microsoft 365 oder über IMAP und SMTP. Bei
Microsoft 365 melden Sie sich beim Anbieter an; ändern Sie später die
Adresse eines gemeinsamen Postfachs, ist eine neue Anmeldung nötig. Bei
IMAP prüft WorkDiary den Mailserver, bevor es eine Verbindung aufbaut. Es
verbindet nur verschlüsselt und prüft das Zertifikat immer. Interne Server
im eigenen Netz setzen eine Freigabe durch die Administration voraus.

WorkDiary gleicht die Mails im Hintergrund ab, beginnend mit dem
Zeitraum, den Sie beim Verbinden wählen. Die Suche durchsucht nur die
bereits abgeglichenen Mails; die Seite zeigt, seit wann abgeglichen wird
und wann der letzte Abruf war. Ungelesene Mails erscheinen unabhängig vom
gewählten Zeitraum.

## Lesen und Anhänge

Den Text einer Mail lädt WorkDiary beim ersten Öffnen. Gestaltete Mails
erscheinen in einem abgeschotteten Bereich: Externe Bilder, Skripte und
Formulare bleiben gesperrt. Mit „Nur Text“ sehen Sie die reine
Textfassung. Anhänge laden Sie bei Bedarf herunter; ein Dateiname, der
einen anderen Typ vortäuscht, wird als Warnung angezeigt. Zusammengehörige
Mails erkennt WorkDiary an den Antwortbezügen, nicht am Betreff.

Wenn Sie eine Mail öffnen, gilt sie als gelesen, auch beim Anbieter. In
einem gemeinsamen Postfach ist dieser Stand für alle Mitglieder gleich.

## Ordnen

Markieren, Verschieben, Archivieren und „In den Papierkorb“ wirken
direkt im Postfach beim Anbieter. Sie können einzelne Mails oder eine
Auswahl aus der Liste bearbeiten. Lehnt der Anbieter eine Änderung ab,
bleibt die Anzeige unverändert, und Sie erhalten einen Hinweis.
Endgültig gelöscht wird in WorkDiary nichts.

## Verfassen und Entwürfe

Neue Mails, Antworten und Weiterleitungen schreiben Sie in einem Dialog.
Der Entwurf wird beim Schreiben gespeichert, sodass Sie ihn nach dem
Neuladen fortsetzen können; offene Entwürfe zeigt die Postfachseite.
Entwürfe sehen nur Sie, auch im gemeinsamen Postfach. Arbeiten Sie in
zwei Fenstern am selben Entwurf, warnt WorkDiary, statt still zu
überschreiben. Ihre Signatur und die Fußzeile der Organisation werden
beim Versand angehängt.

## Senden und Postausgang

Mit „Senden“ speichert WorkDiary den Entwurf und übergibt die Mail Ihrem
Mailserver. Ein doppelter Klick sendet nicht zweimal. Senden können Sie
nur aus Postfächern, für die Sie das Recht Senden haben; WorkDiary prüft
das unmittelbar vor der Übergabe noch einmal. Bei Microsoft 365 legt der
Anbieter die gesendete Mail selbst unter „Gesendet“ ab, bei IMAP
übernimmt das WorkDiary.

Den „Postausgang“ öffnen Sie über das Menü der Postfachseite. Er zeigt
Ihre Mails, die noch unterwegs sind oder Ihre Entscheidung brauchen.
Lässt sich nicht sicher sagen, ob eine Mail hinausging, etwa nach einer
Zeitüberschreitung, sendet WorkDiary sie nicht von selbst erneut. Taucht
sie unter „Gesendet“ auf, gilt sie als gesendet. Sonst wählen Sie „Als
gesendet bestätigen“, „Erneut senden“ oder „Als erledigt markieren“.
Scheitert nur die Ablage unter „Gesendet“, wiederholen Sie nur diese; die
Mail wird dabei nicht noch einmal verschickt.

## Gemeinsame Postfächer

Wer ein gemeinsames Postfach verwaltet, trägt Mitglieder ein und vergibt
die Rechte Lesen, Bearbeiten, Senden und Verwalten getrennt. Je Mail
lässt sich festhalten, wer zuständig ist und ob sie erledigt ist; das ist
unabhängig von gelesen und ungelesen. Zugewiesene offene Mails erscheinen
im Arbeitsvorrat.

Bevor Sie antworten, prüft WorkDiary, ob sich seit dem Öffnen etwas
geändert hat, etwa eine Antwort einer Kollegin oder eine neue
Zuständigkeit. Sie bestätigen den Hinweis ausdrücklich, bevor Sie
senden.

## In die Akte übernehmen

Mit „Zuordnen“ legen Sie eine Mail als Kommunikationsnotiz an einem
Auftrag, einem Projekt oder einem Kunden ab. WorkDiary schlägt passende
Ziele aus dem Absender und aus Nummern im Text vor. Anhänge übernehmen
Sie wahlweise an die Notiz oder in die Dokumente. Dieselbe Mail liegt an
einem Ziel nur einmal, auch wenn sie schon über den Mail-Eingang gebucht
wurde. Wer die Notiz sieht, sieht den übernommenen Text, nicht Ihr
Postfach.

## Trennen, Löschen und Diagnose

„Trennen“ beendet Abruf und Versand und löscht Passwort und Anmeldung;
noch wartende Mails werden nicht mehr gesendet. Der Zwischenstand bleibt
zunächst erhalten und wird nach 30 Tagen entfernt. Ein getrenntes Konto
können Sie neu verbinden oder „Endgültig löschen“; in Akten übernommene
Mails bleiben dabei erhalten. Wechseln Sie den Server oder den Benutzer
eines Kontos, beginnt der Abgleich neu; bei einem anderen Server geben
Sie das Passwort erneut ein.

Wer ein Postfach verwaltet, sieht unter „Diagnose“ seinen Zustand: den
letzten und den nächsten Abruf und die letzten Fehler. Verlässt jemand
die Organisation, werden persönliche Konten getrennt; ein gemeinsames
Postfach, das nur diese Person verwaltet hat, wird übergeben oder ruht,
bis jemand es übernimmt.

## Kategorien, Favoriten und Suchordner

Mails ordnen Sie mit Kategorien je Postfach. Bei Microsoft 365 erscheinen
die Kategorien auch in Outlook und umgekehrt. Die Postfachliste zeigt auf
Wunsch alle Postfächer und Ordner zugleich und filtert nach Kategorie.
Eine Suche speichern Sie als Suchordner, einen Ordner als Favorit; beides
sehen nur Sie. Die globale Suche findet Mails über Betreff und Absender,
aber nur in Postfächern, deren Mitglied Sie sind.

## Aufgaben und Wiedervorlagen

Aus einer Mail legen Sie eine Aufgabe oder eine private Wiedervorlage an.
Betreff und Text übernimmt WorkDiary nur, wenn Sie es ankreuzen. Die Mail
bleibt verknüpft, solange die Aufgabe oder Wiedervorlage offen ist; so
finden Sie von dort zurück zur Mail. Eine private Wiedervorlage sehen nur
Sie.

## Adressbuch und Empfänger

Beim Schreiben schlägt WorkDiary Empfänger aus Ihrem Adressbuch, dem
gemeinsamen Adressbuch und, mit dem jeweiligen Recht, aus Kunden,
Lieferanten und externen Beteiligten vor. Persönliche Kontakte sieht nur,
wer sie angelegt hat, auch die Administration nicht. Mit „Für alle
freigeben“ wechselt ein Kontakt ins gemeinsame Adressbuch; gibt es die
Person dort schon, entscheiden Sie, ob Sie ergänzen oder einen eigenen
Eintrag anlegen. Kontakte importieren Sie aus vCard oder einer CSV-Datei
aus Outlook oder Google; vor dem Speichern sehen Sie eine Vorschau.

Verlangt jemand nach Art. 15 DSGVO Auskunft über seine Daten, stehen
Einträge mit seiner E-Mail-Adresse auch aus persönlichen Adressbüchern in
der Auskunft. Sie erhalten dann eine Benachrichtigung ohne Inhalt.

## Arbeitsplatz

Die Leiste über dem Postfach verbindet E-Mail, Heute, Kalender,
Kontakte, Arbeitsvorrat und Notizen. Aus einer Mail heraus legen Sie
über „Termin, Aufgabe, Notiz …“ einen Termin, eine Aufgabe, eine
Wiedervorlage oder eine Notiz an oder übernehmen den Absender ins
Adressbuch; der Weg zurück zur Mail bleibt erhalten. Mailtext geht nur
mit, wenn Sie es ausdrücklich wählen.

## Einladungen und Besprechungen

Eine Einladung erscheint als Karte „Einladung“ über dem Mailtext, bei
IMAP aus dem Kalenderanhang, bei Microsoft 365 aus der
Besprechungsanfrage. Die Karte zeigt Pflicht- und optionale Teilnehmende,
Räume mit ihrer Belegung, Ihre Überschneidungen und, mit einer
Microsoft-365-Kalenderverbindung, Frei/Gebucht Ihrer Kolleginnen und
Kollegen. Online-Besprechungen sind nach Anbieter gekennzeichnet.

„Zusagen“, „Vorläufig“ und „Absagen“ öffnen einen Dialog. Er zeigt, was
im Kalender geschieht, und Sie wählen das Postfach für die Antwort. Die
Antwort geht als Kalenderantwort an den Organisator; senden Sie keine,
erfährt er nichts. Der Termin entsteht als privater Termin in Ihrem
Kalender, Serien mit ihren Ausnahmen, mit Erinnerungen wie bei eigenen
Terminen. Eine neuere Fassung des Organisators übernehmen Sie mit einer
erneuten Antwort; ältere Fassungen ändern nichts. „Absage übernehmen“
markiert den Termin oder einen einzelnen Serientermin als abgesagt.
Kann der Kalender nicht alle Termine einer Einladung übernehmen, nennt
die Karte sie; tragen Sie sie dann selbst ein.

Den Termin ändern nur Mails des Organisators, dessen Einladung Sie
beantwortet haben. Kommt eine Änderung von einem anderen Absender,
erscheint ein Warnhinweis. Führt ein anderes System Ihren Kalender oder
fehlt Ihnen das Recht auf eigene Termine, geht nur die Antwort hinaus.

## Formatierter Text und Vorlagen

Im Dialog zum Schreiben formatieren Sie fett, kursiv und unterstrichen,
setzen Listen und Links. Links sind nur mit „https:“ oder „mailto:“
möglich. Eingefügter Inhalt wird bereinigt, und den reinen Textteil der
Mail erzeugt WorkDiary selbst.

Vorlagen setzen Sie beim Schreiben ein. Persönliche Vorlagen sehen nur
Sie; gemeinsame Vorlagen pflegt, wer das Abrechnungsrecht hat. Anhänge
einer Vorlage werden in den Entwurf kopiert. Platzhalter werden für den
ersten Empfänger gefüllt, wenn er ein Kunde ist, den Sie sehen dürfen.

Priorität und Lesebestätigung wählen Sie je Mail. Ob eine Bestätigung
kommt, entscheidet die Empfängerseite. Fordert jemand von Ihnen eine
Lesebestätigung an, beantwortet WorkDiary sie nie von selbst.

## Später senden und Rückgängig

Mit „Später senden“ wählen Sie eine Sendezeit in Ihrer Ortszeit,
höchstens ein Jahr im Voraus. Bis dahin steht die Mail im Postausgang,
und der Entwurf ist gesperrt; im Postausgang brechen Sie den Versand ab.
Ist eine geplante Mail mehr als 24 Stunden überfällig, etwa nach einer
Störung, sendet WorkDiary sie nicht mehr von selbst; der Postausgang
zeigt sie zur Entscheidung. Verlieren Sie das Recht Senden, gehen auch
Ihre geplanten Mails nicht hinaus.

Nach „Senden“ haben Sie 10 Sekunden Zeit für „Rückgängig“. Danach ist
die Mail beim Mailserver, und einen Rückruf gibt es nicht.

## Regeln und Schnellaktionen

Regeln richten Sie über das Menü der Postfachseite unter „Regeln und
Schnellaktionen“ ein.
Eine Regel wirkt nach jedem Abgleich von selbst auf neue Mails im
Posteingang, ab dem Speichern. Eine Schnellaktion ist persönlich und
läuft erst, wenn Sie sie an einer Mail anklicken.

Bedingungen prüfen Absender, Empfänger, Betreff und ob ein Anhang
vorhanden ist; es müssen alle oder mindestens eine zutreffen. Als
Wirkung legt eine Regel die Mail in die Akte eines Kunden oder Projekts,
legt eine Aufgabe an, leitet weiter, setzt eine Kategorie, weist im
gemeinsamen Postfach zu, markiert, verschiebt oder archiviert sie.
Weiterleiten setzt das Recht Senden voraus. „Danach keine weitere Regel“
beendet die Kette, ebenso eine Regel, die die Mail verschiebt.

Der Probelauf zeigt die Treffer unter den letzten 200 Mails im
Posteingang, ohne etwas zu ändern. Jede Regel zeigt, ob sie in WorkDiary
oder beim Anbieter läuft; Regeln beim Anbieter können Sie hier nur
lesen, für IMAP stehen sie nicht zur Verfügung. Eine Mail landet je Akte
nur einmal, gleich ob über Regel oder Schnellaktion. An die eigene
Adresse wird nie weitergeleitet, und Ihre eigenen gesendeten Mails
überspringt eine Regel. Eine Regel läuft mit Ihren Rechten; fehlt der
Zugriff, ruht sie, und Fehler stehen in der Spalte „Ausführungen“.

## Abwesenheit

Die automatische Abwesenheitsnotiz stellen Sie für ein persönliches
Microsoft-365-Postfach unter „Abwesenheit“ im Menü der Postfachseite
ein. Beim ersten Einschalten fragt Microsoft einmal Ihre Zustimmung für
die Postfacheinstellungen ab. Aus WorkDiary gilt eine Abwesenheit immer
mit Beginn und Ende; angezeigt wird der tatsächliche Stand beim
Anbieter. Hat jemand die Notiz zwischenzeitlich in Outlook geändert,
erhalten Sie einen Hinweis, statt sie still zu überschreiben. Auch eine
aktive Urlaubsautomatik wird angezeigt.

Auf der Seite der Kategorien übernehmen Sie bei Microsoft 365 die Farben
Ihrer Outlook-Kategorien.

## Vertretung

Unter „Vertretungen“ im Menü der Postfachseite geben Sie eine Vertretung
für ein gemeinsames Postfach oder Ihren Kalender. Im Postfach erhält die
Vertretung höchstens die Rechte Lesen, Bearbeiten und Senden, nie
Verwalten; im Kalender wählen Sie den Umfang. Eine Frist ist Pflicht,
höchstens 366 Tage, und die Vertretung gilt bis zum Ende des gewählten
Tages. „Beenden“ wirkt sofort für beide Seiten. Eine Vertretung im
Personalbereich gibt keine Rechte an Mail oder Kalender.

## Umstieg und Export

Unter „Umstieg und Export“ im Menü der Postfachseite übernehmen Sie Daten aus
Ihrem bisherigen Programm: Mails (.eml, .msg, .mbox oder ZIP), Kontakte
(vCard oder CSV), Kalender (ICS), Aufgaben (CSV aus Outlook oder ICS) und
Notizen (TXT oder ZIP). Zuerst zeigt eine Vorschau alle Einträge; Sie wählen
ab, was nicht mit soll, speichern die Auswahl und starten die Übernahme.
Bereits vorhandene Einträge werden übersprungen: Mails über ihre Kennung,
Termine und Aufgaben aus ICS über ihre UID, Kontakte über E-Mail oder Name.

Mails gehen direkt in den gewählten Ordner beim Anbieter. Microsoft 365
bietet dafür keinen Weg; dort übernehmen Sie Mails über IMAP oder in
Outlook. Bricht die Verbindung ab, hält der Lauf an, und „Fortsetzen“
macht an derselben Stelle weiter. Gescheiterte Einträge stehen mit Grund
in der Liste; „Fehlgeschlagene erneut versuchen“ wiederholt nur diese.

Eine .mbox-Datei enthält einen ganzen Ordner, etwa aus Thunderbird oder
einem Google-Export; jede Mail darin wird ein eigener Eintrag. Thunderbird
legt Ordner als Dateien ohne Endung im Profilordner ab (etwa „Inbox“):
Kopieren Sie die Datei und hängen Sie „.mbox“ an. Eine zu große oder
beschädigte Mail steht mit Grund in der Vorschau, die übrigen werden
trotzdem übernommen. PST-Dateien liest WorkDiary nicht; speichern Sie die
Mails vorher in Outlook als .msg oder .eml.

Aufgaben werden private Wiedervorlagen. Aus einer .ics-Datei übernimmt
WorkDiary die Aufgaben (VTODO) mit Fälligkeit und Erledigt-Status;
Priorität und Kategorien stehen im Text der Notiz. Eine Fälligkeit um
23:59:59 gilt als „fällig am Tag“. Termine in derselben Datei übernehmen
Sie unter „Termine“. Outlook selbst exportiert Aufgaben nicht als .ics;
solche Dateien entstehen etwa mit Outlook CalDav Synchronizer oder in
Thunderbird.

Der Export packt die Mails eines Ordners im gewählten Zeitraum als
.eml-Dateien in ein ZIP. Kontakte und Kalender exportieren Sie über das
Adressbuch und das Kalender-Abo. Die hochgeladenen Dateien liegen
verschlüsselt und werden 30 Tage nach Abschluss gelöscht, nicht
abgeschlossene Läufe nach 14 Tagen ohne Änderung.
