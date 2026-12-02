---
title: "Plateforme d'apprentissage"
topic: learning.overview
version: 8
keywords:
    - e-learning
    - LMS
    - formation en ligne
    - créer un cours
    - quiz
    - examen
    - banque de questions
    - certificat
    - carnet de notes
    - matrice des compétences
    - import LearnDash
    - temps d'apprentissage
    - catalogue de cours
audience: []
related:
    - training.overview
    - safety.overview
    - learning.standards
    - learning.subtitles
---

La plateforme d'apprentissage répond à la question **comment on apprend et
comment on est évalué**. *Ce que* chacun doit suivre et jusqu'à quand reste
dans la gestion des formations — les deux s'articulent sans se dupliquer.

## Construire un cours

Tous les cours se trouvent dans le menu **Apprentissage** → **Catalogue de
cours**, en liste ou en vignettes, avec les filtres **Type**, **Catégorie**,
**Mots-clés** et **Statut**. Avec le droit **Créer et modifier des cours**,
vous y créez un nouveau cours via **Créer un cours**.

Un cours se compose de sections et d'unités. Une unité est un contenu, une
évaluation, un devoir, une session en présentiel ou un contenu externe. Le
contenu est construit à partir de blocs (texte, titre, encadré, liste de
contrôle, image, galerie, fichier, vidéo, audio, intégration, code, accordéon,
tableau, article de la base, procédure, question de compréhension, séparateur)
— le HTML libre n'est volontairement pas proposé.

**Chaque bloc est utilisable sans la vue, sans l'ouïe et sans souris.** Les
images et chaque image d'une galerie ont besoin d'un texte alternatif, l'audio
d'une transcription et les colonnes d'un tableau d'un en-tête. L'accordéon et
la solution d'une question de compréhension s'ouvrent au clavier. Une question
de compréhension n'est pas notée : dans l'éditeur, commencez les bonnes réponses
par `*`. Le bloc procédure affiche la version en vigueur ; la procédure se
lance depuis une entrée du journal.

**Les intégrations exigent un hôte autorisé.** Sinon la politique de sécurité
de l'application bloquerait silencieusement la page dans le cours ; l'éditeur
refuse donc immédiatement et visiblement un hôte non autorisé. Les hôtes
autorisés se règlent dans les paramètres.

**Une vidéo peut porter une part obligatoire.** Dans le champ « Vu au
minimum (%) », vous définissez quelle part d'une vidéo téléversée doit avoir
été visionnée avant que l'unité puisse être terminée. Seuls les passages
réellement lus comptent — l'avance rapide et les sauts ne comptent pas, et un
même passage ne compte qu'une fois. L'état figure sous la vidéo (« Visionné :
40 % – requis : 80 % ») ; « Marquer comme terminé » reste verrouillé jusque-là. Seule la
part atteinte par personne et par vidéo est enregistrée, sans trace de
lecture. Aucune part obligatoire ne peut être définie pour une intégration
externe, car sa progression n'est pas mesurable ; l'accès sans compte ne lit
pas les vidéos et ne peut pas terminer ces unités.

Lorsqu'une vidéo est sélectionnée, l'éditeur indique l'**espace de stockage
attendu** : l'original plus les versions converties. Tout est décompté du
quota de stockage — l'ordre de grandeur est ainsi connu avant le
téléversement, et non seulement au quota.

Les types d'unité **Procédure**, **Enquête** et **Externe** renvoient à une
cible hors du cours ; vous choisissez la référence à la création de l'unité,
où elle est obligatoire. Une unité de procédure est considérée comme terminée
dès que la personne termine une exécution du modèle de procédure choisi (comme
personne exécutante ou affectée). Une unité d'enquête ouvre le questionnaire
choisi ; son envoi clôt l'unité. Une unité externe indique une adresse, et la
personne confirme « terminé » — si vous le souhaitez, uniquement avec un
justificatif téléversé, que la liste des participants du cours propose au
téléchargement. Ces unités ne peuvent pas être cochées à la main ; elles ne
sont pas disponibles dans le portail client ni avec l'accès sans compte.

