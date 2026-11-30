---
title: "Gestione contratti"
topic: contracts.overview
version: 3
keywords:
    - contratti
    - preavviso di disdetta
    - durata del contratto
    - rinnovo del contratto
    - rinnovo tacito
    - contratto di manutenzione
    - contratto di locazione
    - contratto quadro
    - promemoria scadenze
    - indicizzazione
audience: []
modules:
    - module.contracts
related:
    - asset-finance.overview
    - documents.manage
---

Il modulo gestisce i contratti generali (affitto, manutenzione, software, contratti quadro) come fascicoli dedicati con durata, preavviso, logica di rinnovo e indicizzazione.

**Scadenze sotto controllo:** le date di disdetta e rinnovo generano promemoria tramite le regole di notifica (escalation a più livelli, canale calendario opzionale).

**Obblighi:** gli obblighi ricorrenti (pagamenti, verifiche, comunicazioni) sono tracciati per contratto e compaiono nel calendario (menu «Calendario»), insieme a fine del contratto, rinnovo e verifica dell’indice.

**Completare o terminare la serie:** «Completato» spunta un obbligo; per un obbligo ricorrente viene creata subito la scadenza successiva. Se un obbligo ricorrente non deve più valere, scelga **Termina la serie**: l’obbligo viene chiuso senza obbligo successivo e non compare più nel calendario.

**Modificare o eliminare un obbligo:** Con la matita di un obbligo aperto può modificare titolo, scadenza, preavviso, ricorrenza, responsabile e nota; il tipo resta invariato. Se modifica scadenza o preavviso dopo l’invio di un promemoria, workDiary invia un nuovo promemoria per la nuova data; i promemoria precedenti restano registrati e il rinvio compare nella cronologia del contratto. Un obbligo mancato torna aperto con una scadenza da oggi in poi (proroga). Può eliminare un obbligo aperto solo finché nulla ne dipende: nessun promemoria inviato, nessuna nota per il periodo successivo e nessun obbligo precedente adempiuto della stessa serie. Altrimenti chiuda l’obbligo senza adempierlo nello stesso dialogo. Le scadenze di abbonamento della rivendita sono gestite dall’abbonamento e non possono essere modificate qui.

**Vecchi obblighi «visita di consulenza ogni tre mesi»:** se la lista di lavoro segnala obblighi di questo tipo provenienti dal precedente modello di contratto di assistenza, l’avviso porta all’elenco dei contratti filtrato. **Chiudi i vecchi obblighi** chiude lì tutti gli obblighi interessati in una sola volta e senza obbligo successivo, anche nei contratti terminati; da allora la scadenza è calcolata dal set di regole assistenza domiciliare delle scadenze dei clienti.

**Collegamenti:** i contratti di leasing/finanziamento della gestione asset possono essere collegati a un contratto; i documenti si allegano al fascicolo.

**Nota sull’obbligo:** per ogni obbligo contrattuale (scadenza, dovere) può inserire una nota, ad esempio cosa fare o chi informare.
