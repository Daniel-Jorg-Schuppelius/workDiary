---
title: "Fatture ricevute"
topic: finance.incoming-invoices
version: 20
keywords:
    - più aliquote
    - fattura fornitore
    - fattura d'acquisto
    - fatture in entrata
    - casella delle fatture
    - fatture ricevute
    - ricevere XRechnung
    - ZUGFeRD
    - Factur-X
    - validare fattura elettronica
    - assegnare fattura
    - fornitore collettivo
    - cliente collettivo
    - documento non riconosciuto
    - approvazione fatture
    - debiti verso fornitori
    - autorizzazione al pagamento
    - EN 16931
    - consegna a Lexware
    - categoria contabile
    - doppione
    - fattura duplicata
    - cartella fatture
    - anteprima fattura
    - correggere il riconoscimento
audience: []
modules:
    - module.vertrieb
related:
    - invoices.manage
    - finance.datev-bookings
---

Le **Fatture ricevute** (menu Fatturazione → Fatture ricevute) accolgono le
fatture, le assegnano a fornitori o clienti e le accompagnano attraverso la
verifica e l’autorizzazione al pagamento, senza intaccare la sovranità di
fatturazione del Suo software contabile o di fatturazione principale.

**Canali di ricezione:** le fatture arrivano tramite la casella delle
fatture, il caricamento di file, Peppol o l’archiviazione cloud. Tutti i
canali seguono la stessa elaborazione: controllo dei duplicati, controllo di
sicurezza, lettura della fattura elettronica o riconoscimento da PDF o
immagine, validazione e scostamenti. L’originale invariato viene archiviato
come documento di tipo fattura nel DMS.

**Casella delle fatture:** in Amministrazione → Dati e interfacce → Ricezione
e-mail, apra la casella con «Modifica» (o ne crei una nuova) e attivi nella
finestra, sotto «Utilizzo», l’interruttore «Casella delle fatture». Nell’elenco
delle caselle compare poi il contrassegno «Fatture». Ogni e-mail viene valutata
per fatture, non per allegati:

- Una XRechnung (XML) è l’originale. Un PDF della stessa fattura inviato
  insieme viene allegato come file di accompagnamento.
- Altri allegati, come condizioni generali o documenti di trasporto,
  diventano file di accompagnamento.
- I loghi incorporati e le immagini di firma non vengono elaborati.
- Se un’e-mail non contiene alcuna fattura riconoscibile, l’allegato diventa
  un **documento non riconosciuto**: l’originale viene conservato e Lei
  inserisce i valori.
- Se al server mancava il riconoscimento del testo all’arrivo dell’e-mail,
  l’azione di massa «Riconosci di nuovo» nell’elenco dei documenti da
  assegnare ripete il riconoscimento dei documenti non riconosciuti
  selezionati a partire dall’originale conservato. I valori inseriti e i
  documenti trasmessi o rifiutati restano invariati.
- Se l’XML e la fattura PDF della stessa fattura arrivano in un’e-mail, l’XML
  resta l’originale e il PDF diventa file di accompagnamento, anche se l’XML
  porta un numero più lungo. Se l’XML non indica venditore, partita IVA o
  coordinate bancarie, il PDF fornisce questi valori; la pagina di dettaglio
  elenca i campi completati.
- «Controlla di nuovo» ripete il controllo dello schema e di KoSIT delle
  fatture elettroniche sull’originale conservato, per esempio se il
  validatore mancava alla ricezione. Valori, assegnazione e trasmissione
  restano invariati.
- «Approvare» come azione di massa nella scheda «Da verificare» approva i
  documenti selezionati. I documenti senza controparte, con uno stato non
  ammesso o con ostacoli al controllo di trasmissione (totali, destinatario,
  possibile duplicato) restano invariati; il messaggio indica i motivi.
- La propria organizzazione non è mai la controparte: mittenti e domini di
  posta delle proprie caselle, degli account utente e dei dati anagrafici
  della fattura elettronica non contano né come suggerimento né come
  anagrafica simile, nemmeno nelle e-mail inoltrate.
- Le e-mail senza alcun allegato di fattura (per esempio solo con un link di
  download) finiscono nella casella di assegnazione dell’Amministrazione,
  contrassegnate come casella delle fatture.
- Un’e-mail inoltrata come allegato viene aperta; la fattura che contiene
  conta come un allegato diretto.

