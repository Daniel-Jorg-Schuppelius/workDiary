---
title: "Blocs de texte"
topic: admin.text-blocks
version: 1
keywords:
    - bloc de texte
    - texte standard
    - introduction
    - conclusion
    - conditions de paiement
    - texte de devis
    - texte de facture
    - texte de relance
    - texte d’e-mail
    - e-mail de relance
    - variable
    - formule d’appel
    - formule de politesse
audience:
    - admin
    - buchhaltung
related:
    - admin.invoice-mail-templates
    - quotes.overview
    - invoices.manage
    - finance.dunning
---

Les blocs de texte sont les textes récurrents de vos documents et e-mails :
introduction, conditions, conclusion, textes de ligne et textes d'accompagnement. Vous
les gérez une fois par langue ; à la création d'un document, les blocs standard
figurent déjà dans le texte.

## Créer un bloc

1. Saisissez un **nom**. La **clé** en est déduite et ne peut plus être modifiée.
2. Choisissez la **position** : introduction, conditions, conclusion, texte de ligne,
   texte d'e-mail ou relance.
3. Cochez les **types de document** concernés, par exemple devis et confirmation de
   commande.
4. Remplissez le texte dans au moins une langue. La langue des documents du client est
   déterminante. Si elle manque dans le bloc, le texte dans la langue de votre
   organisation s'applique.
5. Cochez **Standard** si le bloc doit préremplir les nouveaux documents. Plusieurs
   blocs standard d'une même position se suivent selon l'**ordre**. WorkDiary ne
   préremplit jamais les textes de ligne ; vous les choisissez dans la boîte de
   dialogue de la ligne.

L'**aperçu** affiche le texte avec des valeurs d'exemple dans chaque langue, ainsi
qu'un document d'exemple au format PDF.

## Variables

Les variables s'écrivent entre doubles accolades, par exemple `{{salutation}}` pour la
formule d'appel ou `{{due_date}}` pour l'échéance. La boîte de dialogue indique celles
qui existent pour chaque type de document. WorkDiary refuse une variable inconnue à
l'enregistrement. Ce qui est vide dans le document disparaît du texte.

## Ce qui se passe sur le document

- Le brouillon conserve le texte avec ses variables. **Modifier les textes** permet de
  l'adapter pour ce seul document, y compris avec un autre bloc.
- Le texte est figé à l'émission de la facture, à l'envoi du devis, à la confirmation
  de la confirmation de commande et à la livraison du bon de livraison.
- Une modification du bloc s'applique à partir du document suivant. Les documents
  existants gardent leur texte, brouillons compris.
- Les documents d'annulation ne portent aucun bloc de texte.

Si un logiciel de comptabilité attribue le numéro du document, l'introduction, les
conditions et la conclusion sont transmises avec lui. Le numéro n'est pas encore connu
à ce moment ; une variable pour le numéro du document y reste vide.

## E-mails, relances et rappels de paiement

- Le **texte d'e-mail** préremplit le texte d'accompagnement dans la boîte d'envoi.
- Dans les modèles d'e-mail, `{{block:cle}}` insère un bloc dans la langue de l'e-mail.
- **Relance** est le texte de l'e-mail envoyé depuis la liste de suivi des devis.
- Pour les **rappels de paiement**, un bloc peut valoir pour un seul **niveau de
  relance** ; il remplace alors les blocs généraux.
- Les blocs du type de document **Transmission à la comptabilité** figurent dans le
  justificatif d'une transmission.

## Suggestions, export et import

Un profil sectoriel apporte des blocs à titre de suggestion. Ils sont actifs, mais pas
standard ; un profil n'écrase jamais vos propres blocs. Sous **Transfert de données**,
vous pouvez exporter les blocs et les réimporter. Ils sont reconnus à leur clé.

Un bloc cité dans un modèle d'e-mail ne peut pas être supprimé, seulement désactivé.
La gestion requiert la même autorisation que les modèles d'e-mail.
