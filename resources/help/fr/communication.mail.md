---
title: "E-mail dans votre boîte"
topic: communication.mail
version: 6
keywords:
    - e-mail
    - boîte aux lettres
    - boîte partagée
    - IMAP
    - Microsoft 365
    - boîte de réception
    - brouillon
    - répondre
    - responsabilité
    - archive
    - espace de travail
    - envoyer
    - boîte d'envoi
    - classer
    - diagnostic
    - catégories
    - dossier de recherche
    - carnet d’adresses
    - relance
    - invitation
    - règles
    - absence
    - délégation
    - modèles
    - migration
audience: []
modules:
    - module.mailclient
related:
    - communication.chat
    - communication.notes
---

Sous « E-mail », vous lisez et traitez vos boîtes aux lettres directement
dans WorkDiary. Vous seul voyez un compte personnel. Une boîte partagée
n'est visible que pour les personnes inscrites comme membres ; même les
administrateurs n'y ont pas accès sans en être membres. Votre serveur de
messagerie reste chargé de la réception et de la distribution ; WorkDiary
ne conserve qu'une copie de travail limitée.

## Connecter un compte

Vous connectez un compte via Microsoft 365 ou via IMAP et SMTP. Avec
Microsoft 365, vous vous connectez auprès du fournisseur ; si vous
modifiez ensuite l'adresse d'une boîte partagée, une nouvelle connexion
est nécessaire. Avec IMAP, WorkDiary vérifie le serveur de messagerie
avant d'établir la connexion. Il se connecte uniquement de manière
chiffrée et vérifie toujours le certificat. Les serveurs internes de votre
propre réseau nécessitent une autorisation de l'administration.

WorkDiary synchronise les e-mails en arrière-plan, à partir de la période
que vous choisissez lors de la connexion. La recherche ne porte que sur
les e-mails déjà synchronisés ; la page indique depuis quand la
synchronisation a lieu et quand a eu lieu la dernière récupération. Les
e-mails non lus apparaissent quelle que soit la période choisie.

## Lecture et pièces jointes

WorkDiary charge le texte d'un e-mail à la première ouverture. Les
e-mails mis en forme s'affichent dans une zone isolée : les images
externes, les scripts et les formulaires restent bloqués. « Texte seul »
affiche uniquement la version texte. Vous téléchargez les pièces jointes
quand vous en avez besoin ; un nom de fichier qui simule un autre type est
signalé par un avertissement. WorkDiary reconnaît les e-mails liés à
leurs références de réponse, et non à l'objet.

Lorsque vous ouvrez un e-mail, il est considéré comme lu, également chez
le fournisseur. Dans une boîte partagée, cet état est le même pour tous
les membres.

## Classer

Marquer, déplacer, archiver et « Mettre à la corbeille » agissent
directement dans la boîte chez le fournisseur. Vous pouvez traiter des
e-mails isolés ou une sélection de la liste. Si le fournisseur refuse une
modification, l'affichage reste inchangé et vous recevez un avertissement.
WorkDiary ne supprime jamais définitivement un e-mail.

## Rédiger et brouillons

Vous rédigez les nouveaux e-mails, les réponses et les transferts dans
une boîte de dialogue. Le brouillon est enregistré pendant la saisie, de
sorte que vous pouvez le reprendre après un rechargement ; la page de la
boîte liste les brouillons ouverts. Vous seul voyez vos brouillons, y
compris dans une boîte partagée. Si vous travaillez sur le même brouillon
dans deux fenêtres, WorkDiary vous avertit au lieu d'écraser
silencieusement. Votre signature et le pied de page de l'organisation sont
ajoutés à l'envoi.

## Envoi et boîte d'envoi

Avec « Envoyer », WorkDiary enregistre le brouillon et remet l'e-mail à
votre serveur de messagerie. Un double clic n'envoie pas deux fois. Vous
ne pouvez envoyer que depuis les boîtes pour lesquelles vous disposez du
droit Envoyer ; WorkDiary le vérifie de nouveau juste avant la remise.
Avec Microsoft 365, le fournisseur classe lui-même l'e-mail envoyé dans
« Envoyés » ; avec IMAP, WorkDiary s'en charge.