Un cours peut avoir des **prérequis** (tous, ou un seul suffit) : ils bloquent
le démarrage, pas l’attribution — les inscriptions obligatoires en sont
exemptées. Un **examen sans cours** est un cours de type « examen » avec
exactement une unité de quiz ; la réussite valide le cours cible configuré —
avec le même retour vers certificat, preuve de formation et qualification.

Avec **Ordre imposé**, un cours ne libère chaque unité qu'une fois la précédente
terminée ; les unités verrouillées affichent « Après l'unité précédente ». Une
date de publication de l'unité s'applique en plus.

Depuis LearnDash, reprenez le **ZIP d'export** (**Catalogue de cours** → « Import LearnDash ») : cours, leçons, sujets et évaluations sont créés en brouillon, les questions vont au catalogue avec leur catégorie. Images et médias ne sont pas copiés (espaces réservés à compléter), les vidéos de leçon seulement depuis des hôtes autorisés. Les cours achevés sont notés comme inscriptions « importées » pour les personnes avec e-mail correspondant — sans certificat ni preuve d'instruction, car un achèvement importé n'est pas une preuve en soi. L'essai montre au préalable ce qui serait créé.

L’éditeur téléverse les fichiers volumineux par parties. Si la connexion est interrompue, enregistrer à nouveau reprend à la première partie manquante ; les parties jamais terminées sont supprimées au bout d’un jour.

## La publication fige le contenu

La publication crée une version du cours contenant une image complète du
contenu. Les participations en cours restent sur leur version — la matière ne
change pas sous quelqu'un qui est déjà à mi-parcours. Après publication le
contenu est verrouillé ; les corrections passent par une version suivante.

Si le cours est rattaché à une formation obligatoire, la publication y inscrit
également la version. La preuve ultérieure porte alors le même numéro.

Les options de cours pilotent le déroulement : un **calendrier de déblocage**
(jours après l'inscription et/ou date fixe — la plus tardive s'applique)
verrouille une unité jusqu'à ce jour, à chaque point d'achèvement — lecteur,
portail, accès externe et synchronisation hors ligne — pas seulement à
l'affichage. Une **durée minimale** compte dès la première ouverture de
l'unité ou via le temps d'apprentissage. Les **unités d'aperçu** se lisent
dans le portail sans inscription (texte seul). Les **catégories** des
paramètres classent le catalogue, les **mots-clés** ajoutent un axe transversal
et restent modifiables après la publication ; la **fenêtre de disponibilité**
ne s'applique qu'à l'auto-inscription — l'administration peut toujours
affecter. La **limite de participants** vaut aussi pour les affectations par
l'administration ; seules les inscriptions obligatoires la contournent. Les
devoirs portent des **règles de fichiers** (extensions, nombre, taille — jamais
plus permissives que le système) et, au choix, une **validation automatique**
avec points complets, incompatible avec le principe des quatre yeux.

Le planning d’ouverture d’une unité peut aussi désigner une **unité précédente** et une **session présentielle** du cours. Avec une unité précédente, l’unité ne s’ouvre qu’une fois celle-ci terminée (mention « Après … »). Avec une session présentielle, elle s’ouvre le jour de la session et suit son éventuel report. Entre jours, date et session, la plus tardive s’applique.

Dans la **gestion des participants**, **Passer à la version …** fait passer toutes les inscriptions ouvertes à la version actuelle du cours. L’aperçu indique, par version de départ, quelles unités restent inchangées, ont changé, sont nouvelles ou disparaissent. La progression est conservée pour chaque unité présente dans les deux versions ; les nouvelles unités obligatoires sont ensuite ouvertes. Le changement figure avec son motif dans l’historique de chaque inscription ; les inscriptions terminées restent sur leur version.

## Le temps d'apprentissage est du temps de travail