**Recupero ed e-mail esistenti:** le e-mail vengono recuperate a partire dal
giorno indicato in «Recupera dal», dall’ultimo punto raggiunto — anche quelle
già lette. Scelga preferibilmente una cartella dedicata in cui una regola
smisti le fatture (sottocartelle separate da «/», ad es. Posta in
arrivo/Fatture). «Recupera e-mail precedenti» nell’amministrazione delle
caselle recupera fatture più vecchie; la stessa fattura non viene creata due
volte. Se un’e-mail con fattura si trova in un’altra casella, «Acquisisci come
fattura in entrata» nella inbox di associazione ne acquisisce gli allegati.

**Riconoscimento:** una fattura elettronica (XRechnung o ZUGFeRD/Factur-X)
fornisce valori vincolanti. Per PDF e foto i valori vengono riconosciuti e
sono una proposta che Lei verifica sull’originale. Se una fattura del B2B
nazionale non è una fattura elettronica, compare un avviso: è ammessa solo in
via transitoria, fino alla fine del 2026 o, per i piccoli emittenti, fino
alla fine del 2027. L’avviso non blocca nulla; le fatture di importo minimo
fino a 250 € sono escluse.

**Direzione:** se Lei è l’acquirente, si tratta di un documento in entrata con
un fornitore come controparte. Se è il venditore — per esempio con copie di
fatture di un negozio o di una cassa, o con note di credito in
autofatturazione —, si tratta di un documento in uscita con un cliente come
controparte. I documenti in uscita non compaiono mai nelle proposte di
pagamento, nei lotti di pagamento o nelle trattenute. Se una fattura indica
un acquirente estraneo, il controllo segnala «non indirizzata a noi»; viene
segnalata anche la copia di una propria fattura già registrata.

**Elenco di lavoro:** le schede «Da assegnare» e «Da verificare» mostrano
tutti i documenti aperti, «Tutti» il periodo selezionato. La voce di menu
conta i documenti da assegnare. La contabilità riceve una notifica al mattino
finché resta qualcosa da assegnare.

**Numero di registro del venditore:** se una fattura elettronica indica il
numero di registro del venditore (registro delle imprese, BT-30), la pagina di
dettaglio lo mostra con i dati della fattura. Non è un codice fiscale e non
conta per l'assegnazione; fino a questo aggiornamento WorkDiary lo leggeva dalle
fatture UBL come codice fiscale.
La gestione corregge una volta le registrazioni precedenti con
`php artisan incoming-invoices:repair-seller-ids`: rilegge codice fiscale e
numero di registro dall'originale archiviato, lascia invariate assegnazioni,
decisioni e trasmissioni e ripropone le registrazioni aperte per
l'assegnazione. Le registrazioni assegnate tramite il codice fiscale letto in
modo errato vengono elencate per la verifica.

**Assegnazione:** un documento viene assegnato automaticamente solo se
esattamente una parte corrisponde a un identificativo esatto del documento:
partita IVA, codice fiscale o IBAN. Se ne corrispondono più, il documento
resta da assegnare e il controllo indica i candidati. Gli identificativi
propri della Sua organizzazione non contano mai come corrispondenza. Con
«Assegnare» sceglie Lei:

- una parte esistente (i suggerimenti compaiono per primi),
- il fornitore collettivo o il cliente collettivo,
- una nuova parte, precompilata dai dati del documento,
- «Non è una fattura» — il documento viene rifiutato con una motivazione.

Lì può anche correggere la direzione. Con «Ricordare il mittente» il sistema
assegna le future e-mail di questo mittente alla stessa parte, purché il
documento stesso non indichi un’altra parte. Per i documenti non riconosciuti
inserisca numero, data e importi con «Inserire i valori»; modifichi i valori
riconosciuti o già inseriti con «Correggere i valori», anche direttamente
nella scheda «Dati della fattura». Assegni insieme nell’elenco più documenti
della stessa parte.

**Più aliquote:** se l’importo si compone di più aliquote, inserisca nel
dialogo una riga per aliquota con netto e imposta («Aggiungi aliquota»). Il
dialogo mostra il totale e segnala se non corrisponde al lordo; netto e imposta
della fattura sono i totali delle righe. Se il documento indica solo
un’aliquota e nessun importo (fattura di piccolo importo «IVA 19 % inclusa»),
bastano aliquota e lordo: netto e imposta vengono ricavati da questo. Se il sistema riconosce nel documento più righe
d’imposta che insieme danno il lordo, le righe sono precompilate.

