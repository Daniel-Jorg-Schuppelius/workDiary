---
title: "Créer la période suivante"
topic: diary-entries.follow-up
version: 3
keywords:
    - Routine
    - période suivante
    - année suivante
    - commande périodique
    - commande annuelle
    - commande mensuelle
audience: []
related:
    - diary-entries.review
    - carry-forward.notes
    - customers.deadlines
---

Les commandes avec **période** (par exemple « Impôt sur le revenu 2025 ») ne
sont pas ressaisies pour la période suivante : **Créer la période suivante**
crée la commande en un clic.

## Ce qui est repris

- client, type d’entrée et groupe de produits,
- responsable, vérification obligatoire et personne vérificatrice désignée,
- les procédures de la commande en nouvelles exécutions.

Les **mémos** pour la période suivante apparaissent d’eux-mêmes dans la
nouvelle commande. Ne sont pas repris : contenu et notes, temps et résultat.

## Échéance issue des délais du client

L’échéance de la nouvelle commande provient des **délais du client** : la
date la plus proche parmi les délais du client dans la nouvelle période que le
jeu de règles associe au type d’entrée et au groupe de produits de la
commande. Les délais sans objet ne comptent pas. Sans délai correspondant,
l’échéance reste vide.

## Individuellement ou en lot

- **Individuellement :** dans la commande, via **Créer la période suivante**.
- **En lot :** dans le registre des commandes, via **Période suivante en
  lot**, choisissez le type d’entrée et la période. L’aperçu montre quelles
  commandes seront créées et lesquelles existent déjà ; vous ne créez qu’ensuite.

## Pas de doublons

Il y a au plus une commande par client, type d’entrée, groupe de produits et
période. Si elle existe déjà, elle est indiquée au lieu d’en créer une
seconde. Les commandes annulées ne comptent pas.

## Routines : commandes par client et par période

Sous **Routines** (menu Saisie), vous créez des commandes récurrentes sans
projet. Une routine s’applique à un client fixe ou à une **sélection de
clients** :

- un filtre enregistré de la liste des clients (repris à l’enregistrement),
- une caractéristique d’un jeu de règles d’échéances, par exemple
  « Prorogation permanente : oui »,
- une prestation du plan de prestations.

Avec une sélection de clients, exactement une commande est créée par client
et par période, même si l’exécution démarre plusieurs fois ; une commande
supprimée ne revient pas. Une routine avec sélection ne rattrape pas les dates
passées. Le **responsable du client** issu des échéances du client est
compétent, sinon la personne de la routine ; à défaut, la commande va dans la
pile « À attribuer ». Un modèle de procédure démarre son déroulement sur la
commande lors de sa création.

**Qui est concerné ?** indique avant la première exécution quels clients
reçoivent une commande à la prochaine date et qui en devient responsable. Les
dates prévues figurent aussi dans le calendrier. Les profils sectoriels
fournissent des routines comme suggestions inactives ; elles ne deviennent
actives que lorsque vous les modifiez et les activez.
