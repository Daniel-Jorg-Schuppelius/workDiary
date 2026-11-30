---
title: "orgaMAX contabilità"
topic: admin.orgamax
version: 4
keywords:
    - API orgaMAX
    - integrazione contabile
    - software di contabilità
    - fatturazione
    - trasferire fatture
    - sincronizzare clienti
    - stato pagamento
    - dati anagrafici
    - sincronizzazione
audience:
    - admin
modules:
    - module.finance
related:
    - admin.integrations
    - admin.plugins
---

orgaMAX contabilità viene collegato come plugin per organizzazione
tramite l'OpenAPI ufficiale (non orgaMAX ERP). orgaMAX resta il sistema
guida per le capacità attivate.

Connessione:

1. **Avviare un intento di connessione** (modalità pilota privata con
   chiave/segreto API o estensione pubblicata con segreto operatore).
   WorkDiary genera un URL di callback con token di stato.
2. Registrare l'URL come URL dell'estensione in orgaMAX e aprirla — orgaMAX
   aggiunge l'`iid`. Un `iid` estraneo senza intento valido non viene mai
   associato.
3. **Confermare esplicitamente** l'account rilevato; il preflight degli
   scope blocca in caso di autorizzazioni mancanti invece di attivare
   parzialmente.

Titolarità dei dati per capacità (clienti, fornitori, articoli,
fatturazione, pagamenti, spese, documenti): guida un solo sistema; lo
standard sicuro è la revisione manuale. Le anagrafiche si abbinano tramite
la inbox di integrazione — nessun dato ombra.

Fatturazione: le consegne rilasciate (Finanze → Consegne, destinazione
orgaMAX) creano al massimo UN ordine orgaMAX (marcatore origine +
riconciliazione invece di ripetizioni cieche). Conversione in fattura,
blocco irreversibile, invio e registrazione pagamenti sono azioni separate,
con permessi propri e auditate. Numero, stato, pagamento e PDF provengono
visibilmente da orgaMAX. Se orgaMAX non risponde durante la conversione o la
registrazione di un pagamento, WorkDiary non reinvia alla cieca: la
ripetizione chiede prima — all'ordine la sua fattura, al pagamento tramite
l'importo residuo della fattura. Se non si può decidere, l'operazione si
ferma e compare come caso nella inbox di integrazione; la verifichi allora in
orgaMAX.

Un'operazione in sospeso si decide dal suo caso nella inbox di integrazione:
«Verifica di nuovo» interroga ancora orgaMAX e chiude il caso se l'operazione
vi è stata eseguita — non viene inviato nulla. Se orgaMAX non risponde mai in
modo chiaro, verifichi personalmente in orgaMAX e scelga «Segna come eseguita»
(con il numero di fattura per una conversione, con conferma esplicita per un
pagamento) oppure «Non eseguita – invia di nuovo». Un'operazione rifiutata da
orgaMAX si invia nuovamente dallo stesso punto con «Invia di nuovo». Ogni
decisione richiede il permesso della relativa azione di fatturazione ed è
registrata nell'audit.

Caso fiscale: l'API di orgaMAX non gestisce un tipo d'imposta, solo l'aliquota
per posizione. Consegne e fatture partono quindi solo come imponibili o come
piccola impresa (§ 19, 0 %). Inversione contabile, § 13b, cessione
intracomunitaria, esportazione e prestazioni non imponibili in Germania sono
bloccate prima dell'invio, con il motivo: le fatturi in WorkDiary o le
registri in orgaMAX.

Il polling è budgetato con checkpoint (orario, configurabile); «Sincronizza
ora» rispetta gli stessi limiti. La consegna spese/ricevute resta bloccata
fino alla conferma del pilot receipt.

Specchio dei documenti: se fatturazione o pagamenti sono attivi, la
sincronizzazione rispecchia le fatture orgaMAX con le relative posizioni e,
con la funzionalità spese, anche le spese come documenti in entrata. Compaiono
nel flusso dei documenti, nella scheda di cliente e fornitore, nel fatturato,
nelle partite aperte e nelle provvigioni e negli acquisti di abbonamenti e
licenze; i modelli ricorrenti compaiono nella riconciliazione di abbonamenti e
licenze (l'API orgaMAX non fornisce periodicità né prossima esecuzione). Con la
funzionalità articoli, gli articoli orgaMAX fanno parte del catalogo articoli.
I dati vengono solo letti — WorkDiary non riscrive le spese.

WorkDiary trasferisce i fornitori solo se la funzionalità fornitori è attiva ed
è impostato «WorkDiary guida»; orgaMAX assegna quindi il numero fornitore.
