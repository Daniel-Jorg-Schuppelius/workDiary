---
title: "Conflits avec les systèmes externes (stock)"
topic: inventory.conflicts
version: 5
keywords:
    - écart de stock
    - erreur de synchronisation
    - échec de synchronisation
    - gestion commerciale
    - ERP
    - écriture de compensation
    - rapprocher les stocks
    - données divergentes
audience:
    - admin
    - geschaeftsfuehrung
    - teamleitung
modules:
    - module.lager
related:
    - inventory.stock
    - warehouses.manage
---

Lorsqu'un système externe détient la souveraineté sur les stocks (par
exemple un logiciel de gestion des marchandises), WorkDiary y reflète
chaque mouvement de stock comptabilisé localement. Cette page affiche les
cas où cette réplication a définitivement échoué — c'est ici que se fait
la reprise métier.

**Transfert avec idempotence :** Chaque mouvement génère au plus un ordre
de livraison dans une file d'attente persistante. Si la même opération
est déclenchée plusieurs fois, il n'en résulte malgré tout qu'un seul
transfert — les doubles écritures dans le système externe sont ainsi
exclues. Les erreurs temporaires sont retentées automatiquement.

**Quand un conflit apparaît :** Si la livraison d'un mouvement échoue
définitivement — par exemple parce que le système externe la refuse —, un
conflit est créé. L'écriture locale subsiste, mais le stock externe
diverge. Chaque conflit apparaît ici avec la référence au mouvement
sous-jacent et attend une décision délibérée.

**Résolution :** Deux voies existent par conflit. *Conserver localement*
accepte expressément l'écart et clôt le conflit sans écriture
supplémentaire — pertinent lorsque l'état local est correct sur le plan
métier. *Compenser* neutralise le mouvement local par une contre-écriture
d'un montant identique dans le même stock. Rien n'est jamais supprimé
après coup ni annulé techniquement ; le journal de stock reste sans
lacune et chaque décision est consignée avec la personne et le moment.

**Droits & filtres :** L'onglet « Conflits » de la barre d'onglets du
stock indique le nombre de conflits ouverts. Pour consulter, le droit de
lecture des stocks suffit ; la résolution exige le droit d'écriture, car la
compensation est une véritable écriture de stock. La liste peut être
filtrée sur les conflits ouverts ou sur l'ensemble des conflits.

Les conflits ouverts doivent être examinés rapidement : tant qu'ils
subsistent, le stock local et le stock externe divergent — avec des
conséquences sur les disponibilités, les propositions de commande et la
valorisation.

**Valorisation de la compensation :** la contre-écriture dans le stock propre disponible est valorisée. Une sortie compensée revient à son coût unitaire, si bien que la valeur du stock est la même qu’avant ; sans valeur de coût, le prix d’achat s’applique, sinon la moyenne. Une entrée compensée sort selon la méthode de valorisation. Les contre-écritures dans d’autres états et dans le stock de tiers restent sans valeur.

**Numéro de série dans la compensation :** si le mouvement porte un numéro de série, la contre-écriture le porte aussi. Si la pièce est de nouveau entrée en stock depuis une sortie annulée, la contre-écriture est refusée – le numéro de série figurerait sinon deux fois en stock. Dans ce cas, conservez l’état local ou corrigez le stock manuellement.

**Numéros de série :** Si un numéro de série appartient au mouvement, son statut suit la contre-écriture : une pièce mise au rebut ou renvoyée est ensuite de nouveau « En stock ». Si la contre-écriture annule une livraison entière, cela vaut pour tous ses numéros ; pour une partie de la livraison, ils restent « Expédié », car on ne sait pas quelle pièce est revenue.

**Transferts en suspens :** Si la tâche d’un transfert se perd ou si aucun plugin adapté n’est disponible, un conflit est également créé, au plus tard après un jour. Sous le statut, vous voyez si le transfert n’est certainement pas arrivé ou si cela n’est pas clair. Dans ce dernier cas, veuillez vérifier dans le système tiers avant une contre-écriture – sinon la quantité y manque deux fois ou y figure deux fois.

**Plusieurs numéros de série :** Un mouvement de plusieurs pièces (produit fini, livraison, consommation) connaît ses numéros ; la contre-écriture les reprend ensemble. Si une entrée est annulée, toutes ses pièces doivent encore se trouver dans l’entrepôt – une pièce déjà livrée, montée ou déplacée n’est pas sortie une deuxième fois. Ensuite, il ne reste que le numéro (« Créé ») ; si la pièce arrive malgré tout, l’entrée de marchandises l’accepte de nouveau. Pour les écritures d’anciennes versions, les numéros d’un mouvement ne sont pas enregistrés.
