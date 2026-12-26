---
title: "Circolari ai clienti"
topic: circulars.overview
version: 2
keywords:
    - mailing
    - invio massivo
    - email di massa
    - newsletter
    - comunicazione ai clienti
    - avviso clienti
    - stampa unione
    - informare i clienti
    - opt-out
    - comunicazione obbligatoria
audience: []
related:
    - contacts.manage
    - invoices.manage
    - admin.contact-areas
---

Le circolari sono comunicazioni commerciali a un gruppo filtrato di clienti
— adeguamento dei prezzi, finestra di manutenzione, orari di reperibilità
modificati. Non una newsletter: nessun pixel di tracciamento, nessun link
riscritto.

**Destinatari:** Il gruppo viene definito con i filtri clienti già esistenti
(ricerca, città, inizio del CAP, solo clienti con un progetto attivo). Prima
dell’invio compare il numero dei destinatari con l’elenco completo — una
mail a tutti i clienti non deve poter partire per sbaglio.

**Rifiuto degli invii collettivi:** I clienti con l’opzione *Nessun invio
collettivo* vengono saltati. Le circolari contrassegnate come *comunicazione
obbligatoria* li raggiungono comunque; ciò è riservato alle informazioni
previste dalla legge.

**Prova:** Ogni destinatario genera una riga — anche quelli saltati, con il
motivo (ad esempio un indirizzo e-mail mancante). La comunicazione viene
inoltre archiviata come nota nella scheda cliente e, se richiesto, compare
nel portale clienti.

**Segnaposto:** `:firma`, `:kunde` e `:ansprechpartner` vengono sostituiti
per ciascun destinatario. Se un valore manca, il posto resta vuoto — non si
inventa nulla.

## Modelli e allegato

Nel creare una circolare si può allegare un **file** che accompagna ogni e-mail. **Salva come modello** (menu della circolare) crea una copia con testo, filtri, opzioni e allegati. I modelli compaiono sopra l’elenco; **Crea dal modello** apre la finestra già compilata e riprende gli allegati del modello. Un modello non viene mai inviato.

## Liste di distribuzione, area e formattazione

Una **lista di distribuzione** è una cerchia di destinatari con un nome: filtri clienti, clienti inclusi ed esclusi espressamente e, se lo desidera, un'area dei referenti. Le liste compaiono sopra la tabella con il numero attuale di destinatari. Scegliere una lista nel creare una circolare ne riprende lo stato del momento; le modifiche successive alla lista non cambiano una circolare già creata. Una lista accoglie solo clienti, mai fornitori o altri contatti.

**Area:** Se è scelta un'area (ad esempio *Contabilità*), la mail va al referente con quell'area; se un cliente non ne ha, al contatto principale. L'anteprima mostra per ogni cliente l'indirizzo a cui la mail sarà effettivamente inviata.

**Formattazione:** Il testo si compone nell'editor (paragrafi, evidenziazioni, elenchi, link). Al salvataggio viene ripulito; ogni mail contiene inoltre una parte di solo testo. Ogni destinatario riceve una mail propria, senza copia nascosta, affinché la prova per destinatario sia corretta.