**Originale accanto ai valori:** la pagina di dettaglio mostra l’originale
accanto ai dati della fattura, così gli errori di riconoscimento si notano
subito: PDF e foto (JPEG, PNG, GIF, WebP) come ricevuti, scansioni TIFF come
PDF, una XRechnung o l’XML di una fattura elettronica come fattura leggibile.
Durante lo scorrimento l’originale resta fermo; «Apri in una nuova scheda» lo
mostra in grande. Anche la finestra «Correggere i valori» lo mostra accanto ai
campi. Se una scansione TIFF non può essere convertita, compare un avviso;
apra allora l’originale tramite «Originale (XML/PDF)». La visualizzazione di
un documento riservato viene registrata come un download. I valori di una
fattura elettronica non sono modificabili; il suo XML è l’originale.

Con «Trattare allo stesso modo anche gli altri documenti aperti» sbriga tutti i
documenti aperti della stessa controparte in un passaggio, sia nell’assegnazione
sia nel rifiuto. In «Non è una fattura» decide cosa accade ai futuri documenti
di questa controparte: «archiviare automaticamente come non è una fattura»
oppure «non acquisire affatto (scartare)». Scartare rimuove il documento, il
file e gli allegati; resta la voce di audit con checksum, numero, venditore,
mittente e motivo. WorkDiary crea a tale scopo una regola della posta in arrivo.

Le **regole della posta in arrivo** sono regole di automazione dell’attivatore
«Fattura in entrata ricevuta». Le vede tramite «Regole» nel menu della pagina,
insieme alle regole mittente, le disattiva, le attiva e le elimina; gli
amministratori modificano condizioni e azioni nella pagina delle automazioni.
Le condizioni verificano tra l’altro venditore (`seller_name_key`,
normalizzato), partita IVA (`seller_vat_id`), mittente (`sender_email`,
`sender_domain`), oggetto (`mail_subject`), nomi degli allegati
(`attachment_names`), nome file (`file_name`), paese (`country`), importo
lordo (`amount_gross`) e riconoscimento (`recognition`); gli operatori
comprendono «è», «contiene», «inizia con», «termina con» e «corrisponde a»
(espressione regolare). Azioni: scartare, archiviare come non è una fattura,
assegnare a una parte. Vince la prima regola corrispondente; le regole si
applicano al recupero, al caricamento e al nuovo riconoscimento.

**Non è una fattura – elimina:** rimuova pubblicità, bolle di consegna o
immagini di firma in un solo passaggio: con l’icona del cestino nella riga,
con «Non è una fattura – elimina» per la selezione oppure nella pagina di
dettaglio. Giustificativo, documento e file vengono rimossi e un’eventuale
assegnazione viene prima annullata; resta la voce di audit. È possibile solo
per i documenti aperti: quelli approvati, trasferiti o sottoposti a blocco
legale restano.

WorkDiary ricorda un file eliminato in questo modo: se lo stesso file
accompagna un’e-mail successiva, ad esempio le condizioni generali, non viene
più accettato. In «Regole» sono elencati i file eliminati con «Consenti di
nuovo»; anche un caricamento manuale lo consente di nuovo. L’elenco è
impaginato e si può cercare per nome del file; una voce il cui file non
arriva più da due anni decade da sola.

**Allega a fattura:** alleghi un sollecito o un’altra comunicazione relativa a
una fattura a quella fattura nella finestra «Assegna», con il percorso «Allega
a fattura»; la fattura può essere già approvata o trasferita. Il
giustificativo compare poi tra gli allegati della fattura e il suo documento
in entrata viene rimosso. Se la fattura non è ancora arrivata, inserisca il
suo numero: il giustificativo attende nella scheda «In attesa della fattura» e
si allega non appena un documento riporta questo numero. Per i giustificativi
provenienti dalla casella, la scheda «Entrata» indica mittente, oggetto, ora
di ricezione, casella e allegati dell’e-mail.

Il testo dell’e-mail si legge nella scheda «Originale» tramite il selettore
«E-mail»; per i documenti meno recenti lo ricarichi nella scheda «Entrata» con
«Ricarica e-mail dalla casella», finché la casella contiene ancora il
messaggio. Sette anni dopo la decisione sul documento il sistema cancella il
testo dell’e-mail insieme a oggetto, nome del mittente e nomi degli allegati;
il documento stesso, l’indirizzo del mittente, l’ora di ricezione e la casella
restano. Un testo cancellato non viene ricaricato. Il gestore imposta il
termine (`INVOICING_MAIL_TEXT_RETENTION_DAYS`, 0 = mai).
Il registro di audit del documento non contiene oggetto, nome del mittente e
nomi degli allegati; nelle voci più vecchie la stessa procedura li oscura e
lo annota nel registro degli oscuramenti. Vale anche per i documenti eliminati
(«Non è una fattura», rifiuto con eliminazione): lì lo stesso termine decorre
dall’ultima voce del registro, di norma l’eliminazione.

