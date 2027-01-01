---
title: "Pagamenti in uscita SEPA"
topic: finance.sepa
version: 5
keywords:
    - bonifico cumulativo
    - distinta di pagamento
    - file bonifici
    - SEPA XML
    - pagare fornitori
    - pagare fatture
    - sconto cassa
    - addebito diretto
    - mandato SDD
    - RID
    - identificativo creditore
    - riferimento mandato
audience: []
modules:
    - module.finance
related:
    - finance.incoming-invoices
    - invoices.manage
    - contacts.manage
---

La distinta di pagamento raggruppa le fatture passive approvate in un bonifico
cumulativo SEPA. workDiary genera un **file, non un ordine di pagamento**: il
pagamento viene disposto nel programma bancario con la sua autorizzazione.

**Proposta di pagamento:** L’elenco contiene tutte le fatture passive aperte
approvate per il pagamento. Per ognuna viene proposta la data di esecuzione
più conveniente — la data dello sconto finché è raggiungibile, altrimenti la
scadenza. L’importo è allora già ridotto dello sconto. Ogni posizione è
deselezionabile; una fattura senza IBAN, con un IBAN non valido o senza il nome
del beneficiario viene mostrata come bloccata e non entra nella distinta. Ciò che la riconciliazione conosce già come pagato non viene
riproposto: un pagamento parziale riduce l’importo, una fattura interamente pagata
scompare. Le fatture in valuta estera sono bloccate, perché il bonifico SEPA è in
euro; le bonifichi nel programma bancario.

**GiroCode e PDF cumulativo:** se l’IBAN nel GiroCode di una fattura
differisce dalla fattura o dall’anagrafica del fornitore, la posizione è
bloccata finché una persona con permesso di autorizzazione non conferma la
differenza con **Conferma IBAN**; l’approvazione di una distinta lo
verifica di nuovo. Se la differenza nasce solo dopo la composizione della
distinta, **Conferma IBAN** compare sulla posizione della distinta; non
occorre rimuovere la posizione. Un PDF cumulativo i cui confini non sono ancora decisi non
viene pagato.

**Tre passaggi:** comporre (bozza) → approvare → esportare. L’approvazione è
un diritto a sé: chi compone la distinta non deve necessariamente poterla
approvare. Dopo l’esportazione la distinta è immutabile; l’annullamento è
possibile solo prima e rende le fatture di nuovo pagabili. Prima dell’approvazione
workDiary verifica se si può generare un file valido; in caso contrario la distinta
resta una bozza e il messaggio indica il motivo. Accenti e caratteri speciali in
nomi e causali vengono traslitterati per la banca («ä» diventa «ae»).

**Detrazione:** Singole posizioni possono essere ridotte finché la distinta è
una bozza — ad esempio per una ritenuta a garanzia verso il fornitore. Un
importo ridotto richiede un motivo; importo fatturato e importo pagato
restano poi affiancati.

**Prova:** Il file generato viene archiviato come documento riservato e il suo
hash SHA-256 registrato sulla distinta. Un secondo recupero restituisce lo
stesso file — mai uno nuovo con un identificativo di messaggio diverso, che
la banca potrebbe interpretare come un secondo pagamento.

**Mandati e addebito:** Per l’addebito diretto il registro dei mandati
conserva riferimento, data di firma e tipo (una tantum/ricorrente). Un
mandato non viene mai cancellato ma revocato — la revoca è la prova da quando
l’addebito non era più consentito. Dopo 36 mesi senza addebiti un mandato
decade. Il preavviso è di cinque giorni lavorativi bancari per il primo
addebito e di due per quelli successivi. L’addebito richiede
l’identificativo creditore dell’organizzazione (impostazione
«identificativo creditore» nel registro delle impostazioni).

**Modulo aggiuntivo:** La generazione del file appartiene al modulo a
pagamento dei formati bancari. Senza di esso distinta e registro dei mandati
restano utilizzabili; manca solo l’esportazione.

Un addebito diretto può riferirsi a una fattura aperta del cliente del mandato:
«Incassa con addebito diretto» sulla fattura apre l'incasso con importo e
causale precompilati. Con il riferimento alla fattura, la previsione di
liquidità conta l'importo una sola volta: nel flusso di pagamento e non anche
come credito aperto.

## Scadenza dopo 36 mesi

Secondo il regolamento SEPA un mandato decade se per 36 mesi non è stato presentato alcun addebito. Il termine decorre dall'ultimo addebito; se un mandato non è mai stato utilizzato, decorre dalla data di firma. Il ciclo di pagamento non utilizza già più tale mandato; il controllo giornaliero delle scadenze lo imposta inoltre su **Scaduto** e lo annota nel registro. Per ulteriori addebiti raccolga un nuovo mandato.

## Vincolo alla distinta, sconto e incasso

- **Documenti pagabili:** La proposta di pagamento contiene solo documenti da
  pagare. Mancano le note di credito del fornitore, i solleciti e gli altri
  tipi di documento senza importo da pagare.
- **Posizioni escluse:** Se la distinta non accoglie una fattura selezionata,
  il messaggio la indica con il motivo: non approvata per il pagamento, non è
  un documento pagabile oppure è già in una distinta il cui pagamento è ancora
  atteso.
- **Vincolata fino all’assegnazione:** Una fattura di una distinta esportata
  resta vincolata finché il suo pagamento non è assegnato nella
  riconciliazione dei pagamenti. Fino ad allora la proposta di pagamento non
  la offre di nuovo. Dopo, il resto di un pagamento parziale torna pagabile.
  Anche la previsione di liquidità conta la distinta fino a questa
  assegnazione.
- **Sconto nel giorno di esecuzione:** Se lo sconto vale lo decide il giorno
  di esecuzione della distinta, non il giorno in cui è stata composta. Se il
  termine dello sconto è scaduto nel giorno di esecuzione, la posizione è
  sospesa: adegui l’importo oppure rimuova la posizione.
- **Addebito diretto per una fattura:** Si incassa al massimo l’importo
  aperto, solo in euro e non accanto a un incasso in corso della stessa
  fattura. Se la fattura è già in una distinta di addebiti, il messaggio ne
  indica stato e giorno di esecuzione.
- **Mandato:** Con il file l’incasso vale sul mandato: l’incasso successivo è
  ricorrente e i 36 mesi decorrono da quel giorno. Un mandato una tantum regge
  esattamente un incasso. Se un mandato è revocato, scaduto o esaurito, non
  viene creato alcun file finché non rimuove la posizione o non annulla la
  distinta.
