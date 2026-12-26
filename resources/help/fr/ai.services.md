---
title: "Services d'IA"
topic: ai.services
version: 7
keywords:
    - masquage
    - contrat de sous-traitance
    - validation de protection des données
    - IA
    - intelligence artificielle
    - assistant IA
    - modèle de langage
    - LLM
    - Ollama
    - suggestions de texte
    - traduire les positions
    - reformuler
    - glossaire
    - activer les fonctions IA
    - instructions
    - résumé
audience: []
modules:
    - module.ai
related:
    - invoices.manage
    - quotes.overview
---

L'assistance IA est optionnelle et désactivée par défaut. Sous
**Administration → Services d'IA**, vous connectez des fournisseurs
(cloud ou local, p. ex. Ollama), activez des capacités individuelles et
définissez par capacité quelles connexions sont autorisées et laquelle est
celle par défaut.

**Qui peut utiliser l'IA :** Les suggestions, traductions et actions groupées
ne sont disponibles que pour les personnes disposant du droit « Demander des
suggestions d'IA ». Il fait partie de tous les rôles standard des
collaborateurs — de la direction, la comptabilité et les ressources humaines
au service interne, au service externe et au centre d'appels —, mais pas du
portail client ni du rôle de support en lecture seule. Pour vos propres
rôles, vous l'attribuez sous **Rôles & droits**. Seules les personnes
disposant de « Gérer les connexions aux fournisseurs d'IA et le routage des
capacités » gèrent les connexions, les autorisations et le
budget.

**Confidentialité :** L'aperçu du flux de données montre par capacité
quelles classes de données vont vers quel fournisseur. Les connexions
cloud sont bloquées en sensibilité élevée et dans le profil de soins
ambulatoires ; les offres utilisant les entrées pour l'entraînement ne
peuvent pas être connectées. Les clés API sont stockées chiffrées et
jamais affichées.

**Remplacer une clé :** Si une clé API expire ou est compromise, ouvrez
« Modifier la connexion » et saisissez-la sous « Nouvelle clé API ».
Laissé vide, le champ conserve la clé actuelle. La nouvelle clé est
vérifiée immédiatement ; la connexion est conservée et son affectation par
défaut par capacité n’est pas perdue.

**Mémoire IA :** Termes de glossaire, règles de style et paires
d'exemples par organisation, client ou capacité améliorent les
suggestions — sans entraîner de modèles tiers. L'apprentissage n'a lieu
qu'après votre confirmation (dialogue « Mémoriser ? »).

**Textes de position :** Dans les brouillons de factures et de devis,
l'IA crée des suggestions de texte par position (traductions incluses).
Rien n'est appliqué avant le clic — quantités, prix et taxes restent
intacts.

**Actions groupées :** Sur une facture en brouillon, « Tout traduire » traduit
chaque ligne, et dans un procès-verbal « Affiner tous les points » reformule
chaque point avec texte. Les deux s’exécutent en arrière-plan. Chaque ligne
et chaque point reçoit sa propre proposition, que vous acceptez ou rejetez
individuellement ; rien n’est appliqué automatiquement.

**Choisir la connexion :** si votre organisation autorise « les utilisateurs
peuvent choisir » pour un service et que plusieurs connexions sont permises,
la proposition affiche une sélection. « Régénérer » crée la proposition avec
la connexion choisie ; la proposition ouverte précédente est remplacée. Le
choix figure dans le journal d’audit.

**Choix de la connexion :** si l’organisation autorise « Les utilisateurs peuvent choisir » pour un service, une suggestion peut aussi être régénérée avec une autre connexion autorisée au transfert (textes de lignes), dans la recherche d’activités et pour « Expliquer prévu/réel ».

**Budget mensuel :** Sur la page **Consommation IA**, « Budget mensuel » fixe
par famille un plafond par mois civil – en jetons pour les modèles de langage,
en caractères pour les traductions. Une fois atteint, workDiary refuse avec un
message les autres appels de cette famille jusqu’à la fin du mois ; les tuiles
affichent l’utilisation. Vide, la valeur par défaut de l’exploitant s’applique ;
sans valeur par défaut, la consommation est illimitée.

**Masquage :** Avant chaque connexion cloud, workDiary remplace les IBAN,
numéros de TVA, numéros fiscaux, numéros d’identification fiscale, adresses
e-mail et numéros de téléphone par des marqueurs comme `[IBAN-1]` ou
`[EMAIL-2]`. Au sein d’une même requête, une même valeur reçoit toujours le
même marqueur. Dans les brouillons, résumés, traductions et valeurs de champ
reconnues, workDiary réinsère les valeurs avant l’affichage ; le fournisseur ne
les voit jamais. Seules les valeurs qui passent le contrôle sont reconnues
(clé de contrôle des IBAN, numéros de TVA et identifiants fiscaux) – les
montants et les dates restent intacts. Les noms de clients de votre propre
fichier sont toujours masqués, comme auparavant. Les connexions locales voient
les valeurs en clair tant que « Masquer aussi devant les connexions locales »
est désactivé sous **Protection des données**. Le journal d’audit compte les
valeurs masquées par type, sans les nommer.