Vous ouvrez la « Boîte d'envoi » depuis le menu de la page de la boîte.
Elle affiche vos e-mails encore en cours d'envoi ou qui attendent votre
décision. S'il est impossible de dire avec certitude qu'un e-mail est
parti, par exemple après un dépassement de délai, WorkDiary ne le renvoie
pas de lui-même. S'il apparaît dans « Envoyés », il compte comme envoyé.
Sinon, vous choisissez « Confirmer comme envoyé », « Renvoyer » ou
« Marquer comme traité ». Si seul le classement dans « Envoyés » échoue,
vous ne relancez que celui-ci ; l'e-mail n'est pas envoyé une seconde
fois.

## Boîtes partagées

La personne qui gère une boîte partagée inscrit les membres et attribue
séparément les droits lire, modifier, envoyer et gérer. Pour chaque
e-mail, vous pouvez indiquer qui en est responsable et s'il est traité ;
cela est indépendant de lu et non lu. Les e-mails ouverts attribués
apparaissent dans la liste de travail.

Avant que vous répondiez, WorkDiary vérifie si quelque chose a changé
depuis l'ouverture, par exemple la réponse d'une collègue ou une nouvelle
responsabilité. Vous confirmez explicitement l'avertissement avant
d'envoyer.

## Classer dans un dossier

Avec « Classer », vous enregistrez un e-mail comme note de communication
sur une commande, un projet ou un client. WorkDiary propose des cibles à
partir de l'expéditeur et des numéros figurant dans le texte. Vous
joignez les pièces jointes au choix à la note ou aux documents. Un même
e-mail n'est enregistré qu'une fois par cible, même s'il a déjà été
comptabilisé via la réception des e-mails. Les personnes qui voient la
note voient le texte repris, pas votre boîte.

## Déconnecter, supprimer et diagnostic

« Déconnecter » arrête la relève et l'envoi et supprime le mot de passe
et la connexion ; les e-mails encore en attente ne sont plus envoyés. La
copie de travail est d'abord conservée, puis supprimée au bout de
30 jours. Un compte déconnecté peut être reconnecté ou supprimé avec
« Supprimer définitivement » ; les e-mails classés dans des dossiers sont
conservés. Si vous changez le serveur ou l'utilisateur d'un compte, la
synchronisation reprend depuis le début ; pour un autre serveur, vous
saisissez de nouveau le mot de passe.

La personne qui gère une boîte voit son état sous « Diagnostic » : la
dernière et la prochaine relève et les dernières erreurs. Lorsqu'une
personne quitte l'organisation, ses comptes personnels sont déconnectés ;
une boîte partagée qu'elle seule gérait est transmise ou suspendue
jusqu'à ce que quelqu'un la reprenne.

## Catégories, favoris et dossiers de recherche

Vous classez les e-mails avec des catégories par boîte. Avec Microsoft 365,
les catégories apparaissent aussi dans Outlook et inversement. Sur
demande, la liste affiche toutes les boîtes et tous les dossiers à la
fois et filtre par catégorie. Vous enregistrez une recherche comme
dossier de recherche et un dossier comme favori ; vous seul les voyez.
La recherche globale trouve les e-mails par objet et expéditeur, mais
uniquement dans les boîtes dont vous êtes membre.

## Tâches et relances

Depuis un e-mail, vous créez une tâche ou une relance privée. WorkDiary
ne reprend l'objet et le texte que si vous les cochez. L'e-mail reste lié
tant que la tâche ou la relance est ouverte ; vous retrouvez ainsi le
chemin vers l'e-mail. Vous seul voyez une relance privée.

## Carnet d’adresses et destinataires

Lors de la rédaction, WorkDiary propose des destinataires de votre carnet
d’adresses, du carnet d’adresses commun et, avec le droit correspondant,
des clients, fournisseurs et participants externes. Les contacts
personnels ne sont visibles que par la personne qui les a créés, pas même
par l'administration. « Partager avec tous » fait passer un contact dans
le carnet commun ; si la personne y figure déjà, vous décidez de compléter
l'entrée ou d'en créer une distincte. Vous importez des contacts depuis
une vCard ou un fichier CSV d'Outlook ou de Google ; un aperçu s'affiche
avant l'enregistrement.

Si une personne demande l'accès à ses données au titre de l'art. 15 RGPD,
les entrées portant son adresse e-mail figurent aussi dans la réponse,
y compris celles des carnets personnels. Vous recevez alors une
notification sans contenu.

## Espace de travail

La barre au-dessus de la boîte relie e-mail, aujourd'hui, calendrier,
contacts, liste de travail et notes. Depuis un e-mail, « Rendez-vous,
tâche, note … » crée un rendez-vous, une tâche, une relance ou une note,
ou enregistre l'expéditeur dans le carnet d’adresses ; le chemin de
retour vers l'e-mail est conservé. Le texte de l'e-mail n'est repris que
si vous le choisissez expressément.

