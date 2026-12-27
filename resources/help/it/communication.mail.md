---
title: "E-mail nella casella"
topic: communication.mail
version: 6
keywords:
    - e-mail
    - casella di posta
    - casella condivisa
    - IMAP
    - Microsoft 365
    - posta in arrivo
    - bozza
    - rispondere
    - responsabilità
    - archivio
    - postazione di lavoro
    - inviare
    - posta in uscita
    - archiviare
    - diagnostica
    - categorie
    - cartella di ricerca
    - rubrica
    - promemoria
    - invito
    - regole
    - assenza
    - delega
    - modelli
    - migrazione
audience: []
modules:
    - module.mailclient
related:
    - communication.chat
    - communication.notes
---

In „E-mail“ Lei legge e gestisce le Sue caselle di posta direttamente in
WorkDiary. Un account personale lo vede solo Lei. Una casella condivisa è
visibile solo alle persone registrate come membri; anche gli
amministratori non vi accedono senza esserne membri. Il Suo server di
posta resta responsabile della ricezione e del recapito; WorkDiary
conserva solo una copia di lavoro limitata.

## Collegare un account

Collega un account tramite Microsoft 365 oppure tramite IMAP e SMTP. Con
Microsoft 365 accede presso il fornitore; se in seguito modifica
l'indirizzo di una casella condivisa, è necessario un nuovo accesso. Con
IMAP, WorkDiary verifica il server di posta prima di collegarsi. Si
collega solo in modo cifrato e verifica sempre il certificato. I server
interni della propria rete richiedono un'autorizzazione
dell'amministrazione.

WorkDiary sincronizza le e-mail in background, a partire dal periodo che
Lei sceglie al momento del collegamento. La ricerca riguarda solo le
e-mail già sincronizzate; la pagina mostra da quando avviene la
sincronizzazione e quando è stato eseguito l'ultimo recupero. Le e-mail
non lette compaiono indipendentemente dal periodo scelto.

## Lettura e allegati

WorkDiary carica il testo di un'e-mail alla prima apertura. Le e-mail
formattate compaiono in un'area isolata: immagini esterne, script e
moduli restano bloccati. „Solo testo“ mostra solo la versione testuale.
Scarica gli allegati quando Le servono; un nome di file che simula un
altro tipo viene segnalato con un avviso. WorkDiary riconosce le e-mail
correlate dai riferimenti di risposta, non dall'oggetto.

Quando apre un'e-mail, questa risulta letta, anche presso il fornitore.
In una casella condivisa questo stato è lo stesso per tutti i membri.

## Organizzare

Contrassegnare, spostare, archiviare e „Sposta nel cestino“ agiscono
direttamente nella casella presso il fornitore. Può elaborare singole
e-mail o una selezione dall'elenco. Se il fornitore rifiuta una modifica,
la visualizzazione resta invariata e riceve un avviso. WorkDiary non
elimina mai definitivamente un'e-mail.

## Scrivere e bozze

Scrive nuove e-mail, risposte e inoltri in una finestra di dialogo. La
bozza viene salvata durante la scrittura, così può riprenderla dopo aver
ricaricato la pagina; la pagina della casella elenca le bozze aperte. Le
Sue bozze le vede solo Lei, anche in una casella condivisa. Se lavora
sulla stessa bozza in due finestre, WorkDiary La avvisa invece di
sovrascrivere senza dirlo. La Sua firma e il piè di pagina
dell'organizzazione vengono aggiunti all'invio.

## Invio e posta in uscita

Con „Invia“ WorkDiary salva la bozza e consegna l'e-mail al Suo server di
posta. Un doppio clic non invia due volte. Può inviare solo dalle caselle
per cui ha il diritto Invia; WorkDiary lo verifica di nuovo subito prima
della consegna. Con Microsoft 365 è il provider ad archiviare l'e-mail
inviata in „Inviata“; con IMAP lo fa WorkDiary.

