---
title: "Viaggi, spese e diarie"
topic: travel-expenses.manage
version: 10
keywords:
    - nota spese
    - rimborso spese
    - trasferta
    - libretto di viaggio
    - rimborso chilometrico
    - diaria
    - scansione scontrino
    - scontrino
    - auto aziendale
    - fringe benefit
    - tempi di guida
    - registro viaggi
    - registrare un viaggio
audience: []
modules:
    - module.spesen
related:
    - invoices.manage
    - exports.payroll
    - reports.overview
---

Registro viaggi, spese e diarie di vitto documentano le trasferte di
lavoro separatamente ma con riferimento comune a periodo e giustificativi.
Flusso tipico: registri il viaggio con data, tragitto, scopo, veicolo e
chilometraggi, aggiunga le spese con categoria, importo, modalità di
pagamento e giustificativo, faccia calcolare la diaria per i viaggi di più
giorni e inoltri il tutto per approvazione o conteggio. Giustificativi,
chilometraggi e orari di viaggio devono essere plausibili; i record
approvati o già conteggiati non vengono modificati in silenzio, le
correzioni richiedono un percorso tracciabile.

## Registrare un viaggio

Un nuovo viaggio si crea da **Nuovo …** nella barra laterale: nel gruppo
**Pianificazione**, **Registro viaggi** apre la finestra **Registra nuovo
viaggio**. Tutti i viaggi registrati si trovano in **Trasferte e spese** →
**Registro viaggi**.

- **Viaggio:** **Data**, **Veicolo** (tipo di veicolo con la sua tariffa al
  chilometro), **Veicolo della flotta (opzionale)**, **Tipo di viaggio** e
  inoltre **Da (indirizzo)** e **A (indirizzo)**.
- **Distanza e tariffa:** **Distanza (km, solo andata)** è obbligatoria. Se
  **Tariffa €/km (facoltativo)** resta vuoto, vale la tariffa del veicolo della
  flotta, altrimenti quella del tipo di veicolo. Si aggiungono
  **Contachilometri inizio (km)**, **Contachilometri fine (km)**, **Inizio
  (ora)** e **Fine (ora)**; se il viaggio termina dopo mezzanotte, inserisca
  semplicemente l'ora minore.
- **Assegnazione:** **Progetto (facoltativo)**, **Cliente (facoltativo)** e
  **Scopo**. Scegliendo il cliente la destinazione viene precompilata dall’indirizzo del cliente, per le indennità luogo e paese; le proprie immissioni restano.
- **Opzioni e note:** **Andata e ritorno (raddoppia i km)**, **Rimborsabile**
  (preselezionato) e **Note**.

**Registra** salva il viaggio a Suo nome e torna all'elenco. Se inizio e fine
sono compilati, WorkDiary crea di norma una registrazione del tempo non
fatturabile per il tempo di viaggio. Un contachilometri finale più alto viene
riportato nel veicolo della flotta. Se il veicolo della flotta è in **Modalità
registro viaggi**, i chilometraggi sono obbligatori e il viaggio viene bloccato dopo
la fine della giornata. Chiunque abbia effettuato l'accesso può registrare
viaggi, se la Sua organizzazione usa il modulo; un viaggio appartiene sempre
alla persona che lo ha registrato.

## Diaria: con o senza pernottamento

Se un viaggio supera la mezzanotte, il modulo chiede **Pernottamento fuori sede?**. Il
valore proposto è Sì a partire da 24 ore, altrimenti No. Può cambiarlo.

- **Con pernottamento:** una tariffa parziale per il giorno di partenza e una per quello
  di rientro, giornate intere nel mezzo.
- **Senza pernottamento,** per esempio nel lavoro notturno, vale il più favorevole di due
  calcoli.
- **Ogni giorno da solo:** una tariffa parziale per ogni giorno con più di 8 ore, una
  tariffa intera per ogni giorno con 24 ore.
- **I due giorni insieme** (solo con una mezzanotte): una tariffa parziale oltre le 8 ore,
  una tariffa intera da 24 ore in su. Vale per il giorno con l’assenza più lunga.

Esempi senza pernottamento, tariffe per la Germania: dalle 20 alle 6 sono 10 ore, quindi
14 euro. Dalle 22 alle 5 sono 7 ore, quindi nulla. Dalle 8 alle 14 del giorno dopo sono
più di 8 ore in entrambi i giorni, quindi due volte 14 euro.

