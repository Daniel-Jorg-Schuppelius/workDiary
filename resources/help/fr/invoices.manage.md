---
title: "Factures & pièces"
topic: invoices.manage
version: 27
keywords:
    - lieu de la prestation
    - prestation du catalogue
    - bien immobilier
    - créer une facture
    - facture client
    - facturation
    - annuler une facture
    - avoir
    - facture électronique
    - XRechnung
    - Peppol
    - lien de paiement
    - paiement en ligne
    - surcharge cuivre
    - Stripe
    - Mollie
    - SumUp
    - documents liés
    - chaîne de documents
    - transmettre la facture à Lexoffice
    - demande sur facture
    - justificatif de prestations
    - pièces justificatives
    - administration publique
    - Leitweg-ID
audience: []
modules:
    - module.vertrieb
schema: process
related:
    - contacts.manage
    - projects.manage
    - finance.datev-bookings
    - finance.transfers
    - travel-expenses.manage
    - admin.text-blocks
---

## Objectif et contexte

La vue des factures gère les factures locales et les pièces
raccordées. Le circuit directeur dépend de l'organisation et de
l'intégration de facturation utilisée : par période, c'est WorkDiary
qui émet les factures ou exactement un système externe — jamais les
deux à la fois.

## Prérequis

- Données de base vérifiées : client, adresse du destinataire,
  informations fiscales.
- **Période de prestation et lien projet** des positions à facturer.
- Le droit de créer des factures ; pour les relances, le rôle
  finances correspondant.

## Déroulement recommandé

1. Choisir client et période — le dialogue de création affiche un
   **aperçu** des positions à venir (nombre, durée en format horaire
   et décimal, montant, alerte retardataires).
2. Exclure au besoin des saisies de temps par case à cocher — elles
   restent ouvertes et reviennent au prochain passage.
3. Vérifier et compléter le brouillon ; par position, les **saisies
   sources** sont dépliables (1,50 h = 1:30 h). Pour un article avec poids
   de cuivre, la case **supplément cuivre** du dialogue de ligne ajoute le
   supplément au cours DEL du jour comme ligne distincte.
4. Émettre ou envoyer — PDF, envoi et synchronisation externe sont
   des sorties du même état documenté.
5. En cas de retard de paiement, utiliser la **relance** : le niveau 1
   crée un rappel de paiement en PDF distinct avec récapitulatif des
   créances, frais optionnels et échéance ; le courriel contient la
   lettre et la facture d'origine. Aucune nouvelle pièce n'est créée.

**Facture électronique.** La XRechnung est générée en syntaxe UBL ; si un
destinataire exige CII, choisissez sur le client ou lors de l’envoi le format
de livraison « XRechnung (XML, syntaxe CII) ». Via Peppol, c’est toujours UBL.
Sans numéro de TVA — par exemple en tant que petite entreprise selon le § 19
UStG — le numéro fiscal des données de facturation électronique suffit : il est
également indiqué comme identifiant du vendeur, exigé par le contrôle du
destinataire.

## Exemple pratique

En fin de mois, la comptabilité choisit « Müller GmbH » et le mois
précédent : l'aperçu montre 14 positions et signale deux temps
retardataires. Une saisie contestée est exclue et repart
automatiquement au prochain passage — la facture part sans débat.

## Erreurs fréquentes

- **Modifier en silence des pièces envoyées ou remises :** les pièces
  émises, comptabilisées ou remises sont immuables — les erreurs
  passent par l'annulation ou la correction.
- **Écraser numéros de pièce ou montants** au lieu de corriger — la
  traçabilité est détruite.
- **Double souveraineté de facturation :** si un système externe mène
  la facturation, les factures locales n'existent volontairement pas
  en parallèle.

## Effets et prochaines étapes

Les factures émises alimentent postes ouverts, relances et remise
comptable. Ensuite : vérifier encaissements et lettrage, puis créer
le lot DATEV pour le cabinet.

## Facture libre sans temps

