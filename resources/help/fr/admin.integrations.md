---
title: "Gérer les intégrations"
topic: admin.integrations
version: 7
keywords:
    - interfaces
    - connecteurs
    - plugins
    - pointeuse
    - borne de pointage
    - mode kiosque
    - badge NFC
    - pointage QR code
    - code PIN terminal
    - SSO
    - Nextcloud
    - Stripe
    - boîte e-mail
    - dossier des factures
    - récupérer les anciens e-mails
    - boîte partagée
audience:
    - admin
    - buchhaltung
related:
    - admin.plugins
    - admin.lexoffice
---

Cette aide s'applique à toutes les pages de gestion des intégrations –
notamment CalDAV, WebDAV, Todoist, Zammad, Kimai/Clockify, réception
d'e-mails, téléphonie, messagerie d'équipe, terminaux de pointage,
expédition et SSO. Toutes les connexions suivent les mêmes principes de
base.

**Pointeuses, kiosque et points de check-in :** Lors de l'enregistrement
d'une pointeuse, deux adresses s'affichent une seule fois : l'adresse d'ingestion
pour les terminaux matériels et l'adresse kiosque qui transforme le navigateur
d'une tablette en terminal. Les deux contiennent le même jeton ; en cas de perte,
faites pivoter le jeton ou désactivez le terminal. Les badges lus par la puce NFC
de la tablette (Chrome sur Android) doivent être enregistrés comme identifiant
hexadécimal sans séparateurs. Les points de check-in sont des QR codes ou des
autocollants NFC sur des sites et des véhicules : la vue d'impression fournit le
code, et la même adresse peut être écrite sur un autocollant avec une
application NFC. Un code peut être photographié – pour attester la présence sur
place, définissez un rayon. La position est alors seulement vérifiée, pas
enregistrée.

Les badges peuvent être remplacés par un **PIN du terminal** : l'administration
le définit par personne avec matricule ; seul un hachage est enregistré, et après
cinq échecs il est bloqué 15 minutes et peut être débloqué ici.

**Par organisation :** Les intégrations sont activées et configurées par
organisation. Activation, identifiants, état de santé et historique des
erreurs ne valent toujours que pour l'organisation actuelle – dans une
autre organisation, la même connexion peut se trouver dans un état
totalement différent.

**Identifiants :** Vous déposez les tokens, mots de passe et identifiants
d'appareil dans la configuration du plugin concerné. Les valeurs
sensibles sont stockées chiffrées et n'apparaissent plus en clair après
l'enregistrement – ni dans l'interface, ni dans le journal d'audit.

