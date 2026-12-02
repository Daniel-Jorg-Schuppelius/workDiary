---
title: "Stocks et scan"
topic: inventory.stock
version: 11
keywords:
    - état des stocks
    - entrée de marchandises
    - sortie de stock
    - transfert de stock
    - réservation
    - point de commande
    - stock minimum
    - bloquer un lot
    - gestion des lots
    - FEFO
    - scanner un code-barres
    - valeur du stock
    - coût d’entrée
audience: []
modules:
    - module.lager
related:
    - warehouses.manage
    - inventory.counts
    - inventory.labels
    - articles.master
---

La vue des stocks affiche, par emplacement, les quantités disponibles,
physiques et réservées des variantes, le prix moyen pondéré, la valeur de
stock et le seuil de réapprovisionnement. Avec le droit de mouvement, vous
saisissez des mouvements manuels (entrée, sortie, réservation, libération)
et définissez les stocks minimum et de réapprovisionnement ; les sorties
en négatif ne sont possibles que si vous les autorisez explicitement. Les
lots se gèrent dans la liste des lots (division et fusion possibles) ; la
vue de scan résout un code (numéro de série, lot, GTIN ou SKU) et
comptabilise directement une action (entrée, sortie, transfert). Tous les
mouvements sont inscrits dans le journal continu et sont irréversibles —
les corrections se font par contre-écritures.

Un lot peut être **bloqué** puis **libéré** dans la liste des lots — chaque
fois avec un motif ; les deux opérations figurent dans le journal d’audit. Le
stock d’un lot bloqué reste en entrepôt, mais la liste de préparation ne le
propose plus ; le fractionnement et la fusion ne sont possibles qu’après la
libération. Lors d’une fusion, le stock du lot source passe au lot cible par
contre-écritures (transfert sortie/entrée) ; le lot fusionné est ensuite clos
et n’accepte plus d’entrée.

**Sortie par lot.** Si l’entrepôt contient du stock en lots, le formulaire
de mouvement propose le champ « Lot (sortie) » : laissé vide, la sortie suit
FEFO (date limite la plus proche d’abord, comme sur la liste de
préparation) ; sinon, exactement le lot choisi est prélevé. Pour l’entrée,
la réservation et la libération, le champ est sans effet. Les articles
suivis par lot peuvent ainsi être prélevés tant que leurs lots couvrent la
quantité — le stock sans lot n’est pas prélevé pour eux ; l’entrée passe
toujours par la réception. Un transfert par scan emporte les lots vers
l’entrepôt cible ; un code de lot scanné comptabilise exactement ce lot.

**Blocage dans le stock.** Bloquer un lot comptabilise son stock dans
l’état « bloqué » : il reste en entrepôt, mais n’est plus compté comme
disponible et apparaît dans la vue des stocks dans la colonne « Bloqué ».
Un lot bloqué n’accepte aucune réception ; les retours et remises en stock
dans ce lot restent bloqués. La libération contre-passe le stock bloqué. La
division d’un lot est elle aussi une écriture : la quantité divisée passe
au nouveau lot dans le journal des mouvements.

**Nettoyer l’ancien stock.** Jusqu’en octobre 2026, les sorties ne
portaient pas de lot ; le stock d’un lot peut donc dépasser ce qui en reste
réellement. Votre administrateur le vérifie avec la commande
`inventory:lots:repair` : sans option, c’est une simulation avec un tableau
par lot (solde comptable, reste des couches de valorisation, écart) ; avec
`--apply`, elle reporte l’écart vers « sans lot » en valorisation FIFO ou
FEFO, le stock total restant inchangé. Elle ne contrôle pas les lots en prix moyen pondéré
— la valorisation n’y tient pas de couches par lot ; les lots bloqués ne sont
reportés qu’après leur libération.

