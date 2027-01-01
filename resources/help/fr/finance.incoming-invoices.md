---
title: "Factures reçues"
topic: finance.incoming-invoices
version: 20
keywords:
    - plusieurs taux de TVA
    - facture fournisseur
    - facture d'achat
    - factures entrantes
    - boîte des factures
    - factures reçues
    - recevoir XRechnung
    - ZUGFeRD
    - Factur-X
    - valider une facture électronique
    - attribuer une facture
    - fournisseur collectif
    - client collectif
    - document non reconnu
    - validation des factures
    - comptes fournisseurs
    - libération du paiement
    - EN 16931
    - transfert vers Lexware
    - catégorie comptable
    - doublon
    - facture en double
    - dossier des factures
    - aperçu de la facture
    - corriger la reconnaissance
audience: []
modules:
    - module.vertrieb
related:
    - invoices.manage
    - finance.datev-bookings
---

Les **factures reçues** (menu Facturation → Factures reçues) réceptionnent
les factures, les attribuent à des fournisseurs ou des clients et les font
passer par la vérification et la libération du paiement, sans toucher à la
souveraineté de facturation de votre logiciel de comptabilité ou de
facturation principal.

**Canaux de réception :** Les factures arrivent par la boîte des factures, le
téléversement de fichiers, Peppol ou le stockage cloud. Tous les canaux
suivent le même traitement : contrôle des doublons, contrôle de sécurité,
lecture de la facture électronique ou reconnaissance à partir du PDF ou de
l’image, validation et écarts. L’original inchangé est conservé comme
document de type facture dans la GED.

**Boîte des factures :** Sous Administration → Données et interfaces → Réception
d'e-mails, ouvrez la boîte via « Modifier » (ou créez-en une nouvelle) et
activez dans la boîte de dialogue, sous « Utilisation », l’interrupteur « Boîte
des factures ». La liste des boîtes affiche ensuite le badge « Factures ».
Chaque e-mail est évalué par facture, non par pièce jointe :

- Une XRechnung (XML) est l’original. Un PDF de la même facture envoyé avec
  elle est joint comme fichier d’accompagnement.
- Les autres pièces jointes, comme les conditions générales ou les bons de
  livraison, deviennent des fichiers d’accompagnement.
- Les logos intégrés et les images de signature ne sont pas traités.
- Si un e-mail ne contient aucune facture reconnaissable, la pièce jointe
  devient un **document non reconnu** : l’original est conservé et vous
  saisissez vous-même les valeurs.
- Si la reconnaissance de texte manquait au serveur à l’arrivée de l’e-mail,
  l’action groupée « Reconnaître à nouveau » dans la liste des documents à
  attribuer répète la reconnaissance des documents non reconnus sélectionnés
  à partir de l’original conservé. Les valeurs saisies, les documents transmis
  et refusés restent inchangés.
- Si le XML et la facture PDF d’une même facture arrivent dans un e-mail, le
  XML reste l’original et le PDF devient un fichier d’accompagnement, même si
  le XML porte un numéro plus long. Si le XML n’indique ni vendeur, ni numéro
  de TVA, ni coordonnées bancaires, le PDF fournit ces valeurs ; la page de
  détail nomme les champs complétés.
- « Vérifier à nouveau » répète la vérification du schéma et de KoSIT des
  factures électroniques sur l’original conservé, par exemple si le
  validateur manquait à la réception. Les valeurs, l’attribution et la
  transmission restent inchangées.
- « Approuver » comme action groupée dans l’onglet « À vérifier » approuve les
  documents sélectionnés. Les documents sans partie, avec un statut non admis
  ou bloqués par le contrôle de transmission (totaux, adressage, doublon
  possible) restent inchangés ; le message indique les raisons.
- Votre propre organisation n’est jamais la contrepartie : les expéditeurs et
  domaines de vos propres boîtes aux lettres, comptes utilisateurs et données
  de base de facturation électronique ne comptent ni comme suggestion ni comme
  fiche similaire, même pour les e-mails transférés.
- Les e-mails sans aucune facture jointe (par exemple seulement avec un lien
  de téléchargement) arrivent dans la boîte d’attribution de
  l’Administration, marqués comme boîte des factures.
- Un e-mail transféré en pièce jointe est ouvert ; la facture qu’il contient
  compte comme une pièce jointe directe.

**Relève et e-mails existants :** Les e-mails sont relevés à partir du jour
indiqué sous « Relever à partir du », selon l’état de relève — y compris ceux
déjà lus. Choisissez de préférence un dossier dédié dans lequel une règle
classe les factures (sous-dossiers séparés par « / », p. ex. Boîte de
réception/Factures). « Récupérer les anciens e-mails » dans l’administration
des boîtes récupère les factures plus anciennes ; une même facture n’est pas
créée deux fois. Si un e-mail de facture se trouve dans une autre boîte, «
Reprendre comme facture entrante » dans la boîte d’affectation reprend ses
pièces jointes.

