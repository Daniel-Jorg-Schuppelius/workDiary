---
title: "Pagine di conoscenza"
topic: knowledge.pages
version: 2
keywords:
    - base di conoscenza
    - wiki
    - manuale
    - istruzione di lavoro
    - lettura obbligatoria
    - conferma di lettura
    - inserimento
    - glossario
    - lacuna di ricerca
    - manuale di emergenza
    - guida per immagini
    - oscurare
    - OneNote
    - versione
    - scadenza
    - radar della conoscenza
    - fonte specializzata
    - feed
audience: []
modules:
    - module.knowledge
related:
    - knowledge.collections
    - knowledge.articles
    - work-queue.overview
---

Le **pagine di conoscenza** documentano come lavora la Sua organizzazione:
istruzioni di lavoro, guide, decisioni e il manuale di emergenza. Le trova in
**Attività quotidiana** → **Conoscenza e documenti** → **Conoscenza**, scheda
**Pagine di conoscenza**.

## Strutturate come un blocco appunti

- Le **aree** sono i blocchi appunti (ad esempio «Manuale» o «IT»).
  Un'area può essere **riservata**: in tal caso la leggono solo i ruoli, i
  team e le persone selezionati.
- Le **sezioni** strutturano un'area, le **pagine** vi si trovano, le
  **sottopagine** al di sotto (fino a tre livelli).
- Il testo si scrive in Markdown – con tabelle, immagini dagli allegati
  (indirizzo immagine `anhang:file.png`), **riquadri di avviso** (`:::note`,
  `:::tip`, `:::warning`) e **sezioni espandibili** (`:::details Titolo`),
  ciascuno fino a una riga `:::`. L'HTML inserito viene mostrato come testo.

## Modifica, versioni e approvazione

1. **Modificare** apre il testo; ogni modifica salvata è una nuova
   **versione**. Se nel frattempo qualcuno ha salvato la pagina, il
   salvataggio segnala un conflitto – nulla viene sovrascritto senza avviso.
2. La **persona responsabile** **approva** la versione. Fino ad allora i
   lettori continuano a vedere l'ultima versione approvata.
3. In **Versioni** confronta due versioni riga per riga e ripristina una
   versione precedente come nuova versione.

## Mantenerla aggiornata

In **Responsabilità e collocazione** stabilisce la persona responsabile, un
**intervallo di verifica** e una **data di validità**. **Ancora valida**
conferma la pagina e imposta la prossima data di verifica. Verifiche in
scadenza, fine della validità e approvazioni in attesa compaiono nella **coda
di lavoro**; dopo la data di validità la pagina è considerata **obsoleta**.

## Lettura obbligatoria

In **Lettura obbligatoria** assegna una pagina a tutti i membri, a un ruolo, a
un team o a una persona – se desidera come parte della **lista di
inserimento**. Chi deve leggerla conferma con **Letto e compreso**; una nuova
versione approvata richiede una nuova conferma. La panoramica mostra chi ha
confermato quale versione. La Sua lettura si trova in **La mia lettura** e
nella coda di lavoro.

Con una **Scadenza (giorni)** la lettura diventa dovuta: contata
dall'assegnazione o dall'approvazione di una nuova versione, secondo il giorno
di calendario della Sua organizzazione. L'ultimo giorno della scadenza
l'applicazione invia un solo promemoria per versione; dopo, la lettura compare
come scaduta nella coda di lavoro. I responsabili vedono in **Lettura
obbligatoria scaduta** chi ha superato la scadenza. Senza scadenza non cambia
nulla.

## Radar della conoscenza

In **Fonti specializzate** (impostazioni, gruppo **Dati e interfacce**) Lei
inserisce feed RSS o Atom di editori specializzati, autorità o associazioni,
se lo desidera con termini filtro. Una volta al giorno l'applicazione consulta
le fonti attive e confronta i nuovi articoli con le **parole chiave** delle
pagine approvate. Una corrispondenza segnala la pagina come **verifica da
fare** e collega l'articolo; la persona responsabile lo vede nella coda di
lavoro e sulla pagina, nella sezione **Radar della conoscenza**.

Il radar non modifica mai una pagina da solo. Solo quando ci sono
corrispondenze aperte da **tre editori diversi** si può creare una **proposta
di modifica** – con l'elenco delle fonti o con una bozza IA, purché sia
approvata una connessione IA adatta. **Accettare** crea una nuova versione in
bozza, da approvare come ogni altra versione; **Scartare** lascia la pagina
invariata. Approvare o **Ancora valida** chiude le corrispondenze aperte.

Vengono consultati solo indirizzi http(s) raggiungibili pubblicamente, con
limiti di dimensione e di tempo. I profili di settore suggeriscono fonti
adatte; arrivano inattive e vengono consultate solo quando Lei le attiva.

## Trovare

La ricerca riguarda titolo e testo – e il **glossario**: un'abbreviazione o
un sinonimo trova anche il termine. I termini senza risultati arrivano
all'amministrazione come **lacune di ricerca**, contati senza il Suo nome. Le
pagine compaiono anche nella ricerca globale. Il contrassegno **modificata**
indica le pagine cambiate dalla Sua ultima visita.

## Collegare

Con **Collegare** associa una pagina a cliente, progetto, asset, commessa,
ticket o procedura. Per cliente, progetto e asset compare poi nel cockpit; per
commessa, ticket e procedura nella scheda **Pagine di conoscenza**. Come gli
altri contenuti, le pagine possono essere inserite in **raccolte**.

## Guide per immagini

Una **guida per immagini** è composta da passaggi con screenshot e testo. In
un passaggio inserisce contrassegni **freccia**, **numero**, **cornice** e
**testo**. **Oscurare** scrive le aree scelte nell'immagine; l'originale non
oscurato viene scartato e non è più recuperabile, nemmeno nelle versioni
precedenti. **Riprodurre** mostra la guida passaggio per passaggio.

## Manuale di emergenza e PDF

Le pagine contrassegnate per il **manuale di emergenza** lo compongono:
**Manuale di emergenza (PDF)** produce tutte le pagine di emergenza approvate
con versione, approvazione e responsabile – così è disponibile anche se l'app
non funziona. Ogni pagina si può esportare singolarmente **come PDF**.

## Cestino e importazione

Le pagine eliminate restano 30 giorni nel **cestino** e si possono
ripristinare; poi vengono eliminate definitivamente. Solo le persone
autorizzate possono eliminare definitivamente. **Importare Markdown** riprende
i file come bozze; cartelle Obsidian e blocchi appunti OneNote si riprendono
con l'importazione dell'accesso **Conoscenza** e la destinazione **Pagina di
conoscenza**.
