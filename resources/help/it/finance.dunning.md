---
title: "Solleciti"
topic: finance.dunning
version: 3
keywords:
    - sollecito di pagamento
    - lettera di sollecito
    - livello di sollecito
    - spese di sollecito
    - interessi di mora
    - fatture scadute
    - fatture insolute
    - recupero crediti
    - ritardo di pagamento
    - periodo di tolleranza
    - messa in mora
audience:
    - admin
    - buchhaltung
modules:
    - module.finance
related:
    - invoices.manage
    - finance.reconciliation
    - finance.open-times
    - admin.text-blocks
---

I solleciti seguono le **fatture non pagate** in un massimo di tre livelli.
Due strade: il **sollecito singolo** dalla fattura e la **procedura di
sollecito**, che raccoglie in un colpo solo tutte le partite scadute.

## Che cos’è un sollecito — e che cosa non è

Un sollecito è una **lettera, non un documento contabile**. Non genera
**alcuna scrittura** né una nuova fattura; cambia solo lo stato di sollecito
della fattura esistente. Questo conta per la riconciliazione: l’importo
aperto resta lo stesso, anche dopo il terzo livello.

**Gli interessi di mora si indicano, non si registrano.** Se
nell’organizzazione è impostato un tasso maggiore di zero, il sistema lo
calcola giorno per giorno dalla scadenza (base 365 giorni) e lo espone nella
lettera. Se e quando venga effettivamente preteso lo decide la contabilità —
per questo non ne nasce alcun credito.

## Livelli e tolleranza

Giorni di tolleranza, spese e termine di pagamento per livello provengono
dalle impostazioni dell’organizzazione. La tolleranza evita che una fattura
venga sollecitata il giorno dopo la scadenza mentre il bonifico è ancora in
viaggio.

## Prima di sollecitare

Controlli la **riconciliazione bancaria**. Il sollecito evitabile più
frequente arriva a chi ha già pagato da tempo — l’incasso semplicemente non
era ancora stato abbinato.

## Testi del sollecito

Introduzione e chiusura della lettera di sollecito e il testo dell'e-mail provengono dai
blocchi di testo del tipo di documento **Sollecito**. Un blocco può valere per un solo
livello. Nella finestra di sollecito di una fattura i testi si possono modificare;
l'esecuzione massiva usa i blocchi standard del livello corrispondente. Senza blocchi di
testo resta il testo standard precedente.

## Blocco sollecito

Una fattura con **blocco sollecito** non viene sollecitata né singolarmente né
in un ciclo di solleciti. Il blocco nasce in tre modi: a mano con un motivo
sulla fattura, tramite **Contrassegna come contestata** sulla partita aperta e
con uno **Stralcio** del credito come inesigibile. WorkDiary rimuove da sé gli
ultimi due non appena il contrassegno viene ritirato o lo stralcio stornato; un
blocco impostato a mano lo rimuove solo Lei. Un credito stralciato può ancora
essere recuperato tramite un'agenzia di recupero crediti, ma non più tramite i
livelli di sollecito.