**Reconnaissance :** Une facture électronique (XRechnung ou
ZUGFeRD/Factur-X) fournit des valeurs contraignantes. Pour le PDF et la
photo, les valeurs sont reconnues et constituent une proposition que vous
vérifiez sur l’original. Si une facture des échanges B2B nationaux n’est pas
une facture électronique, un avis s’affiche : cela n’est admis qu’à titre
transitoire, jusqu’à fin 2026 ou, pour les petits émetteurs, jusqu’à fin
2027. L’avis ne bloque rien ; les factures de petit montant jusqu’à 250 € en
sont exclues.

**Direction :** Si vous êtes l’acheteur, il s’agit d’un document entrant avec
un fournisseur comme contrepartie. Si vous êtes le vendeur — par exemple pour
des copies de factures d’une boutique ou d’une caisse, ou pour des avoirs en
autofacturation —, il s’agit d’un document sortant avec un client comme
contrepartie. Les documents sortants n’apparaissent jamais dans les
propositions de paiement, les lots de paiement ou les retenues. Si une
facture indique un acheteur tiers, la vérification signale « non adressée à
nous » ; la copie d’une de vos propres factures déjà enregistrée est
également signalée.

**Liste de travail :** Les onglets « À attribuer » et « À vérifier » affichent
tous les documents ouverts, « Tous » la période choisie. L’entrée de menu
compte les documents à attribuer. La comptabilité reçoit une notification le
matin tant qu’il reste quelque chose à attribuer.

**Numéro d'immatriculation du vendeur :** Si une facture électronique indique
le numéro d'immatriculation du vendeur (registre du commerce, BT-30), la page de
détail l'affiche avec les données de la facture. Ce n'est pas un numéro fiscal
et il ne compte pas pour l'attribution ; jusqu'à cette mise à jour, WorkDiary le
lisait dans les factures UBL comme numéro fiscal.
L'exploitation corrige une fois les entrées plus anciennes avec
`php artisan incoming-invoices:repair-seller-ids` : la commande relit le numéro
fiscal et le numéro d'immatriculation dans l'original archivé, laisse en place
les attributions, décisions et transmissions et propose de nouveau les entrées
ouvertes à l'attribution. Les entrées attribuées via le numéro fiscal mal lu
sont listées pour vérification.

**Attribution :** Un document n’est attribué automatiquement que si une seule
partie correspond à un identifiant exact du document : numéro de TVA,
numéro fiscal ou IBAN. Si plusieurs correspondent, le document reste à
attribuer et la vérification indique les candidats. Les identifiants propres
à votre organisation ne comptent jamais comme correspondance. Avec
« Attribuer », vous choisissez vous-même :

- une partie existante (les suggestions apparaissent en premier),
- le fournisseur collectif ou le client collectif,
- une nouvelle partie, préremplie à partir des données du document,
- « Pas une facture » — le document est refusé avec un motif.

Vous pouvez aussi y corriger la direction. Avec « Mémoriser l’expéditeur »,
le système attribue les futurs e-mails de cet expéditeur à la même partie,
tant que le document lui-même ne nomme pas une autre partie. Pour les
documents non reconnus, saisissez numéro, date et montants avec « Saisir les
valeurs » ; modifiez les valeurs reconnues ou déjà saisies avec « Corriger les
valeurs », aussi directement dans la carte « Données de facture ». Attribuez
ensemble dans la liste plusieurs documents d’une même partie.

**Plusieurs taux de TVA :** si le montant se compose de plusieurs taux,
saisissez dans le dialogue une ligne par taux avec HT et TVA (« Ajouter un taux
de TVA »). Le dialogue affiche le total et signale s’il ne correspond pas au
TTC ; le HT et la TVA de la facture sont les totaux des lignes. Si le document
n’indique qu’un taux et aucun montant (facture de faible montant « TVA 19 %
incluse »), le taux et le TTC suffisent : HT et TVA en sont déduits. Si le système reconnaît dans le document plusieurs
lignes de TVA qui donnent ensemble le TTC, les lignes sont préremplies.

