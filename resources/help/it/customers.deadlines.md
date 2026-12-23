---
title: "Scadenze dei clienti"
topic: customers.deadlines
version: 2
keywords:
    - Scadenze dei clienti
    - Scadenze
    - Dichiarazione IVA periodica
    - Proroga permanente
    - Ritenute sui salari
    - Elenco riepilogativo
    - Dichiarazione annuale
    - Prospetto dei contributi
    - Visita di consulenza
    - Ambito dei servizi
    - Pubblicazione
    - Deposito
    - Bilancio d’esercizio
    - Avviso fiscale
    - Termine di ricorso
    - Notifica
    - Scadenza personalizzata
audience: []
related:
    - contacts.manage
    - work-queue.overview
    - delegations.manage
    - accounting.filings
---

Alcune scadenze non dipendono da un contratto ma dalle caratteristiche del
cliente e dalla legge: la dichiarazione IVA periodica di un cliente dello
studio, il prospetto dei contributi di un cliente paghe, la visita di
consulenza di un cliente dell’assistenza. workDiary calcola queste **scadenze
dei clienti** dalle caratteristiche e dall’ambito dei servizi del cliente,
avvisa per tempo e le spunta non appena l’ordine corrispondente è completato.
L’interfaccia dice «cliente»; in workDiary «mandante» indica l’organizzazione.

## Set di regole

Un **set di regole** contiene le norme di legge di un settore. È attivo quando
lo porta il profilo di settore o quando lo attivate in **Scadenze dei clienti ›
Impostazioni**.

- **Consulenza fiscale:** dichiarazione IVA periodica (10° giorno dopo il
  periodo, un mese dopo con proroga permanente), acconto speciale (10 febbraio
  per chi dichiara mensilmente con proroga), ritenute sui salari (10° giorno,
  mai prorogate), elenco riepilogativo (25° giorno, mai prorogato),
  dichiarazioni annuali per imposta in base all’ambito dei servizi (con
  consulente fino a fine febbraio del secondo anno successivo, altrimenti 31
  luglio; termini transitori fino al 2024) e – con il servizio **paghe** –
  prospetto e scadenza dei contributi previdenziali (terzultimo giorno
  lavorativo bancario, prospetto due giorni lavorativi bancari prima). Se una
  scadenza fiscale cade di fine settimana o in un giorno festivo **nella sede
  dell’ufficio delle imposte**, vale il giorno lavorativo successivo; con più
  casse malattia vale la data più vicina fra tutti i Land.
- **Assistenza domiciliare:** visita di consulenza ai sensi del § 37 c. 3 SGB
  XI – obbligatoria solo con l’assegno di cura e grado da 2 a 5, una volta a
  semestre; con grado 4 e 5, su richiesta, una volta a trimestre. workDiary
  legge il grado dalla classificazione del cliente.

## Gestire le caratteristiche

Nel **cockpit del cliente**, la scheda **Scadenze dei clienti** mostra le
caratteristiche e le prossime scadenze aperte. **Caratteristiche delle
scadenze** apre la finestra, precompilata come la versione in vigore («come
l’anno scorso»). Una modifica vale dal giorno scelto e chiude la versione
precedente; le scadenze passate conservano la loro base. workDiary ricalcola
poi solo le scadenze **aperte**; quelle completate, prorogate o richieste in
anticipo restano invariate. Nulla di quanto scaduto prima dell’inizio della
prima versione viene creato.

Se manca il **Land dell’ufficio delle imposte** o degli enti di riscossione,
workDiary usa la regione dei festivi dell’organizzazione e segnala la scadenza.

In **Ambito dei servizi** compaiono i servizi del cliente (tipo di voce e
gruppo di prodotti, obbligatorio o facoltativo, tipo di periodo, validità). Il
set consulenza fiscale ne ricava le dichiarazioni annuali e le paghe; il piano
dei servizi li mostra per periodo.

Con la matita si modifica un servizio: gruppo di prodotti, obbligatorio o
facoltativo, tipo di periodo, validità e nota, anche in seguito. Un campo
«Valido fino al» vuoto riapre un servizio terminato. Il tipo di voce si può
cambiare solo finché nulla dipende dal servizio. **Elimina** è pensato per gli
errori di battitura ed è possibile solo finché nessun ordine, nessuna
indicazione del piano dei servizi e nessuna scadenza evasa o elaborata deriva
dal servizio; altrimenti **termini** il servizio. Dopo ogni modifica workDiary
ricalcola le scadenze aperte del cliente.

## Lavorare sulle scadenze

Un clic su una scadenza la apre con la cronologia. Può segnarla come
**completata**, **prorogarla** (nuova data e motivo), indicarla come
**richiesta in anticipo** (l’ufficio delle imposte vuole la dichiarazione
prima, § 149 c. 4 AO), dichiararla **non dovuta** o **riaprirla**. Un ordine
completato con periodo completa da sé la scadenza corrispondente, ad esempio un
ordine **visita di consulenza** 2026-H1 la visita del primo semestre o un
ordine **paghe** di marzo la dichiarazione dell’imposta sui salari e le
scadenze contributive di marzo. Se il cliente dichiara questa imposta per
trimestre o per anno, nessun ordine mensile completa la scadenza: la segni a
mano oppure usi un ordine **dichiarazione anticipata** con il gruppo di
prodotti imposta sui salari per il trimestre.

## Pubblicazione del bilancio d’esercizio

