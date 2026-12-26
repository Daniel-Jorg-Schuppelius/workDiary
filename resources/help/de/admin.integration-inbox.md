---
title: "Zuordnungs-Inbox"
topic: admin.integration-inbox
version: 8
keywords:
    - Integrations-Inbox
    - Importkonflikte
    - Datenabgleich
    - Abgleich
    - Datensätze zuordnen
    - Feldkonflikt
    - Sync-Konflikt
    - unbekannte Rufnummer
    - unbekannte Geräte
    - Klärungsfälle
    - Mapping
    - Rechnungsnachfrage
    - Echtheitsprüfung
audience: []
related:
    - admin.integrations
    - admin.import
    - contacts.manage
    - finance.open-times
---

Die Zuordnungs-Inbox sammelt **eingegangene Importe, die sich nicht
automatisch zuordnen ließen** – aus angebundenen Systemen, dem CSV-Import und
dem E-Mail-Eingang. Nichts wird blind angelegt: Je Eintrag entscheiden Sie.

**Drei Fälle:**

- **Nicht zugeordnet** – zum eingehenden Datensatz gibt es keinen passenden
  Bestand.
- **Mehrdeutig** – mehrere Datensätze kommen in Frage.
- **Feld-Konflikt** – der Datensatz ist bekannt, aber der lokale und der
  entfernte Stand widersprechen sich. Beide Stände stehen nebeneinander.
  Bei Kunden zählt die Lieferanschrift mit; **Remote übernehmen** schreibt
  nur die abweichenden Felder, Anschrift und Bankverbindung bleiben sonst stehen.

**Nummer schon vergeben:** Ein Sonderfall des Feld-Konflikts. Ein
Buchhaltungsprogramm hat einem Kunden oder Lieferanten eine Nummer vergeben,
die in WorkDiary schon ein anderer Datensatz trägt. Der Fall nennt den
Inhaber. Ändern Sie dort die Nummer und wählen Sie dann **Remote
übernehmen**; der nächste Abgleich übernimmt sie auch von selbst.

**Termin in der Quelle entfernt:** Ein Kalender-Abo meldet, dass ein schon
gebuchter Termin im Kalender fehlt. Einen entfernten Stand gibt es dann nicht.
Öffnen Sie den Zeiteintrag, löschen Sie ihn (mit denselben Rechten wie in der
Zeitliste; eine abgerechnete Zeit bleibt) oder nehmen Sie den Hinweis zur
Kenntnis, wenn die Zeit stehen bleiben soll.

**Entscheiden:** Einen Eintrag ordnen Sie einem bestehenden Datensatz zu,
legen ihn neu an oder verwerfen ihn. Bei einem Feld-Konflikt wählen Sie, ob
der lokale Stand bleibt oder der entfernte übernommen wird. Die Entscheidung
bleibt am Eintrag sichtbar (Zugeordnet, Neu angelegt, Lokal behalten, Remote
übernommen, Verworfen); über den Statusfilter rufen Sie erledigte Einträge
wieder auf.

**Gruppen:** Zusammengehörige Einträge stehen oben als Gruppe und werden in
einem Schritt entschieden:

- **Importierte Zeiten** eines fremden Projekts: Kunde, optional Endkunde und
  Projekt wählen oder neu benennen, dann die Gruppe buchen.
- **Unbekannte Geräte** aus der Fernwartung: an ein Gerät binden und buchen.
- **Unbekannte Rufnummern:** einem Kunden zuordnen; „Nummer dauerhaft merken“
  gilt für künftige Anrufe, eine geteilte Nummer nur für diesen einen.
- **Unbekannte Benutzer** eines Zeit-Imports: einem Benutzer zuordnen.
- **Serientermine** aus Kalendern: alle als Termine anlegen.
- **Bestellungen** aus dem B2B-Katalog: als Auftrag buchen.

„Einträge anzeigen“ klappt auf, was hinter einer Gruppe steckt. Eine Gruppe
lässt sich auch als Ganzes verwerfen.

**Filter:** Die Reiter trennen nach Quelle; die Zahl nennt die offenen
Einträge. Daneben filtern Sie nach Status, Fall und Entität. Sehr lange
Auswahllisten sind auf 1000 Einträge gekürzt – das Suchfeld oben rechts grenzt
die Zuordnungs-Auswahl ein.

**Zuordnungen verwalten:** WorkDiary merkt sich eine getroffene Zuordnung;
künftige Importe desselben Datensatzes laufen dann ohne Rückfrage durch. Unter
„Zuordnungen verwalten“ sehen und lösen Sie diese Verknüpfungen.

