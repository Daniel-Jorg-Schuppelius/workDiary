---
title: "Rappels de produits"
topic: recalls.overview
version: 2
keywords:
    - campagne de rappel
    - lancer un rappel
    - produit défectueux
    - numéros de série
    - clients concernés
    - informer les clients
    - taux de retour
    - déclaration aux autorités
    - sécurité des produits
    - traçabilité
    - bloquer le stock
    - avis de sécurité
audience: []
modules:
    - module.lager
related:
    - serials.tracking
    - claims.overview
    - customer-portal.overview
---

Un rappel détermine quels clients ont reçu un produit défectueux, les
informe et suit les retours. Vous trouvez les rappels sous « Sinistres et
rappels » ; chaque rappel reçoit un numéro (RUF-…).

## Délimiter et activer

Un rappel concerne une variante d'article. Il est délimité par des ordres
de fabrication, une période de livraison et des numéros de série ; les
critères renseignés s'appliquent ensemble, les critères vides ne limitent
pas. En brouillon, le dossier affiche un aperçu des livraisons concernées.
L'activation crée une position par livraison (par numéro pour les numéros
de série) ; sur demande, le stock non encore livré du périmètre est
bloqué. Une annulation lève exactement ces blocages. Si un autre rappel
concerne la même pièce, elle reste bloquée pour lui.

## Rappel d’une pièce

Un rappel peut aussi concerner une pièce. Si la pièce a été montée avec son
numéro de série dans un ordre de fabrication, le dossier nomme aussi les
appareils de cet ordre : les appareils livrés deviennent des positions, les
appareils en stock sont bloqués sur demande. La colonne « Concerné car »
indique quelle pièce, avec quel numéro, en est la raison. Si un ordre a
produit plusieurs appareils, tous sont considérés comme concernés, car on ne
sait pas lequel contient la pièce. La délimitation par numéros de série vise
alors les numéros des pièces. Le rappel ne trouve pas les pièces montées sans
numéro de série.

## Informer les clients et retours

« Informer les clients » envoie à chaque client concerné un e-mail avec le
produit et les numéros de série et crée une preuve d'envoi. Les clients sans
adresse e-mail valide restent ouverts et sont signalés. Le portail client
affiche un avis sur le rappel. Pour chaque position, vous ouvrez une
réclamation pour le retour ; le dossier affiche le nombre par état et le
taux de retour.

## Notification aux autorités

Saisissez les informations de déclaration (danger, niveau de risque,
mesure, pays, autorité, référence, contact) dans la boîte de dialogue
« Notification aux autorités ». Le formulaire PDF contient en outre les
quantités, les clients informés et les retours et sert de modèle pour la
déclaration sur le portail de l'autorité.
