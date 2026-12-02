---
title: "Lernplattform"
topic: learning.overview
version: 8
keywords:
    - E-Learning
    - LMS
    - Onlinekurs
    - Kurs erstellen
    - Quiz
    - Test erstellen
    - Fragenkatalog
    - Zertifikat
    - Notenbuch
    - Kompetenzmatrix
    - Online-Unterweisung
    - LearnDash Import
    - Lernzeit
    - Lernkatalog
audience: []
related:
    - training.overview
    - safety.overview
    - learning.standards
    - learning.subtitles
---

Die Lernplattform beantwortet, **wie gelernt und geprüft wird**. *Was* wer
bis wann schuldet, bleibt im Trainingsmanagement — beide greifen ineinander,
ohne sich zu doppeln.

## Kurse aufbauen

Alle Kurse finden Sie im Menü **Lernen** → **Lernkatalog**, als Liste oder als
Kacheln und mit den Filtern **Art**, **Kategorie**, **Schlagwörter** und
**Status**. Mit dem Recht **Lernkurse erstellen und bearbeiten** legen Sie
dort über **Kurs anlegen** einen neuen Kurs an.

Ein Kurs besteht aus Abschnitten und Lerneinheiten. Eine Einheit ist
entweder Inhalt, eine Prüfung, eine Aufgabe, ein Präsenztermin oder ein
Fremdinhalt. Inhalte werden aus Blöcken gebaut (Text, Überschrift, Hinweis,
Checkliste, Bild, Galerie, Datei, Video, Audio, Einbettung, Code, Akkordeon,
Tabelle, Wissensartikel, Prozedur, Verständnisfrage, Trenner) — freies HTML gibt
es bewusst nicht.

**Jeder Block ist auch ohne Sehen, Hören oder Maus nutzbar.** Bilder und jedes
Galeriebild brauchen einen Alternativtext, Audio ein Transkript, und
Tabellenspalten brauchen Köpfe. Akkordeon und Lösung der Verständnisfrage
klappen per Tastatur auf. Eine Verständnisfrage wird nicht bewertet: richtige
Antworten beginnen im Editor mit `*`. Der Prozedurblock zeigt die gültige
Version einer Prozedur; gestartet wird sie an einem Tagebucheintrag.

**Einbettungen brauchen einen freigegebenen Host.** Die Sicherheitsrichtlinie
der Anwendung blockiert fremde Seiten sonst still im Kurs; deshalb lehnt der
Editor einen nicht freigegebenen Host sofort sichtbar ab. Erlaubte Hosts
werden in den Einstellungen gepflegt.

**Ein Video kann einen Pflichtanteil tragen.** Im Feld „Mindestens gesehen (%)“
legen Sie fest, wie viel eines hochgeladenen Videos gesehen sein muss, bevor
sich die Einheit abschließen lässt. Gezählt werden die tatsächlich
abgespielten Abschnitte — Vorspulen und Springen zählen nicht, dieselbe Stelle
zählt nur einmal. Unter dem Video steht der Stand („Gesehen: 40 % –
erforderlich: 80 %“); „Als erledigt markieren“ bleibt bis dahin gesperrt. Gespeichert
wird nur der erreichte Anteil je Person und Video, keine Abspielspur. Für
fremde Einbettungen lässt sich kein Pflichtanteil setzen, weil ihr Fortschritt
nicht messbar ist; der Zugang ohne Benutzerkonto spielt keine Videos ab und
kann solche Einheiten nicht abschließen.

Beim Auswählen eines Videos nennt der Editor den **zu erwartenden
Speicherbedarf**: das Original plus die umgerechneten Fassungen. Alles zählt
gegen das Speicherkontingent — die Größenordnung steht damit vor dem Upload
fest, nicht erst an der Quote.

