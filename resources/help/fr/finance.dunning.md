---
title: "Relances"
topic: finance.dunning
version: 3
keywords:
    - lettre de relance
    - rappel de paiement
    - relance client
    - niveau de relance
    - frais de relance
    - intérêts de retard
    - factures échues
    - factures impayées
    - recouvrement
    - retard de paiement
    - délai de grâce
audience:
    - admin
    - buchhaltung
modules:
    - module.finance
related:
    - invoices.manage
    - finance.reconciliation
    - finance.open-times
    - admin.text-blocks
---

Les relances suivent les **factures impayées** sur trois niveaux au maximum.
Deux voies : la **relance individuelle** depuis la facture et la **campagne
de relance**, qui reprend d’un coup tous les postes échus.

## Ce qu’une relance est — et n’est pas

Une relance est une **lettre, pas une pièce comptable**. Elle ne crée
**aucune écriture** ni nouvelle facture ; elle modifie seulement le statut de
relance de la facture existante. C’est important pour le rapprochement : le
montant ouvert reste le même, même après le troisième niveau.

**Les intérêts de retard sont indiqués, non comptabilisés.** Si un taux
supérieur à zéro est configuré, le système le calcule au jour près depuis
l’échéance (base 365 jours) et l’indique dans la lettre. Savoir s’il sera
effectivement réclamé relève de la comptabilité — c’est pourquoi aucune
créance n’en découle.

## Niveaux et délai de grâce

Les jours de grâce, les frais et le délai de paiement par niveau proviennent
des réglages de l’organisation. Le délai de grâce évite qu’une facture soit
relancée le lendemain de son échéance alors que le virement est encore en
route.

## Avant de relancer

Vérifiez le **rapprochement bancaire**. La relance évitable la plus fréquente
part vers quelqu’un qui a payé depuis longtemps — l’encaissement n’avait
simplement pas encore été affecté.

## Textes de la relance

L'introduction et la conclusion de la lettre de relance ainsi que le texte de l'e-mail
proviennent des blocs de texte du type de document **Relance**. Un bloc peut valoir
pour un seul niveau de relance. Dans la boîte de dialogue de relance d'une facture, les
textes peuvent être modifiés ; la relance groupée utilise les blocs standard du niveau
concerné. Sans blocs de texte, le texte standard habituel est conservé.

## Blocage de relance

Une facture avec **blocage de relance** n'est relancée ni individuellement ni
dans une campagne de relance. Le blocage naît de trois façons : posé à la main
avec un motif sur la facture, via **Marquer comme litigieux** sur le poste
ouvert, et par un **Passage en perte** de la créance comme irrécouvrable.
WorkDiary lève lui-même les deux derniers dès que la mention est levée ou que le
passage en perte est contre-passé ; un blocage posé à la main n'est levé que par vous.
Une créance passée en perte peut toujours être recouvrée par une agence de
recouvrement, mais plus par les niveaux de relance.
