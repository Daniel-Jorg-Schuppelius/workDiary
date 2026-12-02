---
title: "Meldeportal konfigurieren"
topic: whistleblowing.portal
version: 2
keywords:
    - Hinweisgeberportal
    - Whistleblower-Portal
    - Portal aktivieren
    - anonyme Meldungen erlauben
    - vertrauliche Meldungen
    - Portal-Link
    - Link erneuern
    - Aufbewahrungsfrist
    - Einleitungstext
    - HinSchG
    - Hinweisgebersystem einrichten
audience:
    - admin
modules:
    - module.compliance
related:
    - whistleblowing.cases
    - whistleblowing.report
    - admin.security
    - privacy.overview
---

Hier konfigurieren Sie das öffentliche Meldeportal Ihrer Organisation
(`/compliance/portal`). Pro Organisation gibt es genau ein Portal.
Die Verwaltung erfordert die Berechtigung
**whistleblowing.settings.manage** sowie die Zwei-Faktor-
Authentifizierung der Meldestelle.

Einstellungen:

- **Aktiv (`is_enabled`)**: schaltet das öffentliche Portal frei.
- **Anonyme Meldungen zulassen**: erlaubt Meldungen ohne jede
  Identitätsangabe.
- **Vertrauliche Meldungen zulassen**: erlaubt Meldungen mit
  vertraulich behandelter Identität.
- **Einleitungstext** und **Standardsprache** für die Melder-Sicht.
- **Aufbewahrung (Monate)**: Frist für die kontrollierte Löschung
  abgeschlossener Fälle.

**Portal-Link (Slug)**: Der öffentliche Link enthält einen zufälligen
Slug (z. B. `wb-xxxxxxxxxxxx`) und ist **nicht** aus dem
Organisationsnamen ableitbar. Über **Link rotieren** erzeugen Sie
einen neuen Slug.

Risiko: Nach dem Rotieren sind **bereits verteilte Links sofort
ungültig**. Verwenden Sie das nur, wenn ein Link nicht mehr genutzt werden
soll, und kommunizieren Sie den neuen Link anschließend aktiv.

**Sprachen**: Die **Standardsprache** bestimmt, in welcher Sprache das Portal erscheint. Unter **Weitere Sprachen** wählen Sie, auf welche Sprachen die meldende Person umschalten kann; ohne Auswahl gibt es keine Umschaltung. Die gewählte Sprache gilt auch im geschützten Postfach.

**Externe Meldewege**: Das Portal weist immer darauf hin, dass neben der internen Meldestelle externe Meldestellen der Behörden offenstehen. Tragen Sie die für Ihre Organisation zuständigen Stellen mit Bezeichnung und Internetadresse ein; sie erscheinen als Liste im Portal.

**Stand des Datenschutzhinweises**: Die Angabe erscheint unter dem Einleitungstext, damit erkennbar ist, welche Fassung gilt.

**Aufbewahrung**: Die hier eingestellten Monate gelten für jeden Fall, der ab jetzt abgeschlossen wird. Bereits abgeschlossene Fälle behalten ihre beim Abschluss gerechnete Frist.