Die Einheitenarten **Prozedur**, **Umfrage** und **Extern** zeigen auf ein
Ziel außerhalb des Kurses; den Verweis wählen Sie beim Anlegen der Einheit, er
ist dort Pflicht. Eine Prozedur-Einheit gilt als erledigt, sobald die Person
einen Lauf der gewählten Prozedurvorlage abschließt (als ausführende oder
zugewiesene Person). Eine Umfrage-Einheit öffnet den gewählten Fragebogen;
das Absenden schließt sie ab. Eine externe Einheit nennt eine Adresse, und die
Person bestätigt „erledigt“ — auf Wunsch nur mit hochgeladenem Nachweis, den
die Teilnehmerliste des Kurses zum Herunterladen anbietet. Von Hand abhaken
lassen sich diese Einheiten nicht; im Kundenportal und im Zugang ohne
Benutzerkonto stehen sie nicht zur Verfügung.

Ein Kurs kann **Voraussetzungen** haben (alle oder eine genügt): sie sperren den
Start, nicht die Zuweisung — Pflicht-Einschreibungen sind ausgenommen. Eine
**Prüfung ohne Kurs** ist ein Kurs der Art „Prüfung“ mit genau einer
Prüfungseinheit; wer besteht, bekommt den hinterlegten Zielkurs angerechnet —
mit demselben Rückfluss in Zertifikat, Unterweisungsnachweis und Qualifikation.

Mit **Feste Reihenfolge** gibt ein Kurs jede Einheit erst frei, wenn die vorherige
abgeschlossen ist; gesperrte Einheiten tragen den Hinweis „Nach der vorherigen
Einheit“. Ein Freigabedatum der Einheit gilt zusätzlich.

Wer von LearnDash kommt, übernimmt das **Export-ZIP** (**Lernkatalog** → „LearnDash-Import“): Kurse, Lektionen, Themen und Prüfungen entstehen als Entwürfe, Fragen landen im Katalog mit ihrer Kategorie. Bilder und Medien werden nicht kopiert (Platzhalter zum Nachpflegen), Lektionsvideos nur von freigegebenen Hosts. Abgeschlossene Kurse werden für Personen mit passender E-Mail als Einschreibung „importiert“ vermerkt — ohne Zertifikat und ohne Unterweisungsnachweis, denn ein importierter Abschluss ist kein eigener Nachweis. Der Probelauf zeigt vorher, was entstünde.

Große Dateien lädt der Editor in Teilen hoch. Bricht die Verbindung ab, setzt erneutes Speichern beim ersten fehlenden Teil fort; Teile, die nie fertig werden, löscht das System nach einem Tag.

## Freigabe friert den Inhalt ein

Mit der Freigabe entsteht eine Kursversion mit einem Abbild des gesamten
Inhalts. Laufende Teilnahmen bleiben auf ihrer Version — der Stoff ändert
sich nicht unter jemandem, der schon mittendrin ist. Nach der Freigabe ist
der Inhalt gesperrt; Korrekturen laufen über eine Folgeversion.

Hängt der Kurs an einem Schulungskurs des Trainingsmanagements, schreibt die
Freigabe dort die Kursversion mit. So trägt der spätere Nachweis dieselbe
Versionsnummer.

Kursoptionen steuern den Ablauf: Ein **Freischaltplan** (Tage ab Einschreibung
und/oder festes Datum — es gilt das spätere) sperrt eine Einheit bis zum Tag,
und zwar an jeder Abschlussstelle — Player, Portal, externer Zugang und
Offline-Sync —, nicht nur in der Anzeige. Eine **Mindestverweildauer** zählt ab
dem ersten Öffnen der Einheit oder über die Lernzeit. **Vorschau-Einheiten**
sind im Portal ohne Einschreibung lesbar (nur Text). **Kategorien** aus den
Einstellungen ordnen den Katalog, **Schlagwörter** bilden die Querachse und
bleiben auch nach der Freigabe pflegbar; das **Verfügbarkeitsfenster** gilt
nur für die Selbsteinschreibung — die Verwaltung darf weiterhin zuweisen. Die
**Teilnehmergrenze** gilt auch für Zuweisungen durch die Verwaltung; nur
Pflicht-Einschreibungen umgehen sie. Aufgaben
tragen **Dateiregeln** (Endungen, Anzahl, Größe — nie lockerer als das System)
und auf Wunsch eine **Auto-Freigabe** mit vollen Punkten, die sich mit dem
Vier-Augen-Prinzip ausschließt.