La formation obligatoire à la sécurité doit avoir lieu **pendant le temps de
travail** (§ 12 al. 1 ArbSchG). Chaque cours porte donc une politique de
temps :

- **Uniquement pendant le temps de travail** (défaut pour les cours
  obligatoires) : le démarrage en dehors est refusé.
- **Compte toujours comme temps de travail** : pour une formation prescrite.
- **En dehors, uniquement avec accord**.
- **Volontaire, non rémunéré** : uniquement pour de véritables offres
  complémentaires — bloqué pour les cours liés à une obligation.

Le temps passé **pendant** les heures de travail n'est pas compté deux fois ;
il est déjà enregistré par la présence. Le temps **en dehors** crée une plage
de présence afin que repos, durée maximale et travail de nuit soient vérifiés.

## Évaluations

Une tentative fige les questions posées. Si une question est modifiée plus
tard, un ancien résultat reste explicable — c'est précisément ce que demande
un contrôleur après un incident. Les tentatives ne sont jamais supprimées ;
une correction s'ajoute à la valeur initiale au lieu de la remplacer.

Les dissertations sont évaluées par un humain. L'IA propose des cours et des
questions et répond aux questions dans le contexte du cours — **elle ne doit
ni évaluer ni décider**.

Les questions vivent dans la **banque de questions** de l’organisation (menu
« Formation » → « Banque de questions ») avec catégorie et nom court ; un quiz
renvoie à des questions de la banque et une même question peut figurer dans
plusieurs quiz. En plus de la liste fixe, des **règles de tirage** puisent à
chaque tentative un nombre de questions aléatoires dans une catégorie (« 5 en
protection incendie »). Retirer une question d’un quiz la laisse dans la
banque ; seules les questions inutilisées peuvent être supprimées — et une
tentative passée garde toujours sa propre copie des questions.

Le déroulement se règle par quiz : toutes les questions sur une page ou une
question par page, retour et passage autorisés, réponses obligatoires, textes de
résultat par plage de pourcentage et un indice par question. Les réponses sont
sauvegardées à chaque modification — rien n’est perdu après une coupure ; une
fois le temps écoulé, seul ce qui a été sauvegardé à temps compte. L’aperçu des
questions montre les questions répondues et marquées.

Les évaluateurs consultent le **dossier de tentative** (questions de la copie
figée, réponses données, points, corrections) — chaque consultation est
consignée. Chaque quiz dispose de **statistiques** (tentatives, taux de
réussite, durée, taux d’erreur par question — taux à partir du groupe minimal).
Depuis la liste des participants, une **tentative supplémentaire** peut être
accordée malgré la limite ou le délai, une seule fois et avec un motif.

Le **carnet de notes** par cours montre apprenants × composantes. Sans composantes, il additionne les points des évaluations et devoirs ; si l'encadrement définit des **composantes** (évaluation, devoir, note manuelle), il peut leur donner des poids — tous totalisant 100 ou aucun. Les notes manuelles sont additives : une correction est une nouvelle entrée, la plus récente compte. Le **bulletin** (PDF) et l'export CSV viennent du même calcul ; tant qu'une composante est ouverte, le bulletin porte la mention « provisoire ».

Vous gérez le **barème de notes** dans les paramètres de la plateforme
d'apprentissage : un niveau par ligne sous la forme « libellé = pourcentage
minimal », ou un modèle (notes scolaires 1–6, lettres A–F, réussi/non réussi)
que vous ajustez ensuite. Le niveau le plus élevé dont le pourcentage minimal
est atteint s'applique ; sans barème, le carnet de notes, le CSV et le
bulletin n'affichent que le pourcentage.

