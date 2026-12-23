---
title: "Richieste dal sito web"
topic: sales.web-inquiries
version: 1
keywords:
    - Richiesta web
    - Modulo di richiesta
    - Modulo di contatto
    - Incorporamento
    - iframe
    - Conferma di ricezione
    - Rifiuto
    - Informativa sulla privacy
    - Questionario di apertura
    - Link
audience: []
modules:
    - module.vertrieb
related:
    - sales.leads
    - sales.lead-intakes
    - admin.text-blocks
---

Con un **modulo di richiesta** gli interessati La contattano dal Suo sito web;
ogni invio diventa un **lead** con origine «Sito web». Non serve alcun servizio
di terzi (captcha, fornitore di moduli).

## Creare un modulo

**Impostazioni → Regole e processi → Moduli di richiesta del sito web** (diritto
«Gestire i moduli di richiesta del sito web»). Ogni modulo chiede nome, cognome,
azienda, e-mail, telefono, messaggio e consenso; i campi propri si aggiungono con
l’editor dei campi, senza campi file o firma.

- **Team di destinazione:** tutti i membri vengono avvisati delle nuove
  richieste; senza team, la persona che ha creato il modulo. Il lead porta il
  team.
- **Blocchi di testo:** conferma di ricezione e rifiuto provengono dai blocchi di
  testo dei tipi «Richiesta web: conferma di ricezione» e «Richiesta web:
  rifiuto»; senza scelta vale il testo standard.
- **Informativa sulla privacy:** senza di essa il modulo non può essere attivato.
  Il testo compare sopra il consenso e viene salvato con ogni richiesta.
- **Domini consentiti per l’incorporamento:** un indirizzo https per riga. Solo
  queste pagine possono incorporare il modulo; senza voce può essere aperto solo
  direttamente.

L’elenco offre il **link** e il **codice di incorporamento** (iframe) da copiare.
L’indirizzo contiene una lunga chiave casuale.

## Protezione dai robot

Il modulo funziona senza cookie. Un campo invisibile alle persone, un tempo
minimo di tre secondi tra apertura e invio (un timestamp cifrato, valido una sola
volta per visualizzazione) e un limite per indirizzo e per modulo tengono lontani
i robot. I robot riconosciuti vedono la stessa pagina di ringraziamento, ma non
nasce alcun lead.

## Ricezione

Il lead riprende nome, azienda, e-mail, telefono e messaggio; tutti i dati,
compresi i campi del modulo, restano congelati come **dati al ricevimento**. Se
esistono già clienti o lead con lo stesso indirizzo, il lead lo segnala. La
**conferma di ricezione** al mittente nomina solo il modulo e l’azienda, mai i
suoi dati, e parte al massimo due volte al giorno per indirizzo.

## Accettare o rifiutare

Sul lead compaiono **Accetta** e **Rifiuta**:

- **Accetta** apre il fascicolo di apertura (o lo crea) e porta il lead a
  «Qualificato».
- **Rifiuta** apre l’e-mail dal blocco di testo come anteprima; Lei verifica e
  modifica il testo prima dell’invio. Dopo, il lead è scartato, l’e-mail figura
  nelle note di comunicazione e decorre il termine di cancellazione: alla
  scadenza i dati e la richiesta congelata vengono rimossi.

## Questionario di apertura tramite link

Nel fascicolo di apertura, **Crea link** genera un link a tempo (14 giorni per
impostazione, al massimo 60), se desiderato inviato subito al lead via e-mail.
L’indirizzo compare una volta per essere copiato; viene salvata solo la sua
impronta. Un nuovo link revoca il precedente, **Revoca** lo blocca subito.

L’interessato vede solo i **campi abilitati** dei pacchetti di verifica attivi,
nessun campo interno e nessun dato di altri lead. Ogni dato viene salvato quando
si lascia il campo. I documenti si caricano come PDF, JPG o PNG (al massimo 10 MB
per file); l’interessato non rivede i file caricati. La **copia del documento
d’identità** esiste solo con il pacchetto antiriciclaggio, e internamente la
vedono solo le persone con il diritto sui dati d’identità. I dati sensibili già
registrati non vengono mostrati di nuovo.

**Concludi** chiude il link; la persona responsabile riceve una notifica senza
contenuti. Verifica e decisione restano interne. I link revocati, scaduti o
conclusi mostrano solo una pagina vuota.

## Protezione dei dati

L’accesso ai sensi dell’art. 15 GDPR comprende i dati al ricevimento e quelli del
questionario di apertura; l’anonimizzazione del lead cancella entrambi e i link.