Dans la boîte de dialogue de création, **« Composer les lignes soi-même »** est
sur un pied d'égalité avec la reprise des temps ou de la consommation de
matériel. Le brouillon ne demande que le client (projet, client final et délai
de paiement facultatifs) et démarre vide : il peut être enregistré et complété
plus tard, mais ni émis ni envoyé tant qu'il n'a aucune ligne — cela vaut pour
l'émission, l'e-mail, Peppol et le transfert Lexoffice. Un double clic sur
« Créer le brouillon » ne crée pas de seconde facture.

**Articles, matériel et prestations.** Une ligne est un article (avec variante
facultative), du matériel ou du texte libre — par exemple « Montage forfait »
ou une fabrication spéciale sans ordre de fabrication. Désignation, numéro
d'article, unité et prix sont figés comme valeurs du document ; les
modifications ultérieures de la fiche article ne changent pas le document. Un
prix manquant doit être saisi consciemment (0,00 est admis comme ligne
gratuite) ; un prix d'article en devise étrangère n'est jamais converti en
silence. Les lignes d'article et de texte libre ne mouvementent **aucun
stock** ; les livraisons passent par stock/livraison.

**Facturer des livraisons de fabrication.** Avec le module stock actif,
« Reprendre une livraison » importe les livraisons effectuées du client avec
cible de facturation locale — chacune entièrement comme une ligne, quantité
liée à la source et prix de vente de la livraison (pas le coût de
fabrication). Une livraison ne peut figurer que dans un seul brouillon à la
fois ; l'émission la marque facturée, retirer la ligne, abandonner le brouillon
ou une annulation totale la libèrent, et l'origine reste visible sur le
document. Les avoirs partiels ne libèrent rien ; le stock reste inchangé pour
toutes les opérations de facturation.

## Forfaits à partir des temps

Si un type d'activité est associé à une prestation avec l'unité « forfait » ou
« Pauschale » — par exemple un article dans la règle de facturation du projet ou
comme prestation par défaut de l'organisation —, la facturation, le transfert et
la pièce de temps Lexoffice facturent **une ligne de quantité 1 par commande et
par facturation** au prix de cette prestation, quel que soit le nombre de temps
saisis. Les temps sans commande donnent un forfait par projet et type d'activité.
Si les temps d'une commande sont saisis sur des tickets différents, chaque ticket
donne son propre forfait. Les temps restent rattachés à la ligne comme
justificatif et comptent comme facturés.

Le forfait vaut par facturation : si d'autres temps s'ajoutent plus tard à une
commande déjà facturée — saisies tardives ou saisies exclues lors d'une
facturation —, la facturation suivante génère de nouveau un forfait au prix
plein. L'aperçu de la facturation, le transfert et l'aperçu de la pièce de
temps Lexoffice en avertissent et nomment les commandes. Si le
forfait ne doit pas être facturé une nouvelle fois, excluez les temps dans
l'aperçu ou marquez-les comme non facturables.

L'arrondi,
les minutes de déplacement de la condition client et le complément jusqu'aux
heures convenues ne s'appliquent pas aux forfaits. Si la prestation n'a pas de
prix, le forfait apparaît à 0,00 dans l'aperçu. Comptent comme forfait
« forfait », « Pauschale » et « pauschal », ainsi que leurs équivalents dans les
autres langues comme « flat ». Toute autre unité — vide, « heure », « jour »,
« pièce », « km » ou texte libre — continue de facturer selon la durée.

## Paiement en ligne

Si un prestataire de paiement (Stripe, Mollie ou SumUp) est configuré
comme plugin, les factures émises portent un lien de paiement avec un QR
code ; la même adresse figure dans l'e-mail via l'espace réservé
{{payment_link}} et dans le portail client. Le lien passe toujours par
workDiary : la page de paiement du prestataire n'est créée qu'à
l'ouverture, pour le montant alors restant dû, si bien qu'un code imprimé
reste juste après des paiements partiels.

