---
title: "Contabilità locale"
topic: accounting.overview
version: 7
keywords:
    - libro mastro
    - contabilità generale
    - tenuta contabile
    - configurare contabilità
    - partita doppia
    - contabilità di cassa
    - data inizio contabilità
    - sostituire software contabile
    - contabilità integrata
    - piano dei conti
    - SKR03
    - SKR04
audience:
    - admin
    - geschaeftsfuehrung
    - buchhaltung
modules:
    - module.finance
schema: process
related:
    - accounting.posting
    - accounting.closing
    - finance.datev-bookings
---

## Scopo e contesto

La contabilità locale tiene un proprio libro mastro in WorkDiary —
per organizzazioni senza software contabile separato. Non sostituisce
né i plugin contabili né la loro titolarità dei dati. Tre domande
restano rigorosamente separate: **titolarità di fatturazione** (chi
emette le fatture?), **titolarità delle anagrafiche** (chi tiene
clienti e fornitori?) e **titolarità delle scritture** (chi tiene il
mastro?) — per periodo guida WorkDiary oppure esattamente un sistema
esterno.

## Prerequisiti

- Ruolo **contabilità** o amministrazione.
- La scelta di un profilo: contabilità semplificata (EÜR) o partita
  doppia.
- Valuta base, esercizio e inizio delle scritture (data di taglio).
- Nessun sistema esterno con titolarità delle scritture nello stesso
  periodo.

## Procedura consigliata

1. Apra **Vendite e fatturazione** → **Contabilità** → **Configurazione** e
   scelga il profilo.
2. Imposti valuta base, esercizio e inizio delle scritture.
3. Esegua il **preflight**: verifichi che l'organizzazione possa
   scrivere senza lacune dalla data di taglio.
4. **Attivi** la contabilità locale solo quando nessun punto è più
   rosso.
5. Da lì le scritture passano dal giornale (si veda «Scritture»), la
   chiusura dalla pagina di chiusura.

![Configurazione della contabilità locale con scelta del profilo e preflight](media/buchhaltung/buchhaltung-einrichtung.png)
*La configurazione: profilo contabile a sinistra, preflight a destra — si attiva solo senza punti rossi.*

## Esempio pratico

Un piccolo artigiano disdice il software contabile a fine anno: a
dicembre configura il profilo EÜR, completa il preflight e fissa
l'inizio delle scritture al 1° gennaio. I documenti di dicembre
restano nel vecchio sistema — da gennaio scrive WorkDiary.

## Errori tipici

- **Voler scrivere retroattivamente:** i documenti prima della data
  di taglio restano storia e non vengono ricontabilizzati.
- **Doppia titolarità delle scritture:** scrivere in parallelo nel
  vecchio sistema e in WorkDiary crea due verità — il preflight lo
  impedisce di proposito.
- **Forzare l'attivazione con punti rossi** — le lacune si presentano
  alla prima chiusura.

## Effetti e prossimi passi

Con l'attivazione WorkDiary diventa il mastro guida dalla data di
taglio: giornale, partite aperte e chiusura vi si appoggiano. Poi:
conoscere la logica di scrittura e l'ingresso documenti («Scritture»)
e pianificare la prima chiusura mensile.

## Piano dei conti

I conti della contabilità locale si gestiscono da **Vendite e fatturazione** →
**Contabilità** → **Piano dei conti**. La voce compare non appena la Sua
organizzazione tiene o ha tenuto la contabilità locale.

- **Piano dei conti da modello:** scelga in **Modello** un estratto dello SKR03
  o dello SKR04 e clicchi su **Applicare il modello**. Vengono creati conti,
  codici IVA e regole di registrazione corrispondenti, così la posta contabile è
  subito utilizzabile; conti e regole esistenti restano invariati. Il modello è
  un punto di partenza per la Germania – scelta dei conti e corrispondenza
  fiscale vanno verificate prima della prima registrazione.
