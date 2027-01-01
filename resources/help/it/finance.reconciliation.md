---
title: "Riconciliazione dei pagamenti"
topic: finance.reconciliation
version: 7
keywords:
    - riconciliazione bancaria
    - importare estratto conto
    - abbinamento pagamenti
    - incassi
    - fattura pagata
    - movimenti bancari
    - CAMT
    - MT940
    - sconto cassa
    - pagamento parziale
    - riferimento RF
    - quadratura
    - valuta estera
    - differenza di cambio
    - fattura ricevuta pagata
audience: []
modules:
    - module.finance
related:
    - finance.transfers
    - roles.buchhaltung
    - glossary.core
---

La **Riconciliazione dei pagamenti** importa gli estratti conto bancari in
formato **CAMT.053** (preferito) o **MT940** (ripiego), normalizza i
movimenti bancari in un'**area di verifica** e propone per l'assegnazione
fatture aperte o note spese approvate. **La sola importazione non modifica
alcun documento** – solo la **conferma** imposta `Fattura → pagata` (con
data di pagamento) oppure contrassegna una nota spese come rimborsata.

## Procedura

1. **Importare:** caricare il file bancario (facoltativamente scegliere un
   proprio conto bancario; altrimenti viene assegnato automaticamente
   tramite l'IBAN). I file identici vengono respinti come duplicati in base
   all'hash del file; i movimenti già noti vengono saltati in caso di nuova
   importazione.
2. **Verificare:** nel dettaglio dell'estratto ogni movimento mostra uno
   stato (Aperto/Assegnato/Accantonato/Non assegnabile) e – se aperto –
   **Proposte di assegnazione** con punteggio di corrispondenza e
   motivazione (numero di fattura, importo, sconto cassa, corrispondenza
   IBAN, vicinanza della data).
3. **Confermare:** con *Conferma* l'assegnazione viene creata e il suo
   effetto viene applicato al documento. In alternativa *Accantona* (ad es.
   commissione bancaria) oppure *Non assegnabile*.
4. **Annullare:** un'assegnazione confermata è **reversibile** – viene
   annullata e l'effetto sul documento (pagata/rimborsata) viene revocato
   solo se questo movimento costituiva il pagamento. **Il movimento
   bancario stesso non viene mai modificato.**

L’elenco mostra gli estratti nel periodo dell’intestazione; gli estratti con
movimenti aperti restano sempre visibili. I riquadri **Aperto** e **Assegnato**
filtrano gli estratti con tali movimenti.

## Casi pratici

- **Cerca documento:** se nessun suggerimento è adatto, **Cerca documento**
  sul movimento aperto mostra l'elenco di tutte le fatture aperte, delle spese
  approvate e dei conti cliente. Si sceglie il documento, l'importo (inferiore
  = pagamento parziale, superiore = pagamento in eccesso) e, se si vuole, il
  tipo e una nota.
