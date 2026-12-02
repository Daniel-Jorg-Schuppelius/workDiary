---
title: "Giacenze e scansione"
topic: inventory.stock
version: 11
keywords:
    - magazzino
    - carico merce
    - scarico magazzino
    - trasferimento di magazzino
    - prenotazione
    - punto di riordino
    - scorta minima
    - bloccare lotto
    - gestione lotti
    - FEFO
    - scansionare codice a barre
    - valore di magazzino
    - costo di carico
audience: []
modules:
    - module.lager
related:
    - warehouses.manage
    - inventory.counts
    - inventory.labels
    - articles.master
---

La panoramica delle giacenze mostra per magazzino le quantità disponibili,
fisiche e riservate delle varianti, il prezzo medio mobile, il valore di
magazzino e la scorta minima di riordino. Con il permesso di registrazione
inserisce movimenti manuali (entrata, prelievo, riserva, rilascio) e imposta
scorte minime per variante e magazzino; i prelievi in negativo sono possibili
solo se li consente espressamente. I lotti si gestiscono nell'apposito elenco
(divisione e unione), mentre la vista di scansione risolve un codice (numero
di serie, lotto, GTIN o SKU) e registra direttamente un'azione. Tutti i
movimenti finiscono nel giornale progressivo e non sono reversibili: le
correzioni avvengono tramite scritture di segno opposto.

Un lotto può essere **bloccato** e di nuovo **sbloccato** nell’elenco dei
lotti — sempre con una motivazione; entrambe le azioni restano nel registro
di audit. La giacenza di un lotto bloccato resta in magazzino, ma la lista di
prelievo non lo propone più; divisione e unione sono possibili solo dopo lo
sblocco. Con l’unione, la giacenza del lotto di origine passa al lotto di
destinazione tramite scritture di segno opposto (trasferimento
uscita/entrata); il lotto unito è poi chiuso e non accetta più entrate.

**Prelievo per lotto.** Se il magazzino contiene giacenze a lotti, il
modulo di registrazione offre il campo «Lotto (prelievo)»: se lo lascia
vuoto, il prelievo segue FEFO (prima la scadenza più vicina, come nella
lista di prelievo); altrimenti viene prelevato esattamente il lotto scelto.
Per entrata, riserva e rilascio il campo non ha effetto. Gli articoli a
lotti si possono prelevare così finché i loro lotti coprono la quantità —
per essi non si preleva giacenza senza lotto; l’entrata passa sempre dal
ricevimento merci. Un trasferimento tramite scansione porta i lotti nel
magazzino di destinazione; un codice lotto scansionato registra esattamente
quel lotto.

**Blocco nella giacenza.** Bloccare un lotto registra la sua giacenza nello
stato «bloccato»: resta in magazzino, ma non conta più come disponibile e
compare nella panoramica delle giacenze nella colonna «Bloccato». Un lotto
bloccato non accetta ricevimenti; resi e ricollocazioni in esso restano
bloccati. Lo sblocco storna la giacenza bloccata. Anche la divisione di un
lotto è una registrazione: la quantità divisa passa al nuovo lotto nel
giornale dei movimenti.

**Ripulire la giacenza storica.** Fino a ottobre 2026 i prelievi non
portavano il lotto; la giacenza di un lotto può quindi superare quanto ne
resta davvero. Il Suo amministratore lo verifica con il comando
`inventory:lots:repair`: senza opzioni è una simulazione con una tabella per
lotto (saldo contabile, residuo degli strati di valutazione, differenza);
con `--apply` trasferisce la differenza a «senza lotto» con valutazione FIFO
o FEFO, e la giacenza totale resta invariata. Non controlla i lotti con il prezzo medio mobile —
lì la valutazione non tiene strati per lotto; i lotti bloccati vengono
trasferiti solo dopo lo sblocco.