- **Creare conto** e **Modificare conto:** **Conto** (il numero di conto, unico
  per organizzazione), **Denominazione**, **Tipo di conto**, **Sezione del
  saldo** (precompilata dal tipo di conto), **Conto DATEV** (solo per
  l'esportazione), le caratteristiche **Partite aperte**, **Banca**, **Cassa**,
  **Transitorio** e **Centro di costo obbligatorio**, per la contabilità per
  cassa **Riga entrate-uscite** e **Quota deducibile (%)**, oltre a una
  **Descrizione**. Le registrazioni su conti con la caratteristica **Partite
  aperte** compaiono nell'elenco delle partite aperte.
- **Disattivare** invece di eliminare: un conto disattivato conserva le sue
  registrazioni, ma non è più selezionabile per quelle nuove. L'elenco mostra
  per impostazione predefinita **solo attivi**; la ricerca (numero,
  denominazione) e il filtro per tipo di conto restringono ulteriormente.
- **Importa piano dei conti:** un file CSV con riga di intestazione e le
  colonne `number`, `name` e `type`, facoltative `normal_balance`,
  `is_open_item`, `datev_account`, `euer_category` e `deductible_percent`. I
  numeri esistenti vengono aggiornati, i nuovi conti creati, non viene
  eliminato nulla; le righe errate vengono ignorate e contate.
- **Codici imposta:** la pagina elenca i codici imposta con aliquota, conto
  d'imposta, validità e i relativi righi della dichiarazione IVA tedesca.
  **Crea codice imposta** registra **Codice**, **Denominazione**,
  **Direzione**, **Aliquota (%)**, **Conto d'imposta**, **Valido dal** e i
  righi per **Base imponibile** e **Importo dell'imposta** – un aiuto per la
  quadratura, non il modulo. Con **Modifica** si cambiano in qualsiasi momento
  denominazione e righi. Aliquota, direzione e conto d'imposta di un codice
  già usato in registrazioni cambiano solo da una nuova data di decorrenza: la
  versione precedente termina il giorno prima, le registrazioni esistenti
  restano invariate, le regole di registrazione e i valori predefiniti dei
  conti seguono la nuova versione. La posta contabile registra ogni documento con
  la versione valida alla sua data. **Disattiva** toglie un codice dalla selezione
  e la posta non lo usa più: se una regola lo indica, il documento resta in attesa
  con un'indicazione. Le registrazioni esistenti lo mantengono.
  Le registrazioni dalla posta contabile riportano codice e importo d'imposta
  sulla riga di ricavo o di costo. Per le vendite senza imposta la posta
  sceglie il codice in base alla categoria fiscale del documento: cessione
  intracomunitaria (rigo 41), prestazione con inversione contabile (21),
  esportazione (43), non imponibile (45); «esente» senza rigo compare come
  caso da chiarire. I piccoli imprenditori non ricevono alcun codice.
- **Inversione contabile (debitore il destinatario):** per la direzione **IVA a
  debito e a credito (inversione contabile)** il codice IVA registra in più
  **Conto IVA a credito**, **Caso fiscale nelle fatture in entrata** e **Rigo
  dell’IVA a credito**. I modelli portano il § 13b, commi 1 e 2 (19 %) e
  l’acquisto intracomunitario (19 % e 7 %) con i relativi conti, più il codice
  del rigo 60 per le vendite in cui il cliente nazionale deve l’imposta. I
  piani dei conti esistenti dal modello li ricevono con l’aggiornamento.
- **DATEV:** la **Chiave fiscale DATEV** del codice indica la chiave fiscale
  nel lotto DATEV (p. es. 9 per IVA a credito 19 %, 94 per il § 13b).
  L’**Automatismo DATEV** del conto indica il codice la cui imposta DATEV
  calcola da sé su questo conto (conto automatico come 8400 nello SKR03); lì il
  lotto non imposta alcuna chiave.

**Autorizzazione:** consultare con **Consultare la contabilità**; modello,
importazione e ogni modifica a conti e codici IVA con **Configurare la
contabilità**.

**Aliquota e codice imposta:** per una fattura di vendita con imposta il codice deve corrispondere all’aliquota del documento. Se il codice della regola dei ricavi non corrisponde, la posta contabile usa quello della regola d’imposta. Se nessuno corrisponde, la fattura resta in sospeso con il motivo; scelga allora nelle regole contabili un codice adatto a questa aliquota. Le fatture senza imposta (inversione contabile, esportazione, regime forfettario) non sono interessate.

## Modello, saldi iniziali e bilancio di verifica

- **Modello dall’inizio delle scritture:** Le regole di registrazione e i
  codici d’imposta del modello valgono dall’inizio delle scritture
  dell’organizzazione, anche se cade nell’anno precedente. Il preflight della
  configurazione segnala le regole mancanti e quelle che valgono solo dopo
  l’inizio delle scritture: i documenti anteriori non troverebbero alcuna
  regola e resterebbero nella posta contabile.
- **Saldi iniziali una sola volta:** Se la registrazione di apertura esiste
  già, una seconda importazione viene respinta con il motivo. Storni la
  registrazione di apertura nel giornale o ne scarti la bozza prima di
  importare nuovi saldi iniziali.
- **Bilancio di verifica:** I conti economici iniziano da zero a ogni
  esercizio. Il risultato degli anni precedenti compare come riga distinta
  **Risultato riportato dagli esercizi precedenti** finché non è stato
  girato su un conto di patrimonio netto.
- **IVA:** L’anteprima della liquidazione non conta le registrazioni di
  apertura; il saldo iniziale di un conto d’imposta non è imposta del primo
  periodo.
