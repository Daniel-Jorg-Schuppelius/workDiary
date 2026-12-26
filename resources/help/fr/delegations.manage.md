---
title: "Remplacement pendant une absence"
topic: delegations.manage
version: 3
keywords:
    - Remplacement
    - Suppléant
    - Remplacement pendant l’absence
    - Remplacement pendant les congés
    - Remplacement pour maladie
    - en remplacement de
    - remplacé par
audience: []
related:
    - absences.manage
    - work-queue.overview
---

Si quelqu’un est absent, un collègue reprend pour un temps le **travail
attribué** à cette personne – sans réattribuer aucun enregistrement. La
personne absente reste responsable ; à la fin du remplacement, il n’y a rien à
reprendre.

## Ce que fait le remplacement

- **File de travail :** Le remplaçant voit en plus dans sa file de travail les
  commandes, tâches de projet et tickets de service attribués à la personne
  remplacée, marqués « En remplacement de … ». Ce qu’il a déjà n’apparaît
  qu’une fois.
- **Notifications :** Les messages concernant le travail attribué (nouvelle
  attribution, commentaire, réponse du client, échéance) vont aussi au
  remplaçant pendant le remplacement, avec la mention « En remplacement de … ».
- **Mention dans l’en-tête :** Le remplaçant lit en haut « Vous remplacez … » ;
  la personne remplacée, « Remplacé par … ».

## Ce que le remplacement ne fait pas

- **Aucun droit supplémentaire.** Les validations, contrôles et tout ce qui
  dépend d’un droit restent vérifiés pour la personne qui agit.
- **Rien de personnel.** Les temps, absences, le dossier du personnel et les
  notes privées de la personne remplacée restent invisibles. Seules la
  personne remplacée et la direction voient le motif (congés, maladie).
- **Pas de chaîne ni d’autre organisation.** Une personne remplacée ne peut
  pas remplacer en même temps ; on ne remplace qu’au sein de sa propre
  organisation. Une personne a au plus un remplaçant à la fois.

## Créer un remplacement

- **À partir de congés approuvés :** Dans l’onglet **Congé** de **Congés & maladie**, une
  demande approuvée affiche le bouton **Créer un remplacement**. La période et
  le motif sont préremplis, et le suppléant désigné de la personne est proposé.
  Vous gérez vos propres congés vous-même ; ceux des autres seulement avec le
  droit **Créer et terminer des remplacements pour d’autres personnes**.
- **À partir d’un arrêt maladie :** La direction (même droit et accès aux
  arrêts maladie) crée le remplacement sur l’arrêt, dans l’onglet **Maladie**.
- **Librement :** Via **Remplacements › Créer un remplacement**, par exemple
  pour une formation.

La boîte de dialogue montre ce que reprend le remplaçant – uniquement le
nombre par domaine. Un remplacement commence au plus tôt aujourd’hui. Sans date
de fin, il s’applique jusqu’à ce que quelqu’un y mette fin.

## Terminer un remplacement

Un remplacement se termine de lui-même le dernier jour de la période.
**Terminer le remplacement** dans la liste le termine immédiatement ; la
personne remplacée, le remplaçant et la direction peuvent le faire. La création
et la fin figurent dans le journal d’audit.

La règle du suppléant désigné pour les décisions de congés reste inchangée.

## Travailler en remplacement

Ce que l’attribution permet à la personne remplacée, le remplaçant peut aussi
le faire pendant le remplacement : ouvrir les commandes attribuées et les faire
avancer dans leur cycle de vie (accepter, commencer, terminer), ouvrir les
tickets de service confidentiels de la personne, planifier et terminer ses
tâches de projet. Dans la liste des commandes **Seulement les miennes** et pour
les tickets **Qui me sont attribués** affichent aussi les éléments de la
personne remplacée ; la file de travail liste en plus ses exécutions de
procédure en cours. Les droits sont toujours vérifiés pour la personne qui
agit : qui ne peut pas planifier des tâches ou contrôler des commandes ne le
peut pas non plus en remplacement.

## Notification et fin avec l’absence

Le remplaçant est averti à la création – avec le nom et la période, jamais avec
le motif. Si les congés sous-jacents sont annulés ou refusés, ou si l’arrêt
maladie est annulé, le remplacement prend fin immédiatement.

## Transférer définitivement

Si une absence est définitive (congé parental, changement d’équipe),
transférez le travail durablement : **Membres › Transférer les
responsabilités** ouvre la même section de transfert que le départ, mais sans
départ. Pour chaque domaine – commandes attribuées, tâches ouvertes, tickets de
service, exécutions de procédure en cours, cartes d’idées – choisissez un
successeur propre ou aucun. Le journal d’audit de la personne consigne combien
d’éléments par domaine sont allés à qui. Il faut le droit **Créer et terminer
des remplacements pour d’autres**.

Sans accès à la liste des membres, passez par **Remplacements › Transférer les
responsabilités** : choisissez la personne, puis le successeur pour chaque
domaine ; vous revenez ensuite aux remplacements. La responsabilité des pages
de connaissances passe de la même manière à un successeur, y compris les pages
de la corbeille.

Les commandes individuelles se transfèrent dans la **liste des commandes** :
cochez les commandes, choisissez la nouvelle personne dans la barre et cliquez
sur **Changer de responsable**. Les commandes que vous ne pouvez pas modifier
et celles pour lesquelles il manque à la nouvelle personne une qualification
obligatoire sont ignorées.

## Fiche de passation

Après la création d’un remplacement, la **fiche de passation** s’ouvre ; le remplaçant y accède depuis la notification, toutes les personnes concernées depuis l’icône de la liste des remplacements. Elle montre l’état actuel de la personne remplacée : commandes ouvertes avec statut et note de travail, commandes en attente du client, échéances clients sur la période (sans date de fin, les 14 prochains jours), demandes de rappel ouvertes et questions ouvertes. **En PDF** télécharge le même contenu.

Tant que le remplacement court, la personne remplacée, la personne qui a créé le remplacement et la direction peuvent ajouter une **note de passation** à chaque dossier. Chacun ne voit sur la fiche que ce qu’il peut ouvrir lui-même ; les autres entrées sont seulement comptées. Le remplacement n’accorde aucun droit supplémentaire.

## Pendant votre absence

Une fois votre remplacement terminé, l’en-tête affiche une fois l’avis **Pendant votre absence**. La page liste ce qui s’est passé sur vos commandes depuis le début du remplacement, regroupé par commande – modifications, e-mails et notes, documents, questions et réponses. Vos propres actions sont masquées et vous ne voyez que ce que vous pouvez voir vous-même. Après ouverture ou **Masquer**, l’avis disparaît.