**Allineare il registro di valorizzazione.** Fino a novembre 2026 alcune entrate arrivavano in magazzino senza valore (entrata manuale, eccedenza inventariale, entrata in lotto con prezzo medio mobile); il registro di valorizzazione può quindi essere inferiore alla giacenza. Il Suo amministratore lo verifica con il comando `inventory:valuation-check`: una tabella per variante e magazzino con giacenza propria, quantità nel registro di valorizzazione e differenza, senza valori. Con `--align` aggiunge la quantità mancante senza movimento di magazzino — al prezzo d’acquisto della variante, altrimenti alla media del magazzino. Questo valore è stimato; l’audit del magazzino registra quantità e costo unitario. Con FIFO e FEFO la quantità aggiunta esce per prima, come la più vecchia. Il comando segnala inoltre un registro di valorizzazione superiore alla giacenza, una media pari o inferiore a zero con giacenza positiva e un registro in una valuta diversa da quella predefinita dell’organizzazione. Con `--repair` (da consultare prima con `--dry-run`) abbassa alla giacenza un registro che la supera — con FIFO e FEFO i residui di strato in eccesso escono nell’ordine del metodo — e ricava dal giornale di magazzino una media pari o inferiore a zero, se il giornale dà la stessa quantità del registro. Entrambe le operazioni restano nell’audit del magazzino; nulla viene eliminato. Ciò che non si può ricavare in modo univoco viene soltanto segnalato. Con FIFO e FEFO, `--repair` riduce gli strati del lotto a cui manca la quantità, se giacenza del lotto e residuo degli strati lo indicano in modo univoco; altrimenti gli strati escono nell’ordine del metodo e il risultato lo segnala. L’esecuzione di prova mostra lo stesso esito.

## Unità, giornale di magazzino e impostazioni

**Registrare in un’unità dell’articolo.** Se un articolo ha altre unità con fattore di conversione (per esempio 1 rotolo = 100 m), il modulo dei movimenti e la vista di scansione offrono la scelta **Unità** accanto alla quantità. La registrazione avviene sempre nell’unità base; la quantità inserita e la sua unità restano sul movimento. L’arrotondamento è commerciale a quattro decimali. Una quantità che equivale a zero nell’unità base e un’unità non definita per l’articolo vengono rifiutate.

**Giornale di magazzino.** La scheda **Giornale di magazzino** elenca tutti i movimenti con data e ora, magazzino, tipo di movimento, quantità in unità base e la colonna **Registrato come** (quantità e unità inserite). Ricerca, magazzino e periodo in alto restringono l’elenco.

**Scadenza.** Se un articolo ha la proprietà «scadenza obbligatoria», il magazzino accetta la sua entrata solo tramite il ricevimento merci di un ordine, con lotto e data di scadenza. Le entrate manuali e da scansione vengono rifiutate. Un lotto già noto porta con sé la propria data. La notifica di scadenza elenca i lotti con giacenza nel giornale di magazzino la cui data cade nel preavviso, qualunque sia il metodo di valutazione; i lotti esauriti non vengono segnalati.

**Impostazioni di magazzino.** Con il diritto di configurazione del magazzino Lei apre le **impostazioni di magazzino** nella panoramica delle giacenze. Lì sceglie il **metodo di valutazione** dell’organizzazione (media mobile, FIFO o FEFO) e il **momento della prenotazione** in produzione (al rilascio o all’avvio). Passando a FIFO o FEFO, la giacenza esistente riceve uno strato iniziale al prezzo medio precedente. Il ritorno alla media mobile è possibile solo quando non resta giacenza negli strati, perché la media non è stata aggiornata in questo periodo.

## Diritti, prenotazioni e numeri articolo

**Diritti separati.** Registrare movimenti, contare l’inventario, approvare le differenze inventariali, modificare le prenotazioni e compensare le registrazioni esterne sono diritti distinti. Chi poteva registrare mantiene conteggio, prenotazione e compensazione; il Suo amministratore può separare i diritti per ruolo.

**Modificare una prenotazione.** Con il diritto sulle prenotazioni, l’icona della matita di una prenotazione attiva apre una finestra con la quantità prenotata, prelevata e aperta. Lì Lei imposta la priorità (un numero più basso significa priorità più alta) e rilascia una quantità parziale, ad esempio per assegnarla a un altro ordine.

**Approvazione a quattro occhi.** Nelle impostazioni di magazzino è possibile attivare l’approvazione a quattro occhi per le differenze inventariali, con una soglia per il valore di giacenza della differenza per riga. A partire dalla soglia non approva chi ha contato. Soglia e approvatore risultano nel registro di audit.

**SKU e GTIN.** Le impostazioni di magazzino mostrano chi gestisce numero articolo, SKU delle varianti e GTIN. La scelta avviene nella pagina «Numerazioni», numerazione «Articolo». Se un gestionale di magazzino gestisce i numeri, i campi sono bloccati nell’anagrafica articoli e arrivano con la sincronizzazione.