Im Freischaltplan einer Einheit lassen sich zusätzlich eine **Vorgängereinheit** und ein **Präsenztermin** des Kurses wählen. Mit Vorgängereinheit öffnet die Einheit erst, wenn diese abgeschlossen ist (Hinweis „Nach …“). Mit Präsenztermin öffnet sie an dessen Tag und wandert mit, wenn sich der Termin verschiebt. Von Tagen, Datum und Termin gilt der späteste.

In der **Teilnehmerverwaltung** hebt **Auf Version … heben** alle offenen Einschreibungen auf die aktuelle Kursversion. Die Vorschau zeigt je Ausgangsversion, welche Einheiten unverändert bleiben, sich geändert haben, neu hinzukommen oder entfallen. Der Fortschritt bleibt für jede Einheit erhalten, die beide Versionen kennen; neue Pflichteinheiten sind danach offen. Der Wechsel steht mit Begründung im Verlauf jeder Einschreibung; abgeschlossene Einschreibungen bleiben auf ihrer Version.

## Lernzeit ist Arbeitszeit

Unterweisungen müssen **während der Arbeitszeit** stattfinden (§ 12 Abs. 1
ArbSchG). Deshalb trägt jeder Kurs eine Zeitpolitik:

- **Nur während der Arbeitszeit** (Vorgabe für Pflichtkurse): Der Start
  außerhalb wird abgelehnt.
- **Zählt immer als Arbeitszeit**: für angeordnete Fortbildung.
- **Außerhalb nur mit Freigabe**.
- **Freiwillig, unbezahlt**: nur für echte Zusatzangebote — bei Kursen mit
  Pflichtbezug gesperrt.

Lernzeit **innerhalb** der Arbeitszeit wird nicht doppelt gezählt; die Zeit
ist über die Anwesenheit bereits erfasst. Lernzeit **außerhalb** erzeugt eine
Anwesenheitsspanne, damit Ruhezeit, Höchstarbeitszeit und Nachtarbeit
geprüft werden.

## Prüfungen

Ein Versuch friert die gestellten Fragen ein. Wird eine Frage später
geändert, bleibt ein altes Ergebnis erklärbar — genau das fragt ein Prüfer
nach einem Vorfall. Versuche werden nie gelöscht; eine Korrektur tritt neben
den ursprünglichen Wert, statt ihn zu ersetzen.

Aufsätze bewertet ein Mensch. Die KI schlägt Kurse und Fragen vor und
beantwortet Lernerfragen im Kurskontext — **bewerten und entscheiden darf
sie nicht**.

Fragen liegen im **Fragenkatalog** der Organisation (Menü „Lernen“ →
„Fragenkatalog“) mit Kategorie und Kurzname; eine Prüfung zeigt auf
Katalogfragen, dieselbe Frage darf in mehreren Prüfungen stehen. Zusätzlich zur
festen Liste ziehen **Ziehregeln** je Versuch eine Anzahl zufälliger Fragen aus
einer Kategorie („5 aus Brandschutz“). Eine Frage aus der Prüfung zu entfernen
lässt sie im Katalog; gelöscht wird nur, was nirgends verwendet wird — und ein
abgelegter Versuch behält immer seine eigene Kopie der Fragen.

Der Prüfungsablauf ist je Prüfung einstellbar: alle Fragen auf einer Seite
oder eine Frage je Seite, Zurück und Überspringen erlauben, Pflichtbeantwortung,
Ergebnistexte je Prozentbereich und ein Tipp je Frage. Antworten werden beim
Ändern zwischengespeichert — nach einem Verbindungsabbruch geht nichts verloren;
nach Ablauf des Zeitlimits zählt nur, was rechtzeitig gespeichert war. Die
Fragenübersicht zeigt beantwortete und gemerkte Fragen.

