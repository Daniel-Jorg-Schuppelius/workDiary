---
title: "Échéances clients"
topic: customers.deadlines
version: 2
keywords:
    - Échéances clients
    - Échéances
    - Déclaration anticipée de TVA
    - Prorogation permanente
    - Retenue sur salaires
    - État récapitulatif
    - Déclaration annuelle
    - Relevé des cotisations
    - Visite de conseil
    - Périmètre de prestations
    - Publication
    - Dépôt
    - Comptes annuels
    - Avis d’imposition
    - Délai de réclamation
    - Notification
    - Échéance personnalisée
audience: []
related:
    - contacts.manage
    - work-queue.overview
    - delegations.manage
    - accounting.filings
---

Certaines échéances ne dépendent pas d’un contrat mais des caractéristiques du
client et de la loi : la déclaration anticipée de TVA d’un client de cabinet,
le relevé des cotisations d’un client de paie, la visite de conseil d’un client
de soins. workDiary calcule ces **échéances clients** à partir des
caractéristiques et du périmètre de prestations du client, rappelle à temps et
les coche dès que la commande correspondante est terminée. L’interface parle de
« client » ; dans workDiary, « mandant » désigne l’organisation.

## Jeux de règles

Un **jeu de règles** contient les règles légales d’un secteur. Il est activé
lorsque le profil sectoriel l’apporte ou lorsque vous l’activez sous
**Échéances clients › Paramètres**.

- **Conseil fiscal :** déclaration anticipée de TVA (10e jour après la
  période, un mois plus tard avec prorogation permanente), acompte spécial
  (10 février pour les déclarants mensuels avec prorogation), retenue sur
  salaires (10e jour, jamais prolongée), état récapitulatif (25e jour, jamais
  prolongé), déclarations annuelles par impôt selon le périmètre (avec
  conseiller : fin février de la deuxième année suivante, sinon 31 juillet ;
  délais transitoires jusqu’en 2024) et – avec la prestation **paie** – relevé
  et échéance des cotisations sociales (antépénultième jour ouvré bancaire,
  relevé deux jours ouvrés bancaires avant). Si une échéance fiscale tombe un
  week-end ou un jour férié **au siège du centre des impôts**, le jour ouvré
  suivant s’applique ; avec plusieurs caisses maladie, la date la plus précoce
  de tous les Länder s’applique.
- **Soins à domicile :** visite de conseil selon le § 37, al. 3 SGB XI –
  obligatoire uniquement avec l’allocation de soins et un niveau 2 à 5, une
  fois par semestre ; aux niveaux 4 et 5, sur demande, une fois par trimestre.
  workDiary lit le niveau dans la classification du client.

## Gérer les caractéristiques

Dans le **cockpit du client**, la carte **Échéances clients** montre les
caractéristiques et les prochaines échéances ouvertes. **Caractéristiques des
échéances** ouvre la boîte de dialogue, préremplie comme la version en vigueur
(« comme l’an dernier »). Une modification s’applique à partir du jour choisi
et clôt la version précédente ; les échéances passées gardent leur base.
workDiary ne recalcule ensuite que les échéances **ouvertes** ; celles faites,
prolongées ou demandées par anticipation restent telles quelles. Rien de ce qui
était dû avant le début de la première version n’est créé.

Si le **Land du centre des impôts** ou des organismes collecteurs manque,
workDiary utilise la région de jours fériés de l’organisation et signale
l’échéance.

Le **périmètre de prestations** liste les prestations du client (type de
saisie et groupe de produits, obligatoire ou facultative, type de période,
validité). Le jeu conseil fiscal y lit les déclarations annuelles et la paie ;
le plan de prestations les affiche par période.

Le crayon permet de modifier une prestation : groupe de produits, obligatoire
ou facultative, type de période, validité et note – même après coup. Un champ
« Valable jusqu’au » vide rouvre une prestation terminée. Le type de saisie ne
peut être modifié que tant que rien ne dépend de la prestation. **Supprimer**
est prévu pour les erreurs de saisie et n’est possible que si aucun ordre,
aucune indication du plan de prestations et aucune échéance réglée ou traitée
ne provient de la prestation ; sinon, **terminez** la prestation. Après chaque
modification, workDiary recalcule les échéances ouvertes du client.

## Traiter les échéances

Un clic sur une échéance l’ouvre avec son historique. Vous pouvez la marquer
**faite**, la **prolonger** (nouvelle date et motif), la signaler **demandée
par anticipation** (le centre des impôts exige la déclaration plus tôt,
§ 149, al. 4 AO), la déclarer **sans objet** ou la **rouvrir**. Une commande
terminée avec période fait d’elle-même l’échéance correspondante, par exemple
une commande **visite de conseil** 2026-H1 la visite du premier semestre ou
une commande **paie** de mars la déclaration de l’impôt sur les salaires et
les échéances de cotisations de mars. Si le client déclare cet impôt par
trimestre ou par an, aucune commande mensuelle ne fait cette échéance :
marquez-la à la main ou passez par une commande **déclaration provisoire**
avec le groupe de produits impôt sur les salaires pour le trimestre.

## Publication des comptes annuels

