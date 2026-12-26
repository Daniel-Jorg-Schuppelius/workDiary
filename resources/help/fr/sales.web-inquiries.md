---
title: "Demandes du site web"
topic: sales.web-inquiries
version: 1
keywords:
    - Demande web
    - Formulaire de demande
    - Formulaire de contact
    - Intégration
    - iframe
    - Accusé de réception
    - Refus
    - Mention de confidentialité
    - Questionnaire d’ouverture
    - Lien
audience: []
modules:
    - module.vertrieb
related:
    - sales.leads
    - sales.lead-intakes
    - admin.text-blocks
---

Avec un **formulaire de demande**, les prospects vous contactent depuis votre
site web ; chaque envoi devient un **lead** avec l’origine « Site web ». Aucun
service tiers (captcha, fournisseur de formulaires) n’est nécessaire.

## Créer un formulaire

**Paramètres → Règles et processus → Formulaires de demande du site web** (droit
« Gérer les formulaires de demande du site web »). Chaque formulaire demande
prénom, nom, entreprise, e-mail, téléphone, message et consentement ; vous
ajoutez vos propres champs avec l’éditeur de champs, sans champs fichier ni
signature.

- **Équipe cible :** tous les membres sont avertis des nouvelles demandes ; sans
  équipe, la personne qui a créé le formulaire. Le lead porte l’équipe.
- **Blocs de texte :** l’accusé de réception et le refus proviennent des blocs
  de texte des types « Demande web : accusé de réception » et « Demande web :
  refus » ; sans choix, le texte standard s’applique.
- **Mention de confidentialité :** sans elle, le formulaire ne peut pas être
  activé. Le texte figure au-dessus du consentement et est enregistré avec
  chaque demande.
- **Domaines autorisés pour l’intégration :** une adresse https par ligne. Seules
  ces pages peuvent intégrer le formulaire ; sans entrée, il ne peut être ouvert
  que directement.

La liste propose le **lien** et le **code d’intégration** (iframe) à copier.
L’adresse contient une longue clé aléatoire.

## Protection contre les robots

Le formulaire fonctionne sans cookies. Un champ invisible pour les humains, un
délai minimal de trois secondes entre l’ouverture et l’envoi (un horodatage
chiffré, valable une seule fois par affichage) et une limitation par adresse et
par formulaire tiennent les robots à l’écart. Les robots détectés voient la même
page de remerciement — aucun lead n’est créé.

## Réception

Le lead reprend nom, entreprise, e-mail, téléphone et message ; toutes les
données, y compris les champs du formulaire, restent figées comme **données à la
réception**. Si des clients ou des leads avec la même adresse existent déjà, le
lead l’indique. L’**accusé de réception** à l’expéditeur ne mentionne que le
formulaire et l’entreprise, jamais ses propres données, et part au plus deux fois
par jour et par adresse.

## Accepter ou refuser

Le lead propose **Accepter** et **Refuser** :

- **Accepter** ouvre le dossier d’ouverture (ou le crée) et passe le lead à
  « Qualifié ».
- **Refuser** ouvre l’e-mail issu du bloc de texte en aperçu ; vous vérifiez et
  modifiez le texte avant l’envoi. Le lead est ensuite écarté, l’e-mail figure
  dans les notes de communication et le délai d’effacement court : à son
  expiration, les données et la demande figée sont supprimées.

## Questionnaire d’ouverture par lien

Dans le dossier d’ouverture, **Créer un lien** génère un lien limité dans le
temps (14 jours par défaut, 60 au maximum), au besoin envoyé directement au lead
par e-mail. L’adresse s’affiche une fois pour être copiée ; seule son empreinte
est enregistrée. Un nouveau lien révoque l’ancien, **Révoquer** le bloque
immédiatement.

Le prospect ne voit que les **champs autorisés** des paquets de contrôle actifs,
aucun champ interne et aucune donnée d’autres leads. Chaque saisie est
enregistrée lorsqu’il quitte le champ. Les documents se téléversent en PDF, JPG
ou PNG (10 Mo au maximum par fichier) ; le prospect ne revoit pas les fichiers
téléversés. La **copie de la pièce d’identité** n’existe qu’avec le paquet
anti-blanchiment, et en interne seules les personnes disposant du droit sur les
données d’identité la voient. Les données sensibles déjà saisies ne sont pas
réaffichées.

**Terminer** clôt le lien ; la personne responsable reçoit une notification sans
contenu. L’examen et la décision restent internes. Les liens révoqués, expirés
ou terminés n’affichent qu’une page vide.

## Protection des données

Le droit d’accès selon l’art. 15 RGPD comprend les données à la réception et
celles du questionnaire d’ouverture ; l’anonymisation du lead efface les deux et
les liens.
