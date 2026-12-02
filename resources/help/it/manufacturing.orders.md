---
title: "Ordini di produzione"
topic: manufacturing.orders
version: 7
keywords:
    - ordine di lavorazione
    - distinta base
    - ricetta
    - fabbisogno materiali
    - MRP
    - dichiarazione di produzione
    - scarti
    - conto lavoro
    - documenti doganali
    - fattura proforma
    - fattura commerciale
    - documento di trasporto
    - DDT
    - etichetta di spedizione
    - stato spedizione
    - annullare spedizione
    - documenti collegati
    - catena dei documenti
    - numero bolla di consegna
audience: []
modules:
    - module.lager
related:
    - manufacturing.work-centers
    - procurement.orders
    - articles.master
    - inventory.stock
---

Gli ordini di produzione rappresentano la fabbricazione di un prodotto in
base alla sua distinta base o ricetta; sono selezionabili solo articoli
marcati come producibili e il fabbisogno di materiale è derivato da
quantità, variante e distinta. Con il rilascio viene salvato uno snapshot
della distinta, così le modifiche successive non toccano l'ordine in
corso. Il flusso segue una macchina a stati (bozza, rilasciato, in
lavorazione, in attesa, bloccato, completato, annullato): il materiale si
blocca con "Riservare", le conferme parziali registrano quantità
prodotte, buone, di scarto e di rilavorazione, e i prodotti finiti si
caricano a magazzino con "Consegnare" (variante e magazzino devono
essere impostati). Dalla pagina di dettaglio assegna l'ordine a un
centro di lavoro o lo affida in conto lavoro a un fornitore; la vista di
pianificazione mostra l'MRP multilivello e gli indicatori di qualità.
L'annullamento è irreversibile; creare, confermare e consegnare
richiedono il permesso **Registra movimenti di magazzino**.

**Consumo di materiale valorizzato:** il consumo di materiale registrato — tramite la prenotazione o, senza di essa, direttamente dal magazzino — esce secondo il metodo di valorizzazione dell’articolo: FIFO e FEFO consumano gli strati di valorizzazione, il costo medio ponderato riduce il suo libro. Il movimento di magazzino indica l’ordine come documento e il costo effettivo del materiale della riga è il costo di questo prelievo; confluisce nel calcolo a consuntivo. Il materiale da giacenza di terzi resta non valorizzato.

**Carico valorizzato del prodotto finito:** la quantità buona di una dichiarazione entra a magazzino al suo costo di produzione — consumo effettivo di materiale più tempo di lavoro alla tariffa interna, diviso per la quantità buona. Con dichiarazioni parziali, ogni dichiarazione registra l’aumento rispetto alla precedente, così che tutti i carichi insieme corrispondono al costo di produzione dell’ordine. Il tempo di lavoro registrato solo dopo l’ultima dichiarazione resta fuori dal valore di magazzino.

## Completare, mettere in attesa, bloccare

Un ordine in corso mostra nell’intestazione solo le azioni consentite dal
suo stato:

- **Completa**: chiude un ordine *in lavorazione*. È possibile solo dopo
  aver dichiarato una **quantità buona**; altrimenti compare un avviso. Il
  completamento registra la data di chiusura, congela l’**attestato di
  produzione** e libera le prenotazioni di materiale non consumate. In
  seguito l’ordine non è più modificabile e rientra nel **consuntivo**
  dell’articolo.
- **Metti in attesa**: sospende l’ordine, ad esempio finché arriva il
  materiale.
- **Blocca**: ferma l’ordine, ad esempio per un problema di qualità.
- **Riprendi**: riporta un ordine in attesa o bloccato *in lavorazione*.
  L’esecuzione della procedura avviata all’inizio prosegue.

Completare, mettere in attesa, bloccare e riprendere richiedono il permesso
**Registra movimenti di magazzino**.

## Spedizione sulla consegna

Con una connessione di spedizione attiva (veda «Connessioni di spedizione DHL,
UPS e FedEx») crea su una consegna con cliente, tramite **Spedisci**, un ordine
di spedizione con la relativa etichetta. La consegna mostra poi lo stato, per
esempio **Spedizione: Etichetta creata**, con corriere e numero di
tracciamento. Passando con il mouse sullo stato vede quando è stato verificato
l'ultima volta presso il corriere. Accanto allo stato si trovano:

- **Scarica etichetta**: scarica di nuovo l'etichetta di spedizione.
- **Verifica stato spedizione**: interroga subito il corriere sulla situazione
  attuale – non più disponibile per **Consegnato** o **Annullato**. WorkDiary
  verifica inoltre regolarmente da sé le spedizioni aperte.