Dès que le prestataire confirme le paiement, la facture est considérée
comme payée ou partiellement payée — comme avec une opération bancaire
affectée ; un remboursement l'annule. Avec la comptabilité locale, le
paiement apparaît dans la boîte de comptabilisation (fonds en transit
contre la créance, la commission du prestataire en frais bancaires et de
paiement) ; vous comptabilisez le versement ultérieur du prestataire sur
le compte de fonds en transit. Un acompte en ligne issu de la location est
enregistré dès la date du paiement comme acompte reçu, avec TVA ; la
facture qui l'impute solde l'acompte et ne porte en créance que le reste
ouvert. Vous désactivez le lien sur la facture et dans l'e-mail dans les
paramètres de l'organisation, sous « Paiement en ligne » ; il reste dans
le portail client.

## Annuler et facturer à nouveau

Un brouillon est annulé directement, une facture émise par une pièce
d'annulation avec son propre numéro. Les deux voies libèrent tout ce que la
facture a facturé, comme l'annulation d'une transmission : temps saisis,
matériel, déplacements, débours, positions de location, livraisons et le
complément jusqu'au temps cible du projet. Un acompte en ligne de la location
revient à sa réservation et est imputé sur la facture suivante. Les positions
de la facture annulée restent inchangées ; la facture suivante pour la période
contient de nouveau les heures et le complément. Une facture payée est
corrigée par une facture rectificative. Elle ne libère rien, car elle peut ne
créditer qu'une partie de la facture.

Une facture émise que seul un acompte en ligne couvre en partie s'annule elle
aussi par une pièce d'annulation : l'acompte revient à sa réservation et est
imputé sur la facture suivante. Si un autre paiement couvre la facture en
partie – une opération bancaire dans le rapprochement des paiements (y compris
un escompte accepté), un paiement en caisse, un paiement en ligne de la
facture ou un lettrage du poste ouvert –, l'annulation reste bloquée et la
facture en indique la raison. Annulez d'abord ce paiement ; une fois la
facture entièrement payée, corrigez-la par une facture rectificative.

Avec la comptabilité locale, la pièce d'annulation solde exactement le poste
ouvert de la facture annulée, après un acompte le reste après l'acompte ; les
autres postes ouverts du client restent intacts. L'acompte est ensuite de
nouveau ouvert et se solde avec la facture suivante. Comptabilisez donc la
facture avant sa pièce d'annulation ; sinon la pièce d'annulation attend dans
la boîte de comptabilisation avec un avertissement. Une facture annulée avec
pièce d'annulation y apparaît aussi pour être comptabilisée, car les deux
pièces font partie du journal. La pièce d'annulation ne compte pas comme un
paiement, pas même dans les aperçus fondés sur les encaissements
(recettes-dépenses, TVA sur les encaissements).

## Documents liés

En bas de page, **Documents liés** liste tous les documents rattachés à
celui-ci : le devis et ses versions, les factures, acomptes et la facture
finale, avoirs et annulations, bons de livraison, ordres de fabrication et
transmissions. Si un logiciel de comptabilité a repris un document, son
équivalent y figure avec le numéro du logiciel. Les liens signalés par le
logiciel lui-même, par exemple un acompte créé dans Lexoffice, apparaissent
aussi. La colonne **Lien** indique ce que le document représente pour
celui-ci ; « via … » nomme le document par lequel le lien existe.

## Numéro du logiciel de comptabilité

Si un logiciel de comptabilité attribue les numéros de facture (page
**Plages de numéros**), le brouillon porte un numéro provisoire et la facture
affiche une remarque. **Émettre** – aussi l'envoi d'un brouillon par e-mail –
transmet la facture au logiciel et reprend son numéro avant que le PDF et
l'objet ne soient créés. Lexoffice et easybill reprennent la confirmation de commande ou le devis comme document précédent ; orgaMAX crée la facture via une commande et la verrouille. L'avoir et l'annulation sont
transmis avec référence à la facture transmise ; pour sevDesk et easybill, la facture doit se trouver dans le logiciel ; orgaMAX ne reprend ni l'un ni l'autre. Si le logiciel refuse, le document
reste un brouillon et le message en indique la raison. Créez dans ce cas les
factures d'acompte et de solde dans le logiciel.

