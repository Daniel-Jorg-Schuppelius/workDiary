---
title: "Modifier une commande"
topic: diary-entries.edit
version: 6
keywords:
    - modifier une intervention
    - détails de la commande
    - dossier
    - changer le statut
    - clôturer la commande
    - terminer l'intervention
    - ajouter une pièce jointe
    - ajouter un commentaire
    - classification obligatoire
    - taille des pièces jointes
    - demander des documents
    - en attente du client
    - relance aimable
    - mettre en attente
    - rappel
    - prête à démarrer
audience: []
related:
    - diary-entries.create
    - protocols.create
---

Cliquez sur le titre de la commande dans le journal pour ouvrir la vue
détaillée (dossier) ; la modification directe s'effectue dans les
différentes sections (commentaires, pièces jointes, temps,
procès-verbaux). Les classifications obligatoires doivent être remplies
avant le passage au statut **Terminé**. Les notes de communication sont
tenues chronologiquement sous la commande et restent visibles pendant
toute sa durée de vie. Les pièces jointes sont limitées à **25 Mo** ;
les fichiers plus volumineux doivent être référencés via un stockage
externe.

Vous modifiez la **Durée prévue (HH:MM)** dans la fenêtre de modification,
section **Période**. Si vous videz le champ, la durée d’intervention d’une commande planifiée, sinon la durée du créneau ou du
rendez-vous s'applique de nouveau.

**Cycle de vie :** vous rendez un ordre pris en charge via **Rendre la prise en
charge** avec un motif ; l'ordre repasse à « Planifié ». **Mettre en pause** et
**Annuler** arrêtent les chronomètres en cours sur l'ordre et enregistrent le
temps. **Clôturer** suppose qu'aucun chronomètre ne tourne – le message indique
qui est encore actif. Une annulation archive les procès-verbaux ouverts et
interrompt les procédures en cours ; les procès-verbaux signés restent. Lors de
la réception, la personne qui a signé chez le client est enregistrée ; si le
procès-verbal ne porte pas de signature du client, la fenêtre demande le nom.

**Facturée :** lorsque vous émettez une facture qui facture des temps d'un ordre
réceptionné, ou que vous transférez ces temps à votre logiciel comptable, l'ordre
passe de lui-même à « Facturée » et cite la pièce. Si la pièce est annulée,
l'ordre revient à « Réceptionné ». Si la pièce existe déjà avant la réception,
celle-ci fait passer l'ordre directement à « Facturée ». La saisie manuelle reste
possible.

**Matériel :** de même, une facture de matériel ou le transfert de matériel
facture l'ordre si le matériel figure sur une feuille d'heures comportant des temps
de cet ordre.

**Filtrer l'historique :** au-dessus de l'historique, vous choisissez une
période, un ou plusieurs types, une personne et « Uniquement pertinent pour le
client ».

## Documents et démarrage

Dans la section **Documents et rappel**, vous tenez la liste des documents que
vous attendez du client pour cette commande. **Depuis la fiche** reprend les
documents enregistrés pour ce client et cette prestation (sinon les modèles de
l'organisation) ; **Reprendre l’année précédente** copie la liste de la dernière
commande du même type. Chaque position est « attendue », « demandée », « reçue »
ou « sans objet » ; à la réception, vous notez la date et, si vous le souhaitez,
le document.

Le voyant **Prête à démarrer** passe au vert quand tout est là, au jaune quand il
manque encore quelque chose et au rouge quand un document marqué comme important
manque. Sans liste, pas de voyant. Le voyant ne bloque rien : vous pouvez
toujours commencer. Dans le registre des commandes, les commandes prêtes à
démarrer viennent en premier et le filtre **Prête à démarrer** restreint la
liste. Vous ouvrez la **Fiche des documents** d'un client depuis le cockpit
client ou depuis la liste **En attente du client** (droit « Gérer la fiche des
documents attendus »).

## Demander des documents et relancer

**Demander des documents** ouvre un e-mail au client avec le texte type et la
liste des positions manquantes. Après l'envoi, les positions sont « demandées »
et la commande apparaît dans la liste **En attente du client**. Le statut de la
commande ne change que si vous choisissez « Passer la commande à ‹ En attente du
client › ».

La liste **En attente du client** indique pour chaque commande ce qui manque,
depuis combien de jours vous attendez et quand vous avez relancé pour la
dernière fois, les plus anciennes d'abord. Si le client répond (e-mail, dépôt
sur le portail, question), la ligne affiche **Réponse reçue – voir** ; elle reste
jusqu'à la réception des documents ou jusqu'à ce que vous mettiez fin à
l'attente. **Relancer aimablement** envoie un e-mail sans délai, si vous le
souhaitez pour toutes les commandes en attente d'un client à la fois ; chaque
commande garde sa trace. Dans la liste, vous réglez après combien de jours la
liste de travail propose une relance (14 jours par défaut). Une relance n'est
envoyée que si vous la déclenchez.

## Mettre une commande en attente

**Mettre en attente** met de côté une commande ouverte avec un motif et une note
jusqu'à un jour donné ou jusqu'à la réception d'un document précis. Jusque-là,
elle n'apparaît ni dans le registre des commandes ni dans la liste de travail ;
**Afficher les commandes en attente** l'affiche. Le jour choisi (dès minuit dans
votre fuseau horaire) ou à la réception, elle revient en **Rappel échu** et la
personne responsable est avertie. **Lever l’attente** la reprend à tout moment.
La mise en attente ne change pas le statut.

## Soumettre pour validation

Dans la section **Validations client**, vous soumettez au client un document du
dossier pour validation, par exemple la déclaration terminée. **Soumettre pour
validation** ouvre une boîte de dialogue avec **Document**, **Remarque pour le
client** et **Canal**. La version actuelle est soumise avec sa somme de
contrôle (SHA-256) ; les documents confidentiels et les dossiers du personnel
ne peuvent pas être soumis. Une nouvelle soumission du même document remplace
celle qui est ouverte et nécessite une nouvelle validation.

- **Portail client** : le client voit la soumission sous **Validations**, ouvre
  la version et la valide ou pose une question. Avant la validation, workDiary
  vérifie à nouveau la somme de contrôle. Une question apparaît comme question
  sur le dossier.
- **E-mail** : la version part en pièce jointe avec la référence du dossier
  dans l’objet. Si le client répond, la réponse s’affiche dans la section ; si
  elle contient des mots comme « validé », elle est marquée **Ressemble à une
  validation**. Rien n’est validé tant que vous ne choisissez pas
  **Enregistrer comme validation**.

Après la validation, la personne et l’heure sont consignées dans le dossier et
dans l’historique du document, et la personne qui a soumis est avertie. Si le
type d’entrée définit un statut après validation du client, le dossier y passe
par le parcours de statuts autorisé ; si l’étape n’est pas autorisée, il reste
en l’état et l’historique en donne la raison. **Retirer** met fin à une
soumission ouverte.