Le **dossier de qualification** (Apprentissage → Dossier de qualification)
peut être restreint par équipe, personne, projet et site ; les sélections se
combinent. La sélection d'une seule personne n'est proposée que dans le
dossier nominatif (avec motif). Un projet comprend ses membres individuels et les membres de ses
équipes ; est affectée à un site toute personne qui a pointé à un point de
contrôle du site sur la période ou détient un moyen d'accès pour le site. Les personnes employées au
début de la période et parties depuis figurent dans le dossier avec la mention
« parti(e) le … » — c'est la situation à la date de référence qui compte.
Les dates d'entrée et de sortie font foi ; sans date de sortie, le jour où le
compte a été bloqué. Les accès des clients au portail n'y figurent pas.
Avec un motif, le dossier est aussi disponible en **ZIP** : le dossier en PDF
et JSON, chaque certificat dans son propre fichier PDF et un fichier d'index
(CSV) qui associe chaque ligne à son fichier. Au-delà de 300 certificats,
restreignez la sélection.

Finesse par question : les options de réponse peuvent porter **leurs propres points** (« Libellé {3} », négatif possible) — l'option choisie compte alors au lieu du tout-ou-rien ; une **auto-évaluation** est une échelle sans bonne réponse, le niveau choisi est le score ; une **rédaction** accepte du texte, un fichier ou les deux — le fichier est disponible à l'évaluation. Par évaluation, la réussite peut en plus être exigée **en points** et le sous-ensemble par tentative fixé **en pourcentage** des questions disponibles.

**Importer des questions** dans le catalogue de questions lit des questions depuis un fichier CSV ou Excel. Les colonnes **kind** (type, sous forme de code court comme single ou de libellé) et **prompt** sont obligatoires ; **options** contient les lignes de réponse les unes sous les autres dans une seule cellule, écrites comme dans l’éditeur. **title**, **category** (les catégories manquantes sont créées), **points**, **explanation** et **hint** sont facultatives. La même question (type et texte) est ignorée lors d’un second passage ; les questions à zone cliquable nécessitent une image et ne peuvent pas être importées depuis un fichier.

Un **temps par question** rythme l’examen : les questions arrivent une à une, sans retour en arrière. Lorsque le temps d’une question est écoulé, la réponse est enregistrée et la question suivante s’affiche ; la somme sert aussi de délai global. Au titre d’un **aménagement**, la gestion des participants fixe par personne une **prolongation du temps** en pourcentage, avec le motif dans l’historique. Elle s’applique au délai global et au temps par question.

Si la dernière tentative autorisée échoue et qu’aucune autorisation de tentative n’est ouverte, la personne et son responsable d’équipe reçoivent la notification **Examen définitivement échoué**. L’inscription reste ouverte afin qu’une autorisation de tentative reste possible.

## Preuves

Un cours réussi produit ses effets en un seul endroit : certificat avec code
de vérification, preuve de formation au registre de sécurité, obligation
satisfaite et qualification prolongée. Aucun second système de preuve n'est
créé.

Les certificats se vérifient par un lien. La page affiche cours, date,
validité et émetteur — le nom seulement abrégé.

**Révoquer un certificat :** la liste des participants d'un cours affiche le
numéro de certificat auprès de la personne. Avec le droit **Gérer
l'apprentissage**, vous y révoquez un certificat délivré à tort via « Révoquer
le certificat » — le motif est obligatoire. La révocation est irréversible :
la page de vérification, l'attestation lisible par machine, l'impression et le
dossier de qualification l'indiquent à partir de sa date, la personne est informée
du motif, et le justificatif obligatoire reflété chez le sous-traitant prend
fin le même jour. L'attestation d'instruction et la qualification restent dans
leurs registres et y sont rectifiées. Vous invalidez le **lien d'accès** d'une
personne externe au même endroit via « Invalider le lien d’accès » ; il cesse
aussitôt de fonctionner.