- **Movimento senza documento:** con la contabilità locale, spese bancarie,
  interessi, un prelievo privato o una compensazione si registrano
  direttamente banca a conto con **Registra su un conto**, se si vuole con
  codice imposta (il movimento è l'importo lordo) e centro di costo. Il
  movimento risulta poi messo da parte e registrato. Restano disponibili
  **Registrare sul conto transitorio** e il giroconto interno.
- **Sconto cassa:** un pagamento inferiore entro la tolleranza di sconto vale
  come pagamento completo con sconto. Se la fattura prevede condizioni di sconto
  proprie, valgono il loro importo e la loro scadenza; altrimenti la tolleranza
  di sconto dell'organizzazione (standard 3 %).
- **Tolleranza di centesimi:** differenze di arrotondamento fino alla
  tolleranza di centesimi dell'organizzazione (standard 0,02) non impediscono
  una proposta. Entrambe le tolleranze si impostano nelle impostazioni
  dell'organizzazione, in **Riconciliazione bancaria**.
- **Spese:** gli addebiti vengono proposti solo per rimborsare note spese
  approvate pagate privatamente; carta aziendale, cassa e bonifico bancario
  sono fondi aziendali.
- **Pagamento parziale/in eccesso:** vengono gestiti come tipo di
  assegnazione a sé; in caso di pagamento parziale la fattura resta
  aperta.
- **Catena dei saldi:** saldo iniziale + somma dei movimenti viene
  confrontato con il saldo finale; le differenze vengono segnalate come
  avviso.
- **Fatture ricevute:** gli addebiti vengono proposti anche per le fatture
  ricevute approvate, con lo sconto del fornitore finché il termine è aperto. Il
  pagamento compare poi nella pagina della fattura ricevuta e la proposta di
  pagamento ne tiene conto.
- **Documento in valuta estera:** se la fattura è in una valuta diversa dal
  pagamento, alla conferma conta l'**importo del documento**: l'importo nella
  valuta della fattura che il pagamento compensa. È precompilato l'importo aperto.
  Un pagamento che corrisponde all'ultimo cambio registrato compare come proposta
  e vale come pagamento completo; lo scostamento ammesso si imposta nelle
  impostazioni dell'organizzazione, in **Riconciliazione bancaria**, come
  **Scostamento del cambio (%)**. La contabilità registra l'utile o la perdita su
  cambi insieme al pagamento.
- **Movimento in valuta estera:** se il movimento bancario stesso è in un'altra
  valuta (conto in valuta), può essere abbinato a un documento ma non
  registrato. La registrazione diretta su un conto o su un conto transitorio e le
  proposte di registrazione non lo accettano, perché l'importo comparirebbe senza
  conversione nella valuta contabile. Registri a mano l'importo convertito.

## Protezione dei dati

I dati bancari riferiti a persone (nome, IBAN, causale della controparte)
sono conservati in forma **cifrata**. L'abbinamento avviene esclusivamente
tramite derivati non cifrati (hash dell'IBAN, numeri di fattura estratti,
importi, date). Ogni azione di assegnazione viene registrata a prova di
revisione in una catena di hash.

## Autorizzazioni

- **Importa file bancario** e **confermare/annullare assegnazioni:**
  ruolo *Contabilità* (oltre all'amministrazione).
- **Gestire i propri conti bancari:** solo l'amministrazione.

## Riferimento di pagamento RF

Se nelle impostazioni dell'organizzazione è attivato il riferimento di
pagamento RF, ogni fattura riporta un riferimento creditore RF (ISO 11649)
ricavato dal suo numero — nelle indicazioni di pagamento e nel GiroCode
come riferimento strutturato. Se il cliente effettua il bonifico con
questo riferimento, la riconciliazione dei pagamenti riconosce la fattura
grazie a esso, anche se scritto in gruppi di quattro.

## Estratti provvisori e collegamento all’estratto precedente

**CAMT.052** (estratto infragiornaliero), **CAMT.054** (avviso di movimento), **MT942** (rendiconto intermedio) e i propri ordini di pagamento **PAIN.001/PAIN.008** vengono importati come **provvisori**. I loro movimenti compaiono nell’estratto come anteprima, ma non vengono riconciliati né contabilizzati e non rientrano nella liquidità né negli indicatori. Quando arriva l’estratto conto definitivo (**CAMT.053** o **MT940**) dello stesso conto, gli estratti provvisori fino alla sua data finale risultano **sostituiti**; si riconcilia solo l’estratto definitivo.

Ogni estratto definitivo viene inoltre confrontato con l’**estratto precedente** dello stesso conto: il saldo iniziale deve corrispondere al saldo finale del precedente e tra i due non devono mancare giorni lavorativi. L’elenco lo mostra come **Collegamento all’estratto precedente** (collegato, lacuna, non collegato, primo estratto). Una lacuna indica di solito che un estratto non è ancora stato importato; una volta aggiunto, il collegamento dell’estratto successivo viene ricontrollato.

## Direzione, resto di un movimento e note di credito

- **Direzione:** Un accredito salda fatture emesse e conti cliente, un
  addebito salda fatture passive e spese. workDiary respinge con un messaggio
  un’assegnazione nella direzione sbagliata.
- **Le fatture parziali, di acconto e finali** compaiono nelle proposte e in
  **Cerca documento** come ogni altra fattura.
- **Rimborsare una nota di credito:** Se rimborsa a un cliente il saldo di una
  nota di credito (fattura di rettifica), assegni l’addebito a quella nota di
  credito. Le proposte e **Cerca documento** offrono le note di credito emesse
  finché resta un importo da rimborsare. Il rimborso può avvenire in più
  parti, in totale al massimo fino all’importo della nota di credito. Un
  accredito non può essere assegnato a una nota di credito.
- **Resto di un movimento:** Le assegnazioni di un movimento non possono
  superare insieme il suo importo. Se resta una parte, il movimento rimane
  aperto e mostra l’importo non ancora assegnato. Assegni il resto a un altro
  documento oppure, con la contabilità locale, lo registri con **Registra il
  resto su un conto**, ad esempio la commissione di uno storno dell’addebito.
  **Registrare su conto transitorio** esiste solo per un movimento senza
  assegnazioni.
- **Dopo una registrazione transitoria:** Se in seguito assegna a un documento
  un movimento che si trova sul conto transitorio, la contabilità prende il
  denaro dal conto transitorio e non una seconda volta dalla banca. Finché la
  registrazione transitoria non è definitiva, il pagamento attende nella posta
  contabile.
- **Storni dell’addebito:** Quando uno storno ha ripreso un pagamento, la sua
  assegnazione resta come prova e non può essere annullata finché esiste la
  compensazione dello storno.
- **Estratti sovrapposti:** Se un file contiene movimenti che un precedente
  estratto definitivo dello stesso conto conosce già, non vengono creati di
  nuovo. L’estratto ne indica il numero; i saldi valgono per l’intero file. Un
  file composto solo da movimenti noti viene respinto. Il confronto avviene
  per conto in base a giorno, importo, direzione, valuta, riferimento, conto
  della controparte e causale. Due movimenti uguali nello stesso file restano
  due.