**Contrôle de santé et désactivation automatique :** Chaque connexion est
surveillée en continu pour détecter les erreurs de connexion. Si les
erreurs s'accumulent au-delà du seuil configurable, la connexion est
automatiquement désactivée afin qu'elle ne produise pas d'erreurs en
cascade. Les intégrations désactivées automatiquement restent visibles
dans la vue d'ensemble et sont marquées en conséquence – après
résolution de la cause (p. ex. renouvellement d'un token expiré), vous
pouvez les réactiver. Un plugin défectueux isolé n'entraîne jamais
l'application avec lui : les erreurs sont enregistrées de manière
isolée.

**Données entrantes – Inbox d'abord :** Les imports ne reprennent rien
aveuglément. Les enregistrements entrants atterrissent d'abord dans
l'Inbox des intégrations, sont rapprochés des données existantes et ne
sont repris qu'après une correspondance univoque ou votre décision
manuelle. Les cas ambigus et les conflits restent en attente comme
entrées ouvertes de l'Inbox jusqu'à ce que vous les résolviez ou les
rejetiez.

**Imports de temps et mois validés :** Un import de temps n'écrit pas
dans un mois validé. Si le système tiers y crée, modifie ou supprime
une saisie de temps, l'état local reste inchangé et le cas apparaît
comme conflit dans l'Inbox. Dès que vous rouvrez le mois, la prochaine
synchronisation reprend l'état externe et clôt le cas ; sinon, prenez-en
acte avec « Conserver le local ».

**Modifications sortantes – Outbox :** Les modifications à destination du
système tiers passent par une Outbox avec relance automatique. Si une
transmission échoue, elle est retentée ; les conflits détectés (p. ex.
lorsque le système tiers a été modifié entre-temps) retournent dans
l'Inbox pour clarification. Ainsi, aucune modification n'est perdue et
rien n'est écrit en double.

Si une transmission échoue encore après les relances, elle apparaît comme
cas dans l'Inbox. « Renvoyer » la relance à cet endroit ; le cas se clôt
dès que le système tiers confirme. S'il n'est pas certain que l'opération
soit arrivée (envoyée, sans réponse), WorkDiary exige d'abord une
confirmation explicite : vérifiez d'abord dans le système tiers, sinon
l'opération y existera en double. Les connexions disposant de leur propre
vérification sur le cas, comme orgaMAX, conservent leurs actions.

Un cas de transfert échoué ne propose ni la reprise de l’état distant ni le
maintien de l’état local : il ne connaît aucun état distant. Restent le
renvoi, le rejet et les actions propres à l’intégration.

Si la tâche de livraison est perdue, par exemple lors d’un plantage,
WorkDiary signale aussi le transfert comme cas après 24 heures. Il n’est
alors plus envoyé de lui-même. Si la file d’attente est seulement en retard
parce que le serveur était arrêté, WorkDiary attend et livre plus tard.

**Recommandation :** Après la mise en place d'une nouvelle connexion,
vérifiez le contrôle de santé, observez l'Inbox pendant quelques jours
pour repérer des conflits inattendus, et ne mettez en place des
processus automatisés qu'ensuite.

## Boîtes e-mail

Sous Administration → Réception d’e-mails, vous connectez des boîtes IMAP et
des boîtes Microsoft 365.

- **Relève selon l’état :** Les e-mails sont relevés à partir du jour indiqué
  sous « Relever à partir du », y compris ceux déjà lus. Chaque e-mail est
  traité une fois, puis marqué comme lu ou déplacé dans le dossier des e-mails
  traités, jamais supprimé.
- **Dossiers :** Avec Microsoft 365, vous choisissez le dossier dans la liste
  de la boîte ; elle se recharge après modification de l’adresse, et la boîte
  de réception s’y appelle INBOX. Avec IMAP, la liste apparaît après le premier
  enregistrement ; d’ici là, séparez les sous-dossiers par « / », p. ex.
  INBOX/Factures. S’il manque un dossier, le message
  apparaît sur la boîte.
- **Une boîte, plusieurs dossiers :** La même boîte peut être saisie plusieurs
  fois, chaque entrée avec son propre dossier et son propre usage – p. ex.
  info@ une fois pour la boîte de réception et une fois pour le dossier des
  factures. Un même dossier n’est autorisé qu’une fois par boîte.
- **Récupérer les anciens e-mails :** recule la date de début ; les prochaines
  relèves traitent les e-mails par lots, uniquement dans le dossier de cette
  entrée. Les e-mails et fichiers déjà repris ne sont pas créés deux fois.
- **Microsoft 365 :** Sans adresse de boîte, c’est la boîte du compte connecté
  qui s’applique. Pour une boîte partagée, saisissez son adresse ; le compte
  connecté doit y avoir un accès complet. La connexion dans le plugin
  Microsoft 365 demande les autorisations nécessaires – s’il en manque une,
  reconnectez l’envoi de mails à cet endroit. Les boîtes partagées arrivent
  par la relève régulière, sans notification immédiate.
- **Factures :** Avec l’option « Boîte de factures », chaque fichier PDF, XML
  ou image d’un e-mail devient une réception dans les factures entrantes. «
  Reprendre comme facture entrante » dans la boîte d’affectation reprend les
  factures d’autres boîtes.
- **Contrôle d’authenticité :** Sous « Identifiant de votre propre service de
  contrôle (authserv-id) », saisissez le nom par lequel votre serveur de
  réception commence sa ligne « Authentication-Results ». Seule cette ligne
  compte ; les lignes de contrôle qu’un expéditeur joint lui-même sont
  ignorées. Sans cette indication, aucun e-mail n’est considéré comme
  confirmé et aucune coordonnée bancaire ne devient connue avec le temps.
  Pour Microsoft 365, dont la ligne de contrôle ne porte pas d’identifiant,
  activez « Accepter la ligne de contrôle supérieure sans identifiant ». Ce
  commutateur n’existe que là : avec IMAP, la ligne d’un expéditeur se
  trouverait sinon en haut si votre serveur n’en écrit pas lui-même.
- **Feu de tonalité :** Le bouton « Feu de tonalité » active l’évaluation des nouveaux
  e-mails (désactivée par défaut). Chaque e-mail reçoit vert, jaune ou rouge
  avec une phrase de motif – pour cet e-mail seulement, jamais pour le
  client. L’évaluation utilise la capacité d’IA « Réception des e-mails : feu
  de tonalité » via l’aiguillage de l’IA, avec un appel par e-mail. Sans
  connexion adaptée, en cas de panne ou lorsque le budget de temps est
  épuisé, des mots-clés comme « résiliation » ou « avocat » décident ; sans
  correspondance, l’e-mail reste sans feu. Le rouge est signalé aussitôt par
  la notification « E-mail reçu avec un feu de tonalité rouge » aux rôles de la
  règle de notification (par défaut administration et comptabilité, qui peuvent ouvrir la boîte), sans
  expéditeur ni objet. Les e-mails en jaune figurent dans le résumé
  quotidien de toutes les personnes qui voient la boîte d’affectation. Le texte de l’e-mail n’est pas enregistré pour cela ; les
  réponses automatiques et les e-mails à l’authenticité rouge ne reçoivent
  pas de feu.

## Quelles intégrations existent

L'offre s'étoffe ; la liste ci-dessous nomme les intégrations disponibles par
usage, pour que vous n'ayez pas à deviner où va quoi :

- **Comptabilité et facturation :** lexoffice, orgaMAX, sevDesk, easybill,
  BuchhaltungsButler, InvoicePlane, Invoice Ninja, Akaunting, Firefly III et le
  point d'accès Peppol pour l'envoi de
  factures électroniques.
- **DATEV Online :** lots comptables par import EXTF et images de pièces
  directement vers DATEV Unternehmen online ; la connexion se fait avec
  DATEV.
- **Paiement en ligne :** Stripe, Mollie et SumUp pour le lien de paiement
  sur la facture, dans l'e-mail et dans le portail client ; vous
  choisissez le prestataire dans les paramètres de l'organisation.
- **Téléphonie et messages :** sipgate et FRITZ!Box pour les appels entrants et
  sortants, l'annuaire téléphonique pour les noms derrière des numéros inconnus
  (à titre de suggestion, via un service de recherche de votre choix), seven.io
  pour les SMS aux destinataires critiques.
- **Expédition :** DHL, FedEx et UPS pour les étiquettes et le suivi.
- **Fichiers et sauvegardes :** Nextcloud, WebDAV, Dropbox, Google Drive,
  SharePoint et S3 comme cible de stockage ou de sauvegarde, Paperless-ngx comme
  source de pièces, Seafile comme source de pièces et cible de sauvegarde.
- **Agenda, contacts et courrier :** Microsoft Graph, Google Agenda, CalDAV,
  CardDAV et Calendly pour les rendez-vous réservés.
- **Projets et temps :** Todoist, Jira, Asana, OpenProject, GitHub, GitLab,
  Gitea/Forgejo, Redmine, Vikunja, Kanboard, Plane, Taiga, Leantime, Toggl,
  Clockify, Kimai, SendHelp, Zammad, FreeScout, GLPI.
- **Commerce et gestion :** JTL-Wawi, Billbee, Etsy, WooCommerce, Shopware, PrestaShop.

Une intégration absente de cette liste n'existe pas — en cas de doute, demandez
plutôt que d'enregistrer des identifiants à un endroit non prévu pour cela.

**Événements récurrents des calendriers :** Les événements récurrents de
CalDAV, Google Agenda ou Microsoft 365 apparaissent dans la boîte de
réception comme événements individuels dans la fenêtre d'import, en tenant
compte des événements déplacés et annulés. Une série peut être créée comme
rendez-vous ou rejetée d'un coup en tant que groupe.

## GitHub et GitLab : reporter l’achèvement et le temps

Les tâches issues de GitHub et GitLab restent gérées par le système source.
Vous activez séparément deux retours sur la carte du plugin :

- **Reporter l’achèvement** (GitHub et GitLab) : lorsque la tâche est terminée
  dans WorkDiary, WorkDiary ferme l’issue avec une note ; si vous rouvrez la
  tâche, l’issue est rouverte.
- **Reporter le temps saisi** (GitLab uniquement) : chaque temps que vous
  saisissez pour une tâche liée est enregistré une seule fois par WorkDiary
  comme temps passé sur l’issue. Un minuteur en cours est enregistré avec sa
  durée à l’arrêt. Si vous modifiez ou supprimez ensuite la saisie, WorkDiary
  ne modifie pas l’enregistrement dans GitLab : GitLab ne renvoie aucun
  identifiant de l’enregistrement individuel. Corrigez alors le temps passé
  dans GitLab, dans le rapport de suivi du temps de l’issue. Le jeton nécessite
  le scope `api`.

GitHub ne propose pas de suivi du temps sur les issues ; seul le retour de
l’achèvement y existe.