**Aligner le registre de valorisation.** Jusqu’en novembre 2026, certaines entrées arrivaient en stock sans valeur (entrée manuelle, excédent d’inventaire, entrée en lot en prix moyen pondéré) ; le registre de valorisation peut donc être inférieur au stock. Votre administrateur le vérifie avec la commande `inventory:valuation-check` : un tableau par variante et dépôt avec le stock propre, la quantité du registre de valorisation et l’écart, sans valeurs. Avec `--align`, elle ajoute la quantité manquante sans mouvement de stock — au prix d’achat de la variante, sinon au prix moyen du dépôt. Cette valeur est estimée ; l’audit du dépôt enregistre la quantité et le coût unitaire. En FIFO et FEFO, la quantité ajoutée sort en premier, comme la plus ancienne. La commande signale aussi un registre de valorisation supérieur au stock, une moyenne nulle ou négative pour un stock positif et un registre tenu dans une autre devise que la devise par défaut de l’organisation. Avec `--repair` (à consulter d’abord avec `--dry-run`), elle abaisse au niveau du stock un registre qui le dépasse — en FIFO et FEFO, les restes de couches excédentaires sortent dans l’ordre de la méthode — et déduit du journal de stock une moyenne nulle ou négative, si le journal donne la même quantité que le registre. Les deux opérations figurent dans l’audit du dépôt ; rien n’est supprimé. Ce qui ne peut pas être déduit sans ambiguïté est seulement signalé. Avec FIFO et FEFO, `--repair` réduit les couches du lot auquel la quantité manque, lorsque le stock du lot et le reste des couches le désignent sans ambiguïté ; sinon les couches sortent dans l’ordre de la méthode, et le résultat l’indique. L’essai à blanc affiche le même verdict.

## Unités, journal de stock et paramètres

**Saisie dans une unité de l’article.** Si un article possède d’autres unités avec un facteur de conversion (par exemple 1 rouleau = 100 m), le formulaire de mouvement et la vue de scan proposent le choix **Unité** à côté de la quantité. Le mouvement est toujours enregistré dans l’unité de base ; la quantité saisie et son unité restent attachées au mouvement. L’arrondi est commercial, à quatre décimales. Une quantité qui vaut zéro dans l’unité de base et une unité non définie pour l’article sont refusées.

**Journal de stock.** L’onglet **Journal de stock** liste tous les mouvements avec la date, le dépôt, le type de mouvement, la quantité en unité de base et la colonne **Saisi comme** (quantité et unité saisies). La recherche, le dépôt et la période en haut restreignent la liste.

**Durée de conservation.** Si un article porte la propriété « durée de conservation requise », le stock n’accepte son entrée que par la réception de marchandises d’une commande, avec lot et date limite de consommation. Les entrées manuelles et par scan sont refusées. Un lot déjà connu apporte sa date. La notification de date limite liste les lots ayant du stock dans le journal de stock dont la date tombe dans le délai — quelle que soit la méthode de valorisation ; les lots épuisés ne sont pas signalés.

**Paramètres du stock.** Avec le droit de configuration du stock, vous ouvrez les **paramètres du stock** dans l’aperçu des stocks. Vous y choisissez la **méthode de valorisation** de l’organisation (coût moyen pondéré, FIFO ou FEFO) et le **moment de la réservation** en fabrication (à la libération ou au démarrage). Lors du passage à FIFO ou FEFO, le stock existant reçoit une couche initiale au prix moyen précédent. Le retour au coût moyen pondéré n’est possible que lorsqu’il ne reste plus de stock en couches, car la moyenne n’a pas été tenue à jour pendant cette période.

## Droits, réservations et numéros d’article

**Droits séparés.** Enregistrer des mouvements, compter l’inventaire, valider les écarts d’inventaire, modifier les réservations et compenser les écritures externes sont des droits distincts. Qui pouvait enregistrer conserve le comptage, la réservation et la compensation ; votre administrateur peut séparer les droits par rôle.

**Modifier une réservation.** Avec le droit sur les réservations, l’icône crayon d’une réservation active ouvre une fenêtre indiquant la quantité réservée, prélevée et ouverte. Vous y fixez la priorité (un nombre plus petit signifie une priorité plus élevée) et libérez une quantité partielle, par exemple pour l’attribuer à un autre ordre.

**Validation à quatre yeux.** Dans les paramètres du stock, vous pouvez activer la validation à quatre yeux des écarts d’inventaire, avec un seuil pour la valeur de stock de l’écart par ligne. À partir du seuil, la personne qui a compté ne valide pas. Le seuil et le valideur figurent dans le journal d’audit.

**SKU et GTIN.** Les paramètres du stock indiquent qui gère le numéro d’article, le SKU des variantes et le GTIN. Le choix se fait sur la page « Plages de numéros », plage « Article ». Si une gestion commerciale gère les numéros, les champs sont verrouillés dans la fiche article et arrivent avec la synchronisation.