**Original à côté des valeurs :** la page de détail affiche l’original à côté
des données de facture, pour que les erreurs de reconnaissance sautent aux
yeux : PDF et photos (JPEG, PNG, GIF, WebP) tels que reçus, scans TIFF en PDF,
une XRechnung ou le XML d’une facture électronique sous forme de facture
lisible. L’original reste en place pendant le défilement ; « Ouvrir dans un
nouvel onglet » l’affiche en grand. La boîte de dialogue « Corriger les
valeurs » l’affiche aussi à côté des champs. Si un scan TIFF ne peut pas être
converti, une remarque s’affiche ; ouvrez alors l’original via « Original
(XML/PDF) ». La consultation d’un document confidentiel est journalisée comme
un téléchargement. Les valeurs d’une facture électronique ne peuvent pas être
modifiées ; son XML est l’original.

Avec « Traiter de la même façon les autres documents ouverts », vous réglez
tous les documents ouverts de la même contrepartie en une étape, à
l’attribution comme au refus. Sous « Pas une facture », vous décidez du sort
des futurs documents de cette contrepartie : « classer automatiquement comme
pas une facture » ou « ne pas prendre en charge (rejeter et supprimer) ». La
suppression retire le document, son fichier et ses pièces jointes ; l’entrée
d’audit avec somme de contrôle, numéro, vendeur, expéditeur et motif est
conservée. WorkDiary crée pour cela une règle de boîte de réception.

Les **règles de boîte de réception** sont des règles d’automatisation du
déclencheur « Facture entrante reçue ». Vous les consultez via « Règles » dans
le menu de la page, avec les règles d’expéditeur, les désactivez, les activez
et les supprimez ; les administrateurs modifient conditions et actions sur la
page des automatisations. Les conditions vérifient entre autres le vendeur
(`seller_name_key`, normalisé), le numéro de TVA (`seller_vat_id`),
l’expéditeur (`sender_email`, `sender_domain`), l’objet (`mail_subject`), les
noms des pièces jointes (`attachment_names`), le nom de fichier (`file_name`),
le pays (`country`), le montant TTC (`amount_gross`) et la reconnaissance
(`recognition`) ; les opérateurs comprennent « est », « contient », « commence
par », « se termine par » et « correspond à » (expression régulière). Actions :
rejeter et supprimer, classer comme pas une facture, attribuer à une partie. La
première règle correspondante l’emporte ; les règles s’appliquent à la
relève, à l’import et à la nouvelle reconnaissance.

**Pas une facture – supprimer :** supprimez publicités, bons de livraison ou
images de signature en une seule étape : avec l’icône de corbeille de la
ligne, avec « Pas une facture – supprimer » pour la sélection ou sur la page
de détail. La pièce, le document et les fichiers sont supprimés et toute
affectation est levée au préalable ; l’entrée d’audit est conservée. Cela ne
vaut que pour les entrées ouvertes : celles qui sont validées, transmises ou
sous conservation légale restent.

WorkDiary mémorise un fichier supprimé ainsi : si le même fichier accompagne
un e-mail ultérieur, par exemple les conditions générales, il n’est plus
repris. « Règles » liste les fichiers supprimés avec « Autoriser de nouveau »
; un import manuel l’autorise également de nouveau. La liste est paginée et
se filtre par nom de fichier ; une entrée dont le fichier n’est plus arrivé
depuis deux ans disparaît d’elle-même.

**Joindre à une facture :** joignez une relance ou un autre courrier
concernant une facture à cette facture dans la boîte de dialogue « Affecter »,
par la voie « Joindre à une facture » ; la facture peut déjà être validée ou
transmise. La pièce figure ensuite parmi les pièces jointes de la facture et
sa propre entrée disparaît. Si la facture n’est pas encore arrivée, saisissez
son numéro : la pièce attend dans l’onglet « En attente de facture » et s’y
joint dès qu’une entrée porte ce numéro. Pour les pièces issues de la boîte
aux lettres, la carte « Réception » indique l’expéditeur, l’objet, l’heure de
réception, la boîte et les pièces jointes de l’e-mail.

Le texte de l’e-mail se lit dans la carte « Original » via le commutateur «
E-mail » ; pour les entrées plus anciennes, rechargez-le dans la carte «
Réception » via « Recharger l’e-mail depuis la boîte » tant que la boîte
contient encore le message. Sept ans après la décision sur la pièce, le système
efface le texte de l’e-mail ainsi que l’objet, le nom de l’expéditeur et les
noms des pièces jointes ; la pièce elle-même, l’adresse de l’expéditeur,
l’heure de réception et la boîte restent. Un texte effacé n’est pas rechargé.
L’exploitant règle le délai (`INVOICING_MAIL_TEXT_RETENTION_DAYS`, 0 = jamais).
Le journal d’audit de la pièce ne contient ni l’objet, ni le nom de
l’expéditeur, ni les noms des pièces jointes ; dans les entrées plus
anciennes, le même traitement les masque et le consigne dans le registre des
masquages. Cela vaut aussi pour les entrées supprimées (« Pas une facture »,
refus avec suppression) : le même délai y court à partir de la dernière entrée
du journal, en général la suppression.

