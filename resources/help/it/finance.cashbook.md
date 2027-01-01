---
title: "Libro cassa"
topic: finance.cashbook
version: 2
keywords:
    - cassa contanti
    - piccola cassa
    - incassi in contanti
    - spese in contanti
    - conta cassa
    - chiusura giornaliera
    - pagamento in contanti
    - differenza di cassa
    - prima nota cassa
    - storno
audience:
    - admin
    - geschaeftsfuehrung
modules:
    - module.kasse
related:
    - invoices.manage
---

Il **libro cassa** documenta entrate e uscite in contanti in conformità GoBD
(MVP-414). workDiary non è un sistema di cassa (nessun POS, nessun obbligo TSE).

- **Immutabile**: le registrazioni ricevono un numero progressivo e una catena
  di hash; modificare ed eliminare è tecnicamente impossibile.
- **Storno invece di cancellazione**: le correzioni sono controregistrazioni
  con motivo obbligatorio; l'originale resta.
- **Chiusura giornaliera**: conteggio con previsto/contato/differenza; dopo
  tutte le registrazioni fino alla data di chiusura sono bloccate.
- **Pagamento in contanti**: un'entrata può referenziare una fattura — la
  copertura totale la segna come pagata.
- Il libro cassa fa parte dell'**export GoBD Z3** (kassenbuch.csv).

## Libro cassa e contabilità locale

Se l’organizzazione tiene la contabilità locale, i documenti di cassa
compaiono nella posta contabile. Vale quanto segue:

- **Netto e imposta separati:** Un’entrata o un’uscita in contanti con
  aliquota registra l’importo netto sul conto di ricavo o di costo e l’imposta
  sul conto dell’imposta.
- **Pagamento in contanti di una fattura:** Se l’entrata indica una fattura,
  ne pareggia il credito e non registra un secondo ricavo. Se la fattura non è
  ancora registrata, il documento di cassa attende nella posta contabile con
  l’indicazione di registrare prima la fattura.
- **Storno:** La contropartita di un documento di cassa registra gli stessi
  conti del documento originario con segno opposto; lo storno di un’entrata
  riprende quindi il ricavo.
- **Uscita retrodatata:** Un’uscita con data anteriore viene respinta se
  renderebbe negativo il saldo di cassa in un giorno successivo.
- **Versamento e prelievo:** Registri il contante proveniente dalla banca o
  destinato alla banca come giroconto interno dal documento di cassa; il
  documento è allora collegato al movimento bancario e non viene registrato
  singolarmente.