## Demandes concernant des factures

Lorsqu'un client répond à une facture par e-mail, WorkDiary enregistre lors
de la relève de la boîte aux lettres une **demande sur facture** : dans
l'historique de la facture, comme note de communication chez le client et
dans la section **Demandes** de la page de la facture. Sont reconnues la
réponse à l'e-mail de facture envoyé par WorkDiary ainsi qu'un numéro de
facture ou de document dans l'objet ou le texte – y compris pour les
documents émis par Lexoffice, sevDesk, easybill ou un autre logiciel
connecté. Pour un numéro, l'expéditeur doit appartenir au dossier (client,
interlocuteur, compte portail ou destinataire de l'e-mail de facture) ; sinon
l'e-mail arrive marqué dans la boîte d'affectation, de même en présence de
plusieurs numéros. Chaque message n'est enregistré qu'une seule fois, les
messages d'absence jamais.

La liste de travail **Demandes sur factures** (bouton dans le flux des
documents) affiche les demandes ouvertes et répondues de toutes les factures
et de tous les documents ; **Marquer comme répondue** clôt une demande,
**Rouvrir** la ramène. Les deux figurent dans l'historique de la facture.

## Pièces justificatives et justificatif de prestations

Les feuilles d’heures et justificatifs de prestations voyagent intégrés à la
facture électronique : dans la XRechnung, dans le PDF ZUGFeRD et via Peppol.
Les administrations et le fisc l’exigent : une pièce jointe séparée ou un lien
ne fait pas partie de la facture. La carte **Pièces justificatives** de la page
de facture propose trois voies tant que la facture est un brouillon :

- **Créer le justificatif de prestations** produit un PDF à partir des temps
  facturés : par position la date, la personne, l’heure, la durée et
  l’activité, avec les validations des feuilles d’heures signées. Sur demande,
  les feuilles signées et un tableau CSV s’y ajoutent (organisation, section
  **Facture électronique : pièces et destinataires**).
- **Ajouter une pièce** accepte votre propre fichier : PDF, PNG, JPEG, CSV, XLSX
  ou ODS sans mot de passe. Les destinataires n’acceptent pas d’autres formats.
- **Ajouter un lien** sert seulement aux portails, comme les grandes annexes
  d’OZG-RE. Sur le plan fiscal, un lien ne remplace pas une pièce intégrée.

WorkDiary nomme les fichiers lui-même (`nachweis-1-…`) pour qu’ils soient
uniques. **Émettre** fige les pièces ; un justificatif généré est recréé avec le
numéro définitif. Ensuite, les pièces ne peuvent plus être modifiées ni
retirées. Un envoi en PDF joint les pièces comme fichiers séparés au même courriel.

La facture électronique indique la date de prestation dans sa partie
structurée : la date ou la période des positions, sinon la date de facture. La
description des prestations reste dans les positions ; le justificatif la
complète.

### Clients publics

Dans la fiche client, réglez le **profil de destinataire de la facture
électronique** sur « Administration publique ». Alors :

- La Leitweg-ID (référence de l’acheteur) est obligatoire. Si sa structure ou
  sa clé de contrôle est erronée, le contrôle avant l'envoi avertit ; cela vaut
  aussi pour les clients adressés via Peppol avec le schéma 0204.
- Par courriel ne part que la XRechnung, sans PDF à côté ; la boîte d’envoi ne
  propose que ces formats. L’envoi électronique émet d’abord le brouillon pour
  que le XML porte les pièces figées.
- Le justificatif de prestations est joint automatiquement à l’émission si la
  facture porte des temps.
- La facture électronique avec pièces peut peser au plus 10 Mo ; le contrôle le
  signale au-delà. La limite se règle par client, de même que l’envoi du
  justificatif toujours ou jamais.

