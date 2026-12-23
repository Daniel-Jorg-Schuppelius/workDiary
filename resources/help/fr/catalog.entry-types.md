---
title: "Types d'entrées"
topic: catalog.entry-types
version: 2
keywords:
    - types de mission
    - types de commande
    - catégories de mission
    - dépannage
    - maintenance
    - installation
    - types de journal
    - durée par défaut
    - champs obligatoires
    - valeurs par défaut
audience:
    - admin
related:
    - diary-entries.create
    - admin.classifications
    - catalog.activity-categories
    - glossary.core
---

Les types d'entrées définissent les catégories d'entrées de journal et
d'interventions (service, panne, maintenance, installation, etc.) ; chaque
type possède un slug unique, un libellé, une icône et une couleur et
fournit les préréglages des nouvelles entrées. Les commutateurs
d'obligation et d'autorisation déterminent si un type exige client,
adresse, planification ou tournée et si la priorité est admise ; statut,
durée de service et priorité par défaut sont repris à la création. Les
types inactifs disparaissent de la sélection ; un type encore utilisé ne
peut pas être supprimé — désactivez-le à la place.

## Dans le portail client

Pour vos propres types d’entrée, l’icône de chronologie ouvre la boîte de
dialogue **Dans le portail client** :

- **Afficher les dossiers de ce type dans le portail sous forme d’étapes** : les
  clients voient sous **Où en est mon dossier ?** le titre, l’étape et
  l’interlocuteur, sans notes ni montants. Le client doit en outre disposer de
  l’ouverture du domaine correspondant.
- **Étapes** : chaque étape regroupe un ou plusieurs statuts. Sans étapes
  propres, « Reçu → En cours → Terminé » s’applique.
- **Après une validation du client** : statut que prend le dossier après la
  validation d’un document soumis (**En cours** ou **Terminé**), ou **Ne pas
  changer le statut**.

Le profil sectoriel expertise comptable et fiscale fournit des étapes de
« Documents reçus » à « Avis reçu » ; vous rendez vous-même le type visible
dans le portail.
