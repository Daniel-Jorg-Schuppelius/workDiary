---
title: "Gestire le integrazioni"
topic: admin.integrations
version: 7
keywords:
    - interfacce
    - connettori
    - plugin
    - terminale marcatempo
    - rilevatore presenze
    - modalità kiosk
    - badge NFC
    - check-in QR code
    - PIN terminale
    - SSO
    - Nextcloud
    - Stripe
    - casella e-mail
    - cartella fatture
    - recupera e-mail precedenti
    - casella condivisa
audience:
    - admin
    - buchhaltung
related:
    - admin.plugins
    - admin.lexoffice
---

Questa guida vale per tutte le pagine di gestione delle integrazioni –
ad esempio CalDAV, WebDAV, Todoist, Zammad, Kimai/Clockify, ricezione
e-mail, telefonia, messenger di team, terminali di timbratura,
spedizioni e SSO. Tutti i collegamenti seguono gli stessi principi di
base.

**Terminali di timbratura, chiosco e punti di check-in:** Registrando un
terminale compaiono due indirizzi una sola volta: quello di ingest per i
terminali hardware e quello del chiosco, che trasforma il browser di un tablet
in un terminale. Entrambi contengono lo stesso token; se va perso, ruoti il
token o disattivi il terminale. I badge letti dal chip NFC del tablet (Chrome su
Android) devono essere registrati come identificativo esadecimale senza
separatori. I punti di check-in sono codici QR o adesivi NFC presso sedi e
veicoli: la vista di stampa fornisce il codice e lo stesso indirizzo può essere
scritto su un adesivo con un'app NFC. Un codice può essere fotografato: per
dimostrare la presenza sul posto imposti un raggio. La posizione viene solo
verificata, non salvata.

I badge possono essere sostituiti da un **PIN del terminale**: l'amministrazione
lo imposta per persona con matricola; viene salvato solo un hash e dopo cinque
tentativi falliti è bloccato per 15 minuti e si può sbloccare qui.

**Per organizzazione:** le integrazioni vengono attivate e configurate
per ciascuna organizzazione. Attivazione, credenziali, stato di salute
e cronologia degli errori valgono sempre solo per l'organizzazione
corrente – in un'altra organizzazione lo stesso collegamento può
trovarsi in uno stato completamente diverso.

**Credenziali:** token, password e identificativi dei dispositivi si
inseriscono nella configurazione del rispettivo plugin. I valori
sensibili vengono salvati in forma crittografata e dopo il salvataggio
non compaiono più in chiaro – né nell'interfaccia né nel registro di
audit.

**Healthcheck e disattivazione automatica:** ogni collegamento viene
monitorato costantemente per rilevare errori di connessione. Se gli
errori si accumulano oltre la soglia configurabile, il collegamento
viene disattivato automaticamente, in modo che non produca errori a
catena. Le integrazioni disattivate automaticamente restano visibili
nella panoramica e sono contrassegnate di conseguenza – una volta
rimossa la causa (ad es. rinnovando un token scaduto) possono essere
riattivate. Un singolo plugin difettoso non trascina mai con sé
l'applicazione: gli errori vengono registrati in modo isolato.

**Dati in ingresso – Inbox-First:** le importazioni non acquisiscono
nulla alla cieca. I record in ingresso arrivano prima nella Inbox
delle integrazioni, vengono confrontati con i dati esistenti e
acquisiti solo dopo una corrispondenza univoca o una decisione
manuale. I casi dubbi e i conflitti restano come voci aperte nella
Inbox finché non vengono risolti o scartati.

**Importazioni di tempo e mesi approvati:** un'importazione di tempo
non scrive in un mese approvato. Se il sistema esterno vi crea, modifica
o elimina una registrazione di tempo, lo stato locale resta invariato e
il caso compare come conflitto nella Inbox. Quando il mese viene
riaperto, la sincronizzazione successiva acquisisce lo stato esterno e
chiude il caso; altrimenti se ne prende atto con «Mantieni locale».

**Modifiche in uscita – Outbox:** le modifiche dirette al sistema
esterno passano attraverso una Outbox con ripetizione automatica. Se
una trasmissione fallisce, viene ritentata; i conflitti rilevati (ad
es. quando il sistema esterno è stato modificato nel frattempo)
tornano nella Inbox per il chiarimento. Così nessuna modifica va persa
e nulla viene scritto due volte.