Prüfende sehen die **Prüfungsakte** eines Versuchs (Fragen der eingefrorenen
Kopie, gegebene Antworten, Punkte, Korrekturen) — jede Einsicht wird
protokolliert. Je Prüfung gibt es eine **Statistik** (Versuchszahl, Bestehensquote,
Zeitbedarf, Fehlerquote je Frage — Quoten erst ab der Mindestgruppe). Aus der
Teilnehmerliste lässt sich ein **weiterer Versuch freigeben**, trotz
Versuchsgrenze oder Sperrfrist, genau einmal und mit Begründung.

Das **Notenbuch** je Kurs zeigt Lernende × Bestandteile. Ohne Komponenten addiert es die Punkte aus Prüfungen und Aufgaben; legt die Betreuung **Komponenten** fest (Prüfung, Aufgabe, manuelle Note), kann sie Gewichte vergeben — alle zusammen 100 oder gar keine. Manuelle Noten sind additiv: eine Korrektur ist ein neuer Eintrag, der jüngste zählt. Das **Zeugnis** (PDF) und der CSV-Export kommen aus derselben Rechnung; solange etwas offen ist, trägt das Zeugnis den Vermerk „vorläufig“.

Das **Notenschema** pflegen Sie in den Einstellungen der Lernplattform: eine
Stufe je Zeile in der Form „Bezeichnung = Mindestprozent“, oder eine Vorlage
(Schulnoten 1–6, Buchstaben A–F, bestanden/nicht bestanden), die Sie danach
anpassen. Es gilt die höchste Stufe, deren Mindestprozent erreicht ist; ohne
Schema zeigen Notenbuch, CSV und Zeugnis nur den Prozentwert.

Die **Nachweismappe** (Lernen → Nachweismappe) lässt sich nach Team, einzelner
Person, Projekt und Standort eingrenzen; die Auswahlen wirken zusammen. Die
Auswahl einer einzelnen Person gibt es nur in der namentlichen Mappe (mit
Anlass). Zum
Projekt gehören seine Einzelmitglieder und die Mitglieder seiner Teams; am
Standort eingesetzt ist, wer im Zeitraum an einem Kontrollpunkt des Standorts
gestempelt hat oder ein Zutrittsmedium für den Standort hält. Personen, die zu Beginn des Zeitraums
beschäftigt waren und inzwischen ausgeschieden sind, stehen mit dem Vermerk
„ausgeschieden am …“ in der Mappe — gefragt ist der Stand am Stichtag. Es
zählen Eintritts- und Austrittstag; ohne Austrittstag der Tag, an dem das Konto
gesperrt wurde. Portalzugänge von Kunden stehen nicht in der Mappe. Mit
Anlass gibt es die Mappe zusätzlich als **ZIP**: die Mappe als PDF und JSON,
jedes Zertifikat als eigene PDF-Datei und eine Index-Datei (CSV), die jede
Zeile ihrer Datei zuordnet. Bei mehr als 300 Zertifikaten grenzen Sie die
Auswahl ein.

Feinheiten je Frage: Antwortoptionen können **eigene Punkte** tragen („Label {3}“, auch negativ) — dann zählt die gewählte Option statt alles-oder-nichts; eine **Selbsteinschätzung** ist eine Skala ohne richtige Antwort, die gewählte Stufe ist der Wert; ein **Aufsatz** nimmt Text, eine Datei oder beides an — die Datei liegt in der Bewertung bereit. Je Prüfung lässt sich das Bestehen zusätzlich **in Punkten** verlangen und die Teilmenge je Versuch **in Prozent** der verfügbaren Fragen festlegen.

Über **Fragen importieren** im Fragenkatalog kommen Fragen aus einer CSV- oder Excel-Datei. Pflicht sind die Spalten **kind** (Art, als Kürzel wie single oder als Bezeichnung) und **prompt**; **options** enthält die Antwortzeilen untereinander in einer Zelle, mit derselben Schreibweise wie im Editor. Optional sind **title**, **category** (fehlende Kategorien werden angelegt), **points**, **explanation** und **hint**. Dieselbe Frage (Art und Fragetext) wird beim zweiten Lauf übersprungen; Hotspot-Fragen brauchen ein Bild und lassen sich nicht über eine Datei einlesen.

