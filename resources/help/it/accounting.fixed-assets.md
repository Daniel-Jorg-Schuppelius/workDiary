---
title: "Registro dei cespiti e ammortamento"
topic: accounting.fixed-assets
version: 2
keywords:
    - ammortamento lineare
    - ammortamento decrescente
    - immobilizzazioni
    - beni strumentali
    - libro cespiti
    - piano di ammortamento
    - valore contabile
    - dismissione cespite
    - beni di modico valore
    - ammortamento straordinario
    - vita utile
audience:
    - admin
    - geschaeftsfuehrung
    - buchhaltung
modules:
    - module.finance
related:
    - accounting.closing
    - accounting.posting
    - accounting.overview
---

Il **registro dei cespiti** è la vista contabile dei beni durevoli: costo di
acquisto o di produzione, vita utile, valore residuo e conti coinvolti.
Risponde alla domanda «quanto vale ancora questa macchina alla data di
chiusura» — non «dove si trova e quando è stata revisionata». Quello sta
nella scheda dell’attrezzatura.

**Attrezzatura e cespite sono due cose diverse.** Il collegamento è possibile
ma non necessario: un impianto può essere capitalizzato senza scheda, e
un’attrezzatura di modico valore può essere ammortizzata subito. Confonderli
produce cespiti senza valore contabile oppure attrezzature che nei conti non
esistono.

## Che cosa si registra qui

1. **Acquisto**: data, costo, valuta. Il numero lo assegna il sistema.
2. **Vita utile in mesi** e **metodo di ammortamento**. Insieme determinano
   come il valore si distribuisce negli anni.
3. **Valore residuo**, se al termine della vita utile resta un valore
   simbolico o un ricavo di cessione atteso.
4. **Conti** per immobilizzazioni e ammortamento — indirizzano la scrittura.

## Come nasce l’ammortamento

Le righe di ammortamento vengono **calcolate, non digitate**. La chiusura le
propone per cespite ed esercizio; la registrazione avviene esclusivamente
tramite la casella delle scritture.

**Il registro non registra nulla da sé.** È voluto: un ammortamento è una
decisione di chiusura, non un effetto collaterale della gestione anagrafica.
Creare un cespite non modifica alcun saldo.

## Ammortamento decrescente e ammortamento speciale

L'**ammortamento decrescente** detrae ogni anno una percentuale fissa del
valore contabile. È ammesso solo per acquisti nei periodi previsti dalla legge;
la finestra di dialogo indica l'aliquota massima per la Sua data di acquisto e
la durata di utilizzo. Non appena la ripartizione lineare del valore residuo
risulta più alta, il piano passa da solo all'ammortamento lineare.

L'**ammortamento speciale ai sensi del § 7g** si inserisce sul cespite come
importo per esercizio — nell'anno di acquisto e nei quattro successivi, in
totale al massimo il 40 % del costo di acquisto. Successivamente il valore
residuo si ripartisce sulla durata di utilizzo residua. L'app non verifica se
la Sua impresa soddisfa i requisiti (limite di utile); lo chiarisca con il Suo
consulente fiscale. Un anno il cui ammortamento è già stato registrato non può
più essere modificato.

## Dismissione

Una dismissione (vendita, rottamazione, furto) viene annotata con la data. Il
cespite **non sparisce** dal registro — lo storico resta leggibile, altrimenti
una successiva riconciliazione con il bilancio sarebbe impossibile.

## Categorie di cespiti e cespite da un documento

In «Categorie di cespiti» crea valori predefiniti, ad esempio «Automezzi» o
«Software»: durata, metodo e conti. Se sceglie una categoria quando crea un
cespite, WorkDiary compila da essa i campi lasciati vuoti. I cespiti esistenti
mantengono i loro valori se in seguito modifica una categoria.

In una fattura passiva e in una spesa approvata, «Registra come cespite» crea
direttamente il cespite. Denominazione, data e importo netto sono precompilati
e il cespite rimanda al documento. Da un documento nasce al massimo un cespite.

## Dismissione e ammortamento dell’anno di dismissione

Una dismissione non può essere inserita per un anno il cui ammortamento è già
stato preparato o registrato. Storni prima quell’ammortamento; poi il piano
calcola l’ammortamento fino al mese di dismissione. Nell’anteprima
entrate-uscite il valore contabile residuo alla dismissione conta come costo
d’esercizio.