Se una trasmissione non riesce nemmeno dopo le ripetizioni, compare come
caso nella Inbox. Con «Invia di nuovo» la si riavvia da lì; il caso si
chiude non appena il sistema esterno conferma. Se non è chiaro se
l'operazione sia arrivata (inviata, nessuna risposta), WorkDiary richiede
prima una conferma esplicita: verificare prima nel sistema esterno,
altrimenti l'operazione risulterà doppia. I collegamenti con una verifica
propria sul caso, come orgaMAX, mantengono le proprie azioni.

Un caso di trasferimento fallito non offre né l’accettazione dello stato
remoto né il mantenimento di quello locale: non conosce alcuno stato remoto.
Restano il nuovo invio, lo scarto e le azioni proprie dell’integrazione.

Se il processo di consegna va perso, ad esempio per un arresto anomalo,
WorkDiary segnala anche il trasferimento come caso dopo 24 ore. Da quel
momento non viene più inviato da solo. Se la coda è solo in ritardo perché
il server era spento, WorkDiary attende e consegna più tardi.

**Raccomandazione:** dopo la configurazione di un nuovo collegamento,
verificare l'healthcheck, osservare per alcuni giorni la Inbox alla
ricerca di conflitti inattesi e solo allora impostare processi
automatizzati basati su di esso.

## Caselle e-mail

In Amministrazione → Ricezione e-mail collega caselle IMAP e caselle Microsoft
365.

- **Recupero dall’ultimo punto:** le e-mail vengono recuperate a partire dal
  giorno indicato in «Recupera dal», anche quelle già lette. Ogni e-mail viene
  elaborata una volta e poi contrassegnata come letta o spostata nella
  cartella delle elaborate, mai eliminata.
- **Cartelle:** con Microsoft 365 sceglie la cartella dall’elenco della
  casella; si ricarica dopo la modifica dell’indirizzo e la posta in arrivo vi
  si chiama INBOX. Con IMAP l’elenco compare dopo il primo salvataggio; fino ad
  allora separi le sottocartelle con «/», ad es. INBOX/Fatture. Se manca una cartella, l’avviso compare sulla casella.
- **Una casella, più cartelle:** la stessa casella può essere inserita più
  volte, ogni voce con la propria cartella e il proprio scopo – ad es. info@
  una volta per la posta in arrivo e una volta per la cartella delle fatture.
  La stessa cartella è consentita una sola volta per casella.
- **Recupera e-mail precedenti:** anticipa la data di inizio; i prossimi
  recuperi elaborano le e-mail a lotti, solo nella cartella di questa voce.
  E-mail e file già acquisiti non vengono creati due volte.
- **Microsoft 365:** senza indirizzo della casella vale la casella
  dell’account collegato. Per una casella condivisa inserisca il suo
  indirizzo; l’account collegato necessita dell’accesso completo. L’accesso
  nel plugin Microsoft 365 richiede le autorizzazioni necessarie – se ne manca
  una, ricolleghi lì l’invio e-mail. Le caselle condivise arrivano tramite il
  recupero periodico, senza notifica immediata.
- **Fatture:** con l’opzione «Casella fatture» ogni file PDF, XML o immagine
  di un’e-mail diventa un’entrata tra le fatture in entrata. «Acquisisci come
  fattura in entrata» nella inbox di associazione acquisisce le fatture da
  altre caselle.
- **Verifica di autenticità:** in «Identificativo del proprio servizio di
  verifica (authserv-id)» inserisca il nome con cui il Suo server di
  ricezione inizia la riga «Authentication-Results». Conta solo questa riga;
  le righe di verifica che un mittente invia da sé vengono ignorate. Senza
  questa indicazione nessuna e-mail è considerata confermata e nessuna
  coordinata bancaria diventa nota con il tempo. Per Microsoft 365, la cui
  riga di verifica non porta un identificativo, attivi «Accettare la riga di
  verifica più in alto senza identificativo». Questo interruttore esiste solo
  lì: con IMAP la riga di un mittente starebbe altrimenti in cima, se il Suo
  server non ne scrive una propria.