Ein **Zeitlimit je Frage** taktet die Prüfung: Fragen kommen einzeln und ohne Zurück. Läuft die Zeit einer Frage ab, wird die Antwort gespeichert und die nächste Frage gezeigt; die Summe gilt zugleich als Gesamtfrist. Als **Nachteilsausgleich** setzt die Teilnehmerverwaltung je Person eine **Zeitverlängerung** in Prozent, mit Begründung im Verlauf. Sie gilt für die Gesamtfrist und für die Zeit je Frage.

Ist der letzte erlaubte Versuch nicht bestanden und keine Versuchsfreigabe mehr offen, erhalten die Person und ihre Teamleitung die Benachrichtigung **Prüfung endgültig nicht bestanden**. Die Einschreibung bleibt offen, damit eine Versuchsfreigabe weiter möglich ist.

## Nachweise

Ein bestandener Kurs wirkt an genau einer Stelle nach außen: Zertifikat mit
Prüfcode, Unterweisungsnachweis im Arbeitsschutz-Register, erfülltes
Schulungs-Soll und verlängerte Qualifikation. Es entsteht keine zweite
Nachweiswelt.

Zertifikate lassen sich über einen Link prüfen. Die Prüfseite zeigt Kurs,
Datum, Gültigkeit und Aussteller — den Namen nur abgekürzt.

**Zertifikat widerrufen:** In der Teilnehmerliste eines Kurses steht die
Zertifikatsnummer an der Person. Mit dem Recht **Lernen verwalten** widerrufen
Sie ein falsch ausgestelltes Zertifikat dort über „Zertifikat widerrufen“ —
der Grund ist Pflicht. Der Widerruf lässt sich nicht zurücknehmen: Prüfseite,
maschinenlesbarer Nachweis, Ausdruck und Nachweismappe zeigen ihn ab seinem
Zeitpunkt, die Person wird mit dem Grund benachrichtigt, und ein gespiegelter
Pflichtnachweis des Subunternehmers endet am selben Tag. Unterweisungsnachweis
und Qualifikation bleiben in ihren Registern und werden dort berichtigt. Den
**Einstiegslink** einer externen Person entwerten Sie an derselben Stelle über
„Einstiegslink entwerten“; er gilt dann sofort nicht mehr.

Lerndaten gehören der Person: Die **Betroffenenauskunft** (Datenschutz-Modul)
nennt Einschreibungen, Prüfungsversuche, Zertifikate, Lernzeit und Buchungen
als Zähler mit Zeitraum — Fragetexte und Antworten nicht. Das **Löschkonzept**
schlägt abgeschlossene Einschreibungen ohne Zertifikat nach der Frist des
Rechtsraums zum Löschen vor (Versuche und Lernzeit gehen mit); Zertifikate
bleiben wegen ihrer Nachweisfunktion länger und werden danach auf Initialen
gekürzt — der Prüflink antwortet weiter.

Auf dem Zertifikat steht neben Prüfadresse und Prüfcode ein **QR-Code**, der mit dem Handy direkt zur Prüfseite führt.

## Kompetenzen

Die **Kompetenzmatrix** (Lernen → Kompetenzen) zeigt je Person die
erreichte Stufe jeder Kompetenz. Stufen entstehen auf zwei Wegen: Ein Kurs mit
hinterlegter Kompetenz belegt beim Abschluss seine Stufe — eine Wiederholung
stuft nie herab, und bei Kursen mit Gültigkeitsdauer gilt die Stufe nur
befristet. Eine **Einschätzung** durch die Lernverwaltung darf eine Stufe
dagegen auch senken.

Je Rolle lässt sich eine **Soll-Stufe** festlegen. Liegt eine Person darunter,
markiert die Matrix die Lücke; abgelaufene Stufen zählen dabei nicht.
Kompetenzen sperren nichts — Sperren bleiben bei der Qualifikation.