Il giorno senza tariffa propria resta nell’elenco. Inserisca lì i pasti ricevuti in quel
giorno. In un viaggio di due giorni riducono l’unica tariffa. Cambiando la risposta, i
pasti restano.

I viaggi più vecchi senza questa indicazione vengono calcolati come con pernottamento.
Se uno è ancora una bozza, il modulo chiede alla prossima modifica. I viaggi inviati
restano come sono. Anche un viaggio creato da un tragitto all’inizio non ha
l’indicazione: la completi nella finestra che si apre.

## Termine di tre mesi

Per lo stesso luogo di attività la diaria esente spetta solo per tre mesi. Il riquadro
**Regola dei 3 mesi** indica l’ultimo giorno.

- Il termine decorre solo da una settimana in cui è stato lì almeno tre giorni. Con al
  massimo due giorni a settimana non decorre.
- Quattro settimane intere senza un giorno lì lo fanno ripartire, qualunque sia il motivo
  della pausa.
- WorkDiary avvisa se alcuni giorni della trasferta sono successivi alla fine. Nulla viene
  bloccato.

## Annullare una trasferta

Se annulla una trasferta inviata, viene annullata anche la sua spesa ancora aperta. Se la
spesa è già approvata, rimborsata, fatturata o corretta, la trasferta resta.

## Ricevuta obbligatoria

Se la categoria richiede una ricevuta, la spesa può essere inviata solo con
questa. Dopo l'invio:

- **Sostituire una ricevuta:** finché la spesa è inviata, resta sempre almeno una
  ricevuta allegata. Carichi prima la nuova e poi elimini la vecchia.
- **Cambiare categoria:** dopo l'invio si passa a una categoria con ricevuta
  obbligatoria solo quando la ricevuta è stata caricata.
- **Approvare:** l'approvazione controlla di nuovo la ricevuta. Se manca, la
  persona la aggiunge oppure la spesa viene rifiutata.
- **Dopo l'approvazione** non è più possibile eliminare ricevute, nemmeno per gli
  amministratori.

In una bozza e dopo un rifiuto le ricevute restano eliminabili. Le indennità di
vitto non richiedono ricevuta.

Si possono inviare solo bozze e spese respinte, anche per gli amministratori. Il
rifiuto collettivo salta le proprie spese e ne indica il motivo; le altre vengono
respinte.

## Collegare una spesa a un documento contabile

Se la stessa spesa è già registrata in contabilità come documento in entrata,
lo colleghi alla spesa nella finestra del giustificativo. Vengono proposti i
documenti con lo stesso importo lordo (con una tolleranza di due centesimi) la
cui data si discosta al massimo di 14 giorni dalla data della spesa.
**Collega** conferma che si tratta della stessa operazione: da quel momento nel
flusso dei documenti conta solo il documento. Un documento appartiene a una
sola spesa; il collegamento si rimuove nella stessa finestra.

Funziona con Lexoffice e con ogni programma i cui documenti in entrata
WorkDiary rispecchia (sevDesk, Akaunting, Invoice Ninja). La trasmissione di
una spesa come nuovo documento (sotto) esiste solo per Lexoffice.

## Trasmettere una spesa alla contabilità come documento

Una spesa **approvata** può essere trasmessa direttamente dal dialogo dei
documenti al sistema contabile di riferimento come documento di acquisto —
invece di registrarla una seconda volta. L’ID esterno torna alla creazione; il
duplicato non può nemmeno nascere.

Tre regole:

- **Solo spese approvate.** La trasmissione è irrevocabile — il sistema di
  destinazione non conosce né modifica né cancellazione dei documenti. Le
  correzioni avvengono lì con un documento di storno.
- **Nessuna trasmissione senza categoria contabile.** L’abbinamento si cura
  per categoria di spesa (Amministrazione → Categorie di spesa); una categoria
  indovinata sarebbe peggio del messaggio di errore.
- **Dalla trasmissione fa fede il documento.** Il collegamento non si può più
  sciogliere — il documento esiste, collegato o no.

I file della spesa vengono trasmessi insieme — senza file il documento non
vale nulla per la contabilità.

