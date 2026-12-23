---
title: "Classement automatique des e-mails"
topic: communication.mail-filing
version: 1
keywords:
    - classé automatiquement
    - classement des e-mails
    - simulation
    - annuler
    - référence dans l’objet
    - répartir les pièces jointes
    - ZIP
    - règle d’expéditeur
    - boîte de réception
audience: []
related:
    - communication.notes
    - admin.integration-inbox
    - diary-entries.edit
---

La réception des e-mails peut classer elle-même un e-mail dans la bonne
commande lorsque la correspondance est sûre. Le classement suit le même chemin
qu’à la main : une note de communication sur la commande, les pièces jointes
dans les documents de la commande et les positions correspondantes de la liste
de demandes comme reçues.

## Quand un e-mail est classé

Une correspondance est sûre dans deux cas :

- **Référence dans l’objet.** Les e-mails d’une commande (demande, relance,
  réponse à une note) portent à la fin de l’objet une référence entre
  crochets, par exemple « [#a1B2c3D4e5-0f1e2d3c] ». Elle reste lorsque le
  client répond. La référence est vérifiée : une référence recopiée ou
  modifiée et celle d’une autre organisation ne sont pas reconnues.
- **Expéditeur.** L’expéditeur appartient à exactement un client, et ce client
  a exactement une commande ouverte ou exactement une qui attend des
  documents.

Ne sont jamais classés les e-mails sans contrôle d’authenticité au vert, les
e-mails générés automatiquement (réponses d’absence, rapports de remise), les
e-mails des boîtes de factures, d’appels ou de tickets et les e-mails des
boîtes personnelles du client de messagerie.

Un e-mail ne passe au vert que si l’« Identifiant de votre propre service de
contrôle (authserv-id) » est renseigné pour la boîte de réception. Sans cette
indication, tout e-mail reste à « À vérifier » et le classement automatique ne
classe rien.

## Activer

Dans l’administration de la réception des e-mails, **Classement automatique**
ouvre les paramètres :

1. **Niveau** : « Désactivé » (par défaut), « Simulation » ou « Activé ». En
   simulation, rien n’est classé, mais le journal montre ce qui l’aurait été.
   Observez d’abord en simulation.
2. **Seuil** : de 85 à 100. Une référence compte 100, un expéditeur avec
   exactement une commande ouverte 90, avec exactement une commande en
   attente 85.
3. Vous pouvez choisir un autre niveau par **boîte**. « Désactivé » pour
   l’organisation désactive toutes les boîtes.

## Journal « Classé automatiquement »

La liste sous **Notes de communication → Classé automatiquement** affiche
l’heure, le client, la commande, le destinataire, le motif, l’authenticité et
le voyant de tonalité. Les classements ouverts y figurent toujours, ceux vus ou
annulés dans la période de l’en-tête. La personne responsable de la commande,
à défaut la personne responsable du client, retrouve chaque classement dans sa
liste de travail et le marque comme **Vu**.

## Annuler

**Annuler** rétablit l’état d’avant le classement : le cas est de nouveau
ouvert dans la réception, la note et les documents sont supprimés, les
positions sont de nouveau ouvertes. Si vous choisissez le bon client, WorkDiary
y enregistre l’e-mail comme note et, si vous le souhaitez, retient
l’expéditeur pour ce client. Il vous faut pour cela l’autorisation « Voir et
annuler les classements automatiques d’e-mails de toutes les personnes ».

## Répartir les pièces jointes

Sur un e-mail de la réception et sur une note de communication, **Répartir les
pièces jointes** ouvre une boîte de dialogue : pour chaque pièce jointe, vous
choisissez le client, la commande ou la position d’une liste de demandes et le
type de document, ou vous la laissez de côté. Les archives ZIP sont ouvertes,
au plus 100 fichiers et 50 Mo par archive. Les archives contenues dans une
archive restent fermées. L’origine indique l’e-mail et le chemin dans
l’archive. Les pièces jointes bloquées par le contrôle d’authenticité ne
peuvent être réparties qu’après leur libération.
