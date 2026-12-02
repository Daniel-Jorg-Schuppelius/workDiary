---
title: "Champs personnalisés"
topic: admin.custom-fields
version: 2
keywords:
    - champs supplémentaires
    - champs libres
    - champs utilisateur
    - ajouter un champ
    - attributs personnalisés
    - custom fields
    - étendre un formulaire
audience:
    - admin
related:
    - admin.handbook
    - admin.branch-profiles
    - contacts.manage
---

Sous **Champs personnalisés**, vous étendez clients, ordres, actifs,
articles et projets avec des champs dont votre organisation a besoin en
plus — par exemple un numéro client du fournisseur d’énergie, un intervalle
de contrôle sur l’actif ou un centre de coûts sur le projet.

Pour chaque objet, vous gérez une liste de champs : libellé, type (texte,
nombre, date, choix, case à cocher, échelle, …), obligation, options, unité
et plage de valeurs. Les champs apparaissent dans le formulaire sous la
section « Champs supplémentaires », sur la page de détail et dans les
exports ; les valeurs texte alimentent la recherche.

Remarques :

- **Désactiver plutôt que supprimer** : dès que des valeurs existent,
  désactivez la liste — les valeurs enregistrées sont conservées et peuvent
  être réaffichées, même si la fiche est enregistrée entre-temps.
- **Supprimer un seul champ** : sa valeur disparaît au prochain enregistrement
  de la fiche concernée.
- **Les clés dérivent du libellé** et restent stables même si vous renommez
  le libellé.
- **Les profils métier** apportent des champs adaptés ; vos propres champs
  ne sont jamais écrasés.
- Les champs fichier, photo et signature ne sont pas disponibles ici —
  utilisez les pièces jointes et les formulaires.

**Liste, export et recherche :** des champs personnalisés existent pour les clients, fournisseurs, prospects, commandes, actifs, articles et projets. Les champs avec colonne de liste apparaissent dans la vue d’ensemble correspondante. L’export CSV des clients, fournisseurs et commandes ajoute les champs en colonnes ; la recherche globale trouve les valeurs telles qu’elles sont affichées — y compris choix, dates et nombres. Le transfert de données pour réimport ne contient pas de champs personnalisés.