La „Posta in uscita“ si apre dal menu della pagina della casella. Mostra
le Sue e-mail ancora in viaggio o che richiedono una Sua decisione. Se
non si può dire con certezza che un'e-mail sia partita, ad esempio dopo
un timeout, WorkDiary non la reinvia da solo. Se compare in „Inviata“,
conta come inviata. Altrimenti sceglie „Conferma come inviato“, „Invia di
nuovo“ o „Segna come evaso“. Se non riesce solo l'archiviazione in
„Inviata“, ripete soltanto quella; l'e-mail non viene inviata una
seconda volta.

## Caselle condivise

Chi gestisce una casella condivisa registra i membri e assegna
separatamente i diritti leggere, modificare, inviare e gestire. Per ogni
e-mail si può indicare chi ne è responsabile e se è evasa; ciò è
indipendente da letta e non letta. Le e-mail aperte assegnate compaiono
nell'elenco di lavoro.

Prima che Lei risponda, WorkDiary verifica se dall'apertura è cambiato
qualcosa, ad esempio la risposta di una collega o una nuova
responsabilità. Lei conferma esplicitamente l'avviso prima di inviare.

## Archiviare in una pratica

Con „Archivia“ registra un'e-mail come nota di comunicazione su un
ordine, un progetto o un cliente. WorkDiary propone destinazioni adatte
in base al mittente e ai numeri presenti nel testo. Gli allegati li
aggiunge a scelta alla nota o ai documenti. La stessa e-mail viene
registrata una sola volta per destinazione, anche se era già stata
registrata tramite la ricezione delle e-mail. Chi vede la nota vede il
testo ripreso, non la Sua casella.

## Scollegare, eliminare e diagnostica

„Scollega“ interrompe il recupero e l'invio ed elimina password e
accesso; le e-mail ancora in attesa non vengono più inviate. La copia di
lavoro resta per il momento e viene rimossa dopo 30 giorni. Un account
scollegato si può ricollegare o eliminare con „Elimina
definitivamente“; le e-mail archiviate nelle pratiche restano. Se cambia
il server o l'utente di un account, la sincronizzazione ricomincia da
capo; per un server diverso inserisce di nuovo la password.

Chi gestisce una casella ne vede lo stato in „Diagnostica“: l'ultimo e il
prossimo recupero e gli errori più recenti. Quando una persona lascia
l'organizzazione, i suoi account personali vengono scollegati; una
casella condivisa gestita solo da lei viene trasferita o sospesa finché
qualcuno non la prende in carico.

## Categorie, preferiti e cartelle di ricerca

Organizza le e-mail con categorie per casella. Con Microsoft 365 le
categorie compaiono anche in Outlook e viceversa. Su richiesta, l'elenco
mostra tutte le caselle e tutte le cartelle insieme e filtra per
categoria. Salva una ricerca come cartella di ricerca e una cartella come
preferito; solo Lei li vede. La ricerca globale trova le e-mail per
oggetto e mittente, ma solo nelle caselle di cui è membro.

## Attività e promemoria

Da un'e-mail crea un'attività o un promemoria privato. WorkDiary riprende
oggetto e testo solo se li seleziona. L'e-mail resta collegata finché
l'attività o il promemoria sono aperti; così ritrova la strada verso
l'e-mail. Un promemoria privato lo vede solo Lei.

## Rubrica e destinatari

Durante la scrittura WorkDiary propone destinatari dalla Sua rubrica,
dalla rubrica comune e, con il relativo diritto, da clienti, fornitori e
partecipanti esterni. I contatti personali li vede solo chi li ha creati,
nemmeno l'amministrazione. Con „Condividi con tutti“ un contatto passa
alla rubrica comune; se la persona vi è già presente, decide se
completare la voce o crearne una separata. Importa i contatti da vCard o
da un file CSV di Outlook o Google; prima di salvare vede un'anteprima.

Se qualcuno chiede l'accesso ai propri dati ai sensi dell'art. 15 GDPR,
nel riscontro compaiono anche le voci con il suo indirizzo e-mail delle
rubriche personali. Riceve allora una notifica senza contenuto.

## Postazione di lavoro

La barra sopra la casella collega e-mail, oggi, calendario, contatti,
elenco di lavoro e note. Da un'e-mail, „Appuntamento, attività, nota …“
crea un appuntamento, un'attività, un promemoria o una nota, oppure salva
il mittente nella rubrica; il percorso di ritorno all'e-mail viene
mantenuto. Il testo dell'e-mail viene ripreso solo se lo sceglie
espressamente.

