---
title: "Archiviazione automatica delle e-mail"
topic: communication.mail-filing
version: 1
keywords:
    - archiviato automaticamente
    - archiviazione e-mail
    - simulazione
    - annullare
    - riferimento nell’oggetto
    - distribuire allegati
    - ZIP
    - regola mittente
    - casella in entrata
audience: []
related:
    - communication.notes
    - admin.integration-inbox
    - diary-entries.edit
---

La ricezione delle e-mail può archiviare da sola un’e-mail nell’ordine giusto
quando la corrispondenza è sicura. L’archiviazione segue lo stesso percorso
manuale: una nota di comunicazione sull’ordine, gli allegati nei documenti
dell’ordine e le posizioni corrispondenti dell’elenco richieste come ricevute.

## Quando un’e-mail viene archiviata

Una corrispondenza è sicura in due casi:

- **Riferimento nell’oggetto.** Le e-mail di un ordine (richiesta, promemoria,
  risposta a una nota) riportano alla fine dell’oggetto un riferimento tra
  parentesi quadre, ad esempio «[#a1B2c3D4e5-0f1e2d3c]». Rimane quando il
  cliente risponde. Il riferimento è verificato: un riferimento copiato o
  modificato e quello di un’altra organizzazione non vengono riconosciuti.
- **Mittente.** Il mittente appartiene a un solo cliente, e questo cliente ha
  un solo ordine aperto oppure uno solo in attesa di documenti.

Non vengono mai archiviate le e-mail senza verifica di autenticità verde, le
e-mail generate automaticamente (risposte di assenza, rapporti di consegna),
le e-mail delle caselle fatture, chiamate o ticket e le e-mail delle caselle
personali del client di posta.

Un’e-mail diventa verde solo quando per la casella in entrata è indicato
l’«Identificativo del proprio servizio di verifica (authserv-id)». Senza questa
indicazione ogni e-mail resta su «Da verificare» e l’archiviazione automatica non
archivia nulla.

## Attivare

Nell’amministrazione della ricezione e-mail, **Archiviazione automatica** apre
le impostazioni:

1. **Livello**: «Disattivato» (predefinito), «Simulazione» o «Attivato». In
   simulazione non viene archiviato nulla, ma il registro mostra cosa sarebbe
   stato archiviato. Osservi prima in simulazione.
2. **Soglia**: da 85 a 100. Un riferimento vale 100, un mittente con un solo
   ordine aperto 90, con un solo ordine in attesa 85.
3. Per ogni **casella** può scegliere un livello diverso. «Disattivato» per
   l’organizzazione disattiva tutte le caselle.

## Registro «Archiviato automaticamente»

L’elenco in **Note di comunicazione → Archiviato automaticamente** mostra ora,
cliente, ordine, destinatario, motivo, autenticità e semaforo del tono. Le
archiviazioni aperte compaiono sempre, quelle viste o annullate nel periodo
dell’intestazione. La persona responsabile dell’ordine, altrimenti la persona
responsabile del cliente, trova ogni archiviazione nel proprio elenco di
lavoro e la segna come **Vista**.

## Annullare

**Annulla** ripristina lo stato precedente all’archiviazione: il caso torna
aperto nella ricezione, nota e documenti vengono eliminati, le posizioni
tornano aperte. Se sceglie il cliente giusto, WorkDiary registra lì l’e-mail
come nota e, se lo desidera, memorizza il mittente per quel cliente. Per
questo serve l’autorizzazione «Vedere e annullare le archiviazioni automatiche
delle e-mail di tutte le persone».

## Distribuire gli allegati

Su un’e-mail della ricezione e su una nota di comunicazione, **Distribuisci
allegati** apre una finestra: per ogni allegato sceglie cliente, ordine o
posizione di un elenco richieste e il tipo di documento, oppure lo lascia da
parte. Gli archivi ZIP vengono aperti, al massimo 100 file e 50 MB per
archivio. Gli archivi contenuti in un archivio restano chiusi. L’origine
indica l’e-mail e il percorso nell’archivio. Gli allegati bloccati dalla
verifica di autenticità si possono distribuire solo dopo lo sblocco.