**Validation de protection des données :** Pour chaque connexion, « Validation
de protection des données » consigne qu’un contrat de sous-traitance existe
(pour les services cloud, avec le document), que le traitement a lieu dans
l’UE et que le fournisseur n’entraîne pas de modèles avec vos données – avec
la date et la personne qui a vérifié. Pour une connexion locale, le contrat
n’est nécessaire que si un prestataire exploite le modèle. La validation vaut
autant de mois que réglé sous **Protection des données** (12 par défaut) ;
30 jours avant l’expiration, la file de travail vous le rappelle. Validation et
révocation figurent dans le journal d’audit. Les validations sont accordées par
les personnes disposant du droit « Accorder et révoquer la validation de
protection des données des connexions d’IA ».

**Uniquement des connexions validées :** Si cet interrupteur sous **Protection
des données** est activé, aucune fonction d’IA n’utilise une connexion sans
validation en cours ; le test préalable et le message d’erreur en indiquent la
raison. Les nouvelles organisations démarrent avec l’interrupteur activé. Dans
les organisations qui existaient avant cette version, il reste désactivé
jusqu’à ce qu’un administrateur l’active – d’ici là, les validations en
attente apparaissent comme tâches dans la file de travail.

**Aiguillage selon le contenu :** Sous **Protection des données**, vous fixez
un niveau pour chaque type de constat (nom de client, IBAN, n° de TVA, numéro
fiscal, identifiant fiscal, adresse e-mail, téléphone, document d’un client).
Si une demande contient une telle valeur, elle passe à ce niveau : workDiary
n’utilise alors que des connexions disposant d’une validation de protection des
données valide et, pour « élevé », uniquement des connexions locales. Aucun
repli au-delà de cette limite – si aucune connexion adaptée n’existe, la demande
s’arrête avec un message. Le journal d’audit indique le fournisseur, le niveau
et les types de constat, jamais les valeurs. Le masquage reste inchangé. Le
niveau par défaut est « moyen » pour tous les types de constat. Dans les
organisations qui existaient avant cette version et dont l’obligation de
validation est désactivée, l’aiguillage reste d’abord neutre jusqu’à ce qu’un
administrateur fixe des niveaux sous **Protection des données**.

**Brouillon de réponse avec l’état du dossier :** Dans la réponse à un
e-mail du client de messagerie, à une note de communication, à un ticket ou à
une question du portail client, « Proposer un brouillon » suggère un texte.
L’IA reçoit le message et l’état du dossier : statut et échéance de la mission,
pièces encore manquantes, échéances du client, dernières notes et blocs de
texte de l’organisation pour les e-mails – chaque fois uniquement ce que vous
pouvez voir vous-même, jamais les notes confidentielles ou privées. Les noms
des clients sont masqués ; workDiary insère la formule d’appel avec le nom de
l’interlocuteur seulement ensuite. La capacité « Communication : brouillon de
réponse avec l’état du dossier » passe par l’aiguillage selon le contenu ; sans
connexion adaptée, un avis s’affiche à la place d’un brouillon. Le brouillon
porte la marque « Brouillon IA » jusqu’à ce que vous le modifiiez et n’est
envoyé que lorsque vous cliquez vous-même sur Envoyer.

**Instructions :** Sous **Services d'IA → Instructions**, vous créez vos
propres instructions pour les brouillons de réponse, les résumés et les
traductions, par exemple « Court, échéances d’abord ». Une instruction
remplace le style et la longueur de l’instruction intégrée ; les règles fixes
sur le contenu, les espaces réservés, la formule d’appel et la protection des
données continuent toujours de s’appliquer. Chaque modification est créée
comme brouillon. Seule une version validée est utilisée, et seule une autre
personne disposant du droit « Valider les instructions d’IA » peut la valider
– jamais celle qui a rédigé ou modifié la version. Les brouillons en attente
apparaissent dans la file de travail de ces personnes. Pour chaque fonction,
une instruction validée est celle par défaut ; s’il y en a plusieurs, vous
choisissez près du bouton laquelle s’applique. Sans instruction validée,
l’instruction intégrée s’applique. Le résultat et le journal d’audit
indiquent quelle version l’a déterminé. Les services de traduction comme
DeepL ne connaissent pas d’instructions ; la version ne s’y applique pas et
n’est pas indiquée.

**Résumé d’un document :** Sur la page d’un document, « Créer un résumé »
résume la version actuelle. Le résumé est enregistré avec le document et
visible par toute personne autorisée à voir le document. Si une nouvelle
version est ajoutée ou si l’instruction change, le résumé reste affiché avec
un avertissement jusqu’à ce que quelqu’un le recrée. Les documents
confidentiels et les dossiers du personnel ne sont jamais transmis à l’IA. Les
documents d’un client passent par l’aiguillage selon le contenu (type de
constat « Document d’un client »).

**Résumé de « Nouveau depuis votre dernière visite » :** Sur les clients et
les missions, « Résumé » dans l’encadré « Nouveau depuis votre dernière
visite » résume les nouveautés depuis le point de référence choisi –
uniquement à partir de ce que vous pouvez voir vous-même. Rien n’est
enregistré, hormis l’entrée dans le journal d’audit.
