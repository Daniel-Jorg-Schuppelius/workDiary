---
title: "Modificare un incarico"
topic: diary-entries.edit
version: 6
keywords:
    - modificare la commessa
    - dettagli dell'incarico
    - fascicolo
    - cambiare stato
    - chiudere l'incarico
    - completare l'intervento
    - aggiungere allegato
    - aggiungere commento
    - classificazione obbligatoria
    - dimensione allegati
    - richiedere documenti
    - in attesa del cliente
    - promemoria cortese
    - sospendere ordine
    - ripresa
    - pronto a partire
audience: []
related:
    - diary-entries.create
    - protocols.create
---

Tocchi il titolo dell'incarico nell'elenco del registro per aprire la vista
di dettaglio (fascicolo); la modifica diretta avviene nelle singole
sezioni (commenti, allegati, tempi, verbali). Le classificazioni
obbligatorie devono essere compilate prima del passaggio allo stato
**Completato**. Le note di comunicazione sono elencate in ordine
cronologico sotto l'incarico e restano visibili per tutta la sua durata;
gli allegati possono pesare al massimo **25 MB**, i file più grandi vanno
referenziati tramite storage esterno.

La **Durata prevista (HH:MM)** si modifica nella finestra di modifica, sezione
**Periodo**. Se svuota il campo, vale di nuovo la durata dell’intervento di un ordine pianificato, altrimenti la durata della finestra oraria
o dell’appuntamento.

**Ciclo di vita:** restituisca un ordine accettato con **Restituire
l'accettazione** indicando la motivazione; l'ordine torna su «Pianificato».
**Mettere in pausa** e **Annullare** fermano i cronometri in funzione
sull'ordine e registrano il tempo. **Chiudere** richiede che nessun cronometro
sia in funzione: il messaggio indica chi è ancora attivo. Un annullamento
archivia i verbali aperti e interrompe le procedure in corso; i verbali firmati
restano. Al collaudo viene registrata la persona che ha firmato presso il
cliente; se il verbale non riporta la firma del cliente, la finestra chiede il
nome.

**Fatturato:** quando emette una fattura che fattura tempi di un ordine
collaudato, o trasferisce questi tempi al programma di contabilità, l'ordine
passa da solo a «Fatturato» e indica il documento. Se il documento viene
annullato, l'ordine torna su «Collaudato». Se il documento esiste già prima del
collaudo, il collaudo porta l'ordine direttamente su «Fatturato». L'inserimento
manuale resta possibile.

**Materiale:** allo stesso modo una fattura del materiale o il trasferimento del
materiale fattura l'ordine se il materiale figura su un foglio ore con tempi di
questo ordine.

**Filtrare la cronologia:** sopra la cronologia scelga periodo, uno o più tipi,
una persona e «Solo rilevante per il cliente».

## Documenti e pronto a partire

Nella sezione **Documenti e ripresa** tiene l'elenco dei documenti che si
aspetta dal cliente per questo incarico. **Dalla scheda** riprende i documenti
registrati per questo cliente e questa prestazione (altrimenti i modelli
dell'organizzazione); **Riprendi anno precedente** copia l'elenco dell'ultimo
incarico dello stesso tipo. Ogni voce è «attesa», «richiesta», «ricevuta» o «non
necessaria»; alla ricezione registra la data e, se desidera, il documento.

Il semaforo **Pronto a partire** è verde quando c'è tutto, giallo quando manca
ancora qualcosa e rosso quando manca un documento segnato come importante. Senza
elenco non c'è semaforo. Il semaforo non blocca nulla: può sempre iniziare. Nel
registro degli incarichi quelli pronti a partire compaiono per primi e il filtro
**Pronto a partire** restringe l'elenco. Apre la **Scheda documenti** di un
cliente dal cockpit del cliente o dall'elenco **In attesa del cliente** (diritto
«Gestire la scheda dei documenti attesi»).

## Richiedere documenti e ricordare

**Richiedere documenti** apre un'e-mail al cliente con il testo predefinito e
l'elenco delle voci mancanti. Dopo l'invio le voci risultano «richieste» e
l'incarico compare nell'elenco **In attesa del cliente**. Lo stato dell'incarico
cambia solo se sceglie «Impostare l’ordine su ‹In attesa del cliente›».

L'elenco **In attesa del cliente** mostra per ogni incarico che cosa manca, da
quanti giorni si attende e quando è stato inviato l'ultimo promemoria, dal più
vecchio. Se il cliente risponde (e-mail, caricamento nel portale, domanda), la
riga mostra **Risposta arrivata – vedi**; la riga resta finché i documenti non
sono arrivati o finché non termina l'attesa. **Ricordare cortesemente** invia
un'e-mail senza scadenza, se desidera per tutti gli incarichi in attesa di un
cliente insieme; ogni incarico conserva la propria traccia. Nell'elenco imposta
dopo quanti giorni l'elenco di lavoro propone un promemoria (predefinito 14
giorni). Il promemoria parte solo se lo avvia Lei.

## Sospendere un incarico

**Sospendi** mette da parte un incarico aperto con motivo e nota fino a un
giorno o fino all'arrivo di un documento preciso. Fino ad allora non compare nel
registro degli incarichi né nell'elenco di lavoro; **Mostra sospesi** lo
visualizza. Nel giorno scelto (dalla mezzanotte del Suo fuso orario) o all'arrivo
del documento torna come **Ripresa in scadenza** e la persona responsabile viene
avvisata. **Termina sospensione** lo riprende in qualsiasi momento. La
sospensione non cambia lo stato.

## Sottoporre per approvazione

Nella sezione **Approvazioni del cliente** Lei sottopone al cliente un
documento dell’incarico per l’approvazione, ad esempio la dichiarazione
pronta. **Sottoporre per approvazione** apre una finestra con **Documento**,
**Nota per il cliente** e **Canale**. Viene sottoposta la versione attuale con
il suo checksum (SHA-256); documenti riservati e fascicoli del personale non si
possono sottoporre. Una nuova presentazione dello stesso documento sostituisce
quella aperta e richiede una nuova approvazione.

- **Portale clienti**: il cliente vede la presentazione in **Approvazioni**,
  apre la versione e la approva o pone una domanda. Prima dell’approvazione
  workDiary verifica di nuovo il checksum. Una domanda compare come domanda
  sull’incarico.
- **E-mail**: la versione parte come allegato con il riferimento
  dell’incarico nell’oggetto. Se il cliente risponde, la risposta compare nella
  sezione; se contiene parole come «approvo», è indicata come **Sembra
  un’approvazione**. L’approvazione vale solo quando Lei sceglie **Registrare
  come approvazione**.

Dopo l’approvazione, persona e orario sono registrati nell’incarico e nella
cronologia del documento, e chi ha sottoposto il documento riceve un avviso. Se
il tipo di voce prevede uno stato dopo l’approvazione del cliente, l’incarico
vi passa attraverso il percorso di stati consentito; se il passaggio non è
consentito, resta com’è e la cronologia ne indica il motivo. **Ritira** chiude
una presentazione aperta.
