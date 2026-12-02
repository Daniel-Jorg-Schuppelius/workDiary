---
title: "Piattaforma di apprendimento"
topic: learning.overview
version: 8
keywords:
    - e-learning
    - LMS
    - corso online
    - creare un corso
    - quiz
    - esame
    - banca domande
    - certificato
    - registro dei voti
    - matrice delle competenze
    - importazione LearnDash
    - formazione online
    - catalogo dei corsi
audience: []
related:
    - training.overview
    - safety.overview
    - learning.standards
    - learning.subtitles
---

La piattaforma risponde a **come si impara e come si viene verificati**.
*Che cosa* ciascuno deve svolgere ed entro quando resta nella gestione della
formazione — i due moduli si incastrano senza duplicarsi.

## Costruire un corso

Tutti i corsi si trovano nel menu **Apprendimento** → **Catalogo dei corsi**,
come elenco o riquadri e con i filtri **Tipo**, **Categoria**, **Tag** e
**Stato**. Con il diritto **Creare e modificare corsi** Lei vi crea un nuovo
corso tramite **Crea corso**.

Un corso si compone di sezioni e unità didattiche. Un'unità è contenuto, una
verifica, un compito, un incontro in presenza o materiale esterno. Il
contenuto si costruisce con blocchi (testo, titolo, nota, lista di controllo,
immagine, galleria, file, video, audio, incorporamento, codice, accordion,
tabella, articolo della knowledge base, procedura, domanda di comprensione,
separatore) — l'HTML libero non è previsto di proposito.

**Ogni blocco si usa anche senza vista, udito o mouse.** Le immagini e ogni
immagine di una galleria richiedono un testo alternativo, l'audio una
trascrizione e le colonne di una tabella un'intestazione. L'accordion e la
soluzione di una domanda di comprensione si aprono da tastiera. Una domanda di
comprensione non viene valutata: nell'editor le risposte corrette iniziano con
`*`. Il blocco procedura mostra la versione valida; la procedura si avvia da una
voce del diario.

**Gli incorporamenti richiedono un host abilitato.** Altrimenti la policy di
sicurezza bloccherebbe la pagina silenziosamente nel corso; l'editor rifiuta
quindi subito e in modo visibile un host non abilitato. Gli host consentiti si
gestiscono nelle impostazioni.

**Un video può avere una quota obbligatoria.** Nel campo «Visto almeno (%)»
Lei definisce quanta parte di un video caricato deve essere stata vista prima
che l'unità possa essere completata. Contano solo le parti effettivamente
riprodotte — l'avanzamento rapido e i salti non contano, e lo stesso passaggio
conta una sola volta. Lo stato compare sotto il video («Visto: 40 % –
richiesto: 80 %»); «Segna come completata» resta bloccato fino ad allora. Viene salvata
solo la quota raggiunta per persona e video, nessuna traccia di riproduzione.
Per gli incorporamenti esterni non si può impostare una quota obbligatoria,
perché il loro avanzamento non è misurabile; l'accesso senza account non
riproduce video e non può completare tali unità.

Alla selezione di un video, l'editor indica lo **spazio di archiviazione
previsto**: l'originale più le versioni convertite. Tutto viene conteggiato
nella quota di archiviazione — l'ordine di grandezza è quindi noto prima del
caricamento, e non solo al raggiungimento della quota.

I tipi di unità **Procedura**, **Sondaggio** ed **Esterna** rimandano a una
destinazione esterna al corso; Lei sceglie il riferimento alla creazione
dell'unità, dove è obbligatorio. Un'unità di procedura risulta completata non
appena la persona conclude un'esecuzione del modello di procedura scelto (come
persona esecutrice o assegnata). Un'unità di sondaggio apre il questionario
scelto; con l'invio l'unità risulta completata. Un'unità esterna indica un
indirizzo, e la persona conferma «completata» — se desiderato, solo con
un'attestazione caricata, che l'elenco dei partecipanti del corso offre per il
download. Queste unità non si possono spuntare a mano; non sono disponibili
nel portale clienti né con l'accesso senza account.