**Elabora in sequenza:** nelle schede «Da assegnare» e «Da verificare»,
«Elabora in sequenza» apre il primo documento. L’intestazione mostra la
posizione («3 di 17») e «Avanti» porta al successivo. Dopo l’assegnazione, la
decisione o l’eliminazione, il documento successivo segue da sé; finché un
documento resta nella scheda, ad esempio dopo l’inserimento dei valori, rimane
aperto. Alla fine della coda tornano i documenti saltati, poi l’elenco.

I documenti rifiutati si trovano nella scheda «Rifiutato», dove può eliminarli
definitivamente. Trascorso il periodo impostato (30 giorni per impostazione
predefinita), la conservazione ne propone la distruzione; l’eliminazione
avviene solo dopo l’approvazione.

**Riconoscimento di PDF e scansioni:** WorkDiary legge etichette e valori
anche quando si trovano in colonne separate o in una riga di intestazione
sopra la riga dei valori. Se manca la data della fattura, vale «Luogo, data»
nell’intestazione o una semplice «Data»; una data di consegna viene solo
proposta e segnalata nella finestra «Inserire i valori». Solleciti, bolle di
consegna, conferme d’ordine, preventivi ed etichette di spedizione vengono
riconosciuti come tali: l’elenco mostra «Sembra», la finestra di assegnazione
preseleziona «Non è una fattura» e i solleciti indicano le fatture interessate
con un link. Gli amministratori misurano il riconoscimento con
`incoming-invoices:measure-recognition` sui testi archiviati dei documenti.

**Ripiego IA:** se in **Amministrazione → Servizi IA** è configurata una
connessione e la funzione «Fatture in entrata: leggere i campi del documento»
è abilitata, l'IA completa solo i campi principali mancanti (numero, data,
scadenza, importi, aliquota IVA, riferimento acquirente), verificati per
formato e plausibilità, mai per le fatture elettroniche e mai senza la sua
verifica. Senza connessione il riconoscimento funziona come prima. Se a un
documento manca l'indice di testo (ad esempio dopo un guasto degli strumenti
di testo), `search:extract-texts --retry-failed` lo rilegge.

**Modelli di documento:** Tramite «Modello» nella pagina del documento
traccia, per ogni campo, un rettangolo su etichetta e valore nel documento
renderizzato (numero fattura, data, scadenza, importi, partita IVA).
L’etichetta diventa l’ancora: il valore viene letto accanto, su qualsiasi
pagina e a qualsiasi altezza si trovi, perché i blocchi dei totali si
spostano con il numero di righe. Senza etichetta la zona resta in posizione
fissa. Il rettangolo resta come tracciato e si sposta sull’ancora trovata
all’applicazione; disattivi l’ancora per zona se la posizione deve restare
fissa. Per ogni zona sceglie l’ambito (pagina fissa, prima, ultima o
qualsiasi) e può aggiungere uno schema di riga per i casi particolari
(espressione regolare sul testo del rettangolo, riga per riga; il primo gruppo
di cattura è il valore, ad esempio per estrarre un valore preciso da un
rettangolo più grande). L’editor mostra le prime tre pagine e l’ultima. Nel blocco di salvataggio
sceglie quale modello sta modificando o ne crea uno nuovo; l’elenco delle
zone diventa lo stato di quel modello, le zone rimosse spariscono al
salvataggio e il modello memorizza la forma dell’intestazione del documento
come ulteriore variante. La
prova verifica le zone tracciate sui documenti aperti della stessa forma,
senza salvare. Il fornitore del modello viene assegnato a ogni documento
riconosciuto ed è il venditore. Il modello viene salvato con un’impronta di
intestazione e piè di pagina della prima pagina; compila solo fatture, mai
solleciti o bolle di consegna dello stesso mittente, e solo valori plausibili
(nessuna percentuale come importo, nessuna data come numero). Ogni correzione
in «Inserire i valori» apprende: il valore inserito viene individuato sul
documento e memorizzato come zona insieme alla sua etichetta; dopo la seconda
corrispondenza la zona appresa vale come confermata e prevale sull’euristica.
La pagina «Modelli di documento» (da «Regole») elenca tutti i modelli con
campi, occorrenze e ultimo documento riconosciuto; lì rinomina, imposta il
fornitore, apre l’editor delle zone, avvia una prova, unisce modelli doppi ed
elimina. Le zone esistono solo per documenti PDF. Se un documento non ha
alcun numero di fattura, lo sostituisce il numero d’ordine con un avviso.