**Traiter à la suite :** dans les onglets « À attribuer » et « À vérifier »,
« Traiter à la suite » ouvre la première entrée. L’en-tête indique la position
(« 3 sur 17 ») et « Suivant » mène à la prochaine. Après une affectation, une
décision ou une suppression, l’entrée suivante s’affiche d’elle-même ; tant
qu’une entrée reste dans l’onglet, par exemple après la saisie des valeurs,
elle reste ouverte. À la fin de la file, les entrées ignorées reviennent,
puis la liste.

Les documents refusés figurent dans l’onglet « Refusé », où vous pouvez les
supprimer définitivement. Après le délai configuré (30 jours par défaut), la
conservation propose leur destruction ; la suppression n’a lieu qu’après
validation.

**Reconnaissance des PDF et des scans :** WorkDiary lit les libellés et les
valeurs même lorsqu’ils se trouvent dans des colonnes séparées ou dans une
ligne d’en-tête au-dessus de la ligne de valeurs. Sans date de facture, « Lieu,
date » de l’en-tête ou un simple « Date » compte ; une date de livraison n’est
que proposée et signalée dans la boîte de dialogue « Saisir les valeurs ». Les
relances, bons de livraison, confirmations de commande, devis et étiquettes
d’expédition sont reconnus comme tels : la liste affiche « Ressemble à », la
boîte d’attribution présélectionne « Pas une facture », et les relances
nomment les factures concernées avec un lien. Les administrateurs mesurent la
reconnaissance avec `incoming-invoices:measure-recognition` sur les textes
enregistrés des documents.

**Repli IA :** si une connexion est configurée sous **Administration →
Services d'IA** et que la capacité « Factures entrantes : lire les champs de la
pièce » est activée, l'IA ne complète que les champs principaux manquants
(numéro, date, échéance, montants, taux de TVA, référence acheteur) —
vérifiés quant au format et à la plausibilité, jamais pour les factures
électroniques et jamais sans votre contrôle. Sans connexion, la
reconnaissance fonctionne comme avant. S'il manque l'index de texte d'une
pièce (par exemple après une panne des outils de texte),
`search:extract-texts --retry-failed` le relit.

**Modèles de document :** Via « Modèle » sur la page du document, vous tracez,
pour chaque champ, un rectangle sur le libellé et la valeur du document rendu
(numéro de facture, date, échéance, montants, numéro de TVA). Le libellé
devient l’ancre : la valeur est lue à côté, quelle que soit la page et la
hauteur, car les blocs de totaux se déplacent avec le nombre de lignes. Sans
libellé, la zone reste à position fixe. Le rectangle reste tel que tracé et se déplace vers l’ancre trouvée lors de
l’application ; désactivez l’ancre par zone si la position doit rester fixe.
Pour chaque zone, vous choisissez la portée (page fixe, première, dernière ou
toute page) et pouvez ajouter un motif de ligne pour les cas particuliers
(expression régulière sur le texte du rectangle, ligne par ligne ; le premier
groupe capturant est la valeur, par exemple pour extraire une valeur précise
d’un rectangle plus grand). L’éditeur
affiche les trois premières pages et la dernière. Dans le bloc
d’enregistrement, vous choisissez le modèle à modifier ou en créez un ; la
liste des zones devient l’état de ce modèle, les zones retirées disparaissent
à l’enregistrement, et le modèle mémorise la forme d’en-tête du document
comme variante supplémentaire. L’essai vérifie les zones
tracées sur les documents ouverts de même forme, sans enregistrer. Le
fournisseur du modèle est attribué à chaque document reconnu et en est le
vendeur. Le modèle est enregistré avec une empreinte de l’en-tête et du pied
de la première page ; il ne remplit que des factures, jamais des relances ou
bons de livraison du même expéditeur, et seulement des valeurs plausibles
(pas de pourcentage comme montant, pas de date comme numéro). Chaque
correction dans « Saisir les valeurs » apprend aussi : la valeur saisie est
localisée sur le document et mémorisée comme zone avec son libellé ; après la
deuxième correspondance, une zone apprise est considérée comme confirmée et
l’emporte sur l’heuristique. La page « Modèles de document » (via « Règles »)
liste tous les modèles avec champs, occurrences et dernier document reconnu ;
vous y renommez, définissez le fournisseur, ouvrez l’éditeur de zones, lancez
un essai, fusionnez les doublons et supprimez. Les zones n’existent que pour
les documents PDF. Si un document n’a aucun numéro de facture, le numéro de
commande le remplace avec un avertissement.

