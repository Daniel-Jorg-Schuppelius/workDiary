---
title: "Inventario"
topic: inventory.counts
version: 5
keywords:
    - conta fisica
    - inventario fisico
    - inventario a rotazione
    - inventario annuale
    - conteggio magazzino
    - foglio di conteggio
    - contare la merce
    - differenze inventariali
    - registrare differenze
    - classe ABC
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - warehouses.manage
    - articles.master
---

In questa pagina esegue gli inventari per singolo magazzino: può aprire un
inventario completo o un conteggio ciclico parziale per classe ABC che
include solo le varianti in scadenza. Nella vista di dettaglio registra le
quantità contate per riga, anche tramite scansione; finché l'inventario è
aperto i risultati restano modificabili. La registrazione delle differenze
crea scritture di rettifica nello stock e chiude l'inventario: l'azione
richiede un permesso di approvazione dedicato e non è reversibile, verifichi
quindi i valori contati prima di applicare le differenze.

## Conteggio in unità e approvazione

Se un articolo ha altre unità, la quantità contata può essere inserita in una di esse per riga nell’elenco di conteggio, durante la scansione e nel conteggio mobile; viene salvata nell’unità base. Contare e approvare sono diritti distinti. Se l’approvazione a quattro occhi è attiva, le differenze a partire dalla soglia non vengono approvate da chi le ha contate.

**Contare offline con un’unità:** anche senza rete la vista mobile conta nell’unità scelta (ad esempio cartone). All’invio il server la converte nell’unità base, esattamente come online.

## Concludere, riaprire o annullare il conteggio

**Concludere il conteggio** blocca le quantità contate per la verifica; dopo non si può più registrare nulla. Chi approva le differenze può **riaprire il conteggio** per correggere, registrare le differenze o **annullare l'inventario**: un inventario annullato non registra nulla. Il passaggio di verifica è facoltativo; l'approvazione è possibile anche direttamente dal conteggio.

**Differenze valorizzate:** le differenze nella giacenza propria libera sono valorizzate. Un'eccedenza entra come un'entrata manuale (prezzo d'acquisto della variante, altrimenti media del magazzino), un ammanco esce secondo il metodo di valorizzazione — con FIFO e FEFO dagli strati più vecchi o con la scadenza più vicina, con il costo medio ponderato al prezzo medio. Le differenze nella giacenza prenotata o bloccata e nella giacenza di terzi non modificano il valore di magazzino. L'approvazione a quattro occhi misura il valore così registrato; se scatta, non viene registrato nulla.

**Lotto, ubicazione e proprietario:** l’elenco di conteggio riporta, per variante, una riga per ogni lotto, ubicazione e – per il materiale del cliente – proprietario con giacenza; una variante in tre lotti compare in tre righe. La differenza di una riga viene registrata esattamente con queste caratteristiche; la giacenza per lotto e per ubicazione corrisponde poi al conteggio. La giacenza senza lotto o senza ubicazione ha una riga propria. Con la scansione, un codice lotto raggiunge la riga del suo lotto. Se una variante si trova in più lotti o ubicazioni, l’inventario non accetta una scansione senza lotto: inserisca allora la quantità nella riga corrispondente dell’elenco di conteggio. I conteggi aperti prima di questa regola mantengono le loro righe senza lotto e ubicazione.

**Un conteggio per giacenza:** in un magazzino può essere aperto un solo inventario della stessa giacenza. Un inventario completo si può aprire solo quando nessun conteggio del magazzino è più aperto; un ciclo solo quando nessun conteggio aperto comprende le stesse varianti. Due cicli su varianti diverse procedono in parallelo. Registri le differenze del conteggio aperto o lo annulli (diritto di approvazione); i conteggi aperti compaiono nell’elenco indipendentemente dal periodo scelto. Il ciclo pianificato salta le varianti in corso di conteggio. Se da prima sono ancora aperti due conteggi della stessa giacenza, la seconda approvazione registra solo ciò che la prima non ha già registrato; l’elenco di conteggio mostra la differenza rimanente. Se non è possibile attribuirla a causa di altri lotti, ubicazioni o proprietari, non viene registrato nulla: annulli allora l’inventario e conti di nuovo.
