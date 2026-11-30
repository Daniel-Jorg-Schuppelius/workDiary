---
title: "Gestion des contrats"
topic: contracts.overview
version: 3
keywords:
    - suivi des contrats
    - contrats
    - préavis de résiliation
    - durée du contrat
    - renouvellement du contrat
    - tacite reconduction
    - contrat de maintenance
    - contrat de location
    - contrat-cadre
    - rappel d'échéance
    - indexation
audience: []
modules:
    - module.contracts
related:
    - asset-finance.overview
    - documents.manage
---

Le module gère les contrats généraux (location, maintenance, logiciels, contrats-cadres) comme dossiers dédiés avec durée, préavis, logique de renouvellement et d'indexation.

**Échéances sous contrôle :** les dates de résiliation et de renouvellement déclenchent des rappels via les règles de notification (escalade à plusieurs niveaux, canal calendrier en option).

**Obligations :** les obligations récurrentes (paiements, contrôles, déclarations) sont suivies par contrat et apparaissent dans le calendrier (menu « Calendrier »), avec la fin du contrat, la reconduction et la révision de l’indice.

**Régler ou terminer la série :** « Terminé » coche une obligation ; pour une obligation récurrente, la prochaine échéance est créée aussitôt. Si une obligation récurrente ne doit plus s’appliquer, choisissez **Terminer la série** : l’obligation est clôturée sans obligation suivante et n’apparaît plus dans le calendrier.

**Modifier ou supprimer une obligation :** Le crayon d’une obligation ouverte permet de modifier le titre, l’échéance, le délai de préavis, la récurrence, le responsable et la note ; le type reste inchangé. Si vous modifiez l’échéance ou le délai de préavis après l’envoi d’un rappel, workDiary envoie un nouveau rappel pour la nouvelle date ; les rappels précédents restent consignés et le report figure dans l’historique du contrat. Une obligation manquée redevient ouverte dès que son échéance est fixée à aujourd’hui ou plus tard (délai supplémentaire). Vous ne pouvez supprimer une obligation ouverte que tant que rien n’en dépend : aucun rappel envoyé, aucune note pour la période suivante et aucune obligation précédente accomplie de la même série. Sinon, clôturez l’obligation sans l’accomplir dans le même dialogue. Les échéances d’abonnement de la revente sont gérées par l’abonnement et ne peuvent pas être modifiées ici.

**Anciennes obligations « visite de conseil tous les trois mois » :** si la liste de travail signale de telles obligations issues de l’ancien modèle de contrat de soins, l’avis mène à la liste des contrats filtrée. **Clôturer les anciennes obligations** y clôture toutes les obligations concernées en une fois et sans obligation suivante – y compris sur les contrats terminés ; l’échéance est depuis calculée par le jeu de règles soins à domicile des échéances clients.

**Liens :** les contrats de leasing/financement de la gestion des actifs peuvent être rattachés à un contrat ; les documents s'attachent au dossier.

**Note sur une obligation :** pour chaque obligation contractuelle (échéance, devoir), vous pouvez déposer une note, par exemple ce qu’il faut faire ou qui informer.