Si un logiciel de comptabilité attribue le numéro, les pièces restent dans
WorkDiary : WorkDiary ne les transmet pas à Lexoffice, sevDesk, easybill ou
orgaMAX. Qui envoie la facture depuis le logiciel les y joint à la main ; la
boîte des intégrations le rappelle. Le transfert propose **Justificatif de
prestations** au téléchargement.

## Libérer les retenues de garantie

Les retenues figurent sur la page de la facture dans la carte **Retenues de
garantie**, avec le type, le montant, la date de libération et le statut. Sur
une facture émise, l’icône de cadenas ouvre la boîte de dialogue **Libérer** ;
une note en consigne le motif. Une fois libéré, le montant redevient un poste
ouvert ordinaire, compte de nouveau dans le montant à payer et fait l’objet de
relances. Une retenue remplacée par une caution a déjà été versée : sa
libération met seulement fin à l’objet de la garantie, aucune nouvelle créance
n’est créée et le registre des cautions signale l’acte à restituer. La
libération exige le droit de facturation.

## Validation et régime fiscal du brouillon

Avec la **validation obligatoire**, la validation porte sur l'état contrôlé : si
vous modifiez ensuite des lignes, des conditions, le client, des dates ou le texte
de la facture, la validation est annulée et doit être redonnée — pas par la personne
qui a créé la facture. Le journal consigne l'annulation.

Chaque brouillon reprend son **régime fiscal** (autoliquidation, exportation,
exonération) des données du client, y compris le brouillon libre. Si les données du
client changent ensuite — par exemple avec l'attribut « Le destinataire doit la
TVA » ou un nouveau numéro de TVA —, la modification suivante du brouillon applique
le nouveau régime. Si vous émettez un brouillon au régime fiscal dépassé, workDiary
l'ajuste et interrompt l'émission : vérifiez les montants et émettez de nouveau.

**Les lignes sans catégorie de TVA propre** suivent le régime fiscal de la
facture, même si elles apportent un taux d'un plan de facturation, d'un devis ou
d'une facture pro forma : pour un régime sans TVA (autoliquidation, hors champ,
exportation, exonération, § 19), elles passent à 0 % ; après un passage à
l'assujettissement, au taux du régime fiscal. Un autre taux en cas
d'assujettissement, par exemple réduit, est conservé. Si les montants changent,
workDiary vous le signale ou interrompt l'émission. Les lignes avec leur propre
catégorie de TVA gardent leur taux ; les factures émises ne changent jamais.

En **autoliquidation**, la facture électronique exige le numéro de TVA du client
(règle BR-AE-02) ; pour l'autoliquidation nationale selon le § 13b UStG, son
numéro d'immatriculation suffit. Le contrôle avant l'envoi signale l'absence de
la donnée requise. Le numéro d'immatriculation figure dans la facture
électronique comme identifiant d'immatriculation de l'acheteur (BT-47). Toutes les lignes figurent alors à
0 % avec la mention « Autoliquidation » dans la XRechnung.

Le **texte de mention** suit le régime fiscal : si la mention automatique de l'ancien
régime (par exemple sur l'autoliquidation ou l'exportation) figure encore telle quelle
dans le texte de la facture, la mention du nouveau régime la remplace ou elle est
supprimée. Si vous avez modifié la mention à la main, votre texte reste — workDiary
vous le signale et vous vérifiez la mention vous-même.

## Lieu de la prestation des services

Outre le client, le **type de lieu de la prestation** détermine le régime fiscal
(§ 3a UStG). Il est renseigné là où la prestation est définie : sur la **règle de
facturation** du projet, sinon sur son **article** ou sur l’article de
prestation de la ligne, sinon dans la valeur par défaut de l’organisation
(paramètres de l’organisation, onglet **Facturation**). Par défaut, tout est
**Générale** – sans saisie, aucun régime fiscal ne change.

- **Générale :** comme auparavant ; TVA allemande pour un consommateur hors UE
  (§ 3a al. 1 UStG), « non imposable » pour une entreprise hors UE.
- **Prestation du catalogue** (§ 3a al. 4 UStG), par exemple conseil, traitement
  de données, droits, publicité, location de biens meubles : « non imposable »
  (O) avec sa propre mention pour un consommateur hors UE, sinon comme
  « Générale ».
