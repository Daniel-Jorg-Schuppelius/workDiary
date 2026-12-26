---
title: "Computi metrici GAEB"
topic: boq.overview
version: 4
keywords:
    - computo metrico
    - importare computo
    - esportare computo
    - GAEB DA XML
    - X83
    - X86
    - gara
    - capitolato
    - misurazioni
    - contabilità lavori
    - varianti
    - prezzo unitario
audience: []
modules:
    - module.bau
related:
    - projects.manage
    - invoices.manage
---

I computi metrici (LV, Leistungsverzeichnisse) rappresentano in forma
strutturata le prestazioni edili — dall'interscambio dati GAEB
importato, passando per misurazioni e calcolo, fino all'esportazione
dello stato attuale.

**Import con preflight:** vengono letti file GAEB-DA-XML della
versione 3.x nelle fasi di scambio da X81 a X86 (computo metrico,
preventivo di costo, richiesta di offerta, presentazione dell'offerta,
offerta alternativa, conferimento dell'incarico). Prima della
scrittura, un preflight verifica versione, fase di scambio, struttura,
univocità dei numeri d'ordine nonché la plausibilità di quantità e
unità. I rilievi bloccanti generano soltanto un protocollo di
importazione — non viene scritto nulla. Una reimportazione in un
computo esistente si interrompe se sovrascriverebbe posizioni con
riferimenti di esecuzione o di contabilizzazione.

**Struttura e stati dei prezzi:** un computo è composto da testata,
sezioni gerarchiche con numeri d'ordine e posizioni con testo breve e
testo esteso, quantità, unità e prezzo unitario. Ogni importazione
deposita snapshot dei prezzi, cosicché gli stati di prezzo precedenti
restano tracciabili. Un computo può essere assegnato a un progetto; le
posizioni possono essere collegate ad articoli o materiali.

**Misurazioni e calcolo consuntivo:** gli avanzamenti vengono
registrati in modo additivo per posizione (quantità, fonte, nota). Le
posizioni con la prima misurazione passano automaticamente a «in
lavorazione». Il calcolo consuntivo mette a confronto il previsto
(quantità prevista × prezzo unitario), l'effettivo (quantità misurata
× prezzo unitario), la prestazione residua e il grado di avanzamento —
è un'analisi e non sostituisce la fatturazione.

**Workflow:** il computo e le singole posizioni attraversano
transizioni di stato direzionate, dalla gara d'appalto attraverso
offerta e incarico fino a esecuzione e chiusura; i salti non validi
vengono respinti. Le varianti in corso d'opera vengono gestite come
posizioni proprie; la vista della prestazione residua mostra ciò che è
ancora aperto.

**Export:** lo stato attuale del computo può essere scaricato come
GAEB-DA-XML in una fase di scambio selezionabile (predefinita:
conferimento dell'incarico). L'esportazione è deterministica e viene
protocollata con hash del contenuto — lo stesso stato produce in modo
riproducibile lo stesso hash.

Se il computo è arrivato in GAEB 90, GAEB 2000 o come DA11, torna in quel
formato, con la stessa struttura dei numeri di posizione. «Come DA XML» lo
scarica invece come DA XML; è utile anche quando un numero di posizione è
troppo lungo per il vecchio formato.

## Premesse e controllo prima della consegna

Se il file GAEB contiene **premesse** (testi contrattuali prima delle voci), la vista del computo le mostra in una sezione espandibile, un testo per blocco e invariato come fornito. Una reimportazione le sostituisce con quelle del file. Vengono lette da GAEB 90 e da DA XML (testi aggiuntivi del blocco di aggiudicazione).

Il **controllo prima della consegna** segnala inoltre le voci con prezzo in una valuta diversa da quella del computo e un’IVA che non corrisponde all’aliquota sul totale netto o che, sommata a esso, non dà il totale lordo (al centesimo).

## Commenti dell’offerente

Nella richiesta di offerta il committente stabilisce se gli offerenti possono commentare le voci. La vista del computo mostra cosa indica il file. Se i commenti non sono ammessi, l’importazione non ne riprende nessuno (il protocollo d’importazione ne indica il numero) e l’offerta non ne contiene. Reimportare l’offerta non modifica quanto stabilito nella richiesta.

## Avanzamento con documento e rilievi dell’importazione

Oltre all’inserimento rapido della quantità, l’icona del metro a nastro di una voce apre la finestra **Segnalare l’avanzamento**. Lì Lei sceglie in aggiunta un **consumo di materiale** del progetto oppure un **verbale** del progetto. Il documento scelto determina l’origine della segnalazione e vi resta collegato; la finestra mostra le segnalazioni precedenti con il loro riferimento. Un consumo di materiale può essere assegnato a una sola voce; i suoi costi vengono attribuiti a questa voce nella valutazione di redditività. Per la sola attribuzione dei costi inserisca la quantità 0.

Lo **storico delle importazioni** mostra i rilievi di ogni esecuzione. Una reimportazione rifiutata vi compare con lo stato «conflitto» e indica, per ogni voce protetta, quantità e prezzo unitario esistenti accanto ai valori del file. Non modifica nulla nel computo stesso.

Anche il verbale stesso offre nel menu **Segnalare l’avanzamento di una voce del computo** se il progetto del verbale ha un computo con voci aperte. La segnalazione riceve l’origine «verbale» e rimanda a questo verbale.
