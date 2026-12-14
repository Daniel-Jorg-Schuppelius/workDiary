---
title: "Blocchi di testo"
topic: admin.text-blocks
version: 1
keywords:
    - blocco di testo
    - testo standard
    - introduzione
    - testo di chiusura
    - condizioni di pagamento
    - testo dell’offerta
    - testo della fattura
    - testo di sollecito
    - testo e-mail
    - e-mail di follow-up
    - segnaposto
    - formula di apertura
    - formula di saluto
audience:
    - admin
    - buchhaltung
related:
    - admin.invoice-mail-templates
    - quotes.overview
    - invoices.manage
    - finance.dunning
---

I blocchi di testo sono i testi ricorrenti dei Suoi documenti e delle e-mail:
introduzione, condizioni, chiusura, testi di riga e testi di accompagnamento. Si
gestiscono una volta per lingua; alla creazione di un documento i blocchi standard
sono già nel testo.

## Creare un blocco

1. Inserisca un **nome**. La **chiave** ne deriva e in seguito non è più modificabile.
2. Scelga la **posizione**: introduzione, condizioni, chiusura, testo di riga, testo
   e-mail o follow-up.
3. Selezioni i **tipi di documento** ai quali si applica, ad esempio offerta e
   conferma d'ordine.
4. Compili il testo in almeno una lingua. È determinante la lingua dei documenti del
   cliente. Se manca nel blocco, vale il testo nella lingua della Sua organizzazione.
5. Selezioni **Standard** se il blocco deve precompilare i nuovi documenti. Più blocchi
   standard della stessa posizione stanno uno sotto l'altro, secondo l'**ordine**.
   WorkDiary non precompila mai i testi di riga; si scelgono nella finestra della riga.

L'**anteprima** mostra il testo con valori di esempio in ogni lingua e un documento di
esempio in PDF.

## Segnaposto

I segnaposto si scrivono tra doppie parentesi graffe, ad esempio `{{salutation}}` per la
formula di apertura o `{{due_date}}` per la scadenza. La finestra elenca quelli
disponibili per ogni tipo di documento. WorkDiary rifiuta un segnaposto sconosciuto al
salvataggio. Ciò che nel documento è vuoto viene omesso nel testo.

## Che cosa succede sul documento

- La bozza conserva il testo con i segnaposto. Con **Modifica testi** lo adatta per
  questo singolo documento, anche con un altro blocco.
- Il testo è fissato all'emissione della fattura, all'invio dell'offerta, alla conferma
  della conferma d'ordine e alla consegna della bolla.
- Una modifica al blocco vale dal documento successivo. I documenti esistenti
  mantengono il loro testo, bozze comprese.
- I documenti di storno non contengono blocchi di testo.

Se un programma di contabilità assegna il numero del documento, introduzione,
condizioni e chiusura vengono trasferite insieme. In quel momento il numero non è ancora
noto; un segnaposto per il numero del documento lì resta vuoto.

## E-mail, follow-up e solleciti

- Il **testo e-mail** precompila il testo di accompagnamento nella finestra di invio.
- Nei modelli e-mail, `{{block:chiave}}` inserisce un blocco nella lingua dell'e-mail.
- **Follow-up** è il testo dell'e-mail inviata dall'elenco dei follow-up.
- Nei **solleciti** un blocco può valere per un solo **livello di sollecito**; in quel
  caso sostituisce quelli generali.
- I blocchi del tipo di documento **Consegna alla contabilità** figurano nella ricevuta
  di una consegna.

## Suggerimenti, esportazione e importazione

Un profilo di settore porta blocchi come suggerimento. Sono attivi, ma non standard; un
profilo non sovrascrive mai i blocchi propri. In **Trasferimento dati** può esportare i
blocchi e importarli di nuovo. Vengono riconosciuti dalla chiave.

Un blocco citato in un modello e-mail non si può eliminare, solo disattivare. La
gestione richiede la stessa autorizzazione dei modelli e-mail.
