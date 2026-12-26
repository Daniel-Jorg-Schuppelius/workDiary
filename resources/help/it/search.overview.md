---
title: "Ricerca e ricerca delle attività"
topic: search.overview
version: 5
keywords:
    - ricerca full-text
    - ricerca globale
    - trovare una registrazione
    - storico cliente
    - lavori svolti
    - operatori di ricerca
    - frase esatta
    - escludere una parola
    - errori di battitura
    - sinonimi di ricerca
    - filtrare per tag
    - ricerca approssimata
audience: []
related: []
---

La ricerca risponde soprattutto a una domanda: **cosa è stato fatto, quando e
per quale cliente?** Cerca nelle registrazioni ore (anche note di teleassistenza
e righe dei fogli ore), negli incarichi con commenti, nelle note dei fogli ore,
nei ticket, verbali, punti aperti, note di comunicazione e articoli della
knowledge base — ciascuno con progetto, cliente finale e cliente come contesto.
Sotto compaiono anagrafiche e documenti: clienti, fornitori, lead, progetti,
attività, contratti, oggetti, fatture, fatture passive, ordini, spese, articoli,
persone, documenti, moduli e allegati — ciascuno solo con il modulo attivo e il
permesso di lettura.
Si aggiungono i dati dei plugin: documenti dei programmi contabili e ordini
Etsy e Billbee (per l'amministrazione); le attività importate indicano il loro
plugin, ad esempio «GitHub Issues».

«Tutti i risultati di questo gruppo» mostra un gruppo da solo con fino a 200
risultati. Periodo, persona e cliente valgono anche lì: le fatture filtrano per
data fattura, le attività per assegnatario, i lead per responsabile. Se un
gruppo non conosce il filtro di persona o cliente scelto — ad esempio fornitori
o articoli —, viene omesso invece di comparire senza filtro.

## Come funziona la ricerca

- Tutte le parole devono comparire, non importa dove: «smtp exchange» trova la
  registrazione «Sendeconnector passato a SMTP» nel progetto «Migrazione Exchange».
- La ricerca parte dall'inizio della parola: «exch» trova «Exchange» e
  «Exchangeserver».
- Le parole tra virgolette («smtp relay») devono essere consecutive.
- Un meno esclude: «stampante -toner».
- Le parole di riempimento come «quando abbiamo … fatto» vengono ignorate.
- Se una parola non compare da nessuna parte, la ricerca include parole scritte
  in modo simile e lo segnala. «Grafie simili» include varianti anche per parole
  note — utile per errori di battitura nelle note stesse.
- L'amministrazione gestisce i sinonimi in Sistema › Organizzazione › Sinonimi
  di ricerca.

## Panoramica e filtri

«Clienti e clienti finali» mostra dove ci sono risultati e in quale periodo; un
clic filtra. La barra dei filtri offre fonte, periodo, persona, cliente (inclusi
i suoi clienti finali), cliente finale e ordinamento. Senza termine di ricerca
ma con cliente, cliente finale o progetto compaiono le attività più recenti.

«Tag nei risultati» conta i tag delle voci trovate; un clic restringe a un tag e
la crocetta sul filtro lo rimuove. Se può vedere le raccolte, la barra dei
filtri offre anche **Raccolta**, che include le sue sottoraccolte. Entrambi i
filtri funzionano anche senza termine di ricerca. Vengono contate solo le voci
che può aprire, quindi i tag di contenuti riservati di altri non compaiono.

## Testo nei file

I documenti e gli allegati delle e-mail archiviate si trovano anche in base al
loro contenuto: PDF (pagine scansionate tramite riconoscimento del testo),
immagini, file di testo e Word. Gli allegati delle e-mail compaiono nell’area
**Allegati**: file delle note e-mail provenienti dalla posta in arrivo o dalla
casella di posta, nonché gli allegati di un file `.eml` o `.msg` archiviato.
Compaiono solo se Lei può vedere la nota o la pratica.

- La lettura avviene in background, poco dopo l’archiviazione.
- Gli allegati bloccati (verifica di autenticità dell’e-mail) non vengono mai
  letti.
- Se un allegato è archiviato anche come documento nel modulo Documenti,
  compare una sola volta: come documento.
- Documenti e allegati condividono gli stessi limiti: i file oltre 50 MB non
  vengono letti; oltre 100 pagine conta solo il testo già presente nel PDF,
  senza riconoscimento del testo. L’amministrazione può modificare entrambi i
  valori.

## Punti di accesso

Oltre al contenuto e alla risposta, il campo di ricerca dell'elenco ordini trova
anche titolo, indirizzo, cliente, progetto, dispositivo, tipo, etichetta,
persona, commento, campi personalizzati e il numero (per esempio «#123»).

La pagina cliente, la pagina cliente finale e il progetto hanno un proprio campo
di ricerca o pulsante. Un chiamante riconosciuto apre direttamente la ricerca con
il suo filtro cliente. Con il modulo IA attivo, «Risposta IA» riassume i risultati.

L'elenco dei risultati rispetta i confini di moduli e permessi — viene mostrato
solo ciò che il proprio ruolo può aprire.