- **Semaforo del tono:** Il pulsante «Semaforo del tono» attiva la
  valutazione delle nuove e-mail (disattivata per impostazione predefinita).
  Ogni e-mail riceve verde, giallo o rosso con una frase di motivazione, solo
  per quell’e-mail e mai per il cliente. La valutazione usa la capacità di IA
  «Posta in arrivo: semaforo del tono» tramite l’instradamento dell’IA, con
  una chiamata per e-mail. Senza una connessione adatta, in caso di guasto o
  con il budget di tempo esaurito decidono parole chiave come «disdetta» o
  «avvocato»; senza corrispondenza l’e-mail resta senza semaforo. Il rosso
  viene segnalato subito con la notifica «E-mail ricevuta con semaforo del
  tono rosso» ai ruoli della regola di notifica (per impostazione predefinita
  amministrazione e contabilità, che possono aprire la Inbox), senza mittente né oggetto. Le e-mail in giallo
  compaiono nel riepilogo giornaliero di chi vede la Inbox. Il testo dell’e-mail non viene salvato
  a questo scopo; le risposte automatiche e le e-mail con autenticità rossa
  non ricevono il semaforo.

## Quali integrazioni esistono

L'offerta cresce; l'elenco seguente indica le integrazioni disponibili per
scopo, così non deve indovinare dove va cosa:

- **Contabilità e fatturazione:** lexoffice, orgaMAX, sevDesk, easybill,
  BuchhaltungsButler, InvoicePlane, Invoice Ninja, Akaunting, Firefly III e il
  punto di accesso Peppol per l'invio di
  fatture elettroniche.
- **DATEV Online:** lotti contabili tramite importazione EXTF e immagini
  dei giustificativi direttamente a DATEV Unternehmen online; l'accesso
  avviene con DATEV.
- **Pagamento online:** Stripe, Mollie e SumUp per il link di pagamento
  sulla fattura, nell'e-mail e nel portale clienti; il fornitore si
  sceglie nelle impostazioni dell'organizzazione.
- **Telefonia e messaggi:** sipgate e FRITZ!Box per chiamate in entrata e in
  uscita, l'elenco telefonico per i nomi dietro numeri sconosciuti (come
  suggerimento, tramite un servizio di consultazione a Sua scelta), seven.io
  per SMS a destinatari critici.
- **Spedizioni:** DHL, FedEx e UPS per etichette e tracciabilità.
- **File e backup:** Nextcloud, WebDAV, Dropbox, Google Drive, SharePoint e S3
  come destinazione di archiviazione o backup, Paperless-ngx come fonte di
  giustificativi, Seafile come fonte di giustificativi e destinazione di backup.
- **Calendario, contatti e posta:** Microsoft Graph, Google Calendar, CalDAV,
  CardDAV e Calendly per gli appuntamenti prenotati.
- **Progetti e tempi:** Todoist, Jira, Asana, OpenProject, GitHub, GitLab,
  Gitea/Forgejo, Redmine, Vikunja, Kanboard, Plane, Taiga, Leantime, Toggl,
  Clockify, Kimai, SendHelp, Zammad, FreeScout, GLPI.
- **Commercio e gestionale:** JTL-Wawi, Billbee, Etsy, WooCommerce, Shopware, PrestaShop.

Un'integrazione assente da questo elenco non esiste: nel dubbio chieda, invece
di salvare credenziali in un punto non previsto.

**Eventi ricorrenti dai calendari:** Gli eventi ricorrenti da CalDAV,
Google Calendar o Microsoft 365 compaiono nella inbox come eventi singoli
nella finestra di importazione, con eventi spostati e annullati gestiti
correttamente. Una serie può essere creata come appuntamenti o scartata in
una volta sola come gruppo.

## GitHub e GitLab: ritrasferire completamento e tempo

Le attività provenienti dalle issue di GitHub e GitLab restano gestite dal
sistema di origine. Lei attiva separatamente due vie di ritorno nella scheda
del plugin:

- **Ritrasferire il completamento** (GitHub e GitLab): quando l’attività viene
  completata in WorkDiary, WorkDiary chiude l’issue con una nota; riaprendo
  l’attività, l’issue viene riaperta.
- **Ritrasferire il tempo registrato** (solo GitLab): ogni tempo che Lei
  registra per un’attività collegata viene registrato da WorkDiary una sola
  volta come tempo impiegato sull’issue. Un timer in corso viene registrato
  con la sua durata all’arresto. Se in seguito modifica o elimina la
  registrazione, WorkDiary non modifica la voce in GitLab: GitLab non
  restituisce alcun identificativo della singola voce. Corregga quindi il
  tempo impiegato in GitLab, nel report di monitoraggio del tempo dell’issue.
  Il token richiede lo scope `api`.

GitHub non offre il monitoraggio del tempo sulle issue; lì esiste solo la via
di ritorno del completamento.
