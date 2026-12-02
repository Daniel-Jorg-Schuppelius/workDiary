---
title: "Inventaire"
topic: inventory.counts
version: 5
keywords:
    - comptage des stocks
    - inventaire physique
    - inventaire tournant
    - inventaire annuel
    - feuille de comptage
    - compter le stock
    - écarts d'inventaire
    - comptabiliser les écarts
    - classe ABC
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - warehouses.manage
    - articles.master
---

Cette page permet de réaliser des inventaires par emplacement de stockage.
Ouvrez un inventaire complet ou un comptage cyclique partiel par classe
ABC ne couvrant que les variantes échues, puis saisissez les quantités
comptées ligne par ligne dans la vue détaillée, au besoin par scan. Tant
que l'inventaire est ouvert, les résultats restent modifiables. La
comptabilisation des écarts crée des écritures de correction dans le stock
et clôture l'inventaire — cette action exige un droit d'approbation
spécifique et est irréversible : vérifiez les valeurs avant d'appliquer
les écarts.

## Comptage en unités et validation

Si un article possède d’autres unités, la quantité comptée peut être saisie dans l’une d’elles par ligne dans la liste de comptage, lors du scan et dans le comptage mobile ; elle est enregistrée dans l’unité de base. Compter et valider sont des droits distincts. Si la validation à quatre yeux est activée, les écarts à partir du seuil ne sont pas validés par la personne qui les a comptés.

**Compter hors ligne avec une unité :** même sans réseau, la vue mobile compte dans l’unité choisie (par exemple carton). À l’envoi, le serveur la convertit dans l’unité de base, comme en ligne.

## Terminer, rouvrir ou abandonner le comptage

**Terminer le comptage** fige les quantités comptées pour la vérification ; plus rien ne peut ensuite être saisi. La personne qui valide les écarts peut **rouvrir le comptage** pour corriger, comptabiliser les écarts ou **abandonner l'inventaire** – un inventaire abandonné ne comptabilise rien. L'étape de vérification est facultative ; la validation est aussi possible directement depuis le comptage.

**Écarts valorisés :** les écarts du stock propre disponible sont valorisés. Un excédent entre comme une entrée manuelle (prix d’achat de la variante, sinon moyenne du magasin), un manquant sort selon la méthode de valorisation — en FIFO et FEFO à partir des couches les plus anciennes ou expirant en premier, au coût moyen pondéré au prix moyen. Les écarts du stock réservé ou bloqué et du stock de tiers ne modifient pas la valeur du stock. La validation à quatre yeux mesure la valeur ainsi comptabilisée ; si elle s’applique, rien n’est comptabilisé.

**Lot, emplacement et propriétaire :** la liste de comptage contient, par variante, une ligne par lot, emplacement et – pour le matériel client – propriétaire ayant du stock ; une variante répartie sur trois lots figure sur trois lignes. L’écart d’une ligne est enregistré avec exactement ces caractéristiques ; le stock par lot et par emplacement correspond ensuite au comptage. Le stock sans lot ou sans emplacement a sa propre ligne. Au scan, un code de lot atteint la ligne de son lot. Si une variante se trouve dans plusieurs lots ou emplacements, l’inventaire n’accepte pas un scan sans lot – saisissez alors la quantité dans la ligne correspondante de la liste de comptage. Les comptages ouverts avant cette règle conservent leurs lignes sans lot ni emplacement.

**Un comptage par stock :** dans un entrepôt, un seul inventaire du même stock peut être ouvert. Un inventaire complet ne peut être ouvert que si aucun comptage de l’entrepôt n’est plus ouvert ; un cycle, que si aucun comptage ouvert ne couvre les mêmes variantes. Deux cycles portant sur des variantes différentes se déroulent en parallèle. Comptabilisez les écarts du comptage ouvert ou abandonnez-le (droit d’approbation) ; les comptages ouverts figurent dans la liste quelle que soit la période choisie. Le cycle planifié ignore les variantes en cours de comptage. Si deux comptages du même stock sont encore ouverts depuis une période antérieure, la seconde approbation ne comptabilise que ce que la première n’a pas déjà comptabilisé ; la liste de comptage affiche l’écart restant. Si cela ne peut pas être attribué en raison d’autres lots, emplacements ou propriétaires, rien n’est comptabilisé : abandonnez alors l’inventaire et recomptez.
