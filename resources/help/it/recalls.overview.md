---
title: "Richiami di prodotti"
topic: recalls.overview
version: 2
keywords:
    - campagna di richiamo
    - avviare un richiamo
    - prodotto difettoso
    - numeri di serie
    - clienti interessati
    - avvisare i clienti
    - tasso di reso
    - notifica all'autorità
    - sicurezza dei prodotti
    - tracciabilità
    - bloccare le scorte
    - avviso di sicurezza
audience: []
modules:
    - module.lager
related:
    - serials.tracking
    - claims.overview
    - customer-portal.overview
---

Un richiamo determina quali clienti hanno ricevuto un prodotto difettoso, li
informa e segue i resi. Trova i richiami in «Sinistri e richiami»; ogni
richiamo riceve un numero (RUF-…).

## Delimitare e attivare

Un richiamo riguarda una variante di articolo. Si delimita tramite ordini
di produzione, un periodo di consegna e numeri di serie; i criteri indicati
valgono insieme, quelli vuoti non limitano. In bozza la pratica mostra
un'anteprima delle consegne interessate. L'attivazione crea una posizione
per consegna (per numero nel caso dei numeri di serie); su richiesta viene
bloccata la giacenza non ancora consegnata dell'ambito. Un annullamento
rimuove esattamente questi blocchi. Se un altro richiamo riguarda lo stesso
pezzo, questo resta bloccato per quel richiamo.

## Richiamo di un componente

Un richiamo può riguardare anche un componente. Se il componente è stato
montato con il suo numero di serie in un ordine di produzione, la scheda
nomina anche gli apparecchi di quell’ordine: quelli consegnati diventano
posizioni, quelli in magazzino vengono bloccati su richiesta. La colonna
«Interessato perché» indica quale componente, con quale numero, è il motivo.
Se un ordine ha prodotto più apparecchi, tutti sono considerati interessati,
perché non si sa quale contiene il componente. La delimitazione per numeri di
serie riguarda allora i numeri dei componenti. Il richiamo non trova
componenti montati senza numero di serie.

## Informare i clienti e resi

«Informare i clienti» invia a ogni cliente interessato un'e-mail con prodotto
e numeri di serie e crea una prova di invio. I clienti senza indirizzo
e-mail valido restano aperti e vengono segnalati. Il portale clienti mostra
un avviso sul richiamo. Per ogni posizione apre un reclamo per il reso; la
pratica mostra il numero per stato e il tasso di reso.

## Notifica all'autorità

Inserisca i dati della segnalazione (pericolo, livello di rischio, misura,
paesi, autorità, numero di pratica, contatto) nella finestra «Notifica
all'autorità». Il modulo PDF contiene inoltre quantità, clienti informati
e resi e serve da modello per la segnalazione sul portale dell'autorità.
