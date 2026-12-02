---
title: "Reclami e garanzia"
topic: claims.overview
version: 6
keywords:
    - reclamo cliente
    - contestazione
    - garanzia legale
    - cortesia commerciale
    - reso
    - RMA
    - gestione resi
    - difetto prodotto
    - denuncia dei vizi
    - rivalsa sul fornitore
    - assistenza post-vendita
audience: []
modules:
    - module.claims
related:
    - documents.manage
---

Il modulo gestisce reclami, casi di garanzia, decisioni di cortesia
commerciale e resi come fascicoli tracciabili — dalla ricezione,
attraverso valutazione e decisione, fino alle conseguenze su
magazzino, assistenza e fatturazione.

**Fascicolo:** ogni reclamo riceve un proprio numero (REK-…),
scadenze, responsabili e collegamenti a commessa, progetto, asset,
articolo, numero di serie, fattura e fornitore. I moduli specialistici
restano l'elemento primario — il fascicolo collega, non sovrascrive
nulla.

**Collegare gli oggetti interessati:** nella finestra «Nuovo reclamo» e
tramite «Modifica» nel fascicolo si scelgono fattura, ordine, progetto,
ticket di assistenza, asset, verbale e fornitore, e con il modulo magazzino
anche articolo e ordine d’acquisto. Con un cliente selezionato, gli
elenchi mostrano solo i suoi oggetti. Un numero di serie noto a magazzino
viene collegato automaticamente al fascicolo. Su
fattura, ordine, asset e ticket di assistenza, «Apri reclamo» apre la finestra con oggetto e
cliente già compilati.

**Valutazione e decisione:** tipo di pretesa (garanzia del produttore,
garanzia legale o contrattuale, cortesia commerciale, danno da
trasporto, uso improprio, errore del fornitore) con motivazione
obbligatoria. Il quadro dei fatti (verifica dei numeri di serie,
scadenze, data della denuncia dei vizi secondo il § 377 HGB nel caso
B2B) viene congelato come snapshot. Le decisioni richiedono una
valutazione attiva e sono auditabili; una decisione automatica sulla
pretesa non esiste, per scelta deliberata.

**Resi (RMA):** i resi ricevono un numero RMA, l'entrata merci finisce
in quarantena (giacenza bloccata/di controllo), la verifica documenta
l'esito e il riscontro dei numeri di serie. La decisione di impiego
(reimmagazzinamento, riparazione, restituzione al fornitore,
rottamazione, smaltimento) registra in modo idempotente tramite il
giornale di magazzino.

**Riferimento di magazzino del reso:** annuncio ed entrata merci accolgono
variante di articolo, quantità, magazzino, numero di serie e lotto,
precompilati da articolo e numero di serie del fascicolo. Con variante,
magazzino e quantità, l’entrata merci registra la giacenza in quarantena;
la decisione di destinazione la trasferisce o la scarica. Senza variante o
senza modulo magazzino il reso viene solo documentato e il messaggio
indica «registrata senza movimento di giacenza». I resi dal portale
clienti portano con sé variante e numero di serie; il magazzino si
completa all’entrata merci.

**Riparazione e decisione successiva:** «Riparazione» non chiude il reso. Il suo stato è allora «In riparazione» e la merce resta in quarantena. Dopo prende esattamente un’altra decisione: reintegro a magazzino, ritorno al cliente, reso al fornitore, rottamazione o smaltimento. «Ritorno al cliente» scarica la merce da quarantena, giacenza e libro di valorizzazione e riporta il numero di serie a «Spedito»; è possibile anche senza riparazione, ad esempio per un reclamo respinto. Un numero di serie bloccato torna al cliente solo dopo lo sblocco. I resi che «Riparazione» ha chiuso in passato e la cui merce è ancora in quarantena vengono riaperti dal Suo amministratore con il comando `claims:returns:reopen-repairs` (lo guardi prima con `--dry-run`).