Un corso può avere **prerequisiti** (tutti, o ne basta uno): bloccano l’avvio,
non l’assegnazione — le iscrizioni obbligatorie sono esenti. Un **esame senza
corso** è un corso di tipo «esame» con esattamente un’unità di prova; chi lo
supera ottiene il riconoscimento del corso di destinazione configurato — con lo
stesso ritorno in certificato, prova di formazione e qualifica.

Con **Ordine fisso**, un corso sblocca ogni unità solo quando la precedente è
completata; le unità bloccate mostrano «Dopo l'unità precedente». La data di
rilascio dell'unità vale in aggiunta.

Chi arriva da LearnDash importa lo **ZIP di esportazione** (**Catalogo dei corsi** → «Importazione LearnDash»): corsi, lezioni, argomenti e verifiche nascono come bozze, le domande finiscono nel catalogo con la loro categoria. Immagini e media non vengono copiati (segnaposto da completare), i video delle lezioni solo da host consentiti. I corsi completati vengono annotati come iscrizioni «importate» per le persone con e-mail corrispondente — senza certificato né attestato, perché un completamento importato non è una prova propria. La prova mostra in anticipo cosa verrebbe creato.

L’editor carica i file grandi in parti. Se la connessione si interrompe, salvando di nuovo si riprende dalla prima parte mancante; le parti mai completate vengono eliminate dopo un giorno.

## La pubblicazione congela il contenuto

Con la pubblicazione nasce una versione del corso con un'immagine completa del
contenuto. Le partecipazioni in corso restano sulla loro versione — la materia
non cambia sotto chi è già a metà. Dopo la pubblicazione il contenuto è
bloccato; le correzioni passano da una versione successiva.

Se il corso è collegato a un corso obbligatorio, la pubblicazione vi scrive
anche la versione. La prova successiva porta così lo stesso numero.

