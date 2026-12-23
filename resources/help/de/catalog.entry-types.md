---
title: "Eintragstypen"
topic: catalog.entry-types
version: 2
keywords:
    - Eintragsarten
    - Auftragsarten
    - Einsatzarten
    - Servicearten
    - Störung
    - Wartung
    - Installation
    - Tagebuchtypen
    - Standarddauer
    - Pflichtfelder
    - Vorgabewerte
audience:
    - admin
related:
    - diary-entries.create
    - admin.classifications
    - catalog.activity-categories
    - glossary.core
---

Eintragstypen definieren die Arten von Tagebuch- und Auftragseinträgen,
etwa Service, Störung, Wartung oder Installation. Jeder Typ hat einen
eindeutigen Slug, eine Bezeichnung, ein Symbol und eine Farbe und liefert
die Voreinstellungen für neue Einträge.

Über die Pflicht- und Erlaubnis-Schalter legen Sie fest, ob ein Typ Kunde,
Adresse, Terminierung oder Tour verlangt und ob Priorität oder Tour
zulässig sind. Voreingestellter Status, Standard-Servicedauer und
Standard-Priorität werden beim Anlegen übernommen.

Inaktive Typen erscheinen nicht mehr in der Auswahl. Ein Typ, der noch von
Einträgen verwendet wird, kann nicht gelöscht werden; setzen Sie ihn in diesem
Fall inaktiv.

## Im Kundenportal

Bei eigenen Eintragstypen öffnet das Symbol mit der Zeitleiste den Dialog **Im
Kundenportal**:

- **Aufträge dieser Art im Portal als Stufenbalken zeigen**: Kunden sehen unter
  **Wo steht meine Sache?** Titel, Stufe und Ansprechpartner — keine Notizen und
  keine Beträge. Zusätzlich braucht der Kunde die Bereichsfreigabe dafür.
- **Stufen**: Jede Stufe fasst einen oder mehrere Status zusammen. Ohne eigene
  Stufen gelten „Eingegangen → In Bearbeitung → Erledigt“.
- **Nach einer Kundenfreigabe**: Status, auf den der Auftrag nach der Freigabe
  eines vorgelegten Dokuments geht (**In Bearbeitung** oder **Abgeschlossen**),
  oder **Status nicht ändern**.

Das Branchenprofil Steuerberatung bringt Stufen von „Unterlagen eingegangen“
bis „Bescheid da“ mit; sichtbar im Portal schalten Sie die Art selbst.
