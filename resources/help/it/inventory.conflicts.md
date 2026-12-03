---
title: "Conflitti con sistemi esterni (giacenze)"
topic: inventory.conflicts
version: 5
keywords:
    - differenza di giacenza
    - errore di sincronizzazione
    - sincronizzazione fallita
    - gestionale
    - ERP
    - registrazione di compensazione
    - allineare giacenze
    - dati non allineati
audience:
    - admin
    - geschaeftsfuehrung
    - teamleitung
modules:
    - module.lager
related:
    - inventory.stock
    - warehouses.manage
---

Se un sistema esterno detiene la titolarità delle giacenze (ad esempio
un gestionale di magazzino), WorkDiary vi rispecchia ogni movimento di
magazzino registrato localmente. Questa pagina mostra i casi in cui il
rispecchiamento è definitivamente fallito — sono il luogo per la
rielaborazione di merito.

**Trasferimento con idempotenza:** ogni movimento genera al massimo un
incarico di consegna in una coda persistente. Se la stessa operazione
viene avviata più volte, nasce comunque un solo trasferimento — le
registrazioni doppie nel sistema esterno sono così escluse. Gli errori
temporanei vengono ritentati automaticamente.

**Quando nasce un conflitto:** se la consegna di un movimento fallisce
definitivamente — ad esempio perché il sistema esterno la rifiuta —
nasce un conflitto. La registrazione locale resta valida, ma la
giacenza esterna diverge. Ogni conflitto compare qui con il riferimento
al movimento sottostante e attende una decisione consapevole.

**Risoluzione:** per ogni conflitto esistono due vie. *Mantenere lo
stato locale* accetta espressamente la divergenza e chiude il conflitto
senza ulteriori registrazioni — sensato quando lo stato locale è
corretto nel merito. *Compensare* pareggia il movimento locale con una
contro-registrazione di pari importo nella stessa giacenza. Non si
elimina mai a posteriori né si esegue un rollback tecnico; il giornale
di magazzino resta senza lacune e ogni decisione viene registrata con
persona e momento.

**Permessi e filtri:** la scheda «Conflitti» nella barra delle schede del
magazzino mostra il numero di conflitti aperti. Per la consultazione è
sufficiente il permesso di lettura delle giacenze; la risoluzione richiede
il permesso di registrazione, perché la compensazione è una vera
registrazione di magazzino. L'elenco può essere filtrato per conflitti
aperti o per tutti i conflitti.

I conflitti aperti dovrebbero essere verificati tempestivamente: finché
esistono, la giacenza locale e quella esterna divergono — con
conseguenze su disponibilità, proposte d'ordine e valorizzazione.

**Valorizzazione della compensazione:** la contropartita nella giacenza propria libera è valorizzata. Un prelievo compensato rientra al suo costo unitario, così il valore di magazzino torna quello di prima; senza valore di costo vale il prezzo d'acquisto, altrimenti la media. Un'entrata compensata esce secondo il metodo di valorizzazione. Le contropartite in altri stati e nella giacenza di terzi restano senza valore.

**Numero di serie nella compensazione:** se il movimento riporta un numero di serie, lo riporta anche la contropartita. Se il pezzo è rientrato dopo un prelievo che viene stornato, la contropartita viene rifiutata: altrimenti il numero di serie sarebbe due volte in giacenza. In questo caso mantenga lo stato locale oppure corregga la giacenza manualmente.

**Numeri di serie:** Se al movimento appartiene un numero di serie, il suo stato segue la contro-registrazione: un pezzo rottamato o reso è poi di nuovo «In magazzino». Se la contro-registrazione annulla un’intera consegna, vale per tutti i suoi numeri; per una parte della consegna restano «Spedito», perché non si sa quale pezzo sia tornato.

**Trasferimenti bloccati:** Se l’operazione di un trasferimento va persa o non c’è un plugin adatto, nasce comunque un conflitto, al più tardi dopo un giorno. Sotto lo stato si legge se il trasferimento sicuramente non è arrivato o se non è chiaro. Se non è chiaro, verifichi nel sistema esterno prima di uno storno, altrimenti la quantità lì manca due volte o figura due volte.

**Più numeri di serie:** Un movimento di più pezzi (prodotto finito, consegna, consumo) conosce i suoi numeri; lo storno li riprende insieme. Se viene annullata un’entrata, tutti i suoi pezzi devono essere ancora in magazzino: un pezzo già consegnato, montato o spostato non viene scaricato una seconda volta. Dopo resta solo il numero («Creato»); se il pezzo arriva comunque, l’entrata merci lo accetta di nuovo. Per le registrazioni di versioni precedenti i numeri di un movimento non sono registrati.
