---
title: "Numeri di serie"
topic: serials.tracking
version: 1
keywords:
    - matricola
    - numero di matricola
    - tracciabilità
    - tracciamento dispositivi
    - passaporto del dispositivo
    - verifica autenticità
    - bloccare un dispositivo
    - dispositivo rubato
    - richiamo prodotto
    - rottamazione
    - controllo garanzia
    - ciclo di vita
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - articles.master
    - manufacturing.orders
---

I numeri di serie tracciano i singoli dispositivi lungo l'intero ciclo di
vita: ogni numero è univoco per articolo (blocco duplicati) e passa
per gli stati creato, a magazzino, riservato, spedito, reso, bloccato o
rottamato, collegato ad articolo, variante, magazzino e cliente consegnato.
La pagina di dettaglio mostra il passaporto del dispositivo (origine, ordine
di produzione, spedizione, stato), utile per verifiche di garanzia e frode;
la verifica controlla autenticità e stato di un numero inserito. Il blocco
segna un dispositivo come non disponibile ed è revocabile, la rottamazione è
definitiva; bloccare/sbloccare/rottamare richiede il permesso di
registrazione a magazzino.

Un numero di serie è univoco per articolo; lo stesso numero può esistere per due articoli. La verifica e il passaporto pubblico del dispositivo mostrano allora ogni risultato con il suo articolo. La vista di scansione e la scansione d’inventario non registrano un numero simile e chiedono il codice dell’articolo o della variante. Se un articolo assegna i numeri di serie secondo un proprio schema, il contatore salta un numero già inserito a mano.

**Stato:** Oltre agli stati citati esistono «Dal fornitore» (dopo il reso al fornitore) e «Montato» (come pezzo in un ordine di produzione). Lo sblocco ripristina lo stato che il numero aveva prima del blocco: un dispositivo spedito resta spedito. Una volta registrato il reintegro a magazzino, il numero è libero e non è più collegato al cliente precedente. Se una contro-registrazione annulla un movimento di magazzino, il numero la segue. La rottamazione in questa gestione cambia solo lo stato, non la giacenza.

**Registra numeri di serie:** Se in magazzino c’è merce senza numero, o il suo numero risulta ancora in un altro magazzino, lo inserisca con «Registra numeri di serie»: un numero per riga, con variante e magazzino. La giacenza non cambia. Può registrare al massimo tanti numeri quanti sono i pezzi di questa variante in magazzino. Un pezzo smontato o un’unità che torna dal fornitore rientra in magazzino allo stesso modo. Nel trasferimento con scansione, un numero di serie scansionato singolarmente si sposta da solo.

**Prelievo per un cliente:** Se preleva merce con numeri di serie tramite «Prelevare dal magazzino» nella scheda del cliente, scelga prima la merce dall’elenco «Merce con numeri di serie» e indichi poi tanti numeri quanti sono i pezzi. I numeri risultano quindi «Spedito» presso il cliente; il controllo della garanzia, il portale clienti e il richiamo li trovano. Con «Riportare in magazzino» sulla riga indica quali pezzi tornano; i costi del materiale diminuiscono di conseguenza. Se rimuove la riga, tornano tutti i numeri ancora presso il cliente. I prelievi più vecchi senza numeri si possono ancora riportare per intero.

**Numero all’entrata merci:** L’entrata merci registra il pezzo con il suo numero. Se questa entrata viene annullata con uno storno, il numero resta «Creato» senza magazzino.
