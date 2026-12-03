---
title: "Numéros de série"
topic: serials.tracking
version: 1
keywords:
    - numéro d'appareil
    - traçabilité
    - suivi des appareils
    - passeport d'appareil
    - vérifier l'authenticité
    - bloquer un appareil
    - appareil volé
    - rappel produit
    - mise au rebut
    - contrôle de garantie
    - cycle de vie
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - articles.master
    - manufacturing.orders
---

Les numéros de série suivent chaque appareil sur tout son cycle de vie :
chaque numéro est unique par article et passe par les statuts
créé, en stock, réservé, livré, repris, bloqué ou mis au rebut, avec
lien vers l'article, la variante, l'entrepôt et, à la livraison, le
client livré. La vue d'ensemble se filtre par statut et numéro ; la
page de détail affiche le passeport de l'appareil (origine, ordre de
fabrication, expédition, statut), utile pour les contrôles de garantie
et de fraude. La vérification contrôle l'authenticité et le statut
actuel d'un numéro saisi. Le blocage marque un appareil comme
indisponible et est réversible ; la mise au rebut est définitive. La
lecture exige le droit de lecture du stock, le blocage et la mise au
rebut le droit de mouvement de stock.

Un numéro de série est unique par article ; le même numéro peut exister pour deux articles. La vérification et le passeport public de l’appareil affichent alors chaque résultat avec son article. La vue de scan et le scan d’inventaire n’enregistrent pas un tel numéro et demandent le code de l’article ou de la variante. Si un article attribue ses numéros de série selon son propre schéma, le compteur saute un numéro déjà saisi à la main.

**Statut :** Outre les statuts cités, il existe « Chez le fournisseur » (après le retour au fournisseur) et « Monté » (comme pièce dans un ordre de fabrication). Le déblocage rétablit le statut que le numéro avait avant le blocage : un appareil expédié reste expédié. Une fois la remise en stock enregistrée, le numéro est libre et n’est plus lié à l’ancien client. Si une contre-écriture annule un mouvement de stock, le numéro suit. La mise au rebut dans cette gestion ne change que le statut, pas le stock.

**Saisir des numéros de série :** Si des marchandises sont en stock sans numéro, ou si leur numéro figure encore dans un autre entrepôt, saisissez-le avec « Saisir des numéros de série » : un numéro par ligne, avec la variante et l’entrepôt. Le stock ne change pas. Vous pouvez saisir au maximum autant de numéros qu’il y a d’unités de cette variante dans l’entrepôt. Une pièce démontée ou une unité qui revient du fournisseur retourne en stock de la même manière. Lors d’un transfert par scan, un numéro de série scanné seul est déplacé automatiquement.

**Prélèvement pour un client :** Si vous prélevez des marchandises avec numéros de série via « Sortir du stock » dans la fiche client, choisissez d’abord la marchandise dans la liste « Marchandises avec numéros de série », puis indiquez autant de numéros que de pièces. Les numéros sont ensuite « Expédié » chez le client ; le contrôle de garantie, le portail client et le rappel les trouvent. Avec « Remettre en stock » sur la ligne, vous indiquez quelles pièces reviennent ; les coûts de matériel baissent en conséquence. Si vous supprimez la ligne, tous les numéros encore chez le client reviennent. Les prélèvements plus anciens sans numéros peuvent toujours être remis en stock dans leur ensemble.

**Numéro à l’entrée de marchandises :** L’entrée de marchandises enregistre la pièce avec son numéro. Si cette entrée est annulée par une contre-écriture, le numéro reste « Créé » sans entrepôt.
