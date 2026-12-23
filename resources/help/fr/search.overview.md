---
title: "Recherche et recherche d'activités"
topic: search.overview
version: 5
keywords:
    - recherche plein texte
    - recherche globale
    - trouver une saisie
    - historique client
    - travaux effectués
    - opérateurs de recherche
    - expression exacte
    - exclure un mot
    - fautes de frappe
    - synonymes de recherche
    - filtrer par mots-clés
    - recherche approximative
audience: []
related: []
---

La recherche répond avant tout à une question : **qu'a-t-on fait, quand et pour
quel client ?** Elle parcourt les saisies de temps (y compris les notes de
télémaintenance et les lignes de feuilles de temps), les missions avec
commentaires, les notes de feuilles de temps, les tickets, procès-verbaux,
points ouverts, notes de communication et articles de connaissances — chacun
avec projet, client final et client comme contexte. En dessous figurent les données de base
et les pièces : clients, fournisseurs, leads, projets, tâches, contrats, objets,
factures, factures entrantes, commandes, frais, articles, personnes, documents,
formulaires et pièces jointes — chacun uniquement avec le module activé et le
droit de lecture.
S'y ajoutent les données des plugins : pièces des logiciels de comptabilité,
commandes Etsy et Billbee (pour l'administration) ; les tâches reprises
indiquent leur plugin, par exemple « GitHub Issues ».

« Tous les résultats de ce groupe » affiche un groupe seul avec jusqu'à 200
résultats. Période, personne et client s'y appliquent aussi : les factures
filtrent par date de facture, les tâches par personne assignée, les leads par
responsable. Si un groupe ne connaît pas le filtre de personne ou de client
choisi — fournisseurs ou articles, par exemple —, il est omis au lieu
d'apparaître sans filtre.

## Comment la recherche fonctionne

- Tous les mots doivent apparaître, peu importe où : « smtp exchange » trouve la
  saisie « Sendeconnector basculé sur SMTP » dans le projet « Migration Exchange ».
- La recherche porte sur le début des mots : « exch » trouve « Exchange » et
  « Exchangeserver ».
- Des mots entre guillemets (« smtp relay ») doivent se suivre directement.
- Un signe moins exclut : « imprimante -toner ».
- Les mots de remplissage comme « quand avons-nous … fait » sont ignorés.
- Si un mot n'apparaît nulle part, la recherche inclut des mots d'orthographe
  proche et l'indique. « Orthographes similaires » inclut aussi des variantes
  pour les mots connus — utile en cas de fautes de frappe dans les notes.
- L'administration gère les synonymes sous Système › Organisation › Synonymes
  de recherche.

## Vue d'ensemble et filtres

« Clients & clients finaux » montre où il y a des résultats et sur quelle
période ; un clic filtre dessus. La barre de filtres propose source, période,
personne, client (y compris ses clients finaux), client final et tri. Sans terme
de recherche mais avec un client, un client final ou un projet, les activités les
plus récentes s'affichent.

« Mots-clés dans les résultats » compte les mots-clés des entrées trouvées ; un
clic restreint à l'un d'eux, la croix du filtre le retire. Si vous pouvez voir les
collections, la barre de filtres propose aussi **Collection**, sous-collections
comprises. Les deux filtres fonctionnent aussi sans terme de recherche. Seules
les entrées que vous pouvez ouvrir sont comptées : les mots-clés de contenus
confidentiels d'autres personnes n'apparaissent donc pas.

## Texte dans les fichiers

Les documents et les pièces jointes des e-mails enregistrés se trouvent aussi
par leur contenu : PDF (pages numérisées via la reconnaissance de texte),
images, fichiers texte et Word. Les pièces jointes d’e-mails apparaissent dans
le domaine **Pièces jointes** : fichiers des notes d’e-mail issues de la
réception des e-mails ou de la boîte aux lettres, ainsi que les pièces jointes
d’un fichier `.eml` ou `.msg` enregistré. Elles n’apparaissent que si vous
pouvez voir la note ou le dossier.

- La lecture a lieu en arrière-plan, peu après l’enregistrement.
- Les pièces jointes bloquées (contrôle d’authenticité de l’e-mail) ne sont
  jamais lues.
- Si une pièce jointe est aussi enregistrée comme document dans le module
  Documents, elle n’apparaît qu’une fois : comme document.
- Documents et pièces jointes partagent les mêmes limites : les fichiers de
  plus de 50 Mo ne sont pas lus ; au-delà de 100 pages, seul compte le texte
  déjà présent dans le PDF, sans reconnaissance de texte. L’administration
  peut ajuster ces deux valeurs.

## Points d'entrée

Outre le contenu et la réponse, le champ de recherche de la liste des ordres
trouve aussi le titre, l'adresse, le client, le projet, l'appareil, le type, le
mot-clé, la personne, le commentaire, les champs personnalisés et le numéro
(par exemple « #123 »).

La page client, la page client final et le projet ont leur propre champ de
recherche ou bouton. Un appelant reconnu ouvre directement la recherche avec son
filtre client. Avec le module IA actif, « Réponse IA » résume les résultats.

La liste de résultats respecte les limites de modules et de droits — seuls les
éléments que votre rôle peut ouvrir sont affichés.