## Invitations et réunions

Une invitation apparaît sous forme de carte « Invitation » au-dessus du
texte de l’e-mail : avec IMAP à partir de la pièce jointe de calendrier,
avec Microsoft 365 à partir de la demande de réunion. La carte indique
les participants obligatoires et facultatifs, les salles avec leur
occupation, vos propres chevauchements et, avec une connexion au
calendrier Microsoft 365, les disponibilités de vos collègues. Les
réunions en ligne sont signalées selon leur fournisseur.

« Accepter », « Provisoire » et « Refuser » ouvrent une boîte de
dialogue. Elle indique ce qui se passera dans le calendrier, et vous
choisissez la boîte aux lettres pour la réponse. La réponse part vers
l’organisateur sous forme de réponse de calendrier ; si vous n’en
envoyez pas, il n’en sait rien. Le rendez-vous est créé comme rendez-vous
privé dans votre calendrier, les séries avec leurs exceptions, avec des
rappels comme pour vos propres rendez-vous. Vous reprenez une version
plus récente de l’organisateur en répondant de nouveau ; les versions
plus anciennes ne changent rien. « Appliquer l'annulation » marque le
rendez-vous ou une seule occurrence d’une série comme annulé. Si le
calendrier ne peut pas reprendre toutes les dates d’une invitation, la
carte les indique ; saisissez-les alors manuellement.

Seuls les e-mails de l’organisateur dont vous avez accepté l’invitation
modifient le rendez-vous. Si une modification vient d’un autre
expéditeur, un avertissement apparaît. Si un autre système gère votre
calendrier ou si vous n’avez pas le droit de créer vos propres
rendez-vous, seule la réponse est envoyée.

## Texte mis en forme et modèles

Dans la boîte de dialogue de rédaction, vous mettez en gras, en italique
et en souligné, créez des listes et des liens. Les liens ne sont
possibles qu’avec « https: » ou « mailto: ». Le contenu collé est
nettoyé, et WorkDiary crée lui-même la partie texte brut de l’e-mail.

Vous insérez des modèles pendant la rédaction. Les modèles personnels ne
sont visibles que par vous ; les modèles partagés sont gérés par les
personnes disposant du droit de facturation. Les pièces jointes d’un
modèle sont copiées dans le brouillon. Les champs variables sont remplis
pour le premier destinataire s’il s’agit d’un client que vous pouvez
voir.

Vous choisissez la priorité et l’accusé de lecture pour chaque e-mail.
L’envoi d’un accusé dépend du destinataire. Si quelqu’un vous demande un
accusé de lecture, WorkDiary n’y répond jamais de lui-même.

## Envoyer plus tard et annuler

Avec « Envoyer plus tard », vous choisissez une heure d’envoi dans votre
heure locale, au plus un an à l’avance. Jusque-là, l’e-mail attend dans
la boîte d’envoi et le brouillon est verrouillé ; vous annulez l’envoi
dans la boîte d’envoi. Si un e-mail planifié a plus de 24 heures de
retard, par exemple après une panne, WorkDiary ne l’envoie plus de
lui-même ; la boîte d’envoi le présente pour décision. Si vous perdez le
droit Envoyer, vos e-mails planifiés ne partent pas non plus.

Après « Envoyer », vous disposez de 10 secondes pour « Annuler ».
Ensuite, l’e-mail est chez le serveur de messagerie et il n’y a pas de
rappel.

## Règles et actions rapides

Vous configurez les règles dans le menu de la page de la boîte aux
lettres sous « Règles et actions rapides ». Une règle agit d’elle-même
après chaque synchronisation sur les nouveaux e-mails de la boîte de
réception, à partir de son enregistrement. Une action rapide est
personnelle et ne s’exécute que lorsque vous la déclenchez sur un
e-mail.

Les conditions portent sur l’expéditeur, le destinataire, l’objet et la
présence d’une pièce jointe ; toutes ou au moins une doivent être
remplies. Comme effet, une règle classe l’e-mail dans le dossier d’un
client ou d’un projet, crée une tâche, le transfère, attribue une
catégorie, l’attribue dans une boîte partagée, le marque, le déplace ou
l’archive. Le transfert exige le droit Envoyer. « Aucune autre règle
ensuite » termine la chaîne, tout comme une règle qui déplace l’e-mail.

