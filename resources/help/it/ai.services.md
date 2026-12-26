---
title: "Servizi IA"
topic: ai.services
version: 7
keywords:
    - mascheramento
    - accordo sul trattamento
    - approvazione protezione dati
    - IA
    - AI
    - intelligenza artificiale
    - assistente IA
    - modello linguistico
    - LLM
    - Ollama
    - suggerimenti di testo
    - tradurre posizioni
    - riformulare testi
    - glossario
    - attivare IA
    - istruzioni
    - riassunto
audience: []
modules:
    - module.ai
related:
    - invoices.manage
    - quotes.overview
---

L'assistenza IA è facoltativa e disattivata per impostazione
predefinita. In **Amministrazione → Servizi IA** collega i provider
(cloud o locali, ad es. Ollama), attiva le singole capability e
definisce per capability quali connessioni sono consentite e quale è
quella predefinita.

**Chi può usare l'IA:** Suggerimenti, traduzioni e azioni cumulative sono
disponibili solo per le persone con il permesso «Richiedere suggerimenti IA».
È compreso in tutti i ruoli standard del personale — dalla
direzione, contabilità e personale fino al servizio interno, al servizio
esterno e al call center —, ma non nel portale clienti né nel ruolo di
supporto in sola lettura. Per i ruoli personalizzati lo assegna in
**Ruoli & permessi**. Connessioni, autorizzazioni e budget li gestisce solo
chi ha «Gestire le connessioni ai provider di IA e il routing delle
capability».

**Privacy:** L'anteprima del flusso dati mostra per capability quali
classi di dati vanno a quale provider. Le connessioni cloud sono
bloccate con sensibilità alta e nel profilo di assistenza domiciliare;
i piani che usano gli input per l'addestramento non possono essere
collegati. Le chiavi API sono salvate cifrate e mai visualizzate.

**Sostituire una chiave:** Se una chiave API scade o è compromessa, apra
«Modifica connessione» e la inserisca in «Nuova chiave API».
Lasciato vuoto, il campo mantiene la chiave attuale. La nuova chiave viene
verificata subito; la connessione resta e la sua assegnazione come
predefinita per capability non va persa.

**Memoria IA:** Termini di glossario, regole di stile e coppie di
esempio per organizzazione, cliente o capability migliorano i
suggerimenti — senza addestrare modelli di terzi. Si apprende solo dopo
la sua conferma (dialogo «Ricordare?»).

**Testi di posizione:** Nelle bozze di fatture e preventivi l'IA crea
suggerimenti di testo per posizione (traduzioni incluse). Nulla viene
applicato prima del clic — quantità, prezzi e imposte restano
invariati.

**Azioni cumulative:** In una fattura in bozza, «Traduci tutto» traduce ogni
posizione, e in un verbale «Migliora tutti i punti» riformula ogni punto con
testo. Entrambe vengono eseguite in background. Ogni posizione e ogni punto
riceve una propria proposta, che lei accetta o rifiuta singolarmente; nulla
viene applicato automaticamente.

**Scegliere la connessione:** se l’organizzazione consente «gli utenti
possono scegliere» per un servizio e sono ammesse più connessioni, la proposta
mostra una selezione. «Rigenerare» crea la proposta con la connessione
scelta; la proposta aperta precedente viene sostituita. La scelta è riportata
nel registro di audit.

**Scelta della connessione:** se l’organizzazione consente «Gli utenti possono scegliere» per un servizio, un suggerimento si può rigenerare con un’altra connessione ammessa anche al trasferimento (testi delle righe), nella ricerca delle attività e per «Spiegare previsto/effettivo».

**Budget mensile:** Nella pagina **Consumo IA**, «Budget mensile» fissa per
famiglia un limite per mese solare – in token per i modelli linguistici, in
caratteri per le traduzioni. Una volta raggiunto, workDiary rifiuta con un
messaggio ulteriori chiamate di questa famiglia fino a fine mese; i riquadri
mostrano l'utilizzo. Se vuoto vale il predefinito del gestore; senza
predefinito il consumo è illimitato.

**Mascheramento:** Prima di ogni connessione cloud, workDiary sostituisce IBAN,
partite IVA, numeri fiscali, codici di identificazione fiscale, indirizzi
e-mail e numeri di telefono con segnaposto come `[IBAN-1]` o `[EMAIL-2]`.
All’interno di una richiesta lo stesso valore riceve sempre lo stesso
segnaposto. In bozze, riepiloghi, traduzioni e valori di campo riconosciuti
workDiary reinserisce i valori prima della visualizzazione; il fornitore non li
vede mai. Viene riconosciuto solo ciò che supera il controllo (cifre di
controllo di IBAN, partita IVA e codice fiscale) – importi e date restano
invariati. I nomi dei clienti della propria anagrafica vengono mascherati come
sempre. Le connessioni locali vedono i valori in chiaro finché in **Protezione
dei dati** «Mascherare anche davanti alle connessioni locali» è disattivato. Il
registro di audit conta i valori mascherati per tipo, senza nominarli.

