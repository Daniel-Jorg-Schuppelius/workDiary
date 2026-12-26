---
title: "Enregistrer et consulter des e-mails"
topic: attachments.mail
version: 3
keywords:
    - enregistrer un e-mail
    - e-mail sur un dossier
    - Outlook
    - msg
    - eml
    - fichier e-mail
    - glisser-déposer
    - pièce jointe d’un e-mail
    - consulter un e-mail
audience: []
related:
    - documents.manage
    - search.overview
---

Les questions, confirmations et accords appartiennent au dossier, pas à la
boîte aux lettres d’une personne. C’est pourquoi les e-mails peuvent être
joints sous forme de fichier à tout dossier qui accepte des pièces jointes :
commande, client, fournisseur, lead, ticket, etc.

## Enregistrer un e-mail

- Faites glisser l’e-mail depuis Outlook directement sur la carte **Pièces
  jointes** — il est téléversé au format `.msg`. Un fichier `.eml` enregistré
  (par exemple depuis Thunderbird ou Outlook sur le web) fonctionne de la même
  manière, tout comme **Téléverser**.
- Faites glisser un seul fichier à la fois sur la carte.
- Les e-mails ne sont acceptés que dans les espaces internes : pièces jointes
  des dossiers, documents et chat — pas dans le portail client, le portail
  helpdesk, l’entrée client ni le portail de demandes de données.
- L’e-mail est lu en arrière-plan peu après le téléversement ; d’ici là, la
  vue indique « L’e-mail est en cours de lecture ».
- Les limites des pièces jointes s’appliquent : taille comme toute pièce
  jointe, 100 pièces jointes au maximum dans l’e-mail et des e-mails intégrés
  jusqu’au deuxième niveau. Un fichier endommagé, ou un fichier qui porte
  seulement le nom d’un e-mail (par exemple un document Word renommé), est
  refusé avec un message.

## Consulter un e-mail

Un e-mail enregistré affiche le symbole **Voir l’e-mail**. La vue présente
l’expéditeur, les destinataires, la copie, la date, l’objet et le texte. Si
l’e-mail ne contient qu’une partie HTML, workDiary affiche le texte qui en a été
extrait.

- **Afficher la présentation d’origine** montre l’e-mail tel qu’il a été mis en
  forme — de manière isolée : sans scripts, sans formulaires et sans images
  provenant d’internet. Les images contenues dans l’e-mail lui-même s’affichent.
- Les e-mails intégrés (transférés « en pièce jointe ») peuvent être dépliés.
- Si un e-mail ne peut pas être lu, la vue en indique la raison ; le fichier
  reste inchangé et peut être téléchargé.

## Pièces jointes de l’e-mail

- **Ouvrir** affiche les fichiers PDF et les images dans l’aperçu.
- **Télécharger** enregistre toute pièce jointe ; workDiary ne l’ouvre pas dans
  le navigateur. Les types de fichiers hors de la liste autorisée sont fournis
  en `.bin` et signalés dans la liste.
- **Conserver comme fichier** enregistre une copie de la pièce jointe comme
  fichier distinct sur le même dossier. Il faut pour cela la même autorisation
  que pour téléverser ; les mêmes types et tailles de fichiers s’appliquent.

## Autorisations et recherche

Toute personne autorisée à voir le dossier voit l’e-mail enregistré. L’objet,
l’expéditeur et le texte sont repris dans la recherche (domaine **Pièces
jointes**) : vous trouvez l’e-mail grâce à un mot de l’objet ou du texte. Si un
e-mail est enregistré comme document dans le module Documents, son texte fait
également partie de la recherche de documents.

Le contenu de ses pièces jointes est également consultable par la recherche
(PDF avec reconnaissance de texte, images, fichiers texte et Word), sauf les
pièces jointes bloquées et avec les mêmes limites que dans le module
Documents. Il en va de même pour les fichiers des notes d’e-mail issues de la
réception des e-mails ou de la boîte aux lettres.
