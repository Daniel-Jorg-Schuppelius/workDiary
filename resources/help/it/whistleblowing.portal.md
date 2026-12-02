---
title: "Configurare il portale di segnalazione"
topic: whistleblowing.portal
version: 2
keywords:
    - portale whistleblowing
    - attivare il portale
    - consentire segnalazioni anonime
    - segnalazioni riservate
    - link del portale
    - rigenerare il link
    - periodo di conservazione
    - testo introduttivo
    - impostare canale di segnalazione
    - lingua predefinita
audience:
    - admin
modules:
    - module.compliance
related:
    - whistleblowing.cases
    - whistleblowing.report
    - admin.security
    - privacy.overview
---

Qui configura il portale pubblico di segnalazione della sua organizzazione
(`/compliance/portal`); esiste esattamente un portale per organizzazione e
la gestione richiede il permesso **whistleblowing.settings.manage** più
l'autenticazione a due fattori del canale di segnalazione. Le impostazioni
comprendono **Attivo (`is_enabled`)**, l'ammissione di segnalazioni
**anonime** e **riservate**, il **testo introduttivo**, la **lingua
predefinita** e la **conservazione (mesi)** per la cancellazione controllata
dei casi chiusi. Il link pubblico contiene uno slug casuale non deducibile
dal nome dell'organizzazione; con **Ruota link** ne genera uno nuovo.
Attenzione: dopo la rotazione i link già distribuiti diventano subito non
validi — comunichi attivamente il nuovo link.

**Lingue**: la **lingua predefinita** determina in quale lingua appare il portale. In **Altre lingue** sceglie le lingue a cui la persona segnalante può passare; senza selezione non è previsto il cambio di lingua. La lingua scelta vale anche nella casella protetta.

**Canali di segnalazione esterni**: il portale ricorda sempre che, oltre all'ufficio interno, sono disponibili gli uffici di segnalazione esterni delle autorità. Inserisca quelli competenti per la Sua organizzazione con denominazione e indirizzo web; appaiono come elenco nel portale.

**Versione dell'informativa sulla privacy**: l'indicazione appare sotto il testo introduttivo, così da rendere riconoscibile la versione applicabile.

**Conservazione**: i mesi impostati qui valgono per ogni caso chiuso da ora in poi. I casi già chiusi mantengono il termine calcolato alla chiusura.
