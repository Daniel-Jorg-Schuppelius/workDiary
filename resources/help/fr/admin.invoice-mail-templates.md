---
title: "Modèles d'e-mails de facturation"
topic: admin.invoice-mail-templates
version: 2
keywords:
    - modèle de mail
    - texte e-mail facture
    - envoi de facture par e-mail
    - courriel de facturation
    - variables
    - champs de fusion
    - objet du mail
    - modèle par défaut
audience:
    - admin
    - buchhaltung
related:
    - invoices.manage
    - admin.handbook
    - admin.notification-rules
    - admin.text-blocks
---

Les modèles d'e-mails de facturation définissent les textes des messages
d'envoi de factures ; un modèle comprend un nom, un objet ainsi qu'un
contenu HTML et un contenu texte. Vous pouvez **créer/modifier** des
modèles, **définir le modèle standard** (un seul par périmètre — en marquer
un nouveau retire la marque des autres), rechercher par nom ou objet et
supprimer. L'objet et le contenu acceptent des **variables** remplacées à
l'envoi, p. ex. `customer_name`, `invoice_number`, `due_date`, `total` ou
`company_name`. Les modèles sont propres à l'organisation ; leur gestion
exige la permission de gestion de la facturation, l'envoi lui-même se
faisant dans le module Factures.

**Blocs de texte :** `{{block:cle}}` insère un bloc de texte dans la langue de l'e-mail.
La boîte de dialogue énumère les blocs existants ; WorkDiary refuse une clé inconnue à
l'enregistrement. Tant qu'un modèle cite un bloc, celui-ci ne peut pas être supprimé.
