---
title: "Modelli e-mail per fatture"
topic: admin.invoice-mail-templates
version: 2
keywords:
    - modello email
    - testo email fattura
    - invio fattura via email
    - email di accompagnamento
    - segnaposto
    - variabili
    - oggetto email
    - modello predefinito
audience:
    - admin
    - buchhaltung
related:
    - invoices.manage
    - admin.handbook
    - admin.notification-rules
    - admin.text-blocks
---

I modelli e-mail per fatture definiscono i testi delle mail di invio
fatture; ogni modello ha nome, oggetto e un contenuto HTML e uno di
testo. Può creare, modificare, cercare ed eliminare modelli e
**impostare il predefinito**: esattamente un modello vale come standard
per ambito. In oggetto e contenuto può usare **segnaposto** sostituiti
all'invio, ad esempio `customer_name`, `invoice_number`, `due_date`,
`total` o `company_name`. I modelli sono legati all'organizzazione, la
gestione richiede il permesso di fatturazione; l'invio effettivo
avviene nell'area fatture.

**Blocchi di testo:** `{{block:chiave}}` inserisce un blocco di testo nella lingua
dell'e-mail. La finestra elenca i blocchi esistenti; WorkDiary rifiuta una chiave
sconosciuta al salvataggio. Finché un modello cita un blocco, questo non si può
eliminare.
