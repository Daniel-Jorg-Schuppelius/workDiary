---
title: "Trajets, frais & indemnités forfaitaires"
topic: travel-expenses.manage
version: 10
keywords:
    - notes de frais
    - frais de déplacement
    - carnet de route
    - indemnités kilométriques
    - indemnité de repas
    - per diem
    - scanner un justificatif
    - ticket de caisse
    - rembourser des frais
    - véhicule de fonction
    - avantage en nature
    - temps de conduite
    - carnet de trajets
    - saisir un trajet
audience: []
modules:
    - module.spesen
related:
    - invoices.manage
    - exports.payroll
    - reports.overview
---

Le carnet de bord, les frais et les indemnités de repas documentent
les déplacements professionnels séparément, mais avec une période et
des justificatifs communs. Saisissez le trajet avec date, distance,
motif, véhicule et relevés kilométriques, complétez les dépenses avec
catégorie, montant, mode de paiement et justificatif, faites calculer
le forfait pour les voyages de plusieurs jours, puis vérifiez le tout
avant de le transmettre pour approbation ou décompte. Justificatifs,
kilométrages et horaires doivent être plausibles ; les enregistrements
approuvés ou décomptés ne sont pas modifiés en silence — les
corrections suivent un chemin traçable.

## Saisir un trajet

Vous créez un nouveau trajet via **Nouveau …** dans la barre latérale : dans le
groupe **Planification**, **Carnet de trajets** ouvre la boîte de dialogue
**Enregistrer un nouveau trajet**. Tous les trajets saisis figurent sous
**Déplacements et frais** → **Carnet de bord**.

- **Trajet :** **Date**, **Véhicule** (type de véhicule avec son tarif
  kilométrique), **Véhicule de flotte (optionnel)**, **Type de trajet** ainsi
  que **De (adresse)** et **Vers (adresse)**.
- **Distance et tarif :** **Distance (km, aller simple)** est obligatoire. Si
  **Tarif €/km (facultatif)** reste vide, le tarif du véhicule de flotte
  s'applique, sinon celui du type de véhicule. S'y ajoutent **Kilométrage au
  départ (km)**, **Kilométrage à l’arrivée (km)**, **Début (heure)** et **Fin
  (heure)** ; si le trajet se termine après minuit, saisissez simplement l'heure
  la plus petite.
- **Attribution :** **Projet (facultatif)**, **Client (facultatif)** et
  **Objet**. Le choix du client préremplit la destination à partir de l’adresse du client, et pour les indemnités le lieu et le pays ; vos saisies restent.
- **Options et notes :** **Aller-retour (double les km)**, **Remboursable**
  (présélectionné) et **Notes**.

**Saisir** enregistre le trajet à votre nom et revient à la liste. Si le début
et la fin sont renseignés, WorkDiary crée par défaut une saisie de temps non
facturable pour le temps de trajet. Un kilométrage d'arrivée plus élevé est
repris dans le véhicule de flotte. Si le véhicule de flotte est en **Mode
carnet de bord**, les relevés kilométriques sont obligatoires et le trajet est
figé après la fin de la journée. Toute personne connectée peut saisir des
trajets si votre organisation utilise le module ; un trajet appartient toujours
à la personne qui l'a saisi.

## Indemnité de repas : avec ou sans nuitée

Si un voyage dépasse minuit, le formulaire demande **Nuitée à l’extérieur ?**. La
valeur proposée est Oui à partir de 24 heures, sinon Non. Vous pouvez la modifier.

- **Avec nuitée :** un taux partiel pour le jour de départ et un pour le jour de
  retour, des journées complètes entre les deux.
- **Sans nuitée,** par exemple pour un travail de nuit, le plus favorable de deux calculs
  s’applique.
- **Chaque jour séparément :** un taux partiel pour chaque jour de plus de 8 heures, un
  taux complet pour chaque jour de 24 heures.
- **Les deux jours ensemble** (un seul minuit) : un taux partiel au-delà de 8 heures, un
  taux complet à partir de 24 heures. Il vaut pour le jour où l’absence est la plus longue.