**Correggere le assegnazioni e azione di massa:** L’azione di massa richiede
una scelta; «Nuovo dai dati del documento (per controparte)» crea
un’anagrafica per controparte dal primo documento o usa una controparte
esistente con la stessa partita IVA o lo stesso nome; il contatto collettivo
sta in fondo e chiede conferma con i gruppi della selezione. Rimuova
un’assegnazione nella finestra tramite «Rimuovi assegnazione» o come azione di
massa finché il documento non è stato trasferito; spostare significa assegnare
di nuovo, anche nelle schede «Da verificare» e «Tutti». Sotto «Regole»,
«Parcheggiato al contatto collettivo» elenca i documenti del fornitore o
cliente collettivo per controparte; «Crea e sposta» crea o usa la controparte
e sposta i documenti aperti. Se è collegato un programma di contabilità
(Lexware Office, easybill, sevDesk, orgaMAX), la finestra vi cerca per e-mail e
nome e propone le corrispondenze come «Acquisisci dalla contabilità»:
l’anagrafica nasce dal contatto e viene collegata insieme al numero di
contatto. sevDesk non fornisce né e-mail né indirizzo, i fornitori orgaMAX
nessuna partita IVA. Prima di «Nuovo dai dati del documento» la finestra
avverte di anagrafiche simili; una controparte esistente con la stessa partita
IVA blocca la creazione. Se la contabilità gestisce le anagrafiche, la finestra
indica che la nuova anagrafica non viene trasferita.

**Fornitore collettivo e cliente collettivo:** per fornitori e clienti
occasionali ogni organizzazione dispone di un contatto collettivo. Il nome
della parte reale resta sul documento. Un contatto collettivo non viene mai
trasferito a un sistema contabile come contatto proprio, non può essere
unito, non riceve accesso al portale né una propria fattura. Per l’inversione
contabile (§ 13b), le operazioni intracomunitarie e i paesi terzi è bloccato:
lì serve un vero contatto aziendale.

**Controllo dell’IBAN:** se l’IBAN della fattura differisce da tutte le
coordinate bancarie registrate del fornitore, la pagina lo segnala e il
pagamento richiede una conferma. Le fatture al fornitore collettivo
richiedono sempre questa conferma. Una fattura non modifica mai i dati
anagrafici.

**Duplicati:** un contenuto di file identico viene registrato una sola volta
per organizzazione, anche tra canali diversi (un caricamento dopo una
ricezione via e-mail resta un duplicato).

**Possibile doppione:** se la stessa fattura arriva una seconda volta come
file diverso — ad esempio come PDF via e-mail e come XRechnung tramite Peppol
—, la ricezione fatture lo riconosce dal numero di fattura insieme
all’identificativo fiscale dell’emittente o alla parte assegnata. L’entrata
successiva non viene trasmessa alla contabilità finché Lei non conferma
«Nessun doppione» o la rifiuta. Il solo numero non basta: «1001» esiste presso
molti fornitori.

**Validazione e coerenza:** ogni fattura elettronica viene validata rispetto
allo schema XML e, se configurato, alle regole KoSIT (EN 16931); viene
indicato se i controlli erano disponibili. Inoltre il controllo degli
scostamenti avvisa in modo visibile — mai in silenzio — di totali
contraddittori (imponibile + imposta ≠ totale) e di imposta indicata senza
identificativo fiscale dell’emittente.

**Workflow di verifica:** un documento viene approvato, messo in domanda o
rifiutato (il rifiuto solo con motivazione). L’autorizzazione al pagamento è
possibile solo dopo l’approvazione. Ogni decisione viene registrata con
persona e orario.

**Consegna alla contabilità:** se Lexware Office, sevDesk o DATEV Unternehmen
online è collegato e lì la consegna è attivata, un documento parte non appena la sua
controparte è nota. L’approvazione resta il presupposto del pagamento, non
della consegna. Prima il sistema verifica: nessun documento non riconosciuto
senza valori, non rifiutato, indirizzato a noi, non una copia di una propria
fattura, totali coerenti e nessun contatto collettivo per l’inversione
contabile, le operazioni intracomunitarie o i paesi terzi.

- Lexware Office riceve il giustificativo «da verificare» con l’originale e,
  per una XRechnung, anche con il PDF inviato. Se lì esiste già un
  giustificativo con lo stesso numero per lo stesso contatto, viene solo
  collegato.
