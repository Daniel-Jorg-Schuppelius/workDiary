---
title: "Ordres de fabrication"
topic: manufacturing.orders
version: 7
keywords:
    - ordre de production
    - nomenclature
    - recette
    - besoins en matières
    - MRP
    - déclaration de production
    - rebut
    - sous-traitance
    - documents douaniers
    - facture pro forma
    - facture commerciale
    - bon de livraison
    - étiquette d'expédition
    - statut de l'envoi
    - annuler une expédition
    - documents liés
    - chaîne de documents
    - numéro de bon de livraison
audience: []
modules:
    - module.lager
related:
    - manufacturing.work-centers
    - procurement.orders
    - articles.master
    - inventory.stock
---

Les ordres de fabrication modélisent la production d'un article à partir de
sa nomenclature ou recette : seuls les articles marqués fabricables sont
sélectionnables, et le système déduit le besoin en matières de la quantité
cible, de la variante et de la nomenclature. La libération fige un snapshot
de la nomenclature, si bien que des modifications ultérieures n'affectent
plus l'ordre en cours. Le déroulement suit une machine à états (brouillon,
libéré, en cours, en attente, bloqué, terminé, annulé) : « **Réserver** »
bloque la matière sur le stock, le démarrage journalise l'exécution, les
déclarations partielles saisissent les quantités produites, bonnes, rebutées
et à retoucher, et « **Livrer** » entre les produits finis en stock (variante
et entrepôt requis). Depuis la page de détail, l'ordre peut être affecté à un
poste de travail ou sous-traité à un fournisseur (crée une commande) ; la
vue de planification montre le calcul des besoins multi-niveaux (MRP) et
les indicateurs qualité. L'annulation est irréversible ; créer, déclarer et
livrer exigent le droit **Enregistrer des mouvements de stock**.

**Consommation de matériel valorisée :** la consommation de matériel comptabilisée — via la réservation ou, sans elle, directement depuis le magasin — sort selon la méthode de valorisation de l’article : FIFO et FEFO consomment les couches de valorisation, le coût moyen pondéré réduit son registre. Le mouvement de stock cite l’ordre comme pièce, et le coût matière réel de la ligne est le coût de cette sortie ; il entre dans le calcul de revient a posteriori. Le matériel issu du stock de tiers reste non valorisé.

**Entrée valorisée du produit fini :** la quantité bonne d’une déclaration entre en stock à son coût de production — consommation réelle de matériel plus temps de travail au taux interne, divisés par la quantité bonne. En cas de déclarations partielles, chaque déclaration comptabilise l’augmentation depuis la précédente, de sorte que toutes les entrées ensemble correspondent au coût de production de l’ordre. Le temps de travail saisi seulement après la dernière déclaration reste hors de la valeur du stock.

## Clôturer, mettre en attente, bloquer

Un ordre en cours n’affiche dans l’en-tête que les actions que son statut
autorise :

- **Clôturer** : termine un ordre *en cours*. Ce n’est possible qu’une fois
  une **quantité conforme** déclarée ; sinon un message s’affiche. La
  clôture enregistre la date de fin, fige le **justificatif de fabrication**
  et libère les réservations de matières non consommées. L’ordre ne peut
  ensuite plus être modifié et entre dans le **calcul a posteriori** de
  l’article.
- **Mettre en attente** : interrompt l’ordre, par exemple jusqu’à l’arrivée
  de la matière.
- **Bloquer** : arrête l’ordre, par exemple en cas de problème de qualité.
- **Reprendre** : remet un ordre en attente ou bloqué à l’état *en cours*.
  L’exécution de procédure lancée au démarrage se poursuit.

Clôturer, mettre en attente, bloquer et reprendre exigent le droit
**Enregistrer des mouvements de stock**.

## Expédition sur la livraison

Avec une connexion d'expédition active (voir « Connexions d'expédition DHL,
UPS et FedEx »), vous créez sur une livraison avec client, via **Expédier**, un
ordre d'expédition avec son étiquette. La livraison affiche ensuite le statut,
par exemple **Expédition : Étiquette créée**, avec le transporteur et le numéro
de suivi. En survolant le statut avec la souris, vous voyez quand il a été
vérifié pour la dernière fois auprès du transporteur. À côté du statut se
trouvent :

- **Télécharger l’étiquette** : télécharge de nouveau l'étiquette d'expédition.
- **Consulter le statut de l’envoi** : interroge immédiatement le transporteur
  sur la situation actuelle – plus disponible pour **Livré** ou **Annulé**.
  WorkDiary vérifie en outre régulièrement les envois ouverts de lui-même.