## Wer lernt

Neben Mitarbeitenden können Kunden über das Portal und externe Beteiligte
ohne Benutzerkonto lernen. Externe erhalten einen befristeten Einmal-Link;
ihr Nachweis ist derselbe wie intern.

Die Teilnehmer eines Kurses verwaltet die Kursakte unter „Teilnehmer“:
Personen der Organisation oder externe Personen einschreiben, Fälligkeit und
Zugang mit Begründung ändern, stornieren (Pflicht-Einschreibungen nie) und den
Einstiegslink für Externe erzeugen — ein neuer Link entwertet den alten. Bei
einer Buchungszusage geht der Link von selbst hinaus.

In den **Einstellungen der Lernplattform** (**Lernkatalog**, Verwaltungsrecht)
liegen der Schalter für Punkte und Bestenliste, die erlaubten Einbettungs-Hosts
und die **Trainer-Sicht**: eingeschaltet sehen Personen mit Autoren- oder
Bewertungsrecht nur Kurse, die ihnen gehören oder an denen sie als Trainer
stehen — Lernkatalog, Bewertungscockpit, Prüfungsstatistik und Kursanalyse
folgen derselben Regel. Die Verwaltung sieht weiterhin alles.

Im Player hält jede lernende Person **private Notizen** zur Einheit oder zum
Kurs fest — sichtbar nur für sie selbst, auch nicht für die Administration,
nicht in der Tätigkeitsrecherche; „Meine Schulungen" sammelt sie. Eine
**Frage an den Trainer** geht an die verantwortliche Person und die Trainer
des Kurses: mit Helpdesk-Modul als Ticket, sonst per E-Mail — beide werden
zusätzlich benachrichtigt. Zwei Dashboard-Kacheln (standardmäßig ausgeblendet)
zeigen die eigenen offenen Schulungen und den Bewertungs-Rückstand; die
Tätigkeitsrecherche findet freigegebene Kurse — Lernende ihre eigenen,
Autoren alle.

Der **Lernkatalog** lässt sich als Liste oder als Kacheln zeigen (die Wahl bleibt je Person gespeichert) und trägt einen **Sternewert** aus dem Kursfeedback — erst ab fünf Antworten, damit sich nichts auf Einzelne zurückrechnen lässt. Das Portal zeigt zusätzlich den **Preis** aus dem verknüpften Artikel. Im Player blendet der **Fokusmodus** die Seitenleiste aus; „Duplizieren“ legt aus einem Kurs einen neuen Entwurf an — Lehrmaterial ja, Einschreibungen und Nachweise nein.

Externe mit Fälligkeit erhalten zwei **Fristerinnerungen** per E-Mail: eine im Vorlauf der Fristenprüfung und eine am Tag vor der Frist, jeweils mit frischem Einstiegslink. Wird die Frist geändert, beginnen die Erinnerungen von vorn.

Als fünfter Zuweisungsweg schreibt die Automatisierung **In Kurs einschreiben** Personen in einen gewählten Kurs ein — bei **Mitarbeitende Person angelegt** die neue Person, bei **Gerät ausgegeben** die Person, die das Gerät erhält. Die Einschreibung trägt die Quelle „Regel“.

In den Einstellungen lässt sich die **Lernserie** zuschalten: Jede Person sieht unter „Meine Schulungen“, an wie vielen Tagen in Folge sie eine Einheit abgeschlossen hat — nur für sich, ohne Vergleich mit anderen. **Konfiguration drucken** (Lernkatalog, Menü) erzeugt ein PDF mit Stand und **Konfigurationsversion**: Schalter der Organisation, Lernzeitregel je Kurs und Aufbewahrungsfristen, etwa als Anlage zur Betriebsvereinbarung. Jede Änderung der Einstellungen erhöht die Version und steht mit Vorher und Nachher im Audit-Log.

## Lernpfade

