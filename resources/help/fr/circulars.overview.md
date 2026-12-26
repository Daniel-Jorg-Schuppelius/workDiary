---
title: "Circulaires clients"
topic: circulars.overview
version: 2
keywords:
    - mailing
    - envoi groupé
    - e-mail groupé
    - newsletter
    - information clients
    - annonce
    - publipostage
    - prévenir les clients
    - désinscription
    - communication obligatoire
audience: []
related:
    - contacts.manage
    - invoices.manage
    - admin.contact-areas
---

Les circulaires sont des communications commerciales adressées à un ensemble
filtré de clients — révision tarifaire, fenêtre de maintenance, horaires
d’astreinte modifiés. Pas une newsletter : ni pixel espion, ni liens
réécrits.

**Destinataires :** L’ensemble est déterminé par les filtres clients
existants (recherche, ville, début du code postal, uniquement les clients
avec un projet actif). Avant l’envoi, le nombre de destinataires s’affiche
avec la liste complète — un courriel à tous les clients ne doit pas partir
par mégarde.

**Refus des envois groupés :** Les clients pour lesquels l’option *Pas
d’envois groupés* est active sont ignorés. Les circulaires marquées comme
*communication obligatoire* leur parviennent malgré tout ; cela est réservé
aux informations légalement requises.

**Preuve :** Chaque destinataire génère une ligne — y compris les ignorés,
avec le motif (une adresse e-mail manquante, par exemple). La communication
est en outre classée comme note dans le dossier client et, sur demande,
apparaît dans le portail client.

**Espaces réservés :** `:firma`, `:kunde` et `:ansprechpartner` sont
remplacés pour chaque destinataire. Si une valeur manque, l’emplacement
reste vide — rien n’est inventé.

## Modèles et pièce jointe

À la création d’une circulaire, un **fichier** peut être joint à chaque e-mail. **Enregistrer comme modèle** (menu de la circulaire) crée une copie avec texte, filtres, options et pièces jointes. Les modèles figurent au-dessus de la liste ; **Créer à partir du modèle** ouvre la boîte de dialogue préremplie et reprend les pièces jointes du modèle. Un modèle n’est jamais envoyé lui-même.

## Listes de diffusion, domaine et mise en forme

Une **liste de diffusion** est un cercle de destinataires nommé : filtres clients, clients inclus et exclus expressément et, au besoin, un domaine des interlocuteurs. Les listes figurent au-dessus du tableau avec leur nombre actuel de destinataires. Choisir une liste lors de la création d'une circulaire en reprend l'état du moment ; les modifications ultérieures de la liste ne changent pas une circulaire déjà créée. Une liste ne retient que des clients, jamais des fournisseurs ni d'autres contacts.

**Domaine :** Si un domaine est choisi (par exemple *Comptabilité*), le courriel part à l'interlocuteur rattaché à ce domaine ; si un client n'en a aucun, au contact principal. L'aperçu indique pour chaque client l'adresse à laquelle l'envoi aura réellement lieu.

**Mise en forme :** Le texte se compose dans l'éditeur (paragraphes, mises en évidence, listes, liens). Il est nettoyé à l'enregistrement ; chaque courriel contient en outre une partie en texte brut. Chaque destinataire reçoit son propre courriel, sans copie cachée, afin que la preuve par destinataire reste exacte.