- **Prestation liée à un bien immobilier** (§ 3a al. 3 n° 1 UStG), par exemple
  travaux de construction, de second œuvre et de nettoyage de bâtiments : si le
  bien est situé en Allemagne, la facture porte la TVA allemande – y compris
  pour les clients d’autres pays de l’UE et hors UE ; si le client est redevable
  de la taxe selon le § 13b UStG, cela reste valable. Si le bien est à
  l’étranger, la prestation est « non imposable » (O). Le bien se trouve au lieu
  d’intervention de la commande ; à défaut, l’Allemagne s’applique.

Les marchandises (factures de matériel) ne sont pas concernées. Pour les
factures à partir des temps, la règle des temps facturés compte ; pour les
lignes libres, l’article de prestation. Les lignes sans article, les frais de
déplacement et les lignes avec leur propre catégorie fiscale suivent la
facture. Si les lignes donnent des régimes fiscaux différents, le brouillon le
signale, la facture ne peut pas être émise et le contrôle avant l’envoi la
rejette (avec « non imposable » selon la règle BR-O-11) : scindez la facture,
une par régime fiscal. L’annulation et la facture rectificative reprennent le
régime fiscal de l’original. Le contrôle de la facture électronique vérifie un
brouillon avec le régime fiscal que l’émission figera, par exemple « non
imposable » (O) au lieu du taux zéro (Z) ; il en va de même pour les mentions du
PDF du brouillon. Les factures émises conservent leur régime fiscal figé.

**Lieu de situation de l’immeuble.** Si une ligne porte une prestation liée à
un bien immobilier (par son article ou la règle de facturation), la boîte de
dialogue **Conditions** affiche le champ **Lieu de situation de l’immeuble**
(pays en code ISO, par exemple AT). Il prime sur le lieu d’intervention de la
commande et sert surtout aux factures sans commande ; vide, le lieu
d’intervention s’applique, à défaut l’Allemagne. L’émission fige le pays ; la
facture d’annulation et la facture rectificative le reprennent ; facture
électronique, PDF et comptabilité suivent le régime fiscal figé.

Les factures issues d’un **plan de facturation, de la location, des compteurs,
de la revente, des acomptes et des forfaits mensuels** déterminent elles aussi
le régime fiscal à la création d’après le lieu de prestation de leurs lignes ou
la prestation du projet ; la première émission ne s’arrête donc plus sur
« régime fiscal modifié ». **Devis et confirmations de commande** appliquent aux
lignes sans taux propre le taux résultant du lieu de prestation de leurs
articles de service, à défaut de la prestation du projet — comme la facture qui
en découle.

## Motifs d'exonération dans la facture électronique

Chaque catégorie de TVA sans taxe porte son motif d'exonération dans la XRechnung et
le PDF ZUGFeRD, par ventilation de TVA pour les factures mixtes : autoliquidation
(AE), livraison intracommunautaire (K), exportation (G) et « non imposable » (O) avec
texte et code ; la catégorie Z n'a pas de motif. « Exonéré » (E) ne cite le § 19
UStG que pour les petites entreprises. Pour les autres exonérations, créez dans la
**matrice des règles fiscales** une règle avec le type de taux « Exonéré » et
saisissez la disposition d'exonération comme mention sur le justificatif, par exemple
« Soins médicaux exonérés (§ 4 n° 14 UStG) » ; sans règle, seule la mention
« Opération exonérée » apparaît et le contrôle avant l'envoi avertit.

**Entreprises de l'UE :** les marchandises (factures de matériel) livrées à des
entreprises de l'UE disposant d'un numéro de TVA valide sont une livraison
intracommunautaire exonérée (K) sans autoliquidation, avec la mention « Livraison
intracommunautaire exonérée (§ 4 n° 1 let. b en liaison avec § 6a UStG) », le pays
et la date de livraison dans la facture électronique ; la comptabilité, la case 41
et l'état récapitulatif restent inchangés. Une règle fiscale du type « Livraison
intracommunautaire » remplace la mention. Les prestations à ces entreprises restent
en autoliquidation (AE). Les factures émises conservent leur cas ; un brouillon en
autoliquidation suit lors de sa prochaine modification ou émission.