- **Annulla spedizione**: solo nello stato **Bozza** o **Etichetta creata** e
  dopo una conferma. L'etichetta non è più valida. In seguito può creare un
  nuovo ordine di spedizione e i colli della consegna tornano modificabili.

Creare un ordine di spedizione, verificarne lo stato e annullare la spedizione
richiedono il permesso **Registra movimenti di magazzino**.

## Documenti doganali per spedizioni fuori dall’UE

Per ogni consegna con destinatario, «Documenti doganali» crea una fattura
commerciale (in caso di vendita) o una fattura proforma (regalo, campione,
merce resa, riparazione e altri motivi) in PDF. La finestra indica se la
destinazione è fuori dall’UE e salva il motivo scelto sulla consegna. Il
documento riporta descrizione della merce, codice doganale, paese d’origine,
quantità, peso netto e valore; peso lordo e numero di colli derivano dai colli
registrati. Gestisca codice doganale, paese d’origine e peso netto
sull’articolo e il numero EORI del mittente nelle impostazioni
dell’organizzazione. Se manca un dato, la finestra lo indica e non crea alcun
documento. I documenti doganali non sostituiscono una dichiarazione di
esportazione elettronica.

La pagina **Documenti di trasporto** elenca tutte le consegne del periodo scelto
— con PDF del documento, invio per e-mail, documenti doganali e stato della
spedizione, senza passare da ogni ordine di produzione. Il filtro «Non spedite»
mostra ciò che attende ancora un'etichetta.

Ogni consegna crea una bolla di consegna come documento proprio con un
numero della serie «Documento di trasporto» (**Serie numeriche**). Se un
programma di contabilità assegna il numero e rifiuta la trasmissione, il
movimento di magazzino resta e la bolla rimane una bozza; **Consegna** sulla
sua pagina riprova. Le bolle precedenti a questa modifica mantengono il loro
numero `LS-…`.

## Documenti collegati

In fondo alla pagina, **Documenti collegati** elenca tutti i documenti legati
a questo: l'offerta e le sue versioni, fatture, acconti e fattura finale, note
di credito e storni, documenti di trasporto, ordini di produzione e
trasmissioni. Se un programma di contabilità ha ripreso un documento, il suo
corrispondente compare lì con il numero del programma. Compaiono anche i
collegamenti segnalati dal programma stesso, per esempio un acconto creato in
Lexoffice. La colonna **Relazione** indica che cosa è il documento rispetto a
questo; «tramite …» nomina il documento attraverso cui esiste il
collegamento.

## Consegna senza cliente e annullamento

Una consegna senza cliente non richiede fatturazione; il suo stato di fatturazione mostra **Non richiesto**. Un ordine annullato chiude i fabbisogni di materiale mancante aperti, che non confluiscono più nelle proposte d'ordine.

**Prenotare di nuovo e consumare di più:** «Prenota materiale» crea un’ulteriore prenotazione per una quantità teorica ancora aperta non appena c’è giacenza. Il consumo di una riga di materiale attinge a tutte le prenotazioni aperte dell’ordine, la più vecchia per prima. Se consuma più di quanto prenotato, il resto esce dalla giacenza libera; se non basta, non viene registrato nulla. Chiusura e annullamento liberano tutte le prenotazioni aperte dell’ordine. Le prenotazioni lasciate da chiusure o annullamenti precedenti vengono liberate dal Suo amministratore con il comando `manufacturing:reservations:release-stale` (prima con `--dry-run`).

**Numeri di serie alla consegna:** «Consegna» apre una finestra con i numeri di serie «In magazzino» di questa variante nel magazzino dell’ordine. Può selezionare i numeri, digitarli o scansionarli. Se l’articolo richiede numeri di serie, ne scelga esattamente quanti indica la quantità, e la quantità è un numero intero; altrimenti la scelta è facoltativa. I numeri scelti valgono poi come consegnati al cliente: colli, reso nel portale clienti, controllo garanzia e richiamo li conoscono. Se i numeri registrati sono meno della merce in magazzino, registri quelli mancanti nella stessa finestra con «Registra numeri di serie». I dispositivi consegnati prima di questa regola sono ancora «In magazzino»; la finestra avvisa se i numeri sono più dei pezzi. In tal caso confronti il numero sul dispositivo.

**Numeri di serie montati:** Se un materiale richiede numeri di serie, la registrazione del consumo apre una finestra con la stessa scelta. I numeri scelti passano a «Montato» e compaiono nel materiale dell’ordine. La scelta è facoltativa, così la produzione continua; se mancano numeri, il messaggio indica quanti.
