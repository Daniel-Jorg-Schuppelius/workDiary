---
title: "Eigene Felder"
topic: admin.custom-fields
version: 2
keywords:
    - Zusatzfelder
    - benutzerdefinierte Felder
    - individuelle Felder
    - Freifelder
    - Custom Fields
    - zusätzliche Felder
    - Feld hinzufügen
    - weitere Felder
    - Formular erweitern
    - Merkmale
audience:
    - admin
related:
    - admin.handbook
    - admin.branch-profiles
    - contacts.manage
---

Unter **Eigene Felder** erweitern Sie Kunden, Aufträge, Assets, Artikel und
Projekte um Felder, die Ihre Organisation zusätzlich benötigt — etwa eine
Kundennummer des Energieversorgers, ein Prüfintervall am Asset oder eine
Kostenstelle am Projekt.

Je Träger pflegen Sie eine Feldliste: Bezeichnung, Typ (Text, Zahl, Datum,
Auswahl, Checkbox, Skala, …), Pflicht, Optionen, Einheit und Wertebereich.
Die Felder erscheinen im Formular des Trägers als Abschnitt „Weitere
Felder", auf der Detailseite und in Exporten; die Suche findet auch die
Textwerte dieser Felder.

Hinweise:

- **Deaktivieren statt löschen**: Sind bereits Werte erfasst, schalten Sie
  die Feldliste ab — die gespeicherten Werte bleiben erhalten und können
  später wieder eingeblendet werden. Das gilt auch, wenn der Datensatz
  in der Zwischenzeit gespeichert wird.
- **Ein einzelnes Feld entfernen**: Seine Werte bleiben gespeichert, sind aber
  nirgends mehr zu sehen – nicht im Formular, nicht in der Suche, nicht im
  Export. Legen Sie das Feld mit derselben Bezeichnung wieder an, sind sie
  wieder da. Passt ein Wert nicht zum neuen Typ, bleibt das Feld leer, bis Sie
  einen neuen eintragen. Ein anderes Feld zeigt die alten Werte nie. Die
  Auskunft nach Art. 15 DSGVO nennt sie weiter als „nicht mehr geführtes
  Feld“; die Anonymisierung löscht sie mit.
- **Schlüssel entstehen aus der Bezeichnung** und bleiben stabil, auch wenn
  Sie die Bezeichnung später ändern.
- **Branchenprofile** bringen passende Felder mit; eigene Felder werden
  dabei nie überschrieben.
- Datei-, Foto- und Unterschriftsfelder gibt es hier nicht — dafür stehen
  Anhänge und Formulare zur Verfügung.

**Liste, Export und Suche:** Eigene Felder gibt es für Kunden, Lieferanten, Leads, Aufträge, Assets, Artikel und Projekte. Felder mit Listenspalte erscheinen in der jeweiligen Übersicht. Der CSV-Export von Kunden, Lieferanten und Aufträgen hängt die Felder als Spalten an; die globale Suche findet die Werte so, wie sie angezeigt werden — auch Auswahl, Datum und Zahl. Die Datenübertragung zum Wiedereinlesen enthält keine eigenen Felder.
