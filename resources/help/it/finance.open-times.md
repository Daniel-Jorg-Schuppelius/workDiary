---
title: "Tempi aperti"
topic: finance.open-times
version: 5
keywords:
    - tempi non fatturati
    - ore non fatturate
    - ore fatturabili
    - controllo fatturazione
    - lavori in corso
    - preparare la fatturazione
    - ore per cliente
    - segnare come fatturato
audience: []
modules:
    - module.finance
related:
    - finance.transfers
    - roles.buchhaltung
    - glossary.core
---

La lista di lavoro **Tempi aperti** mostra tutte le registrazioni di
tempo dell'organizzazione **non ancora fatturate** — indipendentemente
da chi le ha registrate. È lo strumento di controllo della
contabilità affinché nessun tempo sfugga prima di un ciclo di
fatturazione.

Cosa conta come «aperto»? Una registrazione non ancora consumata da
alcun canale di fatturazione — né da una fattura locale, né dalla
chiusura del conto cliente, né da una trasmissione di fatturazione.

I clienti con un saldo corrente (condizioni speciali in modalità «conto
cliente» o «forfait») **non** compaiono nella lista: i loro tempi non
vengono fatturati ma liquidati tramite il blocco mensile della scheda
cliente — qui resterebbero in pianta stabile. Una nota sopra la lista
indica quante registrazioni sono nascoste in questo modo. I clienti in
modalità «fattura mensile» restano visibili, passano dalla fatturazione
normale.

Funzionalità:

1. **Indicatori** in alto: numero di registrazioni aperte, tempo
   aperto (formato orologio e decimale), ricavo netto previsto. Le
   tessere di avviso «Ritardatari» e «Più di 45 giorni» contano
   sempre sull'intero arretrato — indipendentemente dal periodo
   selezionato.
2. **Periodo**: l'elenco segue la selezione globale del periodo
   nell'intestazione della pagina. I parametri da/a nella barra
   degli indirizzi (segnalibri) la sostituiscono.
3. **Filtri**: cliente, progetto, collaboratore/trice e il
   selettore «fatturabile». Con «Solo non fatturabili» si possono
   verificare i tempi contrassegnati come non fatturabili
   volontariamente o per errore. I tempi dei **progetti interni**
   (senza cliente) sono considerati non fatturabili — non c’è nessuno
   a cui fatturarli — e compaiono quindi solo in questa vista, a meno
   che il progetto non sia impostato esplicitamente su «fatturabile».
4. **Totali per cliente & progetto** in un blocco espandibile sopra
   l'elenco dettagliato.
5. **Export CSV** con la durata in entrambi i formati (H:MM e
   decimale).
6. **Segna come fatturato**: per l'introduzione del sistema chiude
   tutti i tempi aperti fino a una data limite già fatturati al di
   fuori del sistema — a scelta per un solo cliente e, se desiderato,
   incluse le registrazioni non fatturabili. L'azione è riservata ad
   amministrazione e contabilità e non può essere annullata con un
   clic.
7. **Preparare il trasferimento**: apre la finestra del trasferimento
   di fatturazione con il cliente filtrato e il periodo dell'elenco. La
   stessa azione è disponibile per cliente nei totali. **Ai
   trasferimenti in sospeso** porta alla creazione multipla per più
   clienti.
8. I contrassegni **in bozza** e **in trasferimento** indicano che una
   registrazione è già in un trasferimento e portano lì. I trasferimenti
   confermati trattengono i loro tempi; non si possono trasferire una
   seconda volta.
9. **Trasferire la selezione**: selezioni singoli tempi. Per ogni
   cliente della selezione viene creata una bozza solo con quei tempi.
   Sono selezionabili i tempi fatturabili con cliente che nessun
   trasferimento confermato trattiene.

Un clic su una tessera di avviso filtra l’elenco su quelle voci e passa a «Tutto»; la barra dei filtri offre lo stesso valore.

La pagina è visibile ai ruoli con l'autorizzazione «visualizzare
tutte le registrazioni di tempo» (per impostazione predefinita
contabilità, direzione e amministrazione).