**Pays tiers :** les marchandises livrées à des clients hors UE sont des
exportations (G) avec le motif « Livraison à l'exportation exonérée ». Les
prestations à des entreprises hors UE ne sont pas imposables en Allemagne
(§ 3a al. 2 UStG) et figurent comme « non imposable » (O) dans la facture
électronique, le PDF de la facture et la comptabilité : sans numéros de TVA,
avec le numéro fiscal de l'organisation et sans autre catégorie à côté. Sans
numéro fiscal, le contrôle avant envoi s'arrête. Les factures émises auparavant
avec la catégorie G sont réimprimées sans changement.

Le contrôle avant l'envoi signale en outre : l'absence du numéro de TVA du client
pour une livraison intracommunautaire, l'absence du numéro de TVA de l'organisation
pour les livraisons vers un autre pays de l'UE et les exportations, « non imposable
» à côté d'autres catégories, une position de catégorie sans taxe avec un taux
supérieur à 0 % et une position taxable (S) à 0 % (règle BR-S-05) ; si seul le
brouillon est encore à 0 % alors que son cas fiscal est de nouveau taxable, il
avertit, car l’émission attribue aux positions sans catégorie propre le taux du cas
fiscal. Avec « non imposable », la facture électronique ne porte aucun numéro de TVA
; le numéro fiscal suffit. Pour les livraisons intracommunautaires, la facture
électronique indique l'adresse de livraison distincte du client (dialogue client,
section **Adresse de livraison**), à défaut son adresse, comme adresse de livraison
avec le pays de livraison (règle BR-IC-12) ; la XRechnung y exige le code postal et
la ville, sinon le contrôle avant l'envoi s'arrête. L'adresse de livraison est figée
à l'émission ; l'annulation et la facture rectificative reprennent celle de
l'original. L'immatriculation de l'organisation (**Branding**, champ **Registre du
commerce**) figure dans la facture électronique comme identifiant d'immatriculation
du vendeur (BT-30), également figée. Les positions « non imposable » figurent sans
taux dans la facture électronique.

## Mention d'exonération dans le PDF de la facture

Les positions sans taxe exigent aussi une mention sur la facture elle-même
(§ 14, al. 4, n° 8 et § 14a UStG). Sous le détail de la TVA, le PDF imprime pour
chaque catégorie fiscale le même texte que le motif d'exonération de la facture
électronique, par exemple « livraison intracommunautaire exonérée » pour K ou la
mention d'autoliquidation pour une position isolée en AE. Si le texte de la
facture contient déjà la mention — ou la mention automatique de cette catégorie
issue du régime fiscal —, la ligne est omise. L'autoliquidation de tout le
document et le § 19 UStG gardent leur propre ligne comme auparavant. Les factures
émises avant cette extension sont réimprimées sans changement. L'avoir et la
facture d'annulation reprennent la catégorie fiscale de chaque position de
l'original.

Si vous choisissez une catégorie sans taxe (AE, Z, E, G, K, O) sur une position ou
dans un plan de facturation, le formulaire fixe le taux à 0 % ; 0 % est enregistré
dans tous les cas.

## Destinataire et numéro de TVA sur la facture

Une facture émise imprime le destinataire tel qu'il était lors de l'émission : le
nom, la société, l'adresse et le numéro de TVA du client sont figés à l'émission.
Si vous modifiez ensuite les données du client, la réimpression, la pièce jointe
PDF, la XRechnung, le ZUGFeRD et l'export GAEB restent inchangés ; seules les
nouvelles factures reprennent la nouvelle adresse. Un brouillon affiche toujours
les données actuelles du client. La pièce d'annulation et la facture rectificative
figent le destinataire lors de leur propre émission. L'adresse de remise
électronique (identifiant Peppol ou e-mail) et les lettres de relance suivent en
revanche les données actuelles du client, car elles sont remises aujourd'hui.

