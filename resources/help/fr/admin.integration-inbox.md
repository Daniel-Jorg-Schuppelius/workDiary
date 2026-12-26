---
title: "Boîte de rapprochement"
topic: admin.integration-inbox
version: 8
keywords:
    - boîte des intégrations
    - conflits import
    - correspondance
    - associer des enregistrements
    - enregistrements non associés
    - conflit de champ
    - conflit de synchronisation
    - numéro inconnu
    - appareils inconnus
    - demande sur facture
    - contrôle d’authenticité
audience: []
related:
    - admin.integrations
    - admin.import
    - contacts.manage
    - finance.open-times
---

La boîte de rapprochement rassemble **les imports reçus qui n'ont pas pu être
rapprochés automatiquement** – issus des systèmes connectés, de l'import CSV
et de la réception d'e-mails. Rien n'est créé à l'aveugle : vous décidez pour
chaque entrée.

**Trois cas :**

- **Non rapproché** – aucun enregistrement existant ne correspond.
- **Ambigu** – plusieurs enregistrements sont possibles.
- **Conflit de champ** – l'enregistrement est connu, mais l'état local et
  l'état distant se contredisent. Les deux états sont affichés côte à côte.
  Pour les clients, l'adresse de livraison compte aussi ; la reprise de l'état
  distant n'écrit que les champs divergents, le reste de l'adresse et des
  coordonnées bancaires est conservé.

**Numéro déjà attribué :** un cas particulier de conflit de champ. Un
logiciel de comptabilité a attribué à un client ou fournisseur un numéro
qu'un autre enregistrement porte déjà dans WorkDiary. Le cas nomme le
détenteur. Modifiez-y le numéro, puis choisissez **Reprendre le distant** ;
la synchronisation suivante le reprend aussi d'elle-même.

**Rendez-vous supprimé dans la source :** un abonnement de calendrier signale
qu’un rendez-vous déjà comptabilisé manque dans le calendrier. Il n’existe
alors aucun état distant à reprendre. Ouvrez la saisie de temps, supprimez-la
(avec les mêmes droits que dans la liste des temps ; un temps facturé est
conservé) ou prenez connaissance de l’avis si le temps doit rester.

**Décider :** vous rattachez une entrée à un enregistrement existant, vous la
créez ou vous la rejetez. En cas de conflit de champ, vous choisissez de
conserver l'état local ou d'appliquer l'état distant. La décision reste
visible sur l'entrée (Rapproché, Créé, Conserver le local, Distant appliqué,
Rejeté) ; le filtre de statut permet de retrouver les entrées traitées.

**Groupes :** les entrées liées apparaissent en haut sous forme de groupe et
se décident en une seule fois :

- **Temps importés** d'un projet inconnu : choisir ou nommer le client,
  éventuellement le client final, et le projet, puis comptabiliser le groupe.
- **Appareils inconnus** de la télémaintenance : les lier à un appareil et
  comptabiliser.
- **Numéros de téléphone inconnus :** les attribuer à un client ;
  « Mémoriser durablement le numéro » vaut pour les appels futurs, un numéro
  partagé seulement pour cet appel.
- **Utilisateurs inconnus** d'un import de temps : les attribuer à un
  utilisateur.
- **Rendez-vous récurrents** issus d'agendas : tout créer comme rendez-vous.
- **Commandes** du catalogue B2B : comptabiliser comme commande.

« Afficher les entrées » déplie le contenu d'un groupe. Un groupe peut aussi
être ignoré en bloc.

**Filtres :** les onglets séparent par source ; le nombre indique les entrées
ouvertes. Vous filtrez en outre par statut, cas et entité. Les listes de
choix très longues sont limitées à 1000 entrées – le champ de recherche en
haut à droite restreint la sélection.

**Gérer les affectations :** WorkDiary mémorise une affectation effectuée ;
les imports ultérieurs du même enregistrement passent alors sans question.
Sous « Gérer les affectations », vous consultez et supprimez ces liens.

**E-mails :** Une entrée issue de la réception des e-mails peut être reprise
comme note de communication chez le client, comme ticket de service, dans
l'archivage de documents ou comme facture entrante. Si WorkDiary a reconnu
un numéro de facture ou de document sans affecter l'e-mail de lui-même
(plusieurs numéros, expéditeur inconnu), l'entrée affiche les candidats ;
**Enregistrer comme demande sur facture** reprend l'e-mail avec le numéro
saisi comme demande concernant la facture ou le document du logiciel de
comptabilité. **Enregistrer comme note sur la commande** rattache l'e-mail à
une commande ouverte, par exemple lorsqu'un client répond à la facture mais
vise la commande.