### Correzione con documento di storno

Se qualcosa non va in una spesa già trasmessa, la corregge nella finestra del
giustificativo **con un documento di storno**, indicando obbligatoriamente il
motivo. Viene trasmessa una nota di credito d'acquisto dello stesso importo che
annulla il documento originale in contabilità. Contemporaneamente nasce una nuova
spesa in **bozza** con riferimento a quella vecchia; segue approvazione e
trasmissione come qualsiasi altra.

Se la spesa originale era approvata ma non ancora rimborsata, viene annullata:
altrimenti verrebbero pagate entrambe. Se era già rimborsata, la bozza avvisa che
va rimborsata solo la differenza.

## Scansionare il giustificativo invece di digitarlo

Invece di inserire importo, data ed esercente a mano, può **fotografare il
giustificativo o caricarlo in PDF**. Il riconoscimento legge i campi consueti e
precompila il modulo.

Il risultato è una **proposta**, non una registrazione conclusa: verifichi
importo, data, aliquota ed esercente prima di salvare. Foto poco illuminate,
carta termica e giustificativi scritti a mano sono le cause più frequenti di
letture errate.

Il giustificativo originale resta allegato invariato: il riconoscimento non lo
sostituisce, le risparmia solo la digitazione.

## Registro viaggi: firma, correzione e confronto 1 %

In modalità registro viaggi chi guida chiude un viaggio **con la propria
firma**; il viaggio viene poi bloccato. Anche un viaggio già bloccato a fine
giornata si può ancora firmare. Se un viaggio a metà della catena viene corretto
con un viaggio di storno e cambia il chilometraggio finale, il viaggio successivo
inizia automaticamente da lì — come correzione conseguente, l'originale resta.

Il **confronto 1 %** sotto il giustificativo del registro viaggi mette a confronto, per
veicolo e anno, il metodo del registro viaggi con la regola dell'1 %. Il veicolo richiede
il prezzo di listino lordo e la distanza casa–lavoro; lì Lei inserisce gli altri
costi annuali (leasing, assicurazione, bollo), l'energia deriva dai giustificativi
di rifornimento e ricarica. Facoltativamente un'impostazione blocca nuovi viaggi
finché il controllo obbligatorio di un veicolo è scaduto.

**Tempi di guida e di riposo.** Se la Sua organizzazione applica le regole sui
tempi di guida, indichi un secondo conducente sul viaggio (multipresenza) o
contrassegni le traversate in cui il veicolo viaggia su traghetto o treno. Il
secondo conducente non accumula tempo di guida, ma il suo tempo nel veicolo
non conta come riposo; in multipresenza bastano 9 ore di riposo in 30 ore. Una
traversata in traghetto o treno non interrompe il riposo.

**Ricevuta e rimborso:** se la categoria richiede una ricevuta, la nota spese resta una bozza finché non è allegata; la carichi tramite «File del giustificativo» e poi la invii. Contrassegnando la nota come rimborsata, una finestra chiede il riferimento del rimborso (ad esempio la causale del bonifico); compare nell’esportazione delle spese.

**Riferimento di rimborso e veicolo:** rimborsando una spesa o un forfait inserite un riferimento, ad esempio la causale del bonifico. Nel registro di viaggio indicate targa o denominazione dei veicoli privati o di terzi.

## Importo del giustificativo, imposta e riaddebito

- **L’importo del giustificativo prevale:** È determinante l’importo lordo del
  giustificativo. workDiary calcola il netto da lordo e aliquota; l’imposta è
  il lordo meno il netto. Se cambia l’aliquota, il lordo resta. Il netto
  prevale solo se modifica soltanto il netto o se non è stato inserito alcun
  lordo.
- **Riaddebito al cliente:** Una spesa passa in fattura come voce con il suo
  importo netto; l’IVA la calcola la fattura. Le piccole imprese in regime
  forfettario riaddebitano l’importo lordo.
- **Valuta estera:** Se la spesa è in una valuta diversa da quella della
  fattura, workDiary converte al cambio mensile. Se il cambio manca, non viene
  acquisita alcuna spesa; il messaggio indica valuta e mese. I cambi li
  gestisce nella contabilità, presso le regole di registrazione, in «Tassi di
  cambio».