Le opzioni del corso governano il percorso: un **piano di sblocco** (giorni
dall'iscrizione e/o data fissa — vale la più tarda) blocca un'unità fino a quel
giorno in ogni punto di completamento — player, portale, accesso esterno e
sincronizzazione offline — non solo nella visualizzazione. Una **permanenza
minima** conta dalla prima apertura dell'unità o tramite il tempo di
apprendimento. Le **unità di anteprima** si leggono nel portale senza
iscrizione (solo testo). Le **categorie** delle impostazioni ordinano il
catalogo, i **tag** aggiungono un asse trasversale e restano modificabili
dopo la pubblicazione; la **finestra di disponibilità** vale solo per
l'auto-iscrizione — l'amministrazione può sempre assegnare. Il **limite di
partecipanti** vale anche per le assegnazioni dell'amministrazione; solo le
iscrizioni obbligatorie lo ignorano. I compiti hanno **regole sui file**
(estensioni, numero, dimensione — mai più permissive del sistema) e, a scelta,
un'**approvazione automatica** a punteggio pieno, incompatibile con il
principio dei quattro occhi.

Nel piano di sblocco di un’unità si possono indicare anche un’**unità precedente** e una **sessione in presenza** del corso. Con l’unità precedente, l’unità si apre solo dopo il suo completamento (indicazione «Dopo …»). Con la sessione in presenza, si apre il giorno della sessione e la segue se viene spostata. Tra giorni, data e sessione vale la più tarda.

Nella **gestione dei partecipanti**, **Portare alla versione …** porta tutte le iscrizioni aperte alla versione attuale del corso. L’anteprima mostra, per versione di partenza, quali unità restano invariate, sono cambiate, sono nuove o vengono eliminate. I progressi restano per ogni unità presente in entrambe le versioni; le nuove unità obbligatorie risultano poi aperte. Il cambio è registrato con il motivo nello storico di ogni iscrizione; le iscrizioni concluse restano sulla loro versione.

## Il tempo di apprendimento è orario di lavoro

La formazione obbligatoria deve svolgersi **durante l'orario di lavoro**
(§ 12 c. 1 ArbSchG). Ogni corso porta quindi una politica oraria:

- **Solo durante l'orario di lavoro** (predefinito per i corsi obbligatori):
  l'avvio fuori orario viene rifiutato.
- **Conta sempre come orario di lavoro**: per la formazione disposta.
- **Fuori orario solo con approvazione**.
- **Volontario, non retribuito**: solo per offerte davvero aggiuntive —
  bloccato per i corsi con obbligo collegato.

Il tempo **in orario** non viene contato due volte: è già registrato dalla
presenza. Il tempo **fuori orario** crea una fascia di presenza, così vengono
verificati riposo, durata massima e lavoro notturno.

## Verifiche

Un tentativo congela le domande poste. Se una domanda cambia in seguito, un
risultato passato resta spiegabile — è esattamente ciò che chiede un
verificatore dopo un incidente. I tentativi non vengono mai eliminati; una
correzione si affianca al valore iniziale invece di sostituirlo.

I temi li valuta una persona. L'IA propone corsi e domande e risponde alle
domande nel contesto del corso — **non può valutare né decidere**.

Le domande vivono nella **banca delle domande** dell’organizzazione (menu
«Formazione» → «Banca delle domande») con categoria e nome breve; una prova
punta a domande della banca e la stessa domanda può comparire in più prove.
Oltre alla lista fissa, le **regole di estrazione** scelgono a ogni tentativo
un numero di domande casuali da una categoria («5 da antincendio»). Rimuovere
una domanda da una prova la lascia nella banca; si elimina solo ciò che non è
usato — e un tentativo svolto conserva sempre la propria copia delle domande.

Lo svolgimento si imposta per prova: tutte le domande in una pagina o una
domanda per pagina, indietro e salto consentiti, risposte obbligatorie, testi di
risultato per fascia percentuale e un suggerimento per domanda. Le risposte
vengono salvate a ogni modifica — dopo un’interruzione della connessione non si
perde nulla; scaduto il tempo conta solo ciò che era salvato in tempo. La
panoramica mostra le domande risposte e segnate.

I valutatori consultano l’**atto del tentativo** (domande della copia
congelata, risposte date, punti, correzioni) — ogni consultazione viene
registrata. Ogni prova ha le sue **statistiche** (tentativi, tasso di
superamento, tempo, tasso di errore per domanda — quote solo dal gruppo minimo).
Dall’elenco dei partecipanti si può concedere un **tentativo aggiuntivo**
nonostante limite o attesa, una sola volta e con motivazione.

Il **registro voti** per corso mostra chi apprende × componenti. Senza componenti somma i punti di verifiche e compiti; se i formatori definiscono **componenti** (verifica, compito, voto manuale) possono assegnare pesi — tutti insieme 100 oppure nessuno. I voti manuali sono additivi: una correzione è una nuova voce, vale l'ultima. La **pagella** (PDF) e l'export CSV derivano dallo stesso calcolo; finché qualcosa è aperto la pagella riporta «provvisorio».

Lei gestisce la **scala dei voti** nelle impostazioni della piattaforma di
apprendimento: un livello per riga nella forma «denominazione = percentuale
minima», oppure un modello (voti scolastici 1–6, lettere A–F, superato/non
superato) che può adattare in seguito. Vale il livello più alto la cui
percentuale minima è raggiunta; senza scala, registro voti, CSV e pagella
mostrano solo la percentuale.

Il **fascicolo delle qualifiche** (Apprendimento → Fascicolo delle qualifiche)
può essere ristretto per team, singola persona, progetto e sede; le selezioni
si combinano. La selezione di una singola persona è disponibile solo nel
fascicolo nominativo (con motivazione). Un progetto comprende i suoi membri individuali e i membri dei
suoi team; è considerata impiegata in una sede la persona che ha timbrato a un
punto di controllo della sede nel periodo o detiene un mezzo di accesso per la sede. Le persone
occupate all'inizio del periodo e nel frattempo uscite figurano nel fascicolo
con la nota «uscita il …» — conta la situazione alla data di riferimento.
Valgono le date di entrata e di uscita; senza data di uscita, il giorno in cui
l'account è stato bloccato. Gli accessi dei clienti al portale non figurano nel
fascicolo. Con
una motivazione il fascicolo è disponibile anche come **ZIP**: il fascicolo in
PDF e JSON, ogni certificato come file PDF a sé e un file indice (CSV) che
associa ogni riga al suo file. Con più di 300 certificati, restringa la
selezione.

Finezze per domanda: le opzioni di risposta possono avere **punti propri** («Etichetta {3}», anche negativi) — conta allora l'opzione scelta invece del tutto-o-niente; un'**autovalutazione** è una scala senza risposta corretta, il livello scelto è il valore; un **elaborato** accetta testo, file o entrambi — il file è disponibile nella valutazione. Per verifica il superamento può essere richiesto in aggiunta **in punti** e il sottoinsieme per tentativo fissato **in percentuale** delle domande disponibili.

Con **Importa domande** nel catalogo delle domande si caricano domande da un file CSV o Excel. Le colonne **kind** (tipo, come codice breve, ad es. single, o come denominazione) e **prompt** sono obbligatorie; **options** contiene le righe di risposta una sotto l’altra in un’unica cella, scritte come nell’editor. Sono facoltative **title**, **category** (le categorie mancanti vengono create), **points**, **explanation** e **hint**. La stessa domanda (tipo e testo) viene saltata in un secondo caricamento; le domande hotspot richiedono un’immagine e non possono essere importate da un file.

Un **tempo per domanda** scandisce l’esame: le domande arrivano una alla volta senza tornare indietro. Quando il tempo di una domanda scade, la risposta viene salvata e compare la domanda successiva; la somma vale anche come limite complessivo. Come **misura compensativa**, la gestione dei partecipanti imposta per persona una **proroga del tempo** in percentuale, con il motivo nello storico. Vale per il limite complessivo e per il tempo per domanda.

Se l’ultimo tentativo consentito non è superato e non resta aperta alcuna autorizzazione a un altro tentativo, la persona e il suo responsabile di team ricevono la notifica **Esame definitivamente non superato**. L’iscrizione resta aperta, così che un’ulteriore autorizzazione resti possibile.

## Prove

Un corso superato produce effetti in un unico punto: certificato con codice di
verifica, prova di formazione nel registro sicurezza, obbligo assolto e
qualifica prolungata. Non nasce un secondo sistema di prove.

I certificati si verificano tramite un link. La pagina mostra corso, data,
validità ed emittente — il nome solo abbreviato.

**Revocare un certificato:** l'elenco dei partecipanti di un corso mostra il
numero del certificato accanto alla persona. Con il diritto **Gestire
l'apprendimento** Lei revoca lì un certificato emesso per errore tramite
«Revoca il certificato» — il motivo è obbligatorio. La revoca non può essere
annullata: pagina di verifica, attestazione leggibile dalla macchina, stampa e
fascicolo delle qualifiche la mostrano dalla sua data, la persona viene
informata del motivo, e l'attestazione obbligatoria rispecchiata del
subappaltatore termina lo stesso giorno. L'attestazione di istruzione e la
qualifica restano nei rispettivi registri e vanno corrette lì. Il **link di
accesso** di una persona esterna si invalida nello stesso punto tramite
«Invalida il link di accesso»; smette subito di funzionare.

I dati di apprendimento appartengono alla persona: il **rapporto per
l'interessato** (modulo protezione dati) elenca iscrizioni, tentativi,
certificati, tempo di apprendimento e prenotazioni come contatori con periodo —
mai i testi delle domande o le risposte. Il **piano di conservazione** propone
la cancellazione delle iscrizioni concluse senza certificato una volta scaduto
il termine regionale (tentativi e tempo di apprendimento seguono); i certificati
restano più a lungo come prova e vengono poi ridotti alle iniziali — il link di
verifica continua a rispondere.

Accanto all’indirizzo e al codice di verifica, il certificato riporta un **codice QR** che porta direttamente alla pagina di verifica dallo smartphone.

## Competenze

La **matrice delle competenze** (Apprendimento → Competenze)
mostra il livello raggiunto da ogni persona per ciascuna competenza. I livelli
nascono in due modi: un corso collegato a una competenza attesta il suo livello
al completamento — ripeterlo non lo abbassa mai e, nei corsi con periodo di
validità, il livello vale solo per quel periodo. Una **valutazione** da parte
della gestione della formazione può invece anche abbassare un livello.

Per ruolo si può impostare un **livello richiesto**. Se una persona è al di
sotto, la matrice segnala la lacuna; i livelli scaduti non contano. Le
competenze non bloccano nulla: il blocco resta alle qualifiche.

## Chi impara

Oltre ai dipendenti, i clienti possono formarsi tramite il portale e i
partecipanti esterni senza account. Questi ultimi ricevono un link monouso a
tempo; la loro prova è identica a quella interna.

I partecipanti di un corso si gestiscono dalla scheda del corso in
«Partecipanti»: iscrivere persone dell'organizzazione o esterne, modificare
scadenza e accesso con un motivo, annullare (mai le iscrizioni obbligatorie) e
creare il link di accesso per gli esterni — un nuovo link invalida il
precedente. Una prenotazione confermata invia il link automaticamente.

Le **impostazioni della piattaforma** (**Catalogo dei corsi**, diritto di gestione)
contengono l’interruttore per punti e classifica, gli host di incorporamento
consentiti e la **vista formatore**: se attiva, chi ha diritti di autore o di
valutazione vede solo i corsi propri o a cui è assegnato — catalogo dei corsi, cockpit di
valutazione, statistiche e analisi seguono la stessa regola. La gestione
continua a vedere tutto.

Nel player ogni persona conserva **note private** sull'unità o sul corso —
visibili solo a lei, nemmeno all'amministrazione, assenti dalla ricerca
attività; «I miei corsi» le raccoglie. Una **domanda al formatore** va alla
persona responsabile e ai formatori del corso: come ticket con il modulo
helpdesk, altrimenti via e-mail — entrambi vengono inoltre notificati. Due
riquadri della dashboard (nascosti di default) mostrano i propri corsi aperti
e le valutazioni arretrate; la ricerca attività trova i corsi pubblicati —
chi apprende i propri, gli autori tutti.

Il **Catalogo dei corsi** si mostra come elenco o riquadri (la scelta resta salvata per persona) e riporta una **valutazione a stelle** dal feedback del corso — solo da cinque risposte, perché nulla sia riconducibile a singoli. Il portale mostra inoltre il **prezzo** dell'articolo collegato. Nel player la **modalità concentrazione** nasconde la barra laterale; «Duplica» crea una nuova bozza da un corso — materiale sì, iscrizioni e attestati no.

Le persone esterne con una scadenza ricevono due **promemoria di scadenza** via e-mail: uno nel preavviso del controllo delle scadenze e uno il giorno prima della scadenza, ciascuno con un nuovo link di accesso. Se la scadenza cambia, i promemoria ricominciano.

Come quinta via di assegnazione, l’automazione **Iscrivere al corso** iscrive persone a un corso scelto: con **Collaboratore creato** la nuova persona, con **Attrezzatura consegnata** la persona che riceve l’attrezzatura. L’iscrizione riporta l’origine «Regola».

Nelle impostazioni si può attivare la **serie di apprendimento**: in «Le mie formazioni» ogni persona vede per quanti giorni consecutivi ha completato un’unità, solo per sé e senza confronto con altri. **Stampa configurazione** (catalogo, menu) genera un PDF con data e **versione della configurazione**: interruttori dell’organizzazione, regola del tempo di apprendimento per corso e periodi di conservazione, ad esempio come allegato a un accordo aziendale. Ogni modifica delle impostazioni aumenta la versione ed è registrata con i valori prima e dopo nel registro di audit.

## Percorsi di apprendimento

Un percorso di apprendimento stabilisce una sequenza di corsi con scadenze –
pensata per l'inserimento. Non è un secondo catalogo di formazioni
obbligatorie: le formazioni obbligatorie e i relativi obiettivi restano nella
gestione della formazione. Trova i percorsi in **Apprendimento** →
**Percorsi**.

**Creare un percorso** (in alto nella pagina): **Codice corso** (la sigla del
percorso) e **Titolo** sono obbligatori, **Ruolo di destinazione** e **Durata
(giorni)** sono facoltativi. L'elenco sottostante mostra **Codice corso**,
**Titolo**, **Ruolo di destinazione** e il numero di **Tappe**; un clic sul
titolo apre il percorso.

Nel percorso:

- **Aggiungere una tappa**: scelga un **Corso** e indichi facoltativamente una
  **Scadenza (giorni)**. Le nuove tappe vengono aggiunte in fondo;
  **Rimuovere la tappa** elimina una tappa dal percorso.
- **Assegnare il percorso**: scelga una persona attiva della Sua
  organizzazione. Per ogni tappa viene creata un'iscrizione ordinaria al
  corso, tutte contemporaneamente; un'iscrizione già esistente resta
  invariata. Per le nuove iscrizioni valgono le consuete notifiche di
  assegnazione.

**Scadenze:** la scadenza di una tappa decorre dal giorno dell'assegnazione,
non dalla fine della tappa precedente – se qualcuno si ferma a una tappa, il
resto del percorso non si sposta. Se una tappa non ha una scadenza propria,
vale la **Durata (giorni)** del percorso; se manca anche questa, l'iscrizione
resta senza scadenza.

**Assegnare per ruolo** (pulsante nell'elenco) assegna ogni percorso con
ruolo di destinazione a tutte le persone attive di quel ruolo. Come ruolo di
destinazione inserisca la sigla del ruolo così come compare anche nella
matrice degli obblighi. L'operazione si può ripetere a piacere: chi è già
iscritto non viene iscritto due volte. Il messaggio indica i percorsi
verificati e le iscrizioni create.

**Limiti:** i corsi non ancora pubblicati vengono saltati durante
l'assegnazione. Se un corso del percorso ha raggiunto il limite di
partecipanti, l'assegnazione si interrompe con un messaggio.

**Autorizzazione:** **Gestire l’apprendimento (assegnazioni, gruppi,
catalogo)**.

## Analisi e cogestione

L'analisi mostra tassi e anomalie, non profili individuali. I tassi compaiono
solo da cinque iscrizioni in su, così non si risale alle persone.
L'esportazione in PDF, CSV o Excel rispetta la stessa soglia e richiede il
permesso **Esporta i report**; gli amministratori possono sempre esportare.
Punti,
riconoscimenti e classifica sono disattivati per impostazione predefinita; la
classifica mostra inoltre solo chi acconsente espressamente.

Le notifiche seguono le regole dell’organizzazione: assegnazione, scadenza
vicina, ritardo (con escalation), consegna ricevuta, valutazione disponibile,
certificato, promozione dalla lista d’attesa, decisione sulla prenotazione e
approvazione del tempo di apprendimento. L’IA ha tre ingressi — bozza della
struttura e delle domande nell’editor, tutor nel player — e si limita a
proporre; adozione e valutazione restano manuali. Punti e riconoscimenti
compaiono in «I miei corsi»; la classifica mostra solo chi ha acconsentito.

**Accesso ospite con media:** gli esterni senza account vedono tutti i blocchi di contenuto come nel player: immagini, file, audio e video si caricano tramite il loro accesso, i rimandi a pagine interne sono omessi. I video con quota obbligatoria continuano a non poter essere completati lì.
