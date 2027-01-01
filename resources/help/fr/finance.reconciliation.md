---
title: "Rapprochement des paiements"
topic: finance.reconciliation
version: 7
keywords:
    - rapprochement bancaire
    - importer un relevé
    - lettrage
    - encaissements
    - facture payée
    - opérations bancaires
    - CAMT
    - MT940
    - escompte
    - paiement partiel
    - référence RF
    - devise étrangère
    - différence de change
    - facture fournisseur payée
audience: []
modules:
    - module.finance
related:
    - finance.transfers
    - roles.buchhaltung
    - glossary.core
---

Le **Rapprochement des paiements** importe des relevés bancaires au format
**CAMT.053** (de préférence) ou **MT940** (solution de repli), normalise
les opérations bancaires dans une **zone de vérification** et propose des
factures ouvertes ou des notes de frais validées pour l'affectation.
**L'import seul ne modifie aucune pièce** – seule la **confirmation** fait
passer `Facture → payée` (avec la date de paiement) ou marque une note de
frais comme remboursée.

## Déroulement

1. **Importer :** téléverser le fichier bancaire (en option, choisir un de
   vos propres comptes bancaires ; sinon, il est affecté automatiquement
   via l'IBAN). Les fichiers identiques sont rejetés comme doublons grâce
   au hash du fichier ; les opérations déjà connues sont ignorées lors d'un
   nouvel import.
2. **Vérifier :** dans le détail du relevé, chaque opération affiche un
   statut (Ouvert/Affecté/Mis de côté/Non affectable) et – si elle est
   ouverte – des **Suggestions d’affectation** avec un score de
   correspondance et une justification (numéro de facture, montant,
   escompte, correspondance IBAN, proximité de date).
3. **Confirmer :** avec *Confirmer*, l'affectation est créée et son effet
   est appliqué à la pièce. Sinon, *Mettre de côté* (par ex. frais
   bancaires) ou *Non affectable*.
4. **Annuler :** une affectation confirmée est **réversible** – elle est
   levée et l'effet sur la pièce (payée/remboursée) n'est annulé que si
   cette opération constituait le paiement. **L'opération bancaire
   elle-même n'est jamais modifiée.**

La liste affiche les relevés de la période de l’en-tête ; les relevés comportant
des opérations ouvertes restent toujours visibles. Les tuiles **Ouvert** et
**Affecté** filtrent les relevés contenant de telles opérations.

## Cas pratiques

- **Rechercher une pièce :** si aucune suggestion ne convient, **Rechercher
  une pièce** sur le mouvement ouvert affiche la liste de toutes les factures
  ouvertes, des frais approuvés et des comptes clients. Vous choisissez la
  pièce, le montant (inférieur = paiement partiel, supérieur = trop-perçu),
  éventuellement le type et une note.
- **Mouvement sans pièce :** avec la comptabilité locale, vous comptabilisez
  des frais bancaires, des intérêts, un prélèvement privé ou une compensation
  directement banque à compte général avec **Comptabiliser sur un compte
  général**, éventuellement avec code de taxe (le mouvement est le montant
  TTC) et centre de coûts. Le mouvement est ensuite considéré comme mis de
  côté et comptabilisé. **Comptabiliser sur le compte d'attente** et le
  virement interne restent disponibles.
- **Escompte :** un paiement insuffisant dans la limite de la tolérance
  d'escompte est considéré comme un paiement complet avec escompte. Si la
  facture comporte ses propres conditions d'escompte, leur montant et leur
  délai s'appliquent ; sinon la tolérance d'escompte de l'organisation (3 % par
  défaut).
- **Tolérance de centimes :** des écarts d'arrondi jusqu'à la tolérance de
  centimes de l'organisation (0,02 par défaut) n'empêchent pas une suggestion.
  Vous réglez les deux tolérances dans les paramètres de l'organisation sous
  **Rapprochement bancaire**.
- **Frais :** les prélèvements ne sont proposés pour le remboursement que de
  frais validés payés à titre privé ; carte d'entreprise, caisse et virement
  bancaire sont des fonds de l'entreprise.
- **Paiement partiel/trop-perçu :** ils sont gérés comme un type
  d'affectation distinct ; en cas de paiement partiel, la facture reste
  ouverte.
- **Chaîne des soldes :** le solde d'ouverture + la somme des opérations
  est contrôlé par rapport au solde de clôture ; les écarts sont signalés
  par un avertissement.
- **Factures fournisseurs :** les débits sont aussi proposés pour les factures
  fournisseurs approuvées, avec l'escompte du fournisseur tant que le délai
  court. Le paiement figure ensuite sur la page de la facture, et la proposition
  de paiement en tient compte.
- **Pièce en devise :** si la facture est dans une autre devise que le paiement,
  c'est le **montant de la pièce** qui compte lors de la confirmation : le montant
  dans la devise de la facture que le paiement solde. Le montant ouvert est
  prérempli. Un paiement conforme au dernier taux enregistré apparaît comme
  proposition et vaut paiement complet ; l'écart admis se règle dans les
  paramètres de l'organisation sous **Rapprochement bancaire**, champ **Écart de
  taux (%)**. La comptabilité passe le gain ou la perte de change avec le
  paiement.