- Gli importi vengono inviati solo con una categoria contabile — sul
  fornitore o sul cliente, oppure come predefinita nelle impostazioni del
  plugin —, in euro e con le aliquote 0, 5, 7, 16 o 19 %, una posizione per
  aliquota — dalla fattura elettronica o dalle aliquote inserite. Altrimenti il
  giustificativo parte senza importi e la contabilità li completa in Lexware.
- DATEV Unternehmen online riceve l’originale come immagine del
  giustificativo.
- sevDesk riceve il giustificativo come bozza con l’originale; la
  contabilità lo conferma lì. sevDesk accetta un file XRechnung o ZUGFeRD
  solo dalla versione contabile 2.0; con la 1.0 viene inviato il PDF
  allegato. Se lì esiste già un giustificativo con lo stesso numero per lo
  stesso contatto, viene solo collegato; senza numero la consegna propone un
  giustificativo con la stessa data e lo stesso importo. Se manca il
  contatto, la consegna cerca una corrispondenza univoca per nome e
  altrimenti lo crea, se WorkDiary gestisce i dati anagrafici. Per ogni
  aliquota (0, 7 o 19 %) nasce una posizione con il conto contabile della
  direzione indicato nelle impostazioni del plugin. Senza conto contabile, in
  valuta estera, con altre aliquote e per inversione contabile, casi
  intracomunitari o esportazioni la consegna attende con un avviso:
  registrate allora il giustificativo in sevDesk, la consegna successiva lo
  collega tramite il numero di fattura.
- Se manca il numero di fattura, la consegna cerca in Lexware per contatto,
  data del giustificativo e importo. Una corrispondenza non viene collegata
  automaticamente: Lei sceglie «Collega a questo giustificativo» oppure «Altro
  giustificativo – crea nuovo».
- Tramite l’interfaccia non è possibile cercare i giustificativi esistenti in
  DATEV. Non invii quindi le stesse fatture anche tramite l’e-mail di
  caricamento DATEV; lì la protezione dai doppioni spetta solo alla ricezione
  fatture.
- Un giustificativo creato lì non si può più eliminare tramite l’interfaccia.
- Non invii le stesse fatture anche all’indirizzo e-mail dei giustificativi
  di Lexware: i giustificativi riconosciuti lì inizialmente non hanno numero e
  sfuggono al controllo dei duplicati.

Lo stato per destinazione è indicato nella pagina di dettaglio; le schede
«Consegna in sospeso» e «Consegna non riuscita» raccolgono ciò che è bloccato.
Il sistema ripete le consegne non riuscite ogni ora fino a cinque volte;
«Riprova» le avvia in qualsiasi momento. Senza un sistema contabile
collegato, «Trasferisci alla contabilità» registra la consegna come prova dopo
l’approvazione; una seconda chiamata non cambia nulla.

**Download XML:** l’XML della fattura può essere estratto dall’originale in
qualsiasi momento (per ZUGFeRD dall’allegato PDF). Ogni download viene
registrato con una somma di controllo come prova.

## Caso fiscale

Per le fatture in entrata la scheda **Ricezione** mostra il **caso fiscale**:
IVA a credito dalla fattura, inversione contabile secondo il § 13b UStG (comma
1 per i servizi da un altro paese UE, comma 2 p. es. per lavori edili, pulizia
di edifici, rottami, telefoni cellulari e forniture con posa di imprese
estere) o acquisto intracomunitario. WorkDiary lo determina dalla categoria IVA
della fattura elettronica (`AE` inversione contabile, `K` acquisto
intracomunitario) e dal paese del fornitore, altrimenti dall’impostazione
**Caso fiscale delle sue fatture in entrata** del fornitore – finché la fattura
non riporta imposta. **Modifica caso fiscale** lo imposta a mano;
**Automatico** torna alla determinazione. Il caso fiscale vale per la prossima
registrazione nella contabilità locale: se la fattura vi si trova già come
bozza o registrazione, scarti prima la bozza o storni la registrazione.
Un’aliquota ridotta – p. es. 7 % per l’acquisto di libri – la registri nella
finestra **Inserire i valori**; senza aliquota vale quella ordinaria.

## Documenti incorporati

Se una fattura elettronica in entrata contiene documenti giustificativi – ad
esempio un’attestazione delle prestazioni in PDF –, WorkDiary li salva come file
di accompagnamento dell’entrata e li mostra nella scheda **Documenti
incorporati**. Ogni file passa lo stesso controllo antivirus dell’originale;
WorkDiary confronta il tipo indicato con il contenuto e segnala differenze e PDF
protetti da password. I documenti oltre il limite (organizzazione, predefinito
15 MB per file, 50 MB in totale) vengono annotati solo per nome. Se la fattura
contiene un link a un documento esterno, WorkDiary lo mostra ma non lo apre mai
da solo; le piattaforme conservano spesso questi file solo 60 giorni.

