---
title: "Textbausteine"
topic: admin.text-blocks
version: 1
keywords:
    - Textbaustein
    - Standardtext
    - Einleitungstext
    - Schlusstext
    - Zahlungsbedingungen
    - Angebotstext
    - Rechnungstext
    - Mahntext
    - Mailtext
    - Nachfass-Mail
    - Platzhalter
    - Anrede
    - Grußformel
audience:
    - admin
    - buchhaltung
related:
    - admin.invoice-mail-templates
    - quotes.overview
    - invoices.manage
    - finance.dunning
---

Textbausteine sind die wiederkehrenden Texte Ihrer Belege und Mails: Einleitung,
Bedingungen, Schluss, Positionstexte und Begleittexte. Sie pflegen sie einmal je
Sprache; beim Anlegen eines Belegs stehen die Standardbausteine schon im Text.

## Einen Baustein anlegen

1. **Name** vergeben. Der **Schlüssel** entsteht daraus von selbst und lässt sich
   später nicht mehr ändern.
2. **Position** wählen: Einleitung, Bedingungen, Schluss, Positionstext, Mailtext
   oder Nachfassen.
3. **Belegarten** ankreuzen, für die der Text gilt, etwa Angebot und
   Auftragsbestätigung.
4. Den Text mindestens in einer Sprache ausfüllen. Maßgeblich ist die Belegsprache
   des Kunden. Fehlt sie im Baustein, gilt der Text in der Sprache Ihrer
   Organisation.
5. **Standard** ankreuzen, wenn der Baustein neue Belege vorbelegen soll. Mehrere
   Standardbausteine einer Position stehen untereinander, nach der **Reihenfolge**.
   Positionstexte belegt WorkDiary nie von selbst vor; Sie wählen sie im Dialog der
   Position aus.

**Vorschau** zeigt den Text mit Beispielwerten in jeder Sprache, dazu einen
Beispielbeleg als PDF.

## Platzhalter

Platzhalter stehen in doppelten geschweiften Klammern, etwa `{{salutation}}` für die
Briefanrede oder `{{due_date}}` für das Fälligkeitsdatum. Der Dialog listet auf,
welche es je Belegart gibt. Einen unbekannten Platzhalter lehnt WorkDiary beim
Speichern ab. Was im Beleg leer ist, entfällt im Text.

## Was am Beleg passiert

- Der Entwurf hält den Text mit Platzhaltern. Unter **Texte bearbeiten** passen Sie
  ihn für diesen einen Beleg an, auch mit einem anderen Baustein.
- Beim Ausstellen der Rechnung, beim Versand des Angebots, beim Bestätigen der
  Auftragsbestätigung und beim Ausliefern des Lieferscheins steht der Wortlaut fest.
- Eine Änderung am Baustein gilt ab dem nächsten Beleg. Vorhandene Belege behalten
  ihren Text, auch Entwürfe.
- Stornobelege tragen keine Texte aus Bausteinen.

Vergibt ein Buchhaltungsprogramm die Belegnummer, gehen Einleitung, Bedingungen und
Schluss mit hinüber. Die Nummer steht zu diesem Zeitpunkt noch nicht fest; ein
Platzhalter für die Belegnummer bleibt dort leer.

## Mails, Nachfassen und Mahnungen

- **Mailtext** belegt den Begleittext im Versanddialog vor.
- In den Mail-Vorlagen setzt `{{block:schluessel}}` einen Baustein in der Sprache
  der Mail ein.
- **Nachfassen** ist der Text der Nachfass-Mail aus der Nachfassliste.
- Bei **Mahnungen** kann ein Baustein für eine einzelne **Mahnstufe** gelten; er
  verdrängt dann die allgemeinen.
- Bausteine der Belegart **Übergabe an die Buchhaltung** stehen im Abrechnungsnachweis
  einer Übergabe.

## Vorschläge, Export und Import

Ein Branchenprofil bringt Bausteine als Vorschläge mit. Sie sind aktiv, aber kein
Standard; eigene Bausteine überschreibt ein Profil nie. Unter **Datentransfer**
lassen sich die Bausteine exportieren und wieder einlesen. Erkannt werden sie am
Schlüssel.

Ein Baustein, den eine Mail-Vorlage nennt, lässt sich nicht löschen, nur
deaktivieren. Die Verwaltung erfordert dieselbe Berechtigung wie die Mail-Vorlagen.