- **Annuler l’expédition** : uniquement au statut **Brouillon** ou **Étiquette
  créée** et après confirmation. L'étiquette devient invalide. Vous pouvez
  ensuite créer un nouvel ordre d'expédition, et les colis de la livraison
  redeviennent modifiables.

Créer un ordre d'expédition, consulter le statut de l'envoi et annuler
l'expédition exigent le droit **Enregistrer des mouvements de stock**.

## Documents douaniers pour les envois hors de l’UE

Pour chaque livraison avec destinataire, « Documents douaniers » crée une
facture commerciale (en cas de vente) ou une facture pro forma (cadeau,
échantillon, marchandises retournées, réparation et autres motifs) au format
PDF. La boîte de dialogue indique si la destination se trouve hors de l’UE et
enregistre le motif choisi sur la livraison. Le document indique la
désignation, la nomenclature douanière, le pays d’origine, la quantité, le
poids net et la valeur ; le poids brut et le nombre de colis proviennent des
colis saisis. Renseignez la nomenclature douanière, le pays d’origine et le
poids net sur l’article, et le numéro EORI de l’expéditeur dans les paramètres
de l’organisation. S’il manque une donnée, la boîte de dialogue l’indique et
ne crée pas de document. Les documents douaniers ne remplacent pas une
déclaration d’exportation électronique.

La page **Bons de livraison** liste toutes les livraisons de la période choisie
— avec PDF du bon, envoi par e-mail, documents douaniers et état d'expédition,
sans passer par chaque ordre de fabrication. Le filtre « Non expédiées » montre
ce qui attend encore une étiquette.

Chaque livraison crée un bon de livraison comme document distinct avec un
numéro de la plage « Bon de livraison » (**Plages de numéros**). Si un
logiciel de comptabilité attribue le numéro et refuse la transmission, la
sortie de stock reste et le bon de livraison reste un brouillon ; **Livrer**
sur sa page réessaie. Les bons de livraison antérieurs à ce changement
gardent leur numéro `LS-…`.

## Documents liés

En bas de page, **Documents liés** liste tous les documents rattachés à
celui-ci : le devis et ses versions, les factures, acomptes et la facture
finale, avoirs et annulations, bons de livraison, ordres de fabrication et
transmissions. Si un logiciel de comptabilité a repris un document, son
équivalent y figure avec le numéro du logiciel. Les liens signalés par le
logiciel lui-même, par exemple un acompte créé dans Lexoffice, apparaissent
aussi. La colonne **Lien** indique ce que le document représente pour
celui-ci ; « via … » nomme le document par lequel le lien existe.

## Livraison sans client et annulation

Une livraison sans client ne nécessite pas de facturation ; son statut de facturation affiche **Non requis**. Un ordre annulé clôture ses besoins de matériel manquant ouverts – ils n'alimentent plus les propositions de commande.

**Réserver de nouveau et consommer davantage :** « Réserver le matériel » crée une réservation supplémentaire pour une quantité théorique encore ouverte dès que du stock est présent. La consommation d’une ligne de matériel puise dans toutes les réservations ouvertes de l’ordre, la plus ancienne d’abord. Si vous consommez plus que la quantité réservée, le reste sort du stock libre ; s’il ne suffit pas, rien n’est enregistré. La clôture et l’annulation libèrent toutes les réservations ouvertes de l’ordre. Les réservations laissées par des clôtures ou annulations antérieures sont libérées par votre administrateur avec la commande `manufacturing:reservations:release-stale` (consultez d’abord `--dry-run`).

**Numéros de série à la livraison :** « Livrer » ouvre une fenêtre avec les numéros de série « En stock » de cette variante dans l’entrepôt de l’ordre. Vous cochez les numéros, vous les saisissez ou vous les scannez. Si l’article exige des numéros de série, choisissez-en exactement autant que la quantité, et la quantité est un nombre entier ; sinon le choix est facultatif. Les numéros choisis comptent ensuite comme livrés au client : les colis, le retour dans le portail client, le contrôle de garantie et le rappel les connaissent. S’il y a moins de numéros saisis que de marchandises en stock, saisissez les manquants dans la même fenêtre avec « Saisir des numéros de série ». Les appareils livrés avant cette règle sont encore « En stock » ; la fenêtre vous avertit s’il y a plus de numéros que d’unités. Comparez alors le numéro sur l’appareil.

**Numéros de série montés :** Si un matériel exige des numéros de série, l’enregistrement de la consommation ouvre une fenêtre avec le même choix. Les numéros choisis passent à « Monté » et figurent au matériel de l’ordre. Le choix est facultatif pour que la fabrication continue ; s’il manque des numéros, le message indique combien.