## Inviti e riunioni

Un invito compare come scheda „Invito“ sopra il testo dell’e-mail: con
IMAP dall’allegato di calendario, con Microsoft 365 dalla richiesta di
riunione. La scheda mostra i partecipanti obbligatori e facoltativi, le
sale con la loro occupazione, le Sue sovrapposizioni e, con un
collegamento al calendario Microsoft 365, la disponibilità di colleghe e
colleghi. Le riunioni online sono contrassegnate per fornitore.

„Accetta“, „Provvisorio“ e „Rifiuta“ aprono una finestra di dialogo.
Mostra che cosa succede nel calendario, e Lei sceglie la casella di
posta per la risposta. La risposta va all’organizzatore come risposta di
calendario; se non ne invia nessuna, l’organizzatore non viene a saperlo.
L’appuntamento viene creato come appuntamento privato nel Suo
calendario, le serie con le loro eccezioni, con promemoria come per i
Suoi appuntamenti. Una versione più recente dell’organizzatore la
recepisce rispondendo di nuovo; le versioni più vecchie non cambiano
nulla. „Applica annullamento“ segna l’appuntamento o una singola
occorrenza di una serie come annullato. Se il calendario non può
riprendere tutte le date di un invito, la scheda le indica; le inserisca
in tal caso manualmente.

Solo le e-mail dell’organizzatore al cui invito ha risposto modificano
l’appuntamento. Se una modifica arriva da un altro mittente, compare un
avviso. Se un altro sistema gestisce il Suo calendario o Lei non può
creare appuntamenti propri, viene inviata solo la risposta.

## Testo formattato e modelli

Nella finestra di scrittura può usare grassetto, corsivo e sottolineato,
elenchi e link. I link sono possibili solo con „https:“ o „mailto:“. Il
contenuto incollato viene ripulito, e la parte di solo testo dell’e-mail
la crea WorkDiary stesso.

I modelli si inseriscono durante la scrittura. I modelli personali li
vede solo Lei; i modelli condivisi li gestisce chi ha il diritto di
fatturazione. Gli allegati di un modello vengono copiati nella bozza. I
segnaposto vengono compilati per il primo destinatario, se è un cliente
che Lei può vedere.

Priorità e conferma di lettura si scelgono per ogni e-mail. Se arriva
una conferma lo decide il destinatario. Se qualcuno Le chiede una
conferma di lettura, WorkDiary non risponde mai da solo.

## Invia più tardi e Annulla

Con „Invia più tardi“ sceglie un orario di invio nella Sua ora locale, al
massimo un anno in anticipo. Fino ad allora l’e-mail resta nella posta in
uscita e la bozza è bloccata; l’invio si annulla nella posta in uscita.
Se un’e-mail pianificata è in ritardo di oltre 24 ore, ad esempio dopo
un guasto, WorkDiary non la invia più da solo; la posta in uscita la
mostra perché Lei decida. Se perde il diritto Invia, non partono
nemmeno le Sue e-mail pianificate.

Dopo „Invia“ ha 10 secondi per „Annulla“. Poi l’e-mail è presso il
server di posta e non esiste richiamo.

## Regole e azioni rapide

Le regole si impostano nel menu della pagina della casella sotto „Regole
e azioni rapide“. Una regola agisce da sola dopo ogni sincronizzazione
sulle nuove e-mail della posta in arrivo, a partire dal salvataggio.
Un’azione rapida è personale e viene eseguita solo quando Lei la attiva
su un’e-mail.

Le condizioni verificano mittente, destinatario, oggetto e la presenza
di un allegato; devono valere tutte o almeno una. Come effetto una
regola archivia l’e-mail nel fascicolo di un cliente o di un progetto,
crea un’attività, la inoltra, imposta una categoria, la assegna in una
casella condivisa, la contrassegna, la sposta o la archivia. L’inoltro
richiede il diritto Invia. „Nessun’altra regola dopo“ chiude la catena,
come una regola che sposta l’e-mail.