- **Opération en devise :** si l'opération bancaire est elle-même dans une autre
  devise (compte en devise), elle peut être affectée à une pièce, mais pas
  comptabilisée. La comptabilisation directe sur un compte général ou d'attente
  et les propositions d'imputation ne l'acceptent pas, car le montant figurerait
  tel quel dans la devise comptable. Saisissez le montant converti à la main.

## Protection des données

Les données bancaires à caractère personnel (nom, IBAN, motif du paiement
de la contrepartie) sont stockées sous forme **chiffrée**. Le
rapprochement s'effectue exclusivement à partir de dérivés non chiffrés
(hash de l'IBAN, numéros de facture extraits, montants, dates). Chaque
action d'affectation est consignée de manière probante dans une chaîne
de hachage.

## Autorisations

- **Importer un fichier bancaire** et **confirmer/annuler des
  affectations :** rôle *Comptabilité* (ainsi que l'administration).
- **Gérer ses propres comptes bancaires :** administration uniquement.

## Référence de paiement RF

Lorsque la référence de paiement RF est activée dans les paramètres de
l'organisation, chaque facture porte une référence créancier RF
(ISO 11649) issue de son numéro — dans les informations de paiement et
dans le GiroCode sous forme de référence structurée. Si le client effectue
son virement avec cette référence, le rapprochement des paiements
reconnaît la facture grâce à elle, même écrite par groupes de quatre.

## Relevés provisoires et lien avec le relevé précédent

**CAMT.052** (relevé intrajournalier), **CAMT.054** (avis d’opération), **MT942** (relevé intermédiaire) ainsi que vos propres ordres de paiement **PAIN.001/PAIN.008** sont importés comme **provisoires**. Leurs opérations figurent dans le relevé à titre d’aperçu, mais ne sont ni rapprochées ni comptabilisées et ne comptent ni dans la trésorerie ni dans les indicateurs. À l’arrivée du relevé définitif (**CAMT.053** ou **MT940**) du même compte, les relevés provisoires jusqu’à sa date de fin sont considérés comme **remplacés** ; seul le relevé définitif est rapproché.

Chaque relevé définitif est en outre contrôlé par rapport à son **relevé précédent** du même compte : le solde d’ouverture doit correspondre au solde de clôture du précédent, et aucun jour ouvré ne doit manquer entre les deux. La liste l’indique sous **Lien avec le relevé précédent** (suit, lacune, ne correspond pas, premier relevé). Une lacune signifie généralement qu’un relevé n’a pas encore été importé ; une fois ajouté, le lien du relevé suivant est de nouveau contrôlé.

## Sens, reste d’un mouvement et avoirs

- **Sens :** Un encaissement solde des factures émises et des comptes client,
  un débit solde des factures fournisseurs et des notes de frais. workDiary
  refuse par un message une affectation dans le mauvais sens.
- **Les factures partielles, d’acompte et finales** figurent dans les
  propositions et sous **Rechercher une pièce** comme toute autre facture.
- **Rembourser un avoir :** Si vous remboursez à un client le solde d’un avoir
  (facture rectificative), affectez le débit à cet avoir. Les propositions et
  **Rechercher une pièce** présentent les avoirs émis tant qu’un montant reste
  à rembourser. Le remboursement peut se faire en plusieurs fois, au total
  jusqu’au montant de l’avoir au plus. Un encaissement ne peut pas être
  affecté à un avoir.
- **Reste d’un mouvement :** Les affectations d’un mouvement ne peuvent pas
  dépasser ensemble son montant. S’il subsiste un reste, le mouvement reste
  ouvert et affiche le montant non encore affecté. Affectez le reste à une
  autre pièce ou, avec la comptabilité locale, comptabilisez-le par
  **Comptabiliser le reste sur un compte général**, par exemple les frais d’un
  rejet. **Comptabiliser en compte d’attente** n’existe que pour un mouvement
  sans affectation.
- **Après une écriture d’attente :** Si vous affectez plus tard à une pièce un
  mouvement placé sur le compte d’attente, la comptabilité prend l’argent sur
  le compte d’attente et non une seconde fois sur la banque. Tant que
  l’écriture d’attente n’est pas validée, le paiement attend dans la boîte de
  saisie.
- **Rejets :** Lorsqu’un rejet a repris un paiement, son affectation reste
  comme justificatif et ne peut pas être annulée tant que la compensation du
  rejet existe.
- **Relevés qui se chevauchent :** Si un fichier contient des mouvements qu’un
  relevé définitif antérieur du même compte connaît déjà, ils ne sont pas
  créés de nouveau. Le relevé indique leur nombre ; les soldes valent pour
  tout le fichier. Un fichier qui ne contient que des mouvements connus est
  refusé. La comparaison se fait par compte selon le jour, le montant, le
  sens, la devise, la référence, le compte de la contrepartie et le libellé.
  Deux mouvements identiques dans un même fichier restent deux.