Avec le destinataire, l'émission fige aussi les **données de
l'organisation** : raison sociale, adresse, numéro fiscal, numéro de TVA,
coordonnées, coordonnées bancaires (bloc bancaire et code QR de virement), le
régime des petites entreprises et la **langue du document**. La réimpression,
la XRechnung et le ZUGFeRD d'une facture émise restent tels qu'ils ont été
émis — même après un changement de banque, une nouvelle adresse ou une autre
langue de document du client ; les brouillons et les nouvelles factures
reprennent l'état actuel. Les textes de la facture électronique sont dans la
langue du document, pas dans celle de votre interface. Les lettres de relance
indiquent les coordonnées bancaires actuelles.

Si le client n'a plus de numéro de TVA enregistré, la facture d'annulation et
la facture rectificative relatives à une autoliquidation ou à une livraison
intracommunautaire reprennent le numéro de TVA de la facture d'origine, ainsi
qu'un numéro d'immatriculation manquant ; le contrôle avant envoi ne s'arrête plus.

Si un numéro de TVA est enregistré pour le client, il figure dans l'en-tête de la
facture (« Votre n° de TVA intracommunautaire »). Il est obligatoire pour les
livraisons intracommunautaires et l'autoliquidation (§ 14a UStG). Les factures
émises avant cette extension sont réimprimées sans cette ligne.

L'émission fige aussi l'indication des coûts de main-d'œuvre selon le § 35a EStG :
une modification ultérieure de la règle de l'organisation ou du type de client ne
change plus une facture émise.

Avec la règle **Indiquer pour les particuliers**, un client portant la case
**Consommateur** est considéré comme particulier. Sans cette case, comme
auparavant, un client sans société ni numéro de TVA est considéré comme
particulier — les clients existants conservent ainsi l’indication.

## Introduction, conditions et conclusion

Un nouveau brouillon de facture reprend les blocs standard des factures
(**Paramètres**, groupe **Finances et paie**, **Blocs de texte**). La carte **Textes du document** de la page de la
facture affiche le texte avec les valeurs du jour ; **Modifier les textes** permet de
le changer pour cette facture. À l'émission, WorkDiary remplit les variables comme le
numéro de facture, la période de prestation et l'échéance, puis fige le texte. Il
figure dans le PDF et comme remarque dans la facture électronique.

## Pièce d’annulation, acompte et paiement avec la comptabilité locale

- **Pièce d’annulation en une étape :** L’annulation d’une facture émise émet
  aussitôt la pièce d’annulation, avec numéro et date. Il ne reste aucun
  brouillon que l’on pourrait modifier ou supprimer. Si l’émission échoue, la
  facture reste inchangée.
- **Acompte après la facture finale :** Une facture d’acompte déduite dans une
  facture finale ne peut être ni annulée ni rectifiée. Annulez d’abord la
  facture finale.
- **Marquer comme payé :** Si la comptabilité locale tient la facture (date de
  facture à partir du début des écritures), **Marquer comme payé** n’est
  pas disponible. Saisissez le paiement dans le rapprochement des paiements ou
  dans le livre de caisse, afin que le poste ouvert soit soldé dans le grand
  livre. Vous continuez à marquer à la main les factures plus anciennes.
- **Rembourser un avoir :** Vous remboursez par virement le solde d’une
  facture rectificative relative à une facture payée et affectez le débit à
  l’avoir dans le rapprochement des paiements.
- **Retenue de garantie :** Une retenue en pourcentage suit le total de la
  facture jusqu’à son émission. Si les retenues dépassent le total de la
  facture, la facture ne peut pas être émise. Si une retenue est libérée ou
  arrive à échéance et que les paiements saisis ne couvrent pas le montant
  total, la facture n’est plus considérée comme payée.
- **Facture électronique :** Une facture rectificative est émise comme avoir
  (type 381) avec des montants positifs et nomme, comme la pièce d’annulation,
  la facture d’origine.