Exemples sans nuitée, taux pour l’Allemagne : de 20 h à 6 h, cela fait 10 heures, donc
14 euros. De 22 h à 5 h, cela fait 7 heures, donc rien. De 8 h à 14 h le lendemain, cela
fait plus de 8 heures chaque jour, donc deux fois 14 euros.

Le jour sans taux propre reste dans la liste. Saisissez-y les repas reçus ce jour-là. Pour
un voyage de deux jours, ils réduisent le taux unique. Les repas sont conservés quand vous
changez la réponse.

Les anciens voyages sans cette indication sont calculés comme avec nuitée. Si l’un
d’eux est encore un brouillon, le formulaire pose la question à la prochaine
modification. Les voyages soumis restent inchangés. Un voyage créé à partir d’un trajet
n’a pas non plus d’indication au départ : complétez-la dans la fenêtre qui s’ouvre.

## Délai de trois mois

Pour un même lieu d’activité, l’indemnité exonérée n’est due que pendant trois mois. La
tuile **Règle des 3 mois** indique le dernier jour.

- Le délai ne commence que la semaine où vous y étiez au moins trois jours. Avec deux jours
  par semaine au plus, il ne court pas.
- Quatre semaines complètes sans y passer un jour le font repartir, quelle que soit la
  raison de la pause.
- WorkDiary vous avertit si des jours du voyage sont postérieurs à la fin. Rien n’est bloqué.

## Annuler un voyage

Si vous annulez un voyage soumis, son frais encore ouvert est annulé aussi. Si le frais est
déjà approuvé, remboursé, facturé ou corrigé, le voyage reste.

## Justificatif obligatoire

Si la catégorie exige un justificatif, le frais ne peut être soumis qu'avec
celui-ci. Ensuite :

- **Remplacer un justificatif :** tant que le frais est soumis, au moins un
  justificatif y reste joint. Téléversez d'abord le nouveau, puis supprimez
  l'ancien.
- **Changer de catégorie :** après la soumission, vous ne passez à une catégorie
  avec justificatif obligatoire qu'une fois celui-ci téléversé.
- **Approuver :** l'approbation vérifie à nouveau le justificatif. S'il manque,
  la personne l'ajoute ou le frais est refusé.
- **Après l'approbation**, aucun justificatif ne peut plus être supprimé, même
  par les administrateurs.

Dans un brouillon et après un refus, les justificatifs restent supprimables. Les
forfaits repas n'ont pas besoin de justificatif.

Seuls les brouillons et les frais refusés peuvent être soumis, y compris par les
administrateurs. Le refus groupé ignore vos propres frais et en indique la raison ;
les autres sont refusés.

## Associer un frais à une pièce comptable

Si la même dépense figure déjà comme pièce entrante en comptabilité, associez
cette pièce au frais dans la boîte de dialogue du justificatif. Sont proposées
les pièces de même montant brut (à deux centimes près) dont la date s’écarte
d’au plus 14 jours de la date du frais. **Associer** confirme qu’il s’agit de
la même opération : dans le flux des pièces, seule la pièce compte alors. Une
pièce appartient à un seul frais ; vous supprimez l’association dans la même
boîte de dialogue.

Cela fonctionne avec Lexoffice et avec chaque logiciel dont WorkDiary reflète
les pièces entrantes (sevDesk, Akaunting, Invoice Ninja). La transmission d’un
frais comme nouvelle pièce (ci-dessous) n’existe que pour Lexoffice.

## Transmettre un frais à la comptabilité comme justificatif

Un frais **approuvé** peut être transmis directement depuis le dialogue des
justificatifs au système comptable de référence comme pièce d’achat — au lieu
de le saisir une seconde fois. L’ID externe revient à la création ; le doublon
ne peut pas naître.

Trois règles :

- **Frais approuvés uniquement.** La transmission est irrévocable — le système
  cible ne connaît ni modification ni suppression des pièces. Les corrections
  y passent par une contre-pièce.
- **Pas de transmission sans catégorie comptable.** La correspondance se gère
  par catégorie de frais (Administration → Catégories de frais) ; une
  catégorie devinée serait pire que le message d’erreur.
- **Dès la transmission, la pièce fait foi.** Le lien ne peut plus être
  défait — la pièce existe, liée ou non.

Les fichiers du frais sont transmis avec — sans fichier, la pièce ne vaut rien
pour la comptabilité.