Il set di regole consulenza fiscale gestisce la **pubblicazione** del
bilancio d’esercizio per i clienti obbligati: società di capitali e società
di persone commerciali senza persona fisica come socio illimitatamente
responsabile (§ 264a HGB, ad es. una GmbH & Co. KG). Il termine scade **un
anno dopo la data di chiusura** (§ 325 co. 1a HGB), anche se quel giorno è
sabato, domenica o festivo: workDiary non lo sposta. Una chiusura al 29.02.
scade il 28.02. dell’anno successivo. Le microimprese **depositano** invece
di pubblicare (§ 326 co. 2 HGB); il termine si chiama allora «deposito» ed è
lo stesso.

Lo determinano le caratteristiche **Soggetta a pubblicazione**, **Classe
dimensionale** e **Data di chiusura** (GG.MM, vuoto 31.12.). Se «Soggetta a
pubblicazione» resta vuoto, workDiary riconosce una società di capitali solo
quando è certo – da un numero del registro delle imprese della sezione B
(HRB) o dalla forma giuridica alla fine del nome (GmbH, UG
(haftungsbeschränkt), AG, SE, KGaA) – e solo se il cliente ha la prestazione
**bilancio d’esercizio**. workDiary non riconosce da sé una GmbH & Co. KG:
scelga lì «Società di persone commerciale ai sensi del § 264a HGB». La
pubblicazione si segna come eseguita a mano.

## Avvisi fiscali e termine di ricorso

**Registrare avviso fiscale** nella panoramica o nel cockpit del cliente apre
una finestra: tipo di imposta (i gruppi di prodotti dell’organizzazione),
periodo, data dell’avviso, giorno di **consegna alla posta o messa a
disposizione** (vuoto: data dell’avviso) e una nota. workDiary calcola:

- la **notifica** il quarto giorno dopo la consegna alla posta (§ 122 co. 2 e
  2a AO; per gli avvisi spediti fino al 31.12.2024, il terzo giorno). Se cade
  di sabato, domenica o in un giorno festivo, è il giorno lavorativo
  successivo;
- la **fine del termine di ricorso** un mese dopo la notifica (§ 355 co. 1
  AO), nel giorno con lo stesso numero o – se manca – a fine mese, spostata al
  giorno lavorativo successivo.

I festivi valgono presso la sede dell’ufficio delle imposte secondo le
caratteristiche, altrimenti quelli della regione dell’organizzazione (la
scadenza viene allora segnalata). Il termine di ricorso è una scadenza nello
stesso registro di tutte le scadenze dei clienti – con calendario, lavoro da
svolgere, promemoria e allerta precoce. Sulla scadenza workDiary mostra il
calcolo, ad es. «Consegna 27.11.2025 · notifica 01.12.2025 (regola dei
quattro giorni) · fine 02.01.2026 invece del 01.01.2026 a causa di
Capodanno». Su richiesta viene creato un **incarico di verifica** «Verificare
avviso fiscale» per il cliente e la persona responsabile, in scadenza
all’inizio del preavviso.

Se l’**archiviazione e-mail** riconosce un avviso fiscale in un allegato
archiviato, il suo registro offre **Registrare avviso fiscale** già
compilato. workDiary legge solo il testo già riconosciuto in background e non
registra mai nulla da sé.

## Scadenze personalizzate

**Scadenza personalizzata** crea una scadenza libera: cliente, titolo, data,
preavviso in giorni (vuoto: valore dell’organizzazione), persona responsabile
e nota. Anch’essa fa parte del registro. Il ricalcolo dei set di regole non
tocca gli avvisi fiscali né le scadenze personalizzate.

## Panoramica, promemoria e sostituzioni

- **Scadenze dei clienti** elenca tutte le scadenze con semaforo, filtri per
  set di regole, tipo, responsabile e stato, ed esportazione CSV o Excel. Mostra
  le scadenze del periodo dell’intestazione; quelle precedenti restano visibili
  finché sono aperte.
- La **persona responsabile** riceve un promemoria raggruppato quando le
  scadenze entrano nel preavviso (7 giorni predefiniti, regolabili per set) e
  un altro quando sono superate. Le scadenze fino al fine settimana e quelle
  superate compaiono nella sua **coda di lavoro** e nel **calendario**.
- Durante una **sostituzione**, chi sostituisce vede queste scadenze e
  promemoria con l’indicazione «In sostituzione di …». In caso di uscita o
  passaggio definitivo, la responsabilità passa al successore.

Possono vedere le scadenze le persone con il permesso **Visualizzare le
scadenze dei clienti**; caratteristiche, servizi e tutte le scadenze li gestisce
chi ha **Gestire le scadenze dei clienti e le relative caratteristiche**. La
persona responsabile lavora sulle proprie scadenze anche con il permesso di
lettura.

## Scadenze nel portale clienti

Nelle impostazioni delle scadenze dei clienti scelga in **Mostrare nel portale
clienti** quali tipi di scadenze i clienti vedono in **In programma**. Per
impostazione predefinita nessuno. I clienti vedono solo le proprie scadenze
aperte dei tipi scelti e solo con l’abilitazione dell’area «In programma»; gli
avvisi fiscali e le scadenze personalizzate non vi compaiono.

## Cosa workDiary non fa

Non trasmette nulla a ELSTER, DATEV o alle casse di assistenza e non tiene la
contabilità dei clienti. Le scadenze concordate restano obblighi contrattuali,
quelle delle apparecchiature piani di controllo.

workDiary non pubblica bilanci presso il registro delle imprese e non
presenta ricorsi; registra un avviso fiscale solo se lo fa Lei.
