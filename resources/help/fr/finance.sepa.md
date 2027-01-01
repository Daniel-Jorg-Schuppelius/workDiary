---
title: "Paiements sortants SEPA"
topic: finance.sepa
version: 5
keywords:
    - virement groupé
    - lot de paiements
    - fichier de virement
    - SEPA XML
    - payer les fournisseurs
    - régler les factures
    - escompte
    - prélèvement
    - mandat de prélèvement
    - identifiant créancier
    - ICS
    - référence unique de mandat
    - RUM
audience: []
modules:
    - module.finance
related:
    - finance.incoming-invoices
    - invoices.manage
    - contacts.manage
---

L’ordre de paiement regroupe les factures fournisseurs validées en un
virement groupé SEPA. workDiary produit un **fichier, pas un ordre de
paiement** : le paiement est déclenché dans le programme bancaire, avec sa
propre autorisation.

**Proposition de paiement :** La liste contient toutes les factures
fournisseurs ouvertes validées pour paiement. Pour chacune, la date
d’exécution la plus avantageuse est proposée — la date d’escompte tant
qu’elle est atteignable, sinon l’échéance. Le montant est alors déjà réduit
de l’escompte. Chaque position est décochable ; une facture sans IBAN,
avec un IBAN non valide ou sans nom du bénéficiaire s’affiche comme bloquée et
n’entre pas dans l’ordre. Ce que le rapprochement
connaît déjà comme payé n’est pas proposé une seconde fois : un paiement partiel
réduit le montant, une facture entièrement payée disparaît. Les factures en devise
sont bloquées, car le virement SEPA est en euros ; effectuez-les dans le programme
bancaire.

**GiroCode et PDF groupé :** Si l’IBAN du GiroCode d’une facture diffère de
la facture ou des données de base du fournisseur, la position est bloquée
jusqu’à ce qu’une personne habilitée à valider confirme l’écart via
**Confirmer l’IBAN** ; la validation d’un ordre le vérifie à nouveau. Si
l’écart n’apparaît qu’après la composition de l’ordre, **Confirmer l’IBAN**
figure sur la position de l’ordre ; il n’est pas nécessaire de la retirer. Un PDF
groupé dont les limites de facture ne sont pas encore décidées n’est pas payé.

**Trois étapes :** composer (brouillon) → valider → exporter. La validation
est un droit distinct : qui compose l’ordre n’a pas nécessairement le droit
de le valider. Après l’export, l’ordre est immuable ; l’annulation n’est
possible qu’avant et rend les factures de nouveau payables. Avant la validation,
workDiary vérifie qu’un fichier valide peut être produit ; sinon, l’ordre reste un
brouillon et le message en donne la raison. Les accents et caractères spéciaux des
noms et des motifs sont transcrits pour la banque (« ä » devient « ae »).

**Retenue :** Des positions peuvent être ramenées à un montant inférieur tant
que l’ordre est un brouillon — par exemple pour une retenue de garantie
envers le fournisseur. Un montant réduit exige un motif ; montant facturé et
montant payé figurent alors côte à côte.

**Preuve :** Le fichier produit est archivé comme document confidentiel et
son empreinte SHA-256 conservée sur l’ordre. Une seconde récupération renvoie
le même fichier — jamais un nouveau avec un identifiant de message différent,
que la banque pourrait interpréter comme un second paiement.

**Mandats et prélèvement :** Pour le prélèvement, le registre des mandats
conserve la référence, la date de signature et le type (ponctuel/récurrent).
Un mandat n’est jamais supprimé mais révoqué — la révocation prouve à partir
de quand le prélèvement n’était plus autorisé. Après 36 mois sans
prélèvement, un mandat est caduc. Le délai de préavis est de cinq jours
ouvrés bancaires pour le premier prélèvement et de deux pour les suivants. Le
prélèvement exige l’identifiant créancier de l’organisation (paramètre « identifiant créancier » dans le registre des
paramètres).

**Module complémentaire :** La production du fichier relève du module payant
de formats bancaires. Sans lui, l’ordre de paiement et le registre des
mandats restent utilisables ; seul l’export manque.

Un prélèvement peut se rapporter à une facture ouverte du client du mandat :
« Encaisser par prélèvement » sur la facture ouvre l'encaissement avec montant
et libellé préremplis. Avec la référence de facture, la prévision de trésorerie
ne compte le montant qu'une fois — dans l'ordre de paiement et non en plus
comme créance ouverte.

## Expiration après 36 mois

Selon le règlement SEPA, un mandat devient caduc si aucun prélèvement n'a été présenté pendant 36 mois. Le délai court à partir du dernier prélèvement ; si un mandat n'a jamais été utilisé, il court à partir de la date de signature. Le traitement des paiements n'utilise déjà plus un tel mandat ; le contrôle quotidien des échéances le passe en outre à **Expiré** et le consigne dans le journal. Pour d'autres prélèvements, obtenez un nouveau mandat.

## Lien avec l’ordre, escompte et prélèvement

- **Pièces à payer :** La proposition de paiement ne contient que des pièces
  à payer. Les avoirs du fournisseur, les relances et les autres types de
  pièces sans montant à payer n’y figurent pas.
- **Positions écartées :** Si l’ordre ne reprend pas une facture choisie, le
  message la nomme avec le motif : non validée pour le paiement, pas une pièce
  à payer ou déjà dans un ordre dont le paiement est encore attendu.
- **Liée jusqu’à l’affectation :** Une facture d’un ordre exporté reste liée
  jusqu’à ce que son paiement soit affecté dans le rapprochement des
  paiements. D’ici là, la proposition de paiement ne la présente plus.
  Ensuite, le reste d’un paiement partiel redevient payable. La prévision de
  trésorerie compte elle aussi l’ordre jusqu’à cette affectation.
- **Escompte au jour d’exécution :** C’est le jour d’exécution de l’ordre qui
  décide si l’escompte s’applique, non le jour de sa composition. Si le délai
  d’escompte est dépassé au jour d’exécution, la position est retenue :
  ajustez le montant ou retirez la position.
- **Prélèvement pour une facture :** Le prélèvement porte au plus sur le
  montant ouvert, uniquement en euros et pas à côté d’un prélèvement en cours
  de la même facture. Si la facture figure déjà dans un ordre de prélèvement,
  le message indique son statut et son jour d’exécution.
- **Mandat :** Avec le fichier, le prélèvement compte sur le mandat : le
  prochain prélèvement est récurrent, et les 36 mois courent à partir de ce
  jour. Un mandat ponctuel porte exactement un prélèvement. Si un mandat est
  révoqué, expiré ou épuisé, aucun fichier n’est créé tant que vous n’avez pas
  retiré la position ou annulé l’ordre.
