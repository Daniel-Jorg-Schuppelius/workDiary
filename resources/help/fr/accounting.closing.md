---
title: "Clôture et analyses"
topic: accounting.closing
version: 8
keywords:
    - clôture mensuelle
    - clôture annuelle
    - verrouiller une période
    - rouvrir une période
    - compte de résultat
    - tableau de bord financier
    - prévision de trésorerie
    - budget vs réalisé
    - rapport TVA
    - export contrôle fiscal
    - répartition des coûts
    - export DATEV
    - contrôle fiscal DATEV
    - compte automatique
    - BU 40
    - numéro de TVA manquant
    - différences de change
audience:
    - admin
    - geschaeftsfuehrung
    - buchhaltung
related:
    - accounting.overview
    - accounting.posting
---

Les **périodes** se clôturent en deux étapes : *provisoire* est un signal,
*définitive* est un verrou. Un contrôle préalable vérifie brouillons ouverts et
écritures déséquilibrées.

La **réouverture** exige un droit distinct, un motif, et est consignée dans la
chaîne de preuve.

Les **analyses** ne lisent que les écritures comptabilisées. TVA et
recettes-dépenses sont des **aperçus** vérifiables : le MVP ne transmet rien à
l'administration.

**Ce que comptent les aperçus :** L'aperçu recettes-dépenses compte l'argent qui a
circulé ; avec la TVA sur les encaissements, l'aperçu de TVA traite de même la TVA
collectée. Un paiement compte au prorata avec les comptes de sa pièce. L'escompte,
le passage en perte, l'avoir et la pièce d'annulation ne comptent pas comme
recette, car aucun argent ne circule ; une retenue compte dès qu'elle est versée,
et le remboursement d'un avoir réduit les recettes.
Les ventes au comptant, les frais et les acomptes comptent avec leur propre
écriture. Si vous compensez une créance avec une dette, la recette et la dépense
comptent. Avec la TVA sur les encaissements, les cases des
opérations imposables (par exemple 81 et 86) suivent elles aussi les paiements.
Les opérations exonérées et non imposables (par exemple 41, 43 et 48), la TVA
déductible et la taxe que vous devez en tant que preneur restent dans la période
de l'écriture de la pièce, comme l'exige la notice de la déclaration. Un passage en perte pour irrécouvrabilité réduit la case de son opération ou
de la TVA déductible et figure en outre, en montant positif, en case 50 ou 37.

**Cas non clarifiés** indique ce que vous devez vérifier à la main : les paiements
dont la pièce n'est pas comptabilisée ou qui soldent une créance des soldes
d'ouverture, les montants sur un compte marqué **Attente** et les comptes sans
**Ligne recettes-dépenses**. L'export contient les mêmes cas.

**Sans comptabilité locale :** si l’organisation tient sa comptabilité dans
un logiciel comptable, ces rapports s’ouvrent quand même mais affichent un
avis en haut : ils n’évaluent que les écritures de WorkDiary et restent donc
vides ou incomplets. Le chiffre d’affaires et les postes ouverts du logiciel
comptable figurent dans l’analyse de facturation, le flux de documents et la
tuile **Postes ouverts**.

**Export des rapports :** les exports PDF, CSV et Excel des rapports
financiers, de l'analyse de gestion et du budget nécessitent, outre le droit de
lecture, le droit **Exporter les rapports** ; sans ce droit, les boutons
d'export n'apparaissent pas. Les administrateurs peuvent toujours exporter.

**Transfert** : le paquet de contrôle contient plan comptable, journal, lignes,
postes ouverts et périodes ; le transfert DATEV provient des écritures
comptabilisées.

**Différences de change :** Le rapport sous **Rapports financiers** indique par
paiement le montant de la pièce, le taux de la pièce, le taux du paiement et la
différence de change, ainsi que les gains, les pertes et le solde par devise pour la
période choisie. L'export contient en plus la valeur comptabilisée. Il n'évalue
pas les postes ouverts à la date de clôture ; cela relève des comptes annuels.

**Analyse de gestion, budget et trésorerie :** Les mêmes écritures définitives
alimentent l'**analyse de gestion** (produits, charges et résultat par groupe),
la **comparaison budgétaire** par compte et centre de coûts — les montants de
l'exercice précédent peuvent servir de point de départ — ainsi que la
**prévision de trésorerie**. Les trois sont des analyses, non une seconde
comptabilité : ce que vous y voyez figure tel quel au journal. Les corrections se
font donc toujours sur l'écriture, jamais sur le rapport.

**Répartitions, validation du budget et postes planifiés :** Les clés de
répartition ventilent les charges d'un centre de coûts auxiliaire au prorata
sur d'autres centres ; l'analyse de gestion peut l'afficher « après
répartition », les écritures restent inchangées. Un budget validé est verrouillé
contre toute modification jusqu'à ce qu'un avenant motivé le rouvre ; si une
écriture dépasse le budget mensuel, elle le signale mais reste comptabilisée.
Dans la prévision de trésorerie, vous ajoutez des **postes planifiés** (par
exemple des acomptes d'impôt ou des mensualités de crédit) ; chaque lundi,
l'application enregistre l'état de la semaine, et « prévu/réel » le compare
ensuite aux mouvements bancaires effectifs.

**Contrôle fiscal avant l'export DATEV :** **Contrôler et exporter** dans la
remise DATEV affiche d'abord les constats de la période, chacun avec un lien
vers l'écriture. Les **erreurs** bloquent l'export : une ligne de produit ou de
charge sans code de TVA alors que l'écriture porte de la TVA collectée ou
déductible ; une livraison intracommunautaire ou une autoliquidation dans un
autre pays de l'UE sans numéro de TVA du partenaire ; une écriture sur un
compte désactivé. Les **remarques** sont à relire : enregistrements sur
lesquels l'export lève l'automatisme du compte avec BU 40 (avec nombre et
compte), un taux différent du code du compte automatique et l'autoliquidation
nationale sans numéro de TVA. Le contrôle lit les comptes automatiques du plan
comptable et ne modifie pas le fichier. Une erreur disparaît dès que
l'écriture ou les données de base sont corrigées. Si elle est justifiée dans
votre cas, une personne disposant du droit **Lever le contrôle fiscal avant
l'export DATEV** la lève avec un motif ; la levée figure dans la chaîne de
preuves de la comptabilité et ne vaut que pour les erreurs affichées.