**Approvazione sulla protezione dei dati:** Per ogni connessione,
«Approvazione sulla protezione dei dati» registra che esiste un accordo sul
trattamento dei dati (per i servizi cloud con il documento), che il
trattamento avviene nell’UE e che il fornitore non addestra modelli con i Suoi
dati – con data e persona che ha verificato. Per una connessione locale
l’accordo serve solo se un fornitore gestisce il modello. L’approvazione vale
per i mesi impostati in **Protezione dei dati** (predefinito 12); 30 giorni
prima della scadenza la coda di lavoro lo ricorda. Approvazione e revoca
compaiono nel registro di audit. Le approvazioni le concede chi ha il diritto
«Concedere e revocare l’approvazione sulla protezione dei dati delle
connessioni IA».

**Solo connessioni approvate:** Se questo interruttore in **Protezione dei
dati** è attivo, nessuna funzione IA usa una connessione senza approvazione
valida; il test preliminare e il messaggio di errore indicano il motivo. Le
nuove organizzazioni partono con l’interruttore attivo. Nelle organizzazioni
già esistenti prima di questa versione resta disattivato finché un
amministratore non lo attiva – fino ad allora le approvazioni in sospeso
compaiono come attività nella coda di lavoro.

**Instradamento in base al contenuto:** In **Protezione dei dati** Lei stabilisce un
livello per ogni tipo di riscontro (nome del cliente, IBAN, partita IVA, numero
fiscale, codice fiscale, indirizzo e-mail, telefono, documento di un cliente).
Se una richiesta contiene uno di questi valori, sale a quel livello: workDiary
utilizza allora solo connessioni con un’approvazione privacy valida e, con
«alto», solo quelle locali. Non si passa oltre questo limite: se manca una
connessione adatta, la richiesta si interrompe con un avviso. Il registro di
audit indica fornitore, livello e tipi di riscontro, mai i valori. Il
mascheramento resta invariato. Il livello predefinito è «medio» per tutti i
tipi di riscontro. Nelle organizzazioni già esistenti prima di questa versione
e con l’obbligo di approvazione disattivato, l’instradamento parte neutro
finché un amministratore non stabilisce i livelli in **Protezione dei dati**.

**Bozza di risposta con lo stato della pratica:** Nella risposta a
un’e-mail nel client di posta, a una nota di comunicazione, a un ticket o a una
domanda dal portale clienti, «Proponi bozza» suggerisce un testo. L’IA riceve
il messaggio e lo stato della pratica: stato e scadenza dell’incarico, documenti
ancora mancanti, scadenze del cliente, le ultime note e i blocchi di testo
dell’organizzazione per le e-mail – ogni volta solo ciò che Lei può vedere, mai
note riservate o private. I nomi dei clienti vengono mascherati; workDiary
inserisce il saluto con il nome della persona di contatto solo dopo. Si usa la
capacità «Comunicazione: bozza di risposta con lo stato della pratica» tramite
l’instradamento in base al contenuto; se manca una connessione adatta, compare
un avviso invece della bozza. La bozza porta il contrassegno «Bozza IA» finché
Lei non la modifica e viene inviata solo quando Lei stesso fa clic su Invia.

**Istruzioni:** In **Servizi IA → Istruzioni** Lei crea istruzioni proprie
per bozze di risposta, riassunti e traduzioni, ad esempio «Breve, scadenze
prima». Un’istruzione sostituisce tono e lunghezza dell’istruzione integrata;
le regole fisse su contenuto, segnaposto, saluto e protezione dei dati restano
sempre valide. Ogni modifica nasce come bozza. Si usa solo una versione
approvata, e può approvarla solo un’altra persona con il permesso «Approvare
istruzioni IA», mai chi ha scritto o modificato la versione. Le bozze aperte
compaiono nell’elenco di lavoro di queste persone. Per ogni funzione
un’istruzione approvata è quella predefinita; se ce ne sono più, Lei sceglie
accanto al pulsante quale vale. Senza istruzione approvata vale quella
integrata. Il risultato e il registro di audit indicano quale versione lo ha
determinato. I servizi di traduzione come DeepL non conoscono istruzioni; lì
la versione non si applica e non viene indicata.

**Riassunto di un documento:** Nella pagina di un documento, «Creare il
riassunto» riassume la versione attuale. Il riassunto resta salvato con il
documento ed è visibile a chiunque possa vedere il documento. Se si aggiunge
una nuova versione o l’istruzione cambia, il riassunto resta con un avviso
finché qualcuno non lo ricrea. I documenti riservati e i fascicoli del
personale non vengono mai trasmessi all’IA. I documenti di un cliente passano
per l’instradamento in base al contenuto (tipo di rilevamento «Documento di un
cliente»).

**Riassunto di «Novità dalla Sua ultima visita»:** Su clienti e ordini,
«Riassunto» nel riquadro «Novità dalla Sua ultima visita» riassume ciò che è
nuovo dal punto di riferimento scelto, solo con ciò che Lei stesso può vedere.
Non viene salvato nulla oltre alla voce nel registro di audit.
