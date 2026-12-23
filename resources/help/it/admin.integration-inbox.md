---
title: "Inbox di riconciliazione"
topic: admin.integration-inbox
version: 8
keywords:
    - inbox integrazioni
    - conflitti di importazione
    - abbinamento
    - associare record
    - record non abbinati
    - conflitto di campo
    - conflitto di sincronizzazione
    - numero sconosciuto
    - dispositivi sconosciuti
    - richiesta sulla fattura
    - verifica di autenticità
audience: []
related:
    - admin.integrations
    - admin.import
    - contacts.manage
    - finance.open-times
---

L'inbox di riconciliazione raccoglie **le importazioni ricevute che non è
stato possibile associare automaticamente** – da sistemi collegati,
dall'importazione CSV e dalla ricezione e-mail. Nulla viene creato alla
cieca: decide lei per ogni voce.

**Tre casi:**

- **Non associato** – non esiste un record corrispondente a quello in arrivo.
- **Ambiguo** – sono possibili più record.
- **Conflitto di campo** – il record è noto, ma lo stato locale e quello
  remoto si contraddicono. I due stati sono affiancati.
  Per i clienti conta anche l'indirizzo di consegna; l'adozione dello stato
  remoto scrive solo i campi divergenti, il resto dell'indirizzo e dei dati
  bancari resta.

**Numero già assegnato:** un caso particolare di conflitto di campo. Un
programma di contabilità ha assegnato a un cliente o fornitore un numero
che un altro record porta già in WorkDiary. Il caso indica il titolare.
Modifichi lì il numero e scelga **Adotta il remoto**; anche la
sincronizzazione successiva lo adotta da sola.

