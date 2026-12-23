---
title: "KI-Dienste"
topic: ai.services
version: 7
keywords:
    - Maskierung
    - AVV
    - Datenschutzfreigabe
    - KI
    - künstliche Intelligenz
    - AI
    - KI-Assistent
    - Sprachmodell
    - LLM
    - Ollama
    - Textvorschläge
    - Positionen übersetzen
    - Texte umformulieren
    - Glossar
    - KI aktivieren
    - Anweisungen
    - Kurzfassung
audience: []
modules:
    - module.ai
related:
    - invoices.manage
    - quotes.overview
---

Die KI-Assistenz ist optional und standardmäßig aus. Unter
**Verwaltung → KI-Dienste** verbinden Sie Provider (Cloud oder lokal,
z. B. Ollama), schalten einzelne Capabilities frei und legen je
Capability fest, welche Verbindungen erlaubt sind und welche als
Standard gilt.

**Wer die KI nutzen darf:** Vorschläge, Übersetzungen und Sammelaktionen
stehen nur Personen mit dem Recht „KI-Vorschläge anfordern“ zur
Verfügung. Es steckt in allen Standardrollen für Mitarbeitende — von
Geschäftsführung, Buchhaltung und Personalverwaltung bis Innendienst,
Außendienst und Callcenter —, nicht im Kundenportal und nicht in der
lesenden Support-Rolle. Für eigene Rollen vergeben Sie es unter
**Rollen & Rechte**. Verbindungen, Freigaben und Budget pflegt nur, wer
„KI-Provider-Verbindungen und Capability-Routing verwalten“ hat.

**Datenschutz:** Die Datenfluss-Vorschau zeigt je Capability, welche
Datenklassen an welchen Provider gehen. Cloud-Verbindungen sind bei
hoher Sensibilität und im Branchenprofil ambulante Pflege gesperrt;
Tarife, die Eingaben zum Training nutzen, lassen sich nicht anbinden.
API-Schlüssel werden verschlüsselt gespeichert und nie angezeigt.

**Schlüssel tauschen:** Läuft ein API-Schlüssel ab oder ist er
kompromittiert, öffnen Sie „Verbindung bearbeiten“ und tragen ihn
unter „Neuer API-Schlüssel“ ein. Leer gelassen bleibt der bisherige
Schlüssel. Der neue Schlüssel wird sofort geprüft; die Verbindung bleibt
bestehen, und die Zuordnung als Standard je Capability geht nicht verloren.