**Numero di serie all’entrata merci:** se il reso riporta un numero di serie, l’entrata merci ne verifica lo stato. Un numero di serie con stato «Rottamato» non entra come reso, e nemmeno uno per il quale è già registrata l’entrata merci di un altro reso non ancora deciso; il messaggio ne indica il numero RMA. Un numero di serie bloccato (ad esempio per un richiamo) resta bloccato dopo l’entrata merci e il reimmagazzinamento, finché Lei non lo sblocca nella gestione dei numeri di serie.

**Resi in quarantena — giacenza e valore:** un reso in «controllo qualità» o «bloccato» viene registrato fisicamente all’entrata merci e allo stesso tempo trattenuto nello stato di quarantena. La giacenza fisica aumenta della quantità resa, la quantità disponibile del resto della giacenza resta invariata. Il reso è valorizzato già all’entrata merci — al costo unitario della consegna originaria se il reso la conosce (dal portale clienti tramite la consegna scelta, anche senza numero di serie, altrimenti tramite il suo numero di serie), altrimenti alla media del magazzino (senza valorizzazione, al prezzo di acquisto). Il reimmagazzinamento si limita a liberare la quantità; rottamazione e reso al fornitore la scaricano dalla giacenza e dal registro di valorizzazione; una riparazione la lascia trattenuta. Lo stato «danneggiato» resta come prima accanto alla giacenza fisica e vi entra, valorizzato, solo con il reimmagazzinamento. Per i resi ricevuti prima di questa regola e ancora in quarantena, il Suo amministratore registra la giacenza fisica con il comando `inventory:returns:align-quarantine` (prima con `--dry-run`). La quantità trattenuta conta nella giacenza fisica del suo lotto (elenco lotti, inventario), ma fino alla decisione non viene proposta nella lista di prelievo né assegnata a un prelievo, nemmeno quando il lotto è scelto espressamente.

**Misure e ordine di follow-up:** rilavorazione, riparazione, sostituzione o
intervento si creano in «Misure» con scadenza e persona responsabile. Ogni
misura può indicare il proprio ordine di follow-up: un ordine del cliente della
pratica che Lei può aprire. L'intervento passa per la pianificazione e i giri
tramite questo ordine; la pratica lo collega, e Lei può modificarlo o
rimuoverlo insieme allo stato della misura.

**Conseguenze commerciali:** riduzione, nota di credito, storno,
correzione, fattura sostitutiva o rimborso vengono proposti, approvati
secondo il principio dei quattro occhi e solo allora eseguiti. I
documenti nascono nel modulo di fatturazione (nota di credito/storno
come bozza) con codice motivo strutturato — non esiste un tipo di
documento dedicato.

**Fattura della conseguenza:** nella finestra «Proponi conseguenza» si
sceglie la fattura, precompilata con quella del fascicolo. Se emette Lei
le fatture, ogni conseguenza con documento richiede questa fattura: lo
storno presuppone una fattura emessa e non pagata, la nota di credito una
fattura pagata. Se un sistema esterno gestisce le fatture, il documento di
rettifica nasce lì e Lei ne riporta poi il numero.

**Rivalsa sul fornitore:** pretesa propria verso il fornitore a monte
con riferimento a ordine/fattura in entrata, termine di risposta e
recupero dei costi.

La finestra «Crea rivalsa» accoglie fornitore, ordine d’acquisto, fattura
in entrata, articolo, numero di serie, condizioni di garanzia, importo
richiesto e un termine di risposta proprio in giorni. Senza indicazione
vale il termine standard; decorre dallo stato «presentato».

**Analisi:** il report qualità mostra quota, cause, articoli
interessati, fornitori, costi, tempi di lavorazione ed errori
ricorrenti; gli stati del report possono essere congelati come
evidenza.

**Portale clienti:** i clienti vedono lo stato dei propri casi e
possono trasmettere integrazioni — le valutazioni interne e gli
importi restano invisibili.

**Lotto nella pratica:** per gli articoli gestiti a lotti scegliete il lotto interessato nella finestra del reclamo. Senza articolo scelto, la pratica riprende l’articolo del lotto; il riconoscimento di schemi «stesso lotto» valuta il campo.

## Rifiutare una proposta

Chi approva le conseguenze commerciali può anche **rifiutare** una proposta. Si conclude senza documento e non può essere né approvata né eseguita; resta possibile una nuova proposta.