**Stock négatif à quatre yeux :** si l’organisation exige, dans les paramètres de stock, une validation à quatre yeux pour les sorties en stock négatif, une sortie avec « Autoriser le stock négatif » devient une demande dans la boîte des validations. Elle n’est comptabilisée qu’après l’accord d’une autre personne disposant du droit « Autoriser les stocks négatifs » ; demandeur et valideur figurent dans le journal d’audit.

**Stock par type de propriété :** les sorties et les réservations vérifient le stock du type de propriété choisi. La marchandise du client, le stock en consignation, du fournisseur ou du projet dans le même entrepôt ne couvre pas une sortie du stock propre – et inversement. Après une sortie en stock négatif, l’entrée suivante compense d’abord le déficit ; seule la quantité qui reste réellement en entrepôt est ensuite valorisée, au prix de revient de cette entrée. Si une entrée compense un déficit, le journal de stock affiche à son mouvement l’écart de valorisation : quantité compensée × (prix de revient de l’entrée − coût des sorties antérieures) ; il n’est pas comptabilisé. Le livre de valorisation d’un entrepôt tient une seule devise par article : tant que le livre contient du stock, il la conserve ; un livre vide prend la devise par défaut de l’organisation. Une entrée dans une autre devise est convertie au taux mensuel du jour de l’écriture.

**Propriétaire du matériel client :** dans le formulaire de comptabilisation, vous choisissez le client comme propriétaire du matériel client. Les sorties et les réservations avec propriétaire ne vérifient que sa marchandise — celle d’un autre client ne les couvre pas — et une sortie en stock négatif est impossible avec un propriétaire. Sans propriétaire, le matériel client de l’entrepôt compte dans son ensemble, comme auparavant. Le journal de stock indique le propriétaire au mouvement.

**Stock de tiers dans la vue d’ensemble :** sous chaque variante, la vue d’ensemble du stock affiche le stock de tiers dans des lignes distinctes « dont … » – par type de propriété et, pour le matériel client, par propriétaire, avec la quantité disponible, physique et réservée. Les quantités sont comprises dans les chiffres de la variante ; le stock de tiers n’est pas valorisé. Un stock soldé n’apparaît pas.

**Consommation de matériel sur la feuille de temps :** le matériel lié à un article géré en stock comptabilise, lors de sa saisie sur la feuille de temps ou dans « Aujourd’hui », la sortie depuis l’entrepôt marqué « Par défaut » (s’il y en a plusieurs, le premier par nom). Le mouvement figure dans le journal de stock avec la quantité et l’unité saisies ; une modification comptabilise la différence, la suppression la remet en stock. Les règles de cette page s’appliquent : stock négatif uniquement avec le droit et, le cas échéant, quatre yeux, lots selon la date limite, numéros de série uniquement via l’entrepôt. Le matériel que vous sortiez jusqu’ici en plus ici ne se saisit désormais que sur la feuille de temps — sinon la sortie compte deux fois.

**Variante de la consommation de matériel :** si l’article comporte plusieurs variantes actives, la consommation comptabilise la variante choisie sur la feuille de temps, sans choix la variante par défaut. Un changement de variante remet l’ancienne en stock et sort la nouvelle.

**Valorisation des sorties :** les sorties de stock propre — dans le formulaire de comptabilisation, par scan, après une validation à quatre yeux, lors de la consommation de matériel en fabrication et lors de l’exécution d’une réservation — sont valorisées selon la méthode de l’article, comme les livraisons et la consommation de matériel : FIFO et FEFO consomment les couches de valorisation, le coût moyen pondéré réduit le registre des moyennes au prix moyen actuel. Les sorties de stock de tiers (client, consignation, fournisseur, projet) restent non valorisées. La sortie de stock dans le dossier client comptabilise elle aussi selon la méthode de l’article ; la suppression de l’affectation la remet en stock comme nouvelle couche au coût unitaire de la sortie en FIFO et FEFO, et dans le registre des moyennes au coût moyen pondéré.