Les données d'apprentissage appartiennent à la personne : le **rapport
d'accès** (module protection des données) énumère inscriptions, tentatives,
certificats, temps d'apprentissage et réservations sous forme de compteurs
avec période — jamais les questions ni les réponses. Le **plan de
conservation** propose la suppression des inscriptions terminées sans
certificat une fois le délai régional écoulé (tentatives et temps
d'apprentissage suivent) ; les certificats restent plus longtemps comme preuve,
puis sont réduits aux initiales — le lien de vérification continue de répondre.

À côté de l’adresse et du code de vérification, le certificat porte un **code QR** qui mène directement à la page de vérification depuis un téléphone.

## Compétences

La **matrice des compétences** (Apprentissage → Compétences) montre
le niveau atteint par chaque personne pour chaque compétence. Les niveaux
naissent de deux façons : un cours lié à une compétence attribue son niveau à la
réussite — le refaire ne l'abaisse jamais, et pour les cours à durée de validité
le niveau n'est attribué que pour cette durée. Une **évaluation** par la gestion
de la formation peut en revanche aussi abaisser un niveau.

Un **niveau requis** peut être défini par rôle. Si une personne se situe en
dessous, la matrice signale l'écart ; les niveaux expirés ne comptent pas. Les
compétences ne bloquent rien — le blocage reste du ressort des qualifications.

## Qui apprend

Outre les salariés, les clients peuvent apprendre via le portail et des
intervenants externes sans compte utilisateur. Ces derniers reçoivent un lien
à usage unique et limité dans le temps ; leur preuve est identique.

Les participants d'un cours se gèrent depuis la fiche du cours sous
« Participants » : inscrire des personnes de l'organisation ou des externes,
modifier l'échéance et l'accès avec un motif, annuler (jamais les inscriptions
obligatoires) et créer le lien d'accès pour les externes — un nouveau lien
invalide l'ancien. Une réservation confirmée envoie le lien automatiquement.

Les **paramètres de la plateforme** (**Catalogue de cours**, droit de gestion) contiennent
le réglage des points et du classement, les hôtes d’intégration autorisés et la
**vue formateur** : activée, les personnes ayant un droit d’auteur ou
d’évaluation ne voient que les cours qui leur appartiennent ou auxquels elles
sont rattachées — catalogue de cours, cockpit d’évaluation, statistiques et analyse
suivent la même règle. La gestion voit toujours tout.

Dans le lecteur, chaque personne conserve des **notes privées** sur une unité ou
le cours — visibles par elle seule, pas même par l'administration, absentes de
la recherche d'activité ; « Mes formations » les rassemble. Une **question au
formateur** part vers la personne responsable et les formateurs du cours : en
ticket avec le module helpdesk, sinon par e-mail — les deux sont aussi
notifiés. Deux tuiles du tableau de bord (masquées par défaut) montrent vos
formations ouvertes et le retard d'évaluation ; la recherche d'activité trouve
les cours publiés — les apprenants les leurs, les auteurs tous.

Le **Catalogue de cours** s'affiche en liste ou en vignettes (le choix est mémorisé par personne) et porte une **note en étoiles** issue du retour de cours — seulement à partir de cinq réponses, pour que rien ne se rapporte à une personne. Le portail affiche en plus le **prix** de l'article lié. Dans le lecteur, le **mode concentration** masque la barre latérale ; « Dupliquer » crée un nouveau brouillon à partir d'un cours — le matériel oui, les inscriptions et preuves non.

Les personnes externes ayant une échéance reçoivent deux **rappels d’échéance** par e-mail : l’un dans le délai d’anticipation du contrôle des échéances, l’autre la veille de l’échéance, chacun avec un nouveau lien d’accès. Si l’échéance change, les rappels recommencent.

Cinquième voie d’affectation, l’automatisation **Inscrire au cours** inscrit des personnes à un cours choisi — pour **Collaborateur créé**, la nouvelle personne ; pour **Équipement remis**, la personne qui reçoit l’équipement. L’inscription porte l’origine « Règle ».

La **série d’apprentissage** peut être activée dans les paramètres : sous « Mes formations », chaque personne voit combien de jours d’affilée elle a terminé une unité — pour elle seule, sans comparaison avec les autres. **Imprimer la configuration** (catalogue, menu) génère un PDF avec la date et la **version de la configuration** : interrupteurs de l’organisation, règle de temps d’apprentissage par cours et durées de conservation, par exemple en annexe d’un accord d’entreprise. Chaque modification des paramètres augmente la version et figure avec l’avant et l’après dans le journal d’audit.

## Parcours d’apprentissage

Un parcours d'apprentissage définit une suite de cours avec des échéances –
pensée pour l'intégration. Ce n'est pas un second catalogue de formations
obligatoires : les formations obligatoires et leurs objectifs restent dans la
gestion des formations. Vous trouvez les parcours sous **Apprentissage** →
**Parcours**.

**Créer un parcours** (en haut de la page) : **Code du cours** (le code court
du parcours) et **Titre** sont obligatoires, **Rôle cible** et **Durée
(jours)** sont facultatifs. La liste en dessous affiche **Code du cours**,
**Titre**, **Rôle cible** et le nombre d'**Étapes** ; un clic sur le titre
ouvre le parcours.

Dans le parcours :

- **Ajouter une étape** : choisissez un **Cours** et indiquez éventuellement
  un **Délai (jours)**. Les nouvelles étapes sont ajoutées à la fin ;
  **Retirer l’étape** supprime une étape du parcours.
- **Attribuer le parcours** : choisissez une personne active de votre
  organisation. Pour chaque étape, une inscription habituelle au cours est
  créée, toutes en même temps ; une inscription existante reste inchangée. Les
  notifications habituelles d'attribution s'appliquent aux nouvelles
  inscriptions.

**Échéances :** l'échéance d'une étape court à partir du jour de
l'attribution, et non de la fin de l'étape précédente – si quelqu'un reste
bloqué à une étape, le reste du parcours ne se décale pas. Si une étape n'a pas
d'échéance propre, la **Durée (jours)** du parcours s'applique ; si elle
manque aussi, l'inscription n'a pas d'échéance.

**Attribuer par rôle cible** (bouton dans la liste) attribue chaque parcours
doté d'un rôle cible à toutes les personnes actives de ce rôle. Comme rôle
cible, vous saisissez l'identifiant du rôle tel qu'il figure aussi dans la
matrice des obligations. L'opération peut être répétée à volonté : une
personne déjà inscrite n'est pas inscrite deux fois. Le message indique les
parcours vérifiés et les inscriptions nouvellement créées.

**Limites :** les cours qui ne sont pas encore publiés sont ignorés lors de
l'attribution. Si un cours du parcours a atteint sa limite de participants,
l'attribution s'interrompt avec un message.

**Autorisation :** **Gérer l’apprentissage (attributions, groupes,
catalogue)**.

## Analyse et cogestion

L'analyse montre des taux et des anomalies, pas des profils individuels. Les
taux n'apparaissent qu'à partir de cinq inscriptions afin qu'on ne puisse pas
remonter aux personnes. L'export en PDF, CSV ou Excel respecte le même seuil
et nécessite le droit **Exporter les rapports** ; les administrateurs peuvent
toujours exporter. Points, badges et classement sont désactivés par
défaut ; le classement n'affiche en outre que les personnes consentantes.

Les notifications suivent les règles de l’organisation : attribution,
échéance proche, retard (avec escalade), remise reçue, évaluation
disponible, certificat, passage de la liste d’attente, décision de
réservation et validation du temps d’apprentissage. L’IA dispose de trois
entrées — plan et questions en brouillon dans l’éditeur, tuteur dans le
lecteur — et ne fait que proposer ; reprise et évaluation restent manuelles.
Points et badges apparaissent sous « Mes formations » ; le classement ne
montre que les personnes ayant elles-mêmes consenti.

**Accès invité avec médias :** les externes sans compte voient tous les blocs de contenu comme dans le lecteur — images, fichiers, audio et vidéos se chargent via leur accès, les liens vers des pages internes sont omis. Les vidéos avec part obligatoire ne peuvent toujours pas y être terminées.
