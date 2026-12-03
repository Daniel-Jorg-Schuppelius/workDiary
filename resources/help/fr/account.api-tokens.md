---
title: "Jetons d'API"
topic: account.api-tokens
version: 2
keywords:
    - clé API
    - token API
    - jeton personnel
    - API REST
    - créer un jeton
    - révoquer un jeton
    - accès programmatique
    - clé secrète
    - bearer token
audience: []
related:
    - account.profile
    - account.two-factor
---

Les jetons d'API permettent à des programmes externes d'accéder à
l'interface de WorkDiary en votre nom, sans utiliser votre mot de passe.
À la création, attribuez un nom qui vous aidera à associer le jeton à un
usage ou à un appareil. La valeur du jeton ne s'affiche qu'une seule fois,
juste après la création : copiez-la immédiatement et conservez-la en lieu
sûr, car elle ne pourra plus être consultée. Un jeton est une clé d'accès
complète à votre compte : ne le partagez jamais et révoquez-le sans délai
en cas d'abus présumé ou s'il n'est plus utilisé.

**Interroger des périodes :** si vous filtrez une période via l'interface, les
jours comptent en temps universel (UTC), et non dans le fuseau horaire de votre
organisation. Cela concerne les ordres, les astreintes, les interventions
d'urgence, les commandes et les procès-verbaux. Un ordre à 00 h 30 à Berlin y
appartient à la veille. Interrogez donc un jour de plus et vérifiez l'heure. Les
simples dates, comme la date de facture, n'ont pas de fuseau horaire.