**Giacenza negativa a quattro occhi:** se l’organizzazione richiede nelle impostazioni di magazzino un’approvazione a quattro occhi per i prelievi in giacenza negativa, un prelievo con «Consenti giacenza negativa» diventa una richiesta nella casella delle approvazioni. Viene registrato solo quando un’altra persona con il diritto «Autorizzare giacenze negative» acconsente; richiedente e approvatore compaiono nel protocollo di audit.

**Giacenza per tipo di proprietà:** prelievi e prenotazioni verificano la giacenza del tipo di proprietà scelto. La merce del cliente, la giacenza in conto deposito, del fornitore o di progetto nello stesso magazzino non copre un prelievo dalla giacenza propria, e viceversa. Dopo un prelievo in giacenza negativa, l’entrata successiva compensa prima lo scoperto; in seguito viene valutata solo la quantità che resta effettivamente in magazzino, al prezzo di costo di tale entrata. Se un’entrata compensa un ammanco, il giornale di magazzino mostra al suo movimento la differenza di valutazione: quantità compensata × (prezzo di costo dell’entrata − costo dei prelievi precedenti); non viene registrata in contabilità. Il registro di valutazione di un magazzino tiene una sola valuta per articolo: finché il registro contiene giacenza la mantiene; un registro vuoto usa la valuta predefinita dell’organizzazione. Un’entrata in un’altra valuta viene convertita al cambio mensile del giorno di registrazione.

**Proprietario del materiale del cliente:** nel modulo di registrazione sceglie il cliente come proprietario del materiale del cliente. Prelievi e prenotazioni con proprietario verificano solo la sua merce — quella di un altro cliente non li copre — e con un proprietario non è possibile un prelievo in giacenza negativa. Senza proprietario, il materiale dei clienti in magazzino conta nel suo insieme, come finora. Il giornale di magazzino indica il proprietario al movimento.

**Giacenza di terzi nella panoramica:** sotto ogni variante la panoramica delle giacenze mostra la giacenza di terzi in righe proprie «di cui …», per tipo di proprietà e, per il materiale del cliente, per proprietario, con quantità disponibile, fisica e prenotata. Le quantità sono comprese nei valori della variante; la giacenza di terzi non è valorizzata. Una giacenza azzerata non compare.

**Consumo di materiale sul foglio ore:** il materiale collegato a un articolo gestito a magazzino registra, quando viene inserito sul foglio ore o in «Oggi», il prelievo dal magazzino contrassegnato come «Predefinito» (se ce ne sono più, il primo per nome). Il movimento compare nel giornale di magazzino con la quantità e l’unità inserite; una modifica registra la differenza, l’eliminazione lo riporta in giacenza. Valgono le regole di questa pagina: giacenza negativa solo con il permesso ed eventualmente quattro occhi, lotti per data di scadenza, numeri di serie solo tramite il magazzino. Il materiale che finora prelevava anche qui, d’ora in poi lo registri solo sul foglio ore, altrimenti il prelievo conta due volte.

**Variante del consumo di materiale:** se l’articolo ha più varianti attive, il consumo registra la variante scelta sul foglio ore, senza scelta la variante predefinita. Un cambio di variante riporta in giacenza la precedente e preleva la nuova.

**Valorizzazione dei prelievi:** i prelievi dalla giacenza propria — nel modulo di registrazione, tramite scansione, dopo un’approvazione a quattro occhi, nel consumo di materiale della produzione e all’evasione di una prenotazione — sono valorizzati secondo il metodo dell’articolo, come consegne e consumo di materiale: FIFO e FEFO consumano gli strati di valorizzazione, il costo medio ponderato riduce il libro delle medie al prezzo medio attuale. I prelievi da giacenza di terzi (cliente, conto deposito, fornitore, progetto) restano non valorizzati. Anche il prelievo di magazzino nella scheda cliente registra secondo il metodo dell’articolo; eliminare l’assegnazione lo riporta in giacenza come nuovo strato al costo unitario del prelievo con FIFO e FEFO, e nel libro delle medie con il costo medio ponderato.