Ein Lernpfad legt eine Reihenfolge von Kursen mit Fristen fest – gedacht für
die Einarbeitung. Er ist kein zweiter Pflichtkatalog: Pflichtschulungen und
ihr Soll bleiben im Trainingsmanagement. Sie finden die Lernpfade unter
**Lernen** → **Lernpfade**.

**Lernpfad anlegen** (oben auf der Seite): **Kurscode** (das Kürzel des Pfads)
und **Titel** sind Pflicht, **Zielrolle** und **Dauer (Tage)** sind
freiwillig. Die Liste darunter zeigt **Kurscode**, **Titel**, **Zielrolle**
und die Zahl der **Stationen**; ein Klick auf den Titel öffnet den Pfad.

Im Pfad:

- **Station hinzufügen**: einen **Kurs** wählen und optional eine **Frist
  (Tage)** angeben. Neue Stationen werden hinten angehängt; **Station
  entfernen** löscht eine Station aus dem Pfad.
- **Pfad zuweisen**: eine aktive Person Ihrer Organisation wählen. Für jede
  Station entsteht eine reguläre Einschreibung in den Kurs, alle zugleich;
  eine bereits bestehende Einschreibung bleibt unberührt. Für neue
  Einschreibungen gelten die üblichen Benachrichtigungen zur Zuweisung.

**Fristen:** Die Frist einer Station zählt ab dem Tag der Zuweisung, nicht ab
dem Ende der vorherigen Station – bleibt jemand an einer Station hängen,
verschiebt sich der Rest des Pfads nicht. Hat eine Station keine eigene Frist,
gilt die **Dauer (Tage)** des Pfads; fehlt auch diese, bleibt die
Einschreibung ohne Fälligkeit.

**Nach Zielrolle zuweisen** (Schaltfläche in der Liste) weist jeden Pfad mit
Zielrolle allen aktiven Personen dieser Rolle zu. Als Zielrolle tragen Sie die
Rollenkennung ein, wie sie auch in der Pflichtmatrix steht. Der Lauf lässt
sich beliebig wiederholen: Wer schon eingeschrieben ist, wird nicht doppelt
eingeschrieben. Die Meldung nennt die geprüften Pfade und die neu angelegten
Einschreibungen.

**Grenzen:** Kurse, die noch nicht freigegeben sind, werden beim Zuweisen
übersprungen. Ist bei einem Kurs des Pfads die Teilnehmergrenze erreicht,
bricht die Zuweisung mit einer Meldung ab.

**Berechtigung:** **Lernen verwalten (Zuweisungen, Gruppen, Katalog)**.

## Auswertung und Mitbestimmung

Die Kursanalyse zeigt Quoten und Auffälligkeiten, keine Personenprofile.
Quoten erscheinen erst ab fünf Einschreibungen, damit sich nicht auf
Einzelne zurückrechnen lässt. Der Export als PDF, CSV oder Excel hält dieselbe
Schwelle ein und setzt das Recht **Auswertungen exportieren** voraus;
Administratoren dürfen immer exportieren. Punkte, Abzeichen und Bestenliste sind im
Auslieferungszustand aus; die Bestenliste zeigt zusätzlich nur, wer
ausdrücklich zustimmt.

Benachrichtigungen kommen über die Org-Regeln: Zuweisung, bald fällig,
überfällig (mit Eskalation), Abgabe eingegangen, Bewertung vorhanden,
Zertifikat, Nachrücken von der Warteliste, Buchungsentscheidung und
Lernzeit-Freigabe. Die KI hat drei Eingänge — Gliederungsentwurf und
Fragenentwurf im Editor, Tutor im Player — und schlägt nur vor; übernommen
und bewertet wird von Hand. Punkte und Abzeichen erscheinen unter „Meine
Schulungen“, die Bestenliste zeigt nur Personen mit eigenem Opt-in.

**Gastzugang mit Medien:** Externe ohne Benutzerkonto sehen alle Inhaltsblöcke wie im Player — Bilder, Dateien, Audio und Videos laden über ihren Zugang, Verweise auf interne Seiten entfallen. Videos mit Pflichtanteil lassen sich dort weiter nicht abschließen.