**KI-Gedächtnis:** Glossarbegriffe, Stilregeln und Beispielpaare je
Organisation, Kunde oder Capability verbessern die Vorschläge — ohne
Training fremder Modelle. Gelernt wird nur nach Ihrer Bestätigung
(„Merken?"-Dialog).

**Leistungstexte:** Im Rechnungs- und Angebotsentwurf erzeugt die
KI Textvorschläge je Position (auch übersetzt). Übernommen wird erst
per Klick — Mengen, Preise und Steuer bleiben unberührt.

**Sammelaktionen:** An einer Rechnung im Entwurf übersetzt „Alle übersetzen“
jede Position, und im Protokoll formuliert „Alle Punkte veredeln“ jeden Punkt
mit Text neu. Beides läuft im Hintergrund. Jede Position und jeder Punkt
erhält einen eigenen Vorschlag, den Sie einzeln übernehmen oder verwerfen;
nichts wird automatisch übernommen.

**Verbindung wählen:** Erlaubt Ihre Organisation für einen Dienst „Nutzer
dürfen wählen“ und sind mehrere Verbindungen zugelassen, zeigt der Vorschlag
eine Auswahl. „Neu erzeugen“ erstellt den Vorschlag mit der gewählten
Verbindung; der bisherige offene Vorschlag wird ersetzt. Die Wahl steht im
Audit-Protokoll.

**Verbindungswahl:** Erlaubt die Organisation für einen Dienst „Nutzer dürfen wählen“, lässt sich ein Vorschlag auch an der Übergabe (Positionstexte), in der Tätigkeitsrecherche der Suche und bei „Plan-Ist erklären“ mit einer anderen zugelassenen Verbindung neu erzeugen.

**Monatsbudget:** Auf der Seite **KI-Verbrauch** legt „Monatsbudget“ je Familie
eine Obergrenze je Kalendermonat fest – für Sprachmodelle in Token, für
Übersetzungen in Zeichen. Ist sie erreicht, lehnt workDiary weitere Aufrufe
dieser Familie bis zum Monatsende mit einer Meldung ab; die Kacheln zeigen die
Auslastung. Leer gilt die Vorgabe des Betreibers, ohne Vorgabe ist der Verbrauch
unbegrenzt.

**Maskierung:** Vor jeder Cloud-Verbindung ersetzt workDiary IBAN,
USt-IdNr., Steuernummer, Steuer-Identifikationsnummer, E-Mail-Adressen und
Telefonnummern durch Platzhalter wie `[IBAN-1]` oder `[EMAIL-2]`. Derselbe Wert
erhält innerhalb einer Anfrage immer denselben Platzhalter. In Entwürfen,
Zusammenfassungen, Übersetzungen und erkannten Feldwerten setzt workDiary die
Werte vor der Anzeige wieder ein; der Anbieter sieht sie nie. Erkannt wird nur,
was die Prüfung besteht (Prüfziffer bei IBAN, USt-IdNr. und Steuer-ID) –
Beträge und Datumsangaben bleiben unberührt. Kundennamen aus dem eigenen
Stamm werden wie bisher immer maskiert. Lokale Verbindungen sehen die Werte im
Klartext, solange unter **Datenschutz** „Auch vor lokalen Verbindungen
maskieren“ aus ist. Das Audit-Protokoll zählt die maskierten Werte je Art,
ohne sie zu nennen.

**Datenschutzfreigabe:** Je Verbindung hält „Datenschutzfreigabe“ fest, dass
ein Auftragsverarbeitungsvertrag vorliegt (bei Cloud-Diensten mit Dokument),
die Verarbeitung in der EU stattfindet und der Anbieter nicht mit Ihren Daten
trainiert – samt Datum und prüfender Person. Bei einer lokalen Verbindung ist
der Vertrag nur nötig, wenn ein Dienstleister das Modell betreibt. Die
Freigabe gilt so viele Monate, wie unter **Datenschutz** eingestellt (Vorgabe
12); 30 Tage vor dem Ablauf erinnert der Arbeitsvorrat. Freigabe und Widerruf
stehen im Audit-Protokoll. Freigaben erteilt, wer das Recht
„Datenschutzfreigabe von KI-Verbindungen erteilen und widerrufen“ hat.

**Nur freigegebene Verbindungen:** Ist dieser Schalter unter **Datenschutz**
an, nutzt keine KI-Funktion eine Verbindung ohne gültige Freigabe; der
Prüflauf und die Fehlermeldung nennen den Grund. Neue Organisationen starten
mit eingeschaltetem Schalter. In Organisationen, die es schon vor dieser
Version gab, bleibt er aus, bis ein Admin ihn einschaltet – bis dahin stehen die
offenen Freigaben als Aufgabe im Arbeitsvorrat.

**Weiche nach Inhalt:** Unter **Datenschutz** legen Sie je Fundart (Kundenname,
IBAN, USt-IdNr., Steuernummer, Steuer-ID, E-Mail-Adresse, Telefonnummer,
Dokument eines Kunden) eine Stufe fest. Enthält eine Anfrage einen solchen Wert,
steigt sie auf diese Stufe: workDiary nutzt dann nur Verbindungen mit gültiger
Datenschutzfreigabe, bei „hoch“ nur lokale. Ein Wechsel über diese Grenze
findet nicht statt – fehlt eine passende Verbindung, bricht die Anfrage mit
Hinweis ab. Das Audit-Protokoll nennt Anbieter, Stufe und Fundarten, nie die
Werte selbst. Die Maskierung bleibt davon unberührt. Vorgabe ist „mittel“ für
alle Fundarten. In Organisationen, die es schon vor dieser Version gab und in
denen die Freigabepflicht ausgeschaltet ist, steht die Weiche zunächst auf
neutral, bis ein Admin unter **Datenschutz** Stufen festlegt.

**Antwortentwurf mit Vorgangsstand:** In der Antwort auf eine Mail im
Mailclient, auf eine Kommunikationsnotiz, ein Ticket oder eine Rückfrage aus dem
Kundenportal schlägt „Entwurf vorschlagen“ einen Text vor. Die KI erhält die
Nachricht und den Stand des Vorgangs: Status und Fälligkeit des Auftrags, noch
fehlende Unterlagen, Fristen des Kunden, die letzten Notizen und die
Textbausteine der Organisation für Mails – jeweils nur, was Sie selbst sehen
dürfen; vertrauliche und private Notizen nie. Kundennamen werden maskiert, die
Anrede mit dem Namen des Ansprechpartners setzt workDiary erst danach ein.
Genutzt wird die Fähigkeit „Kommunikation: Antwortentwurf mit Vorgangsstand“
über die Weiche nach Inhalt; fehlt eine passende Verbindung, erscheint ein
Hinweis statt eines Entwurfs. Der Entwurf trägt die Marke „KI-Entwurf“, bis Sie
ihn ändern, und wird erst gesendet, wenn Sie selbst auf Senden klicken.

**Anweisungen:** Unter **KI-Dienste → Anweisungen** legen Sie für
Antwortentwurf, Kurzfassung und Übersetzung eigene Anweisungen an, etwa „Kurz,
Fristen zuerst“. Eine Anweisung ersetzt Ton und Länge der eingebauten
Anweisung; die festen Regeln zu Inhalt, Platzhaltern, Anrede und Datenschutz
gelten immer weiter. Jede Änderung entsteht als Entwurf. Genutzt wird nur eine
freigegebene Fassung, und freigeben darf nur eine andere Person mit dem Recht
„KI-Anweisungen freigeben“ – nie, wer die Fassung geschrieben oder geändert
hat. Offene Entwürfe stehen bei diesen Personen im Arbeitsvorrat. Je Fähigkeit
ist eine freigegebene Anweisung der Standard; gibt es mehrere, wählen Sie am
Knopf, welche gelten soll. Ohne freigegebene Anweisung gilt die eingebaute.
Welche Fassung ein Ergebnis bestimmt hat, steht am Ergebnis und im
Audit-Protokoll. Übersetzungsdienste wie DeepL kennen keine Anweisung; die
Fassung gilt dort nicht und wird auch nicht genannt.

**Kurzfassung eines Dokuments:** Auf der Seite eines Dokuments erzeugt
„Kurzfassung erzeugen“ eine Zusammenfassung der aktuellen Version. Sie bleibt
am Dokument gespeichert und ist für alle sichtbar, die das Dokument sehen
dürfen. Kommt eine neue Version hinzu oder ändert sich die Anweisung, bleibt
die Kurzfassung mit einem Hinweis stehen, bis jemand sie neu erzeugt.
Vertrauliche Dokumente und Personalakten gehen nie an die KI. Dokumente eines
Kunden laufen über die Weiche nach Inhalt (Fundart „Dokument eines Kunden“).

**Kurzfassung „Neu seit dem letzten Besuch“:** Am Kunden und am Auftrag fasst
„Kurzfassung“ im Kasten „Neu seit Ihrem letzten Besuch“ zusammen, was seit dem
gewählten Bezugspunkt neu ist – nur aus dem, was Sie selbst sehen dürfen.
Gespeichert wird nichts außer dem Eintrag im Audit-Protokoll.