**Valorizzazione delle entrate:** un’entrata nella giacenza propria — nel modulo di registrazione e tramite scansione — è valorizzata come il ricevimento merci di un ordine d’acquisto. Nel campo **Costo di carico per unità** indichi il prezzo per unità inserita (ad esempio per cartone), con virgola o punto; viene registrato per unità base. Se vuoto vale il prezzo d’acquisto della variante (in mancanza quello dell’articolo), senza prezzo d’acquisto la media attuale del magazzino e senza alcuna valorizzazione zero. Il prezzo è nella valuta in cui la valorizzazione tiene l’articolo nel magazzino, altrimenti in quella dell’organizzazione; un prezzo d’acquisto in un’altra valuta viene convertito al cambio mensile del giorno di registrazione. Se il cambio manca, l’entrata viene rifiutata: inserisca il cambio nella contabilità in «Regole di registrazione» → «Tassi di cambio» oppure indichi il prezzo di costo. Il giornale di magazzino mostra il valore di ogni movimento e, per le entrate convertite, il prezzo nella valuta del documento e il cambio. Con FIFO e FEFO l’entrata crea uno strato di valorizzazione; con il costo medio ponderato ricalcola la media. Le entrate nella giacenza di terzi restano non valorizzate. Anche il ricevimento merci di un ordine in un lotto segue il metodo: con il prezzo medio mobile entra nel registro della media, con FIFO e FEFO diventa uno strato con lotto e data di scadenza.

**Valuta e cambio all’entrata:** se il costo di carico è espresso in una valuta diversa da quella del registro di valutazione, scelga nel modulo di registrazione la **valuta del prezzo** e indichi nel campo **Cambio** le unità di questa valuta per 1 unità della valuta del registro (ad esempio 1,0823 USD per 1 EUR). Il cambio indicato prevale sul cambio mensile della contabilità e resta, insieme al prezzo nella valuta del documento, sul movimento di magazzino; se il campo resta vuoto, vale il cambio mensile. Senza cambio dal campo o dalla contabilità l’entrata viene rifiutata; non viene mai registrata 1:1. Così può registrare un’entrata in valuta estera anche senza il modulo finanziario. Senza valuta scelta vale quella del registro di valutazione.

**Ridistribuire le prenotazioni:** nella finestra «Modifica prenotazione» cedete la quantità aperta a un’altra prenotazione dello stesso articolo, magazzino e proprietà, ad esempio a un ordine con priorità più alta. Una prenotazione più recente non ne scalza mai una più vecchia in silenzio; la ridistribuzione compare nel protocollo di audit e la riga materiale di un ordine di produzione la segue.

**Rilascio manuale:** il movimento «rilascio» libera solo la quantità che Lei ha prenotato con il movimento «prenotazione» senza registrazione di prenotazione, nello stesso magazzino, nella stessa ubicazione e nello stesso tipo di proprietà (per il materiale del cliente, dello stesso proprietario). Ciò che eccede viene respinto e il messaggio indica la quantità prenotata liberamente. La quantità trattenuta da una prenotazione (ad esempio un ordine di produzione) si libera nell’elenco «Prenotazioni» tramite l’icona della matita della prenotazione.

**Valore di magazzino per metodo:** Prezzo medio e valore di magazzino della
panoramica seguono il metodo di valutazione dell'articolo: con la media mobile
dal registro delle medie, con FIFO e FEFO dagli strati di valutazione aperti
(valore delle quantità residue, media = valore ÷ quantità). La classificazione
ABC dell'inventario ciclico usa gli stessi valori.

**Valorizzazione di trasferimenti e correzioni:** un trasferimento porta con sé il suo valore. Il magazzino di origine preleva secondo il suo metodo e il magazzino di destinazione riceve lo stesso valore: con FIFO e FEFO uno strato per ogni strato consumato, con il suo costo unitario, la data di carico e la data di scadenza; con il costo medio ponderato il magazzino di destinazione ricalcola la sua media. Il valore di magazzino su tutti i magazzini resta invariato. Anche le correzioni della giacenza propria libera sono valorizzate — differenze inventariali, la contropartita di un conflitto con il sistema esterno e l'inventario di subentro al passaggio da un gestionale di magazzino: un'eccedenza come un'entrata manuale (prezzo d'acquisto, altrimenti media), un ammanco secondo il metodo. La contropartita di un prelievo valorizzato rientra al suo costo unitario. Prenotazioni, blocchi, quarantena e giacenza di terzi non modificano il valore di magazzino.

**Cambio di metodo con giacenze pregresse:** nel passaggio dalla media mobile a FIFO o FEFO vale il registro della media: lo strato iniziale ne riprende quantità e media. Gli strati residui di entrate per lotto di versioni precedenti vengono azzerati (annotato nell’audit del magazzino, nulla viene eliminato). Tornando alla media mobile, il registro riprende una giacenza propria negativa all’ultimo costo noto; l’entrata successiva compensa prima lo scoperto.