**Appuntamento rimosso nella fonte:** un abbonamento al calendario segnala che
nel calendario manca un appuntamento già registrato come tempo. Non esiste uno
stato remoto da adottare. Apra la registrazione del tempo, la elimini (con gli
stessi permessi dell'elenco dei tempi; un tempo già fatturato resta) oppure
prenda atto dell'avviso se il tempo deve restare.

**Decidere:** associa una voce a un record esistente, la crea come nuova o la
scarta. In caso di conflitto di campo sceglie se mantenere lo stato locale o
applicare quello remoto. La decisione resta visibile sulla voce (Associato,
Creato, Mantieni locale, Remoto applicato, Scartato); con il filtro di stato
richiama le voci già gestite.

**Gruppi:** le voci collegate compaiono in alto come gruppo e si decidono in
un solo passaggio:

- **Tempi importati** di un progetto sconosciuto: scegliere o indicare il
  cliente, eventualmente il cliente finale, e il progetto, poi registrare il
  gruppo.
- **Dispositivi sconosciuti** dall'assistenza remota: collegarli a un
  dispositivo e registrare.
- **Numeri di telefono sconosciuti:** assegnarli a un cliente; «Memorizzare
  il numero in modo permanente» vale per le chiamate future, un numero
  condiviso solo per questa.
- **Utenti sconosciuti** di un'importazione tempi: assegnarli a un utente.
- **Appuntamenti ricorrenti** dai calendari: creare tutti come appuntamenti.
- **Ordini** dal catalogo B2B: registrare come incarico.

«Mostra voci» apre il contenuto di un gruppo. Un gruppo può anche essere
scartato per intero.

**Filtri:** le schede separano per origine; il numero indica le voci aperte.
Può inoltre filtrare per stato, caso ed entità. Gli elenchi di scelta molto
lunghi sono limitati a 1000 voci – il campo di ricerca in alto a destra
restringe la selezione.

**Gestisci assegnazioni:** WorkDiary ricorda un'assegnazione effettuata; le
importazioni successive dello stesso record passano senza domande. In
«Gestisci assegnazioni» consulta e rimuove questi collegamenti.

**E-mail:** Una voce proveniente dalla ricezione e-mail può essere ripresa
come nota di comunicazione presso il cliente, come ticket di servizio,
nell'archivio documenti o come fattura in entrata. Se WorkDiary ha
riconosciuto un numero di fattura o di documento senza assegnare l'e-mail da
solo (più numeri, mittente sconosciuto), la voce mostra i candidati;
**Registra come richiesta sulla fattura** riprende l'e-mail con il numero
inserito come richiesta sulla fattura o sul documento del programma di
contabilità. **Registra come nota sull'ordine** collega l'e-mail a un ordine
aperto, ad esempio quando un cliente risponde alla fattura ma intende
l'ordine.

La pagina è aperta a chi è autorizzato a gestire la fatturazione.

**Titolarità dei dati:** I casi contrassegnati «Titolarità dei dati» li ha creati un’integrazione che non gestisce l’area (vedere la pagina «Titolarità dei dati»). Il caso indica il sistema principale; non è stato scritto nulla. **Acquisisci una volta** scrive lo stato trattenuto esattamente una volta – ad esempio il ticket, l’appuntamento o il movimento di magazzino –, **Scarta** lo lascia cadere e la stessa operazione non ritorna. Il filtro di tipo «Titolarità dei dati» mostra solo questi casi.

**Riaperto:** un caso «Titolarità dei dati» acquisito si riapre quando l’integrazione vuole scrivere un nuovo stato della stessa operazione; uno scartato resta scartato. Se la titolarità consente di nuovo la scrittura, la sincronizzazione successiva chiude da sola i casi aperti come acquisiti. I precedenti casi da verificare «gestito da un altro sistema» diventano casi «Titolarità dei dati» alla sincronizzazione successiva.

**Trasferimento non riuscito:** WorkDiary non è riuscito a inviare un’operazione al sistema collegato. Qui non esiste uno stato remoto. **Invia di nuovo** ci riprova, **Scarta** chiude il caso. Se è certo che non è arrivato nulla (ad esempio perché l’indirizzo è stato respinto prima dell’invio), il pulsante invia subito; altrimenti Le chiediamo prima di verificare nell’altro sistema. Il filtro di tipo «Trasferimento non riuscito» mostra solo questi casi; non compaiono più sotto «Conflitto di campo».

**Autenticità:** ogni e-mail della ricezione e-mail riporta una valutazione – «Autentica», «Da verificare» o «Attenzione» – con i relativi motivi, ad esempio un’origine non confermata, un dominio del mittente facilmente confondibile con uno noto, un indirizzo di risposta diverso, un link il cui testo indica un indirizzo diverso dalla sua destinazione o coordinate bancarie che il mittente non aveva mai indicato. WorkDiary non acquisisce di propria iniziativa le e-mail valutate «Attenzione» (nessun ticket, nessuna fattura passiva); attendono qui la Sua decisione. Fa eccezione un avviso che riguarda solo le coordinate bancarie: una fattura (ad esempio inoltrata) segue allora il suo percorso, e il blocco dei pagamenti la trattiene nel ciclo di pagamento finché il suo IBAN non corrisponde. Gli allegati eseguibili o camuffati (come «fattura.pdf.exe» o un nome con caratteri invisibili) sono bloccati, anche come file in un archivio ZIP: non possono essere né scaricati né acquisiti finché una persona con il permesso «Sbloccare allegati e-mail bloccati» non li sblocca; lo sblocco viene registrato e l’avviso resta visibile. Verifichi nuove coordinate bancarie tramite un numero di telefono del mittente che già conosce, mai con le indicazioni dell’e-mail, e registri poi **Verificate per telefono**. Senza questa annotazione, le coordinate bancarie indicate per la prima volta sono considerate note dopo 30 giorni, quelle modificate mai. Una fattura passiva il cui IBAN contraddice quanto indicato in precedenza dal mittente o da un altro indirizzo dello stesso fornitore entra in una distinta di pagamento solo quando l’IBAN è stato confermato sulla fattura. WorkDiary mostra solo le ultime quattro cifre dell’IBAN. Sono considerati domini propri quelli delle Sue caselle in entrata, dei Suoi account di posta condivisi e dell’indirizzo di contatto per le fatture elettroniche. Se la Sua organizzazione scrive anche con una seconda estensione (ad esempio «azienda.com» accanto a «azienda.de»), la inserisca nella pagina «Ricezione e-mail» alla voce **Domini propri** (solo amministratori dell’organizzazione); altrimenti le e-mail provenienti da lì valgono come imitazione. L’elenco rifiuta i provider di posta gratuita e i domini dei Suoi clienti o fornitori. Anche per i domini inseriti la verifica continua ad avvisare quando un’e-mail proviene da un server estraneo o indica coordinate bancarie.