**Corriger une affectation et action groupée :** L’action groupée exige un
choix ; « Nouveau d’après le document (par contrepartie) » crée une fiche par
contrepartie d’après le premier document ou reprend une partie existante avec
le même numéro de TVA ou le même nom, le contact collectif vient en dernier et
demande confirmation avec les groupes de la sélection. Supprimez une
affectation dans la boîte de dialogue via « Supprimer l’affectation » ou en
action groupée tant que le document n’est pas transmis ; déplacer revient à
affecter de nouveau, aussi dans les onglets « À vérifier » et « Tous ». Sous
« Règles », « En attente au contact collectif » liste les documents du
fournisseur ou client collectif par contrepartie ; « Créer et déplacer » crée
ou reprend la partie et déplace les documents ouverts. Si un logiciel comptable
est connecté (Lexware Office, easybill, sevDesk, orgaMAX), la boîte de dialogue
y cherche par e-mail et nom et propose les correspondances comme « Reprendre de
la comptabilité » : la fiche est créée d’après le contact et liée avec son
numéro. sevDesk ne fournit ni e-mail ni adresse, les fournisseurs orgaMAX pas
de numéro de TVA. Avant « Nouveau d’après le document », la boîte de dialogue
signale les fiches similaires ; une partie existante avec le même numéro de
TVA bloque la création. Si la comptabilité gère les fiches, la boîte de
dialogue indique que la nouvelle fiche n’est pas transmise.

**Fournisseur collectif et client collectif :** Pour les fournisseurs et
clients occasionnels, chaque organisation dispose d’un contact collectif. Le
nom de la partie réelle reste sur le document. Un contact collectif n’est
jamais transmis à un système comptable comme contact propre, ne peut pas être
fusionné, ne reçoit ni accès au portail ni facture propre. Pour
l’autoliquidation (§ 13b), les opérations intracommunautaires et les pays
tiers, il est bloqué — il faut alors un vrai contact d’entreprise.

**Contrôle de l’IBAN :** Si l’IBAN de la facture diffère de toutes les
coordonnées bancaires enregistrées du fournisseur, la page le signale et le
paiement exige une confirmation. Les factures au fournisseur collectif
exigent toujours cette confirmation. Une facture ne modifie jamais les
données de base.

**Doublons :** Un contenu de fichier identique n’est enregistré qu’une seule
fois par organisation, y compris d’un canal à l’autre (un téléversement après
une réception par e-mail reste un doublon).

**Doublon possible :** Si la même facture arrive une seconde fois sous un
autre fichier — par exemple en PDF par e-mail et en XRechnung via Peppol —, la
réception des factures le reconnaît au numéro de facture associé à
l’identifiant fiscal de l’émetteur ou à la partie attribuée. La réception
ultérieure n’est pas transmise à la comptabilité tant que vous ne confirmez
pas « Pas de doublon » ou ne la refusez pas. Un numéro seul ne suffit pas : «
1001 » existe chez de nombreux fournisseurs.

**Validation et cohérence :** Chaque facture électronique est validée par
rapport au schéma XML et, si configuré, aux règles KoSIT (EN 16931) ; la
disponibilité des contrôles est indiquée. En outre, le contrôle des écarts
avertit de manière visible — jamais silencieusement — de totaux
contradictoires (HT + taxe ≠ TTC) et d’une taxe indiquée sans identifiant
fiscal de l’émetteur.

**Workflow de vérification :** Un document est validé, mis en question ou
refusé (refus uniquement avec motif). La libération du paiement n’est
possible qu’après validation. Chaque décision est enregistrée avec la
personne et l’heure.

**Transfert à la comptabilité :** Si Lexware Office, sevDesk ou DATEV
Unternehmen online est connecté et que le transfert y est activé, un document part dès que
sa contrepartie est connue. La validation reste la condition du paiement, non
du transfert. Auparavant, le système vérifie : pas de document non reconnu
sans valeurs, pas de refus, adressé à nous, pas de copie d’une de vos propres
factures, totaux cohérents et pas de contact collectif pour l’autoliquidation,
les opérations intracommunautaires ou les pays tiers.

- Lexware Office reçoit le justificatif « à vérifier » avec l’original et,
  pour une XRechnung, aussi avec le PDF joint. Si un justificatif portant le
  même numéro existe déjà pour le même contact, il est seulement lié.
- Les montants ne sont envoyés qu’avec une catégorie comptable — sur le
  fournisseur ou le client, ou par défaut dans les paramètres du plugin —, en
  euros et avec les taux de TVA 0, 5, 7, 16 ou 19 %, une position par taux —
  issue de la facture électronique ou des taux saisis. Sinon, le justificatif
  part sans montants et la comptabilité les complète dans Lexware.