### Correction par contre-justificatif

Si quelque chose ne va pas dans un frais déjà transmis, vous le corrigez dans la
boîte de dialogue du justificatif **par un contre-justificatif** – motif
obligatoire. Un avoir d'achat du même montant est transmis et annule le
justificatif d'origine en comptabilité. En même temps, un nouveau frais est créé
en **brouillon** avec une référence à l'ancien ; il passe par la validation et la
transmission comme tout autre.

Si le frais d'origine était validé mais pas encore remboursé, il est annulé –
sinon les deux seraient payés. S'il était déjà remboursé, le brouillon indique
que seule la différence doit être remboursée.

## Scanner le justificatif au lieu de le saisir

Au lieu de saisir montant, date et commerçant à la main, vous pouvez
**photographier le justificatif ou le déposer en PDF**. La reconnaissance lit
les champs habituels et préremplit le formulaire.

Le résultat est une **proposition**, pas une écriture finie : vérifiez montant,
date, taux de taxe et commerçant avant d'enregistrer. Les photos mal éclairées,
le papier thermique et les justificatifs manuscrits sont les sources d'erreur
les plus fréquentes.

Le justificatif d'origine reste attaché tel quel — la reconnaissance ne le
remplace pas, elle vous épargne seulement la saisie.

## Carnet de bord : signature, correction et comparaison 1 %

En mode carnet de bord, la personne qui conduit clôture un trajet **avec sa
signature** ; le trajet est ensuite verrouillé. Un trajet déjà verrouillé en fin
de journée peut encore être signé. Si un trajet au milieu de la chaîne est corrigé
par un trajet d'annulation et que son kilométrage final change, le trajet suivant
commence automatiquement à ce point — sous forme de correction de suite,
l'original est conservé.

La **comparaison 1 %** sous le justificatif du carnet de bord oppose, par véhicule
et par année, la méthode du carnet de bord à la règle du 1 %. Le véhicule a
besoin du prix catalogue brut et de la distance domicile–travail ; vous y saisissez
les autres coûts annuels (leasing, assurance, taxe), l'énergie provient des
justificatifs de carburant et de recharge. En option, un paramètre bloque les
nouveaux trajets tant que le contrôle obligatoire d'un véhicule est en retard.

**Temps de conduite et de repos.** Si votre organisation applique les règles
de temps de conduite, indiquez un second conducteur sur le trajet (équipage
multiple) ou marquez les traversées où le véhicule voyage sur un ferry ou un
train. Le second conducteur n'accumule pas de temps de conduite, mais son temps
dans le véhicule ne compte pas comme repos ; en équipage multiple, 9 heures de
repos en 30 heures suffisent. Une traversée en ferry ou en train n'interrompt
pas le repos.

**Justificatif et remboursement :** si la catégorie exige un justificatif, la note de frais reste un brouillon tant qu’il n’est pas joint ; téléversez-le via « Justificatif », puis soumettez-la. Le marquage comme remboursée ouvre une boîte pour la référence de remboursement (par exemple le libellé du virement) ; elle figure dans l’export des frais.

**Référence de remboursement et véhicule :** en remboursant une dépense ou un forfait, vous saisissez une référence, par exemple le libellé du virement. Dans le carnet de route, vous indiquez l’immatriculation ou la désignation des véhicules privés ou tiers.

## Montant du justificatif, taxe et refacturation

- **Le montant du justificatif prime :** Le montant brut du justificatif fait
  foi. workDiary calcule le net à partir du brut et du taux de taxe ; la taxe
  est le brut moins le net. Si vous changez le taux, le brut reste. Le net ne
  prime que si vous modifiez le net seul ou si aucun brut n’est saisi.
- **Refacturation au client :** Une dépense passe sur la facture comme
  position pour son montant net ; la facture calcule la TVA. Les petites
  entreprises en franchise refacturent le montant brut.
- **Devise étrangère :** Si la dépense est libellée dans une autre devise que
  la facture, workDiary convertit au cours mensuel. Si le cours manque, aucune
  dépense n’est reprise ; le message indique la devise et le mois. Vous tenez
  les cours dans la comptabilité, auprès des règles d’écriture, sous « Taux de
  change ».
