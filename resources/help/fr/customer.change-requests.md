---
title: "Modifications signalées depuis le portail client"
topic: customer.change-requests
version: 2
keywords:
    - modification signalée
    - changement d’adresse
    - changement de coordonnées bancaires
    - nouvel IBAN
    - principe des quatre yeux
    - rappel téléphonique
    - vérifié par téléphone
    - portail client mes données
audience: []
related:
    - customer.intakes
    - customer.queries
---

Dans le portail, sous **Mes données**, les clients signalent des modifications
de leur adresse, adresse de livraison, coordonnées bancaires, coordonnées et
interlocuteurs. Aucun signalement ne modifie directement les données de base :
il n’est appliqué qu’après votre confirmation. Les personnes disposant du droit
**Vérifier et appliquer les modifications signalées depuis le portail client**
peuvent les vérifier. Les signalements ouverts figurent aussi dans la file de
travail, dans la boîte des approbations et sur le cockpit du client.

La liste affiche toujours les signalements ouverts et les signalements clôturés
dans la période choisie dans l’en-tête. L’IBAN n’y apparaît qu’avec ses quatre
derniers caractères.

## Vérifier

**Vérifier** ouvre le signalement avec **Modification signalée** : pour chaque
champ, la valeur au moment du signalement et la valeur signalée. Si les données
de base ont changé depuis le signalement, la page affiche en plus **Données de
base aujourd’hui**. L’application écrase cet état ; vous confirmez donc
expressément l’écart dans la boîte de dialogue de confirmation. Un tel
signalement ne peut pas être confirmé depuis la boîte des approbations.

- **Appliquer** écrit les valeurs signalées dans les données de base ; la
  modification figure dans l’historique des modifications du client.
- **Refuser** exige un motif, que le client lit dans le portail.

Si un interlocuteur auquel sont attribués des domaines comme les factures ou
les relances reçoit une nouvelle adresse e-mail, la page de vérification vous
avertit : après l’application, les e-mails de ces domaines vont à la nouvelle
adresse.

Si le logiciel de comptabilité tient les données de base, saisissez la
modification également dans celui-ci, sinon la prochaine synchronisation
l’écrase.

## Coordonnées bancaires : quatre yeux et rappel

De nouvelles coordonnées bancaires nécessitent deux confirmations par deux
personnes différentes. La **Première confirmation** ne modifie pas encore les
données de base ; la personne qui l’a donnée ne peut pas donner la seconde, pas
même depuis la boîte des approbations.

Vérifiez d’abord la modification par téléphone. La carte **Rappel au sujet des
coordonnées bancaires** indique les numéros de téléphone des données de base –
n’appelez jamais un numéro issu du signalement ou d’un e-mail. Si une
modification de coordonnées venue du portail a été appliquée récemment, la
carte vous avertit. Les numéros qu’un signalement appliqué du portail a
introduits dans les données de base ne sont jamais proposés ; la carte indique
seulement combien sont retenus. Utilisez alors un numéro d’une autre source,
par exemple du contrat ou d’un en-tête de lettre.

**Vérifié par téléphone** consigne le rappel avec la personne et l’heure. Dès
l’application, la mention vaut aussi pour le contrôle de l’expéditeur des
e-mails : le nouvel IBAN est alors considéré comme connu pour les adresses
e-mail du client (client,
interlocuteurs, accès au portail). Les adresses appartenant aussi à un
fournisseur sont exclues afin de ne pas contourner le contrôle des
coordonnées bancaires du fournisseur.

Après l’application, un e-mail est envoyé à l’adresse e-mail du client dans
les données de base : les coordonnées bancaires ont été modifiées, l’IBAN avec
ses quatre derniers chiffres seulement, et la demande de prendre contact si le
client n’est pas à l’origine de la modification. Si cette adresse est elle-même
arrivée dans les données de base par un signalement du portail, l’e-mail part
aussi à l’adresse précédente. Le client ne voit les autres décisions que dans
le portail.