- DATEV Unternehmen online reçoit l’original comme image de justificatif.
- sevDesk reçoit le justificatif en brouillon avec l’original ; la
  comptabilité le confirme sur place. sevDesk n’accepte un fichier XRechnung
  ou ZUGFeRD qu’à partir de la version comptable 2.0 ; en 1.0, c’est le PDF
  joint qui est transmis. Si un justificatif portant le même numéro existe
  déjà pour le même contact, il est seulement lié ; sans numéro, le
  transfert propose un justificatif de même date et de même montant. Si le
  contact manque, le transfert cherche une correspondance de nom univoque et
  en crée un sinon, lorsque WorkDiary gère les données de base. Une position
  est créée par taux de TVA (0, 7 ou 19 %) avec le compte comptable du sens
  défini dans les paramètres du plugin. Sans compte comptable, en devise
  étrangère, avec d’autres taux et pour l’autoliquidation, les opérations
  intracommunautaires ou les exportations, le transfert attend avec une
  remarque : saisissez alors le justificatif dans sevDesk, le transfert
  suivant le lie via le numéro de facture.
- Si le numéro de facture manque, le transfert recherche dans Lexware par
  contact, date du justificatif et montant. Une correspondance n’est pas liée
  automatiquement : vous choisissez « Lier à ce justificatif » ou « Autre
  justificatif – créer ».
- L’interface ne permet pas de rechercher les justificatifs existants dans
  DATEV. N’envoyez donc pas en plus les mêmes factures par l’e-mail de
  téléversement DATEV ; la protection contre les doublons y repose uniquement
  sur la réception des factures.
- Un justificatif créé là-bas ne peut plus être supprimé par l’interface.
- N’envoyez pas en plus les mêmes factures à l’adresse e-mail des
  justificatifs de Lexware : les justificatifs reconnus là-bas n’ont d’abord
  pas de numéro et échappent au contrôle des doublons.

L’état par cible figure sur la page de détail ; les onglets « Transfert en
attente » et « Transfert échoué » regroupent ce qui bloque. Le système
réessaie les transferts échoués toutes les heures, jusqu’à cinq fois ;
« Réessayer » les relance à tout moment. Sans système comptable connecté,
« Transmettre à la comptabilité » consigne le transfert comme justificatif après
la validation ; un second appel ne change rien.

**Téléchargement XML :** Le XML de la facture peut être extrait de l’original
à tout moment (pour ZUGFeRD, de la pièce jointe PDF). Chaque téléchargement
est enregistré avec une somme de contrôle comme justificatif.

## Cas fiscal

Pour les factures entrantes, la carte **Réception** affiche le **cas fiscal** :
TVA déductible de la facture, autoliquidation selon le § 13b UStG (al. 1 pour
les prestations d’un autre pays de l’UE, al. 2 p. ex. pour les travaux de
construction, le nettoyage de bâtiments, la ferraille, les téléphones mobiles
et les livraisons avec montage d’entreprises étrangères) ou acquisition
intracommunautaire. WorkDiary le détermine d’après la catégorie de taxe de la
facture électronique (`AE` autoliquidation, `K` acquisition intracommunautaire)
et le pays du fournisseur, sinon d’après le préréglage **Cas fiscal de ses
factures entrantes** du fournisseur – tant que la facture n’indique pas de
taxe. **Modifier le cas fiscal** le fixe manuellement ; **Automatique** revient
à la détermination. Le cas fiscal vaut pour la prochaine comptabilisation dans
la comptabilité locale : si la facture y figure déjà comme brouillon ou
écriture, rejetez d’abord le brouillon ou contrepassez l’écriture. Saisissez un
taux réduit – p. ex. 7 % pour l’acquisition de livres – dans la boîte de
dialogue **Saisir les valeurs** ; sans taux, le taux normal s’applique.

## Pièces intégrées

Si une facture électronique reçue porte des pièces justificatives – par exemple
un justificatif de prestations en PDF –, WorkDiary les enregistre comme fichiers
d’accompagnement de l’entrée et les affiche dans la carte **Pièces intégrées**.
Chaque fichier passe le même contrôle antivirus que l’original ; WorkDiary
compare le type indiqué au contenu et signale les écarts et les PDF protégés par
mot de passe. Les pièces au-delà de la limite (organisation, par défaut 15 Mo
par fichier, 50 Mo au total) ne sont notées que par leur nom. Si la facture
porte un lien vers une pièce externe, WorkDiary l’affiche mais ne l’ouvre jamais
de lui-même ; les plateformes ne conservent souvent ces fichiers que 60 jours.