**Valorisation des entrées :** une entrée en stock propre — dans le formulaire de comptabilisation et par scan — est valorisée comme la réception d’une commande fournisseur. Dans le champ **Coût d’entrée par unité**, vous saisissez le prix par unité saisie (par exemple par carton), avec une virgule ou un point ; il est comptabilisé par unité de base. Vide, le prix d’achat de la variante s’applique (à défaut celui de l’article), sans prix d’achat la moyenne actuelle du magasin et sans aucune valorisation zéro. Le prix s’entend dans la devise dans laquelle la valorisation tient l’article dans le magasin, sinon dans celle de l’organisation ; un prix d’achat dans une autre devise est converti au taux mensuel du jour de l’écriture. Si le taux manque, l’entrée est refusée : saisissez le taux dans la comptabilité sous « Règles comptables » → « Taux de change » ou indiquez le prix de revient. Le journal de stock affiche la valeur de chaque mouvement et, pour les entrées converties, le prix dans la devise de la pièce et le taux. En FIFO et FEFO, l’entrée crée une couche de valorisation ; au coût moyen pondéré, elle recalcule la moyenne. Les entrées en stock de tiers restent non valorisées. La réception de marchandises d’une commande dans un lot suit elle aussi la méthode : en prix moyen pondéré, elle entre dans le registre du prix moyen ; en FIFO et FEFO, elle devient une couche avec lot et date limite.

**Devise et cours à l’entrée :** si le coût d’entrée est exprimé dans une autre devise que le livre de valorisation, choisissez dans le formulaire de comptabilisation la **devise du prix** et indiquez dans le champ **Cours** les unités de cette devise pour 1 unité de la devise du livre (par exemple 1,0823 USD pour 1 EUR). Le cours indiqué prime sur le cours mensuel de la comptabilité et figure, avec le prix en devise du document, sur le mouvement de stock ; si le champ reste vide, le cours mensuel s’applique. Sans cours provenant du champ ou de la comptabilité, l’entrée est refusée ; elle n’est jamais enregistrée à 1:1. Vous pouvez ainsi enregistrer une entrée en devise étrangère même sans module financier. Sans devise choisie, la devise du livre de valorisation s’applique.

**Redistribuer des réservations :** dans la boîte de dialogue « Modifier la réservation », vous cédez une quantité ouverte à une autre réservation du même article, entrepôt et propriété, par exemple à un ordre plus prioritaire. Une réservation plus récente n’en évince jamais une plus ancienne en silence ; la redistribution figure dans le journal d’audit et la ligne de matière d’un ordre de fabrication la suit.

**Libération manuelle :** le mouvement « libération » ne libère que la quantité que vous avez réservée avec le mouvement « réservation » sans enregistrement de réservation — dans le même entrepôt, le même emplacement et le même type de propriété (pour le matériel client, du même propriétaire). Ce qui dépasse est refusé et le message indique la quantité librement réservée. La quantité détenue par une réservation (par exemple un ordre de fabrication) se libère dans la liste « Réservations », via l’icône crayon de la réservation.

**Valeur du stock selon la méthode :** Le prix moyen et la valeur du stock de
la vue suivent la méthode de valorisation de l’article : pour le prix moyen
pondéré à partir du registre des moyennes, pour FIFO et FEFO à partir des
couches de valorisation ouvertes (valeur des quantités restantes, moyenne =
valeur ÷ quantité). La classification ABC de l’inventaire tournant utilise les
mêmes valeurs.

**Valorisation des transferts et des corrections :** un transfert emporte sa valeur. Le magasin d’origine sort selon sa méthode et le magasin de destination reçoit la même valeur : en FIFO et FEFO, une couche par couche consommée avec son coût unitaire, sa date d’entrée et sa date limite ; au coût moyen pondéré, le magasin de destination recalcule sa moyenne. La valeur du stock sur l’ensemble des magasins reste inchangée. Les corrections du stock propre disponible sont elles aussi valorisées — écarts d’inventaire, contre-écriture d’un conflit avec le système externe et inventaire de reprise lors du passage depuis une gestion commerciale : un excédent comme une entrée manuelle (prix d’achat, sinon moyenne), un manquant selon la méthode. La contre-écriture d’une sortie valorisée revient à son coût unitaire. Les réservations, les blocages, la quarantaine et le stock de tiers ne modifient pas la valeur du stock.

**Changement de méthode avec stock ancien :** lors du passage de la moyenne mobile à FIFO ou FEFO, le registre de la moyenne fait foi : la couche initiale reprend sa quantité et sa moyenne. Les couches résiduelles issues d’entrées par lot d’anciennes versions sont mises à zéro (consigné dans l’audit du magasin, rien n’est supprimé). Lors du retour à la moyenne mobile, le registre reprend un stock propre négatif au dernier coût connu ; l’entrée suivante compense d’abord le découvert.