Il riepilogo mostra inoltre periodo o data della prestazione e un identificativo
dell’oggetto se la fattura li contiene. Per le fatture ricevute prima di questa
funzione, il comando
`php artisan incoming-invoices:extract-documents --dry-run` estrae i
documenti in seguito (prima come prova, poi senza l’opzione).

## PDF cumulativo e GiroCode

**PDF cumulativo:** se un PDF senza dati di fattura elettronica, caricato o
ricevuto per e-mail, ha più pagine, WorkDiary verifica in background se contiene
più fatture. Indizi di una nuova fattura sono un altro numero di fattura, un
nuovo mittente (partita IVA o IBAN), «Pagina 1 di …», un blocco dei totali nella
pagina precedente e un’altra intestazione. Finché Lei non decide, trasferimento
alla contabilità e pagamento restano in attesa. **Verificare i confini** mostra
ogni pagina come anteprima e Le permette di segnare dove inizia una nuova
fattura; **Dividere** crea per ogni fattura una ricezione a sé con il proprio
PDF parziale. **È un’unica fattura** mantiene la ricezione così com’è.

L’originale resta invariato nella gestione documentale e mostra le sue parti;
ogni parte rimanda all’originale con il proprio intervallo di pagine. Ogni
parte passa per il controllo dei duplicati: viene riconosciuto lo stesso file
oppure lo stesso numero di fattura dello stesso mittente, così come un nuovo
caricamento dell’intero PDF cumulativo. Finché esistono parti,
l’originale non si può eliminare.
Si verificano PDF fino a 60 pagine; si possono dividere solo ricezioni aperte
non ancora trasferite.

**GiroCode:** se una fattura riporta un GiroCode (codice QR EPC), WorkDiary lo
legge in background — nelle prime tre pagine e nell’ultima. Se il documento
stesso non indica alcun IBAN, l’IBAN del codice viene ripreso quando le cifre
di controllo sono corrette. La scheda **GiroCode** mostra beneficiario, IBAN,
importo e causale e li confronta con la fattura: importo e nome del
beneficiario generano solo un avviso. Se l’IBAN del codice differisce dalla
fattura o dalle coordinate bancarie del fornitore, il dialogo di assegnazione
avvisa e la proposta di pagamento blocca la fattura finché una persona con
permesso di autorizzazione non conferma la differenza — coordinate bancarie
modificate sono un noto schema di frode. La conferma viene registrata e vale
solo finché IBAN e fornitore non cambiano. Se sul server manca lo strumento di
lettura (zbarimg), la scheda mostra «GiroCode non leggibile».

**Prova e nuove coordinate bancarie:** dopo la divisione, la ricezione
cumulativa resta come prova con lo stato «Divisa»; non compare in alcun elenco
di lavoro e non viene né trasferita né pagata. L’originale non si può
eliminare finché esistono parti. Si separano al massimo 30 fatture per PDF
cumulativo, e le parti nel complesso non possono diventare molto più grandi
dell’originale. Un IBAN del GiroCode viene ripreso solo finché la ricezione non
è approvata. Se per il fornitore non è registrata alcuna coordinata bancaria,
vale come nuova coordinata bancaria e deve essere confermata prima del
pagamento; entra nell’anagrafica del fornitore solo se qualcuno la inserisce lì
espressamente. Ogni conferma vale solo per l’IBAN confermato — se cambia, la
proposta di pagamento blocca di nuovo.

Se lo strumento di lettura `zbarimg` non era disponibile alla ricezione, la
scheda mostra «GiroCode non leggibile» con il pulsante «Leggi di nuovo»; dopo
l’installazione il deploy recupera la lettura dei documenti aperti (`php
artisan incoming-invoices:read-girocodes`).

## Dati obbligatori della fattura

Per le fatture che arrivano come PDF o immagine, la pagina di dettaglio
mostra la scheda **Dati obbligatori della fattura (§ 14 UStG)**: una lista di
controllo dei dati richiesti dal § 14, comma 4, della UStG — nome e
indirizzo di emittente e destinatario, codice fiscale o partita IVA
dell’emittente, data di emissione, numero della fattura, quantità e natura
della prestazione, momento della prestazione, corrispettivo per aliquota,
nonché aliquota e importo dell’imposta o l’indicazione di un’esenzione. Ogni
dato è indicato come «trovato», «non trovato» o «incerto» insieme al valore
letto. È incerta ad esempio una partita IVA con cifra di controllo errata, un
indirizzo del destinatario diverso dai Suoi dati di venditore per le fatture
elettroniche o un valore completato dall’IA. La lista non controlla
l’indicazione sull’obbligo di conservazione (solo per prestazioni a privati).