La page est ouverte aux personnes autorisées à gérer la facturation.

**Souveraineté des données :** Les cas marqués « Souveraineté des données » ont été créés par une intégration qui ne gère pas le domaine (voir la page « Souveraineté des données »). Le cas indique le système de référence ; rien n’a été écrit. **Reprendre une fois** écrit l’état retenu exactement une fois – par exemple le ticket, le rendez-vous ou le mouvement de stock –, **Écarter** l’abandonne et la même opération ne revient pas. Le filtre de type « Souveraineté des données » n’affiche que ces cas.

**Rouvert :** un cas « Souveraineté des données » repris se rouvre lorsque l’intégration veut écrire un nouvel état de la même opération ; un cas rejeté reste rejeté. Si la souveraineté autorise à nouveau l’écriture, la synchronisation suivante clôt elle-même les cas ouverts comme repris. Les anciens cas à vérifier « géré par un autre système » deviennent des cas « Souveraineté des données » à la synchronisation suivante.

**Transfert échoué :** WorkDiary n’a pas pu envoyer une opération au système connecté. Il n’y a pas d’état distant ici. **Renvoyer** fait une nouvelle tentative, **Rejeter** clôt le cas. S’il est certain que rien n’est arrivé (par exemple parce que l’adresse a été refusée avant l’envoi), le bouton envoie aussitôt ; sinon, nous vous demandons d’abord de vérifier dans l’autre système. Le filtre de type « Transfert échoué » n’affiche que ces cas ; ils n’apparaissent plus sous « Conflit de champ ».

**Authenticité :** chaque e-mail de la réception des e-mails porte une évaluation – « Authentique », « À vérifier » ou « Prudence » – avec ses motifs, par exemple une origine non confirmée, un domaine d’expéditeur qui ressemble à s’y méprendre à un domaine connu, une adresse de réponse différente, un lien dont le texte indique une autre adresse que sa cible ou des coordonnées bancaires que l’expéditeur n’avait pas encore indiquées. WorkDiary ne reprend pas de lui-même les e-mails évalués « Prudence » (ni ticket ni facture entrante) ; ils attendent ici votre décision. Exception : un avertissement qui ne concerne que les coordonnées bancaires. Une facture (transférée, par exemple) suit alors son chemin, et le blocage de paiement la retient dans le lot de paiement tant que son IBAN ne correspond pas. Les pièces jointes exécutables ou déguisées (comme « facture.pdf.exe » ou un nom contenant des caractères invisibles) sont bloquées, y compris comme fichier dans une archive ZIP : elles ne peuvent être ni téléchargées ni reprises tant qu’une personne disposant du droit « Débloquer des pièces jointes d’e-mail bloquées » ne les a pas débloquées ; le déblocage est journalisé et l’avertissement reste affiché. Vérifiez de nouvelles coordonnées bancaires à l’aide d’un numéro de téléphone de l’expéditeur que vous connaissez déjà, jamais à l’aide des indications de l’e-mail, puis enregistrez **Vérifiées par téléphone**. Sans cette mention, des coordonnées bancaires indiquées pour la première fois sont considérées comme connues après 30 jours, des coordonnées modifiées jamais. Une facture entrante dont l’IBAN contredit les indications antérieures de l’expéditeur ou d’une autre adresse du même fournisseur n’est reprise dans un ordre de paiement qu’une fois l’IBAN confirmé sur la facture. WorkDiary n’affiche que les quatre derniers caractères de l’IBAN. Sont considérés comme vos domaines ceux de vos boîtes de réception, de vos comptes de messagerie partagés et de l’adresse de contact pour les factures électroniques. Si votre organisation écrit aussi sous une seconde terminaison (par exemple « societe.com » à côté de « societe.de »), saisissez-la sur la page « Réception d'e-mails » sous **Domaines propres** (administrateurs de l’organisation uniquement) ; sinon, les e-mails venant de là sont considérés comme une imitation. La liste refuse les fournisseurs de messagerie gratuite et les domaines de vos clients ou fournisseurs. Pour les domaines saisis aussi, la vérification continue d’avertir lorsqu’un e-mail provient d’un serveur étranger ou indique des coordonnées bancaires.