La prova a vuoto mostra le corrispondenze tra le ultime 200 e-mail della posta in
arrivo, senza modificare nulla. Ogni regola indica se viene eseguita in
WorkDiary o presso il fornitore; le regole del fornitore qui sono solo
in lettura e per IMAP non sono disponibili. Un’e-mail viene archiviata
una sola volta per fascicolo, che sia tramite regola o azione rapida.
Non si inoltra mai all’indirizzo della casella stessa, e una regola
salta le e-mail inviate da Lei. Una regola viene eseguita con i Suoi
diritti; senza accesso resta sospesa, e gli errori compaiono nella
colonna „Esecuzioni“.

## Assenza

La risposta automatica di assenza di una casella personale Microsoft 365
si imposta sotto „Assenza“ nel menu della pagina della casella. Alla
prima attivazione Microsoft chiede una volta il Suo consenso per le
impostazioni della casella. Da WorkDiary un’assenza ha sempre un inizio
e una fine; viene mostrato lo stato effettivo presso il fornitore. Se
nel frattempo qualcuno ha modificato la risposta in Outlook, riceve un
avviso invece di una sovrascrittura silenziosa. Viene mostrata anche
un’automazione ferie attiva.

Nella pagina delle categorie può riprendere con Microsoft 365 i colori
delle Sue categorie di Outlook.

## Deleghe

Sotto „Deleghe“ nel menu della pagina della casella concede una delega
per una casella condivisa o per il Suo calendario. In una casella la
persona delegata riceve al massimo i diritti Leggere, Modificare e
Inviare, mai Gestire; nel calendario sceglie Lei l’ambito. Una scadenza
è obbligatoria, al massimo 366 giorni, e la delega vale fino alla fine
del giorno scelto. „Terminare“ ha effetto immediato per entrambe le
parti. Una delega nell’area del personale non dà diritti su posta o
calendario.

## Migrazione ed esportazione

Sotto „Migrazione ed esportazione“ nel menu della pagina della casella
riprende i dati dal Suo programma precedente: e-mail (.eml, .msg, .mbox o
ZIP), contatti (vCard o CSV), calendario (ICS), attività (CSV di Outlook o
ICS) e note (TXT o ZIP). Un’anteprima mostra prima tutte le voci;
deseleziona ciò che non va ripreso, salva la selezione e avvia il
trasferimento. Le voci già presenti vengono saltate: le e-mail in base al
loro identificativo, gli appuntamenti e le attività da ICS in base
all’UID, i contatti in base a e-mail o nome.

Le e-mail vanno direttamente nella cartella scelta presso il fornitore.
Microsoft 365 non offre un modo per farlo; lì riprende le e-mail tramite
IMAP o in Outlook. Se la connessione si interrompe, il trasferimento si
ferma e „Riprendi“ continua dallo stesso punto. Le voci non riuscite
sono elencate con il motivo; „Riprova le voci non riuscite“ ripete solo
quelle.

Un file .mbox contiene un’intera cartella, ad esempio da Thunderbird o da
un’esportazione Google; ogni e-mail diventa una voce a sé. Thunderbird
salva le cartelle come file senza estensione nella cartella del profilo
(ad esempio „Inbox“): copi il file e aggiunga „.mbox“ al nome. Un’e-mail
troppo grande o danneggiata compare con il motivo nell’anteprima; le
altre vengono comunque trasferite. WorkDiary non legge file PST; salvi
prima le e-mail in Outlook come .msg o .eml.

Le attività diventano promemoria privati. Da un file .ics WorkDiary
riprende le attività (VTODO) con scadenza e stato di completamento;
priorità e categorie compaiono nel testo della nota. Una scadenza alle
23:59:59 vale come „in scadenza quel giorno“. Gli appuntamenti dello
stesso file si trasferiscono in „Appuntamenti“. Outlook stesso non
esporta le attività come .ics; questi file nascono ad esempio con
Outlook CalDav Synchronizer o in Thunderbird.

L’esportazione raccoglie le e-mail di una cartella nel periodo scelto
come file .eml in uno ZIP. Contatti e calendario si esportano tramite la
rubrica e l’abbonamento al calendario. I file caricati sono conservati
cifrati ed eliminati 30 giorni dopo la conclusione, i trasferimenti non
conclusi dopo 14 giorni senza modifiche.