**E-Mails:** Ein Eintrag aus dem E-Mail-Eingang lässt sich als
Kommunikationsnotiz beim Kunden, als Service-Ticket, in die Dokumentenablage
oder als Eingangsrechnung übernehmen. Hat WorkDiary eine Rechnungs- oder
Belegnummer erkannt, die Mail aber nicht von selbst zugeordnet (mehrere
Nummern, unbekannter Absender), zeigt der Eintrag die Kandidaten; **Als
Rechnungsnachfrage erfassen** übernimmt die Mail mit der eingetragenen Nummer
als Nachfrage zur Rechnung oder zum Beleg des Buchhaltungsprogramms. **Als
Notiz am Auftrag buchen** hängt die Mail an einen offenen Auftrag, etwa wenn
ein Kunde auf die Rechnung antwortet, aber den Auftrag meint.

Die Seite steht Personen offen, die die Abrechnung verwalten dürfen.

**Datenführerschaft:** Fälle mit dem Kennzeichen „Datenführerschaft“ hat eine Integration angelegt, die den Bereich nicht führt (siehe Seite „Datenführerschaft“). Der Fall nennt das führende System; geschrieben wurde nichts. **Einmalig übernehmen** schreibt den zurückgehaltenen Stand genau einmal – etwa das Ticket, den Termin oder die Bestandsbuchung –, **Verwerfen** lässt ihn fallen, und derselbe Vorgang kommt nicht wieder. Der Typ-Filter „Datenführerschaft“ zeigt nur diese Fälle.

**Wieder offen:** Ein übernommener Fall „Datenführerschaft“ öffnet sich erneut, wenn die Integration einen neuen Stand desselben Vorgangs schreiben will; ein verworfener bleibt verworfen. Lässt die Führung den Schreibweg wieder zu, schließt der nächste Abgleich offene Fälle selbst als übernommen. Klärfälle „fremd geführt“ aus der Zeit davor werden beim nächsten Abgleich zu Fällen „Datenführerschaft“.

**Gescheiterte Übertragung:** WorkDiary konnte einen Vorgang nicht an das angebundene System senden. Einen Fremdstand gibt es hier nicht. **Erneut senden** versucht es noch einmal, **Verwerfen** schließt den Fall. Steht fest, dass nichts angekommen ist (etwa weil die Adresse schon vor dem Senden abgewiesen wurde), sendet der Knopf sofort; sonst bitten wir Sie zuerst um eine Prüfung im anderen System. Der Typ-Filter „Gescheiterte Übertragung“ zeigt nur diese Fälle; unter „Feld-Konflikt“ stehen sie nicht mehr.

**Echtheit:** Jede Mail aus dem E-Mail-Eingang trägt eine Einstufung – „Echt“, „Prüfen“ oder „Vorsicht“ – mit den Gründen, etwa eine nicht bestätigte Herkunft, eine Absenderdomain, die einer bekannten zum Verwechseln ähnelt, eine abweichende Antwortadresse, ein Link, dessen Text eine andere Adresse nennt als sein Ziel, oder eine Bankverbindung, die der Absender bisher nicht genannt hat. Mails mit „Vorsicht“ übernimmt WorkDiary nicht von selbst (kein Ticket, keine Eingangsrechnung); sie warten hier auf Ihre Entscheidung. Ausgenommen ist eine Warnung, die nur die Bankverbindung betrifft: Eine (etwa weitergeleitete) Rechnung nimmt dann ihren Weg, und die Zahlsperre hält sie im Zahllauf zurück, solange ihre IBAN nicht passt. Ausführbare oder getarnte Anhänge (etwa „rechnung.pdf.exe“ oder ein Name mit unsichtbaren Zeichen) sind gesperrt, auch als Datei in einem ZIP-Archiv: Sie lassen sich weder herunterladen noch übernehmen, bis jemand mit dem Recht „Gesperrte Mail-Anhänge freigeben“ sie freigibt; die Freigabe wird protokolliert, die Warnung bleibt stehen. Eine neue Bankverbindung prüfen Sie über eine Ihnen bekannte Telefonnummer des Absenders, nie über die Angaben in der Mail, und vermerken dann **Telefonisch geprüft**. Ohne Vermerk gilt eine erstmals genannte Bankverbindung nach 30 Tagen als bekannt, eine geänderte nie. Eine Eingangsrechnung, deren IBAN den bisherigen Angaben des Absenders oder einer anderen Adresse desselben Lieferanten widerspricht, nimmt der Zahllauf erst auf, wenn die IBAN an der Rechnung bestätigt ist. Von der IBAN zeigt WorkDiary nur die letzten vier Stellen. Als eigene Domains zählen die Ihrer Eingangspostfächer, Ihrer gemeinsamen Mailkonten und der Kontaktadresse für E-Rechnungen. Schreibt Ihre Organisation auch unter einer zweiten Endung (etwa „firma.com“ neben „firma.de“), tragen Sie diese auf der Seite „E-Mail-Eingang“ unter **Eigene Domains** ein (nur Organisations-Admins); sonst gelten Mails von dort als Nachahmung. Freemail-Anbieter und Domains Ihrer Kunden oder Lieferanten lehnt die Liste ab. Auch für eingetragene Domains warnt die Prüfung weiter, wenn eine Mail von einem fremden Server kommt oder eine Bankverbindung nennt.