- **Fattura semplificata:** Fino a 250 € lordi il § 33 UStDV richiede solo
  nome e indirizzo dell’emittente, data di emissione, quantità e natura della
  prestazione, nonché corrispettivo e imposta in un’unica somma con
  l’aliquota o l’indicazione di esenzione. Per inversione contabile, cessioni
  intracomunitarie e importi in valuta estera vale la lista completa.
- **Autofattura:** Se il documento è intitolato «Gutschrift», la prestazione
  l’ha resa Lei; la lista controlla i ruoli di conseguenza e richiede la
  parola «Gutschrift».
- **Transizione alla fattura elettronica (§ 27, comma 38, UStG):** Per
  fatture nazionali oltre 250 € con prestazione nel 2027 la lista segnala che
  una fattura cartacea o PDF è ammessa solo se l’emittente nell’anno
  precedente ha avuto un fatturato di al massimo 800 000 € o se la fattura
  arriva tramite EDI. Per prestazioni dal 2028 avvisa. Senza data della
  prestazione conta la data della fattura.
- La lista è un’indicazione e non blocca nulla: approvazione, trasferimento e
  pagamento procedono indipendentemente. Se la detrazione dell’IVA spetta lo
  decide Lei o il Suo consulente fiscale.

La lista nasce alla ricezione dal testo che il riconoscimento legge comunque.
Se il testo manca, avvii il controllo con **Controllare i dati
obbligatori**; viene eseguito in background con i limiti del riconoscimento
del testo nel DMS (numero di pagine, dimensione del file). Se il documento
riceve una nuova versione, il controllo viene ripetuto alla successiva
apertura. Le fatture elettroniche (XRechnung, ZUGFeRD) non hanno questa
lista; i loro dati li controlla la validazione.

## Autenticità dell’e-mail di origine

Se una fattura è arrivata per e-mail — tramite la casella delle fatture o
«Acquisisci come fattura passiva» nella inbox di assegnazione —, riprende il
giudizio di autenticità dell’e-mail. L’elenco contrassegna i giudizi gialli e
rossi, la pagina di dettaglio mostra la scheda **Autenticità dell’e-mail di
origine** con i motivi. Le parti di un PDF cumulativo suddiviso ereditano il
giudizio.

- **Rosso** blocca il pagamento: la proposta di pagamento non include la
  fattura, una distinta che la contiene non può essere approvata e WorkDiary
  controlla di nuovo prima dell’esecuzione. Con il diritto «Approvare una
  distinta di pagamento» Lei rimuove il blocco tramite **Sblocca per il
  pagamento**, preferibilmente dopo aver richiamato il mittente a un numero
  che già conosce. Il motivo è obbligatorio; persona, momento e motivo
  restano nel registro della verifica di autenticità e nel registro delle
  modifiche. Lo sblocco vale solo per questo giudizio: se cambia, la fattura
  è di nuovo bloccata.
- **Giallo** è solo un’indicazione; il pagamento non è bloccato.
- Le fatture caricate e quelle ricevute prima di questo aggiornamento non
  hanno un giudizio.

## Fatture passive nella contabilità locale

- **Valori dopo l’approvazione:** Quando una fattura passiva è approvata per
  il pagamento o si trova in contabilità come bozza o registrazione, i suoi
  valori sono bloccati. Scarti prima la bozza o storni la registrazione.
- **Controllo prima del libro mastro:** Un documento in entrata che il
  trasferimento trattiene – ad esempio un duplicato, una contraddizione nei
  totali o un caso da chiarire – non può essere registrato nemmeno nella
  contabilità locale. La posta contabile ne indica il motivo.
- **Tipi di documento:** Si registrano fatture e note di credito. Solleciti,
  documenti di trasporto e offerte non compaiono nella posta contabile.
- **Nota di credito del fornitore:** Viene registrata in senso opposto a una
  fattura e riduce costo e IVA a credito. La proposta di pagamento non la
  bonifica.
- **Fornitore sulla partita:** La partita aperta di una fattura passiva indica
  il fornitore; le partite aperte si possono analizzare per fornitore.
- **Aliquota senza dettaglio:** Se la fattura indica solo netto e imposta, la
  contabilità ne ricava l’aliquota.