Le résumé indique aussi la période ou la date de prestation et un identifiant
d’objet si la facture les porte. Pour les factures reçues avant cette fonction,
la commande `php artisan incoming-invoices:extract-documents --dry-run`
extrait les pièces après coup (d’abord à blanc, puis sans l’option).

## PDF groupé et GiroCode

**PDF groupé :** Si un PDF sans données de facture électronique, téléversé ou
reçu par e-mail, comporte plusieurs pages, WorkDiary vérifie en arrière-plan
s’il contient plusieurs factures. Indices d’une nouvelle facture : un autre
numéro de facture, un nouvel expéditeur (numéro de TVA ou IBAN), « Page 1 sur
… », un bloc de totaux sur la page précédente et un autre en-tête. Tant que
vous n’avez pas décidé, le transfert à la comptabilité et le paiement
attendent. **Vérifier les limites** affiche chaque page en aperçu et vous
permet de marquer où commence une nouvelle facture ; **Scinder** crée une
réception distincte avec son propre PDF partiel par facture. **C’est une seule
facture** conserve la réception telle quelle.

L’original reste inchangé dans la gestion documentaire et affiche ses parties ;
chaque partie renvoie à l’original avec sa plage de pages. Chaque partie passe
par le contrôle des doublons : le même fichier ou le même numéro de facture du
même expéditeur est détecté, tout comme un nouveau téléversement du PDF groupé
entier. Tant que des parties existent,
l’original ne peut pas être supprimé. Les PDF jusqu’à 60 pages sont
vérifiés ; seules les réceptions ouvertes et non transférées peuvent être
scindées.

**GiroCode :** Si une facture porte un GiroCode (code QR EPC), WorkDiary le lit
en arrière-plan — sur les trois premières pages et la dernière. Si le document
lui-même n’indique aucun IBAN, l’IBAN du code est repris lorsque sa clé de
contrôle est correcte. La carte **GiroCode** affiche bénéficiaire, IBAN,
montant et motif et les compare à la facture : le montant et le nom du
bénéficiaire ne donnent lieu qu’à un avertissement. Si l’IBAN du code diffère
de la facture ou des coordonnées bancaires du fournisseur, la boîte de dialogue
d’affectation avertit et la proposition de paiement bloque la facture jusqu’à
ce qu’une personne habilitée à valider confirme l’écart — des coordonnées
bancaires modifiées sont une fraude connue. La confirmation est journalisée et
ne vaut que tant que l’IBAN et le fournisseur restent inchangés. Si l’outil de
lecture (zbarimg) manque sur le serveur, la carte affiche « GiroCode
illisible ».

**Preuve et nouvelles coordonnées bancaires :** Après la scission, la
réception groupée est conservée comme preuve avec le statut « Scindée » ; elle
n’apparaît dans aucune liste de travail et n’est ni transférée ni payée.
L’original ne peut pas être supprimé tant que des parties existent. Au plus
30 factures sont séparées par PDF groupé, et les parties ensemble ne doivent
pas devenir beaucoup plus volumineuses que l’original. Un IBAN du GiroCode
n’est repris que tant que la réception n’est pas validée. Si aucune coordonnée
bancaire du fournisseur n’est enregistrée, il compte comme nouvelle
coordonnée bancaire et doit être confirmé avant le paiement ; il n’entre dans
les données de base du fournisseur que si quelqu’un l’y saisit expressément.
Chaque confirmation ne vaut que pour l’IBAN confirmé — s’il change, la
proposition de paiement bloque à nouveau.

Si l’outil de lecture `zbarimg` n’était pas disponible à la réception, la
carte affiche « GiroCode illisible » avec le bouton « Relire » ; après
l’installation, le déploiement rattrape la lecture des entrées ouvertes (`php
artisan incoming-invoices:read-girocodes`).

## Mentions obligatoires de la facture

Pour les factures reçues en PDF ou en image, la page de détail affiche la
carte **Mentions obligatoires de la facture (§ 14 UStG)** : une liste de
contrôle des mentions exigées par le § 14, alinéa 4, de l’UStG — nom et
adresse de l’émetteur et du destinataire, numéro fiscal ou numéro de TVA de
l’émetteur, date d’émission, numéro de facture, quantité et nature de la
prestation, date de la prestation, contrepartie par taux de TVA, ainsi que le
taux et le montant de la TVA ou la mention d’une exonération. Chaque mention
est marquée « trouvé », « non trouvé » ou « incertain » avec la valeur lue.
Est incertain par exemple un numéro de TVA dont la clé de contrôle est
fausse, une adresse du destinataire qui diffère de vos données de vendeur
pour les factures électroniques, ou une valeur complétée par l’IA. La liste
ne contrôle pas la mention de l’obligation de conservation (uniquement pour
les prestations à des particuliers).

