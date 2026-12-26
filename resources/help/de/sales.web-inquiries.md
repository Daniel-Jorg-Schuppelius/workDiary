---
title: "Website-Anfragen"
topic: sales.web-inquiries
version: 1
keywords:
    - Website-Anfrage
    - Anfrageformular
    - Kontaktformular
    - Einbettung
    - iframe
    - Eingangsbestätigung
    - Absage
    - Datenschutzhinweis
    - Aufnahmebogen
    - Link
audience: []
modules:
    - module.vertrieb
related:
    - sales.leads
    - sales.lead-intakes
    - admin.text-blocks
---

Über ein **Anfrageformular** fragen Interessenten auf Ihrer Website an; jede
Einsendung wird ein **Lead** mit der Herkunft „Website“. Ein Dienst Dritter
(Captcha, Formularanbieter) ist dafür nicht nötig.

## Formular anlegen

**Einstellungen → Regeln & Prozesse → Anfrageformulare der Website** (Recht
„Anfrageformulare der Website verwalten“). Jedes Formular fragt Vorname,
Nachname, Firma, E-Mail, Telefon, Nachricht und die Einwilligung ab; dazu
kommen eigene Felder aus dem Feldeditor, ohne Datei- und Unterschriftsfelder.

- **Zielteam:** Alle Mitglieder werden über neue Anfragen benachrichtigt, ohne
  Team die Person, die das Formular angelegt hat. Der Lead trägt das Team.
- **Textbausteine:** Eingangsbestätigung und Absage kommen aus den
  Textbausteinen der Arten „Website-Anfrage: Eingangsbestätigung“ und
  „Website-Anfrage: Absage“; ohne Auswahl gilt der Standardtext.
- **Datenschutzhinweis:** Ohne ihn lässt sich das Formular nicht aktivieren.
  Der Text steht über der Einwilligung und wird mit jeder Anfrage gespeichert.
- **Erlaubte Einbettungs-Domains:** eine https-Adresse je Zeile. Nur diese
  Seiten dürfen das Formular einbetten; ohne Eintrag lässt es sich nur direkt
  aufrufen.

Die Liste bietet den **Link** und den **Einbettungscode** (iframe) zum
Kopieren. Die Adresse enthält einen langen Zufallsschlüssel.

## Schutz vor Automaten

Das Formular arbeitet ohne Cookies. Ein für Menschen unsichtbares Feld, eine
Mindestzeit von drei Sekunden zwischen Aufruf und Absenden (ein verschlüsselter
Zeitstempel, je Aufruf nur einmal gültig) und eine Drosselung je Adresse und je
Formular halten Automaten ab. Erkannte Automaten sehen dieselbe Dankeseite —
ein Lead entsteht nicht.

## Eingang

Der Lead übernimmt Name, Firma, E-Mail, Telefon und Nachricht; alle Angaben
samt Formularfeldern bleiben als **Angaben bei Eingang** eingefroren. Gibt es
schon Kunden oder Leads mit derselben Adresse, zeigt der Lead den Hinweis.
Die **Eingangsbestätigung** an den Absender nennt nur Formular und
Unternehmen, nie seine eigenen Angaben, und geht je Adresse höchstens zweimal
am Tag hinaus.

## Annehmen oder absagen

Am Lead stehen **Annehmen** und **Absagen**:

- **Annehmen** öffnet die Aufnahmeakte (oder legt sie an) und setzt den Lead auf
  „Qualifiziert“.
- **Absagen** öffnet die Mail aus dem Textbaustein als Vorschau; Sie prüfen und
  ändern den Text vor dem Senden. Danach ist der Lead verworfen, die Mail steht
  in den Kommunikationsnotizen, und die Löschfrist läuft: Nach ihrem Ablauf
  werden die Angaben samt eingefrorener Anfrage entfernt.

## Aufnahmebogen über Link

In der Aufnahmeakte erzeugt **Link erzeugen** einen befristeten Link (Vorgabe
14 Tage, höchstens 60), auf Wunsch gleich per E-Mail an den Lead. Die Adresse
erscheint einmal zum Kopieren; gespeichert ist nur ihr Abdruck. Ein neuer Link
widerruft den alten, **Widerrufen** sperrt ihn sofort.

Der Interessent sieht nur die **freigegebenen Felder** der aktiven Prüfpakete,
keine internen Felder und keine Angaben anderer Leads. Jede Angabe wird beim
Verlassen des Feldes gespeichert. Unterlagen lädt er als PDF, JPG oder PNG hoch
(höchstens 10 MB je Datei); hochgeladene Dateien sieht er danach nicht mehr.
Die **Ausweiskopie** gibt es nur mit dem GwG-Paket, und intern sehen sie nur
Personen mit dem Recht für Ausweisangaben. Schon erfasste enge Angaben zeigt die
Seite nicht wieder an.

Mit **Abschließen** endet der Link; die zuständige Person erhält eine
Benachrichtigung ohne Inhalte. Prüfung und Entscheidung bleiben intern.
Widerrufene, abgelaufene oder abgeschlossene Links zeigen nur eine leere Seite.

## Datenschutz

Die Auskunft nach Art. 15 DSGVO enthält die Angaben bei Eingang und die
Angaben des Aufnahmebogens; die Anonymisierung des Leads löscht beides und
die Links.
