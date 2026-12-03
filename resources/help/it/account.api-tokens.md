---
title: "Token API"
topic: account.api-tokens
version: 2
keywords:
    - chiave API
    - token di accesso
    - token personale
    - API REST
    - creare token
    - revocare token
    - accesso programmatico
    - bearer token
audience: []
related:
    - account.profile
    - account.two-factor
---

I token API permettono a programmi esterni di accedere all'interfaccia
di WorkDiary a suo nome senza usare la password. Alla creazione assegni
un nome per riconoscere lo scopo o il dispositivo. Il valore del token
viene mostrato una sola volta subito dopo la creazione: lo copi subito
e lo conservi in modo sicuro, perché non potrà più essere visualizzato.
Un token è una chiave di accesso completa al suo account: non
lo condivida mai e, in caso di sospetto abuso o se non serve più,
lo revochi immediatamente.

**Interrogare periodi:** se filtra per periodo tramite l'interfaccia, i giorni
contano in tempo universale (UTC), non nel fuso orario della sua organizzazione.
Questo riguarda incarichi, reperibilità, interventi di emergenza, ordini e verbali.
Un incarico alle 00:30 a Berlino appartiene lì al giorno precedente. Interroghi
quindi un giorno in più e verifichi l'ora. Le semplici date, come la data della
fattura, non hanno fuso orario.
