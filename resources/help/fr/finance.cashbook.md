---
title: "Livre de caisse"
topic: finance.cashbook
version: 2
keywords:
    - caisse
    - petite caisse
    - recettes en espèces
    - dépenses en espèces
    - comptage de caisse
    - clôture journalière
    - paiement en espèces
    - écart de caisse
    - brouillard de caisse
    - contre-passation
audience:
    - admin
    - geschaeftsfuehrung
modules:
    - module.kasse
related:
    - invoices.manage
---

Le **livre de caisse** documente les recettes et dépenses en espèces de façon
conforme GoBD (MVP-414). workDiary n'est pas un système de caisse (pas de POS,
pas d'obligation TSE).

- **Immuable** : les écritures reçoivent un numéro séquentiel et une chaîne de
  hachage ; modifier et supprimer sont techniquement impossibles.
- **Contre-écriture au lieu de suppression** : les corrections sont des
  contre-écritures avec motif obligatoire ; l'original est conservé.
- **Clôture journalière** : comptage avec attendu/compté/écart ; ensuite toutes
  les écritures jusqu'à la date de clôture sont verrouillées.
- **Paiement en espèces** : une recette peut référencer une facture — la
  couverture totale la marque comme payée.
- Le livre de caisse fait partie de l'**export GoBD Z3** (kassenbuch.csv).

## Livre de caisse et comptabilité locale

Si l’organisation tient la comptabilité locale, les pièces de caisse
apparaissent dans la boîte de saisie. Les règles suivantes s’appliquent :

- **Net et taxe séparés :** Une recette ou une dépense en espèces avec un taux
  de taxe comptabilise le montant net sur le compte de produits ou de charges
  et la taxe sur le compte de taxe.
- **Paiement en espèces d’une facture :** Si la recette nomme une facture,
  elle solde la créance de cette facture et ne comptabilise pas un second
  produit. Si la facture n’est pas encore comptabilisée, la pièce de caisse
  attend dans la boîte de saisie avec l’indication de comptabiliser d’abord la
  facture.
- **Annulation :** La contre-écriture d’une pièce de caisse comptabilise les
  mêmes comptes que sa pièce d’origine avec le signe inverse ; l’annulation
  d’une recette reprend donc le produit.
- **Dépense antidatée :** Une dépense portant une date antérieure est refusée
  si elle rendait le solde de caisse négatif à un jour ultérieur.
- **Apport et retrait :** Comptabilisez les espèces venant de la banque ou
  versées à la banque comme virement interne depuis la pièce de caisse ; la
  pièce est alors liée au mouvement bancaire et n’est pas comptabilisée
  séparément.