- **Facture de faible montant :** Jusqu’à 250 € TTC, le § 33 UStDV n’exige
  que le nom et l’adresse de l’émetteur, la date d’émission, la quantité et
  la nature de la prestation, ainsi que la contrepartie et la TVA en une seule
  somme avec le taux ou la mention d’exonération. Pour l’autoliquidation, les
  livraisons intracommunautaires et les montants en devise étrangère, la
  liste complète s’applique.
- **Autofacturation :** Si le document est intitulé « Gutschrift », c’est
  vous qui avez fourni la prestation ; la liste contrôle les rôles en
  conséquence et exige le mot « Gutschrift ».
- **Transition vers la facture électronique (§ 27, alinéa 38, UStG) :** Pour
  les factures nationales de plus de 250 € dont la prestation a lieu en 2027,
  la liste signale qu’une facture papier ou PDF n’est alors admise que si le
  chiffre d’affaires de l’émetteur ne dépassait pas 800 000 € l’année
  précédente ou si la facture arrive par EDI. Pour les prestations à partir
  de 2028, elle avertit. Sans date de prestation, la date de facture compte.
- La liste est une indication et ne bloque rien : validation, transmission et
  paiement suivent leur cours. C’est à vous ou à votre conseil fiscal de
  juger si la déduction de la TVA est acquise.

La liste est établie à la réception à partir du texte que la reconnaissance
lit de toute façon. Si le texte manque, lancez le contrôle avec **Contrôler
les mentions obligatoires** ; il s’exécute en arrière-plan dans les limites
de la reconnaissance de texte de la GED (nombre de pages, taille du fichier).
Si le document reçoit une nouvelle version, le contrôle est relancé à la
prochaine ouverture. Les factures électroniques (XRechnung, ZUGFeRD) n’ont
pas cette liste ; la validation contrôle leurs mentions.

## Authenticité de l’e-mail d’origine

Si une facture est arrivée par e-mail — via la boîte de réception des
factures ou « Reprendre comme facture entrante » dans la boîte d’affectation —,
elle reprend le verdict d’authenticité de l’e-mail. La liste signale les
verdicts jaunes et rouges ; la page de détail affiche la carte
**Authenticité de l’e-mail d’origine** avec les motifs. Les parties d’un PDF
groupé découpé héritent du verdict.

- **Rouge** bloque le paiement : la proposition de paiement n’inclut pas la
  facture, un ordre de paiement qui la contient ne peut pas être validé, et
  WorkDiary contrôle à nouveau avant l’exécution. Avec le droit « Valider un
  ordre de paiement groupé », vous levez le blocage via **Libérer pour le
  paiement** — de préférence après avoir rappelé l’expéditeur à un numéro que
  vous connaissez déjà. Le motif est obligatoire ; la personne, la date et le
  motif figurent dans le journal du contrôle d’authenticité et dans le
  journal des modifications. La libération ne vaut que pour ce verdict : s’il
  change, la facture est de nouveau bloquée.
- **Jaune** n’est qu’une indication ; le paiement n’est pas bloqué.
- Les factures téléversées et celles reçues avant cette mise à jour n’ont pas
  de verdict.

## Factures fournisseurs dans la comptabilité locale

- **Valeurs après la validation :** Lorsqu’une facture fournisseur est validée
  pour le paiement ou figure en comptabilité comme brouillon ou écriture, ses
  valeurs sont verrouillées. Rejetez d’abord le brouillon ou extournez
  l’écriture.
- **Contrôle avant le grand livre :** Une entrée que la transmission retient –
  par exemple un doublon, une contradiction dans les totaux ou un cas à
  clarifier – ne peut pas non plus être comptabilisée dans la comptabilité
  locale. La boîte de saisie indique le motif.
- **Types de pièces :** Les factures et les avoirs sont comptabilisés. Les
  relances, bons de livraison et devis n’apparaissent pas dans la boîte de
  saisie.
- **Avoir du fournisseur :** Il est comptabilisé en sens inverse d’une
  facture et réduit la charge et la TVA déductible. La proposition de
  paiement ne le vire pas.
- **Fournisseur sur le poste :** Le poste ouvert d’une facture fournisseur
  nomme le fournisseur ; les postes ouverts peuvent être analysés par
  fournisseur.
- **Taux de taxe sans ventilation :** Si la facture n’indique que le net et la
  taxe, la comptabilité en déduit le taux.