L’essai à blanc montre les correspondances parmi les 200 derniers e-mails de la
boîte de réception, sans rien modifier. Chaque règle indique si elle
s’exécute dans WorkDiary ou chez le fournisseur ; les règles du
fournisseur sont ici en lecture seule et ne sont pas disponibles pour
IMAP. Un e-mail n’est classé qu’une fois par dossier, que ce soit par
une règle ou une action rapide. Rien n’est jamais transféré à l’adresse
de la boîte elle-même, et une règle ignore vos propres e-mails envoyés.
Une règle s’exécute avec vos droits ; sans accès, elle est suspendue, et
les erreurs figurent dans la colonne « Exécutions ».

## Absence

Vous configurez la réponse automatique d’absence d’une boîte personnelle
Microsoft 365 sous « Absence » dans le menu de la page de la boîte aux
lettres. À la première activation, Microsoft vous demande une fois votre
consentement pour les paramètres de la boîte. Depuis WorkDiary, une
absence a toujours un début et une fin ; vous voyez l’état réel chez le
fournisseur. Si quelqu’un a modifié la réponse dans Outlook entre-temps,
vous recevez un avertissement au lieu d’un écrasement silencieux. Une
automatisation de congés active est également affichée.

Sur la page des catégories, vous reprenez avec Microsoft 365 les
couleurs de vos catégories Outlook.

## Délégations

Sous « Délégations » dans le menu de la page de la boîte aux lettres,
vous accordez une délégation pour une boîte partagée ou pour votre
calendrier. Dans une boîte aux lettres, la personne déléguée reçoit au
plus les droits Lire, Modifier et Envoyer, jamais Gérer ; dans le
calendrier, vous choisissez l’étendue. Une échéance est obligatoire, au
plus 366 jours, et la délégation vaut jusqu’à la fin du jour choisi.
« Terminer » prend effet immédiatement pour les deux parties. Une
délégation dans le domaine du personnel ne donne aucun droit sur la
messagerie ou le calendrier.

## Migration et export

Sous « Migration et export » dans le menu de la page de la boîte aux
lettres, vous reprenez les données de votre ancien programme : e-mails
(.eml, .msg, .mbox ou ZIP), contacts (vCard ou CSV), calendrier (ICS),
tâches (CSV d’Outlook ou ICS) et notes (TXT ou ZIP). Un aperçu montre
d’abord toutes les entrées ; vous désélectionnez ce qui ne doit pas être
repris, enregistrez la sélection et lancez la reprise. Les entrées déjà
présentes sont ignorées : les e-mails selon leur identifiant de message,
les rendez-vous et les tâches ICS selon leur UID, les contacts selon
l’adresse e-mail ou le nom.

Les e-mails vont directement dans le dossier choisi chez le fournisseur.
Microsoft 365 n’offre aucun moyen pour cela ; vous y reprenez les
e-mails via IMAP ou dans Outlook. Si la connexion est interrompue, la
migration s’arrête et « Reprendre » continue au même endroit. Les
entrées en échec figurent dans la liste avec leur motif ; « Réessayer
les échecs » ne répète que celles-ci.

Un fichier .mbox contient un dossier entier, par exemple depuis
Thunderbird ou un export Google ; chaque e-mail devient une entrée
distincte. Thunderbird range les dossiers sous forme de fichiers sans
extension dans le dossier du profil (par exemple « Inbox ») : copiez le
fichier et ajoutez « .mbox » à son nom. Un e-mail trop volumineux ou
endommagé figure avec son motif dans l’aperçu ; les autres sont tout de
même repris. WorkDiary ne lit pas les fichiers PST ; enregistrez d’abord
les e-mails dans Outlook au format .msg ou .eml.

Les tâches deviennent des rappels privés. D’un fichier .ics, WorkDiary
reprend les tâches (VTODO) avec échéance et état d’achèvement ; la
priorité et les catégories figurent dans le texte de la note. Une
échéance à 23:59:59 vaut « à échéance ce jour-là ». Reprenez les
rendez-vous du même fichier sous « Rendez-vous ». Outlook n’exporte pas
lui-même les tâches en .ics ; ces fichiers proviennent par exemple
d’Outlook CalDav Synchronizer ou de Thunderbird.

L’export regroupe les e-mails d’un dossier sur la période choisie sous
forme de fichiers .eml dans un ZIP. Vous exportez les contacts et le
calendrier via le carnet d’adresses et l’abonnement au calendrier. Les
fichiers téléversés sont stockés chiffrés et supprimés 30 jours après la
fin, les migrations inachevées après 14 jours sans modification.