Le jeu de règles conseil fiscal suit la **publication** des comptes annuels
des clients qui y sont tenus : sociétés de capitaux et sociétés commerciales
de personnes sans personne physique comme associé indéfiniment responsable
(§ 264a HGB, p. ex. une GmbH & Co. KG). Le délai prend fin **un an après la
date de clôture** (§ 325, al. 1a HGB), même si ce jour est un samedi, un
dimanche ou un jour férié : workDiary ne le reporte pas. Une clôture au
29.02. prend fin le 28.02. de l’année suivante. Les micro-entreprises
**déposent** au lieu de publier (§ 326, al. 2 HGB) ; le délai s’appelle alors
« dépôt » et reste le même.

Les caractéristiques **Soumise à publication**, **Catégorie de taille** et
**Date de clôture** (JJ.MM, vide 31.12.) le déterminent. Si « Soumise à
publication » reste vide, workDiary ne reconnaît une société de capitaux que
lorsque c’est sûr – à un numéro du registre du commerce de la section B (HRB)
ou à la forme juridique en fin de nom (GmbH, UG (haftungsbeschränkt), AG, SE,
KGaA) – et seulement si le client a la prestation **comptes annuels**.
workDiary ne reconnaît pas seul une GmbH & Co. KG : choisissez alors
« Société commerciale de personnes selon § 264a HGB ». Vous marquez la
publication comme faite à la main.

## Avis d’imposition et délai de réclamation

**Enregistrer un avis d’imposition** dans la vue d’ensemble ou dans le
cockpit du client ouvre une boîte de dialogue : type d’impôt (les groupes de
produits de l’organisation), période, date de l’avis, jour de **remise à la
poste ou de mise à disposition** (vide : date de l’avis) et une note.
workDiary en déduit :

- la **notification** le quatrième jour après la remise à la poste (§ 122,
  al. 2 et 2a AO ; pour les avis envoyés jusqu’au 31.12.2024, le troisième
  jour). Si elle tombe un samedi, un dimanche ou un jour férié, c’est le jour
  ouvrable suivant ;
- la **fin du délai de réclamation** un mois après la notification (§ 355,
  al. 1 AO), le jour portant le même numéro ou – à défaut – le dernier jour du
  mois, reportée au jour ouvrable suivant.

Les jours fériés s’appliquent au siège du centre des impôts selon les
caractéristiques, sinon ceux de la région de l’organisation (l’échéance est
alors signalée). Le délai de réclamation figure dans le même registre que
toutes les échéances clients – avec calendrier, liste de travail, rappel et
alerte précoce. Sur l’échéance, workDiary affiche le calcul, p. ex. « Remise
27.11.2025 · notification 01.12.2025 (règle des quatre jours) · fin
02.01.2026 au lieu du 01.01.2026 en raison du Jour de l’an ». Sur demande,
une **mission de vérification** « Vérifier l’avis d’imposition » est créée
pour le client et la personne responsable, avec échéance au début du préavis.

Si le **classement des e-mails** reconnaît un avis d’imposition dans une
pièce jointe classée, son journal propose **Enregistrer l’avis d’imposition**
prérempli. workDiary ne lit que le texte déjà reconnu en arrière-plan et
n’enregistre jamais rien de lui-même.

## Échéances personnalisées

**Échéance personnalisée** crée une échéance librement : client, titre, date,
préavis en jours (vide : valeur de l’organisation), personne responsable et
note. Elle figure aussi dans le registre. Le recalcul des jeux de règles ne
touche ni les avis d’imposition ni les échéances personnalisées.

## Vue d’ensemble, rappels et remplacements

- **Échéances clients** liste toutes les échéances avec feu tricolore, filtres
  par jeu de règles, type, responsable et statut, et export CSV ou Excel. Elle
  affiche les échéances de la période de l’en-tête ; les échéances antérieures
  encore ouvertes restent visibles.
- La **personne responsable** reçoit un rappel groupé lorsque des échéances
  entrent dans le préavis (7 jours par défaut, réglable par jeu) et un autre en
  cas de retard. Les échéances jusqu’au week-end et celles en retard figurent
  dans sa **file de travail** et son **calendrier**.
- Pendant un **remplacement**, la personne remplaçante voit ces échéances et
  rappels avec la mention « Pour le compte de … ». En cas de départ ou de
  transfert définitif, la responsabilité passe au successeur.

Les personnes disposant du droit **Consulter les échéances des clients**
peuvent les voir ; caractéristiques, prestations et toutes les échéances sont
gérées par celles qui ont **Gérer les échéances des clients et leurs
caractéristiques**. La personne responsable traite aussi ses propres échéances
avec le droit de consultation.

## Échéances dans le portail client

Dans les réglages des échéances clients, choisissez sous **Afficher dans le
portail client** les types d’échéances que les clients voient sous **À venir**.
Par défaut, aucun. Les clients ne voient que leurs propres échéances ouvertes
des types choisis, et uniquement avec l’ouverture du domaine « À venir » ; les
avis d’imposition et les échéances personnalisées n’y figurent pas.

## Ce que workDiary ne fait pas

Il ne transmet rien à ELSTER, à DATEV ni aux caisses de dépendance et ne tient
pas la comptabilité des clients. Les échéances convenues restent des
obligations contractuelles, celles des équipements des plans de contrôle.

workDiary ne publie pas de comptes annuels au registre des entreprises et
n’introduit pas de réclamation ; il n’enregistre un avis d’imposition que si
vous le faites.
