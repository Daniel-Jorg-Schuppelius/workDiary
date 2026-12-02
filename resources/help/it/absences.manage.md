---
title: "Ferie e malattia"
topic: absences.manage
version: 5
keywords:
    - assenza
    - richiesta ferie
    - chiedere ferie
    - approvare ferie
    - malattia
    - certificato medico
    - congedo per malattia
    - gestione assenze
    - sostituto
    - continuazione della retribuzione
    - prosecuzione della malattia
audience: []
related:
    - planning.shifts
    - time-accounts.flex
    - reports.overview
---

Le assenze influiscono sulla pianificazione dei turni, sul confronto
teorico/effettivo e sull'approvazione mensile. Le ferie seguono un
processo di richiesta e approvazione; le malattie vengono documentate
con periodo e giustificativi necessari. I collaboratori registrano il
periodo completo, i responsabili verificano sovrapposizioni,
sostituzioni e ferie residue e approvano, rifiutano o richiedono una
correzione. I dati sanitari sono particolarmente sensibili: registri
solo le informazioni necessarie e rispetti le regole di accesso e
conservazione.

**Richiesta propria:** nessuno decide sulle proprie ferie, nemmeno
l'amministrazione, a meno che nell'organizzazione nessun altro abbia il
permesso di approvazione; il registro di audit annota allora
l'autoapprovazione.

## Malattia e continuazione della retribuzione

Nella finestra **Registra segnalazione di malattia** scelga prima il **Tipo**:
**Certificato iniziale** per una nuova inabilità al lavoro oppure **Certificato
di proseguimento** se un certificato viene prolungato – in tal caso scelga il
**Certificato di malattia precedente**.

Con il tipo **Certificato iniziale**, gli amministratori e le persone con il
permesso **Gestisci i congedi per malattia** vedono inoltre il campo
**Prosecuzione della malattia del**. Vi scelga il congedo per malattia
precedente della stessa persona se la cassa malattia conferma che si tratta
della stessa malattia. I giorni di malattia vengono allora conteggiati sullo
stesso diritto alla continuazione della retribuzione. Senza questa conferma
resta selezionato **Nessuna — nuova malattia**.

Ecco come WorkDiary calcola la continuazione della retribuzione secondo il § 3
EntgFG (legge tedesca sulla continuazione della retribuzione):

- Nell'impostazione standard il diritto è di sei settimane, cioè 42 giorni di
  calendario di inabilità al lavoro. Contano solo i giorni di malattia, mai i
  giorni lavorati tra due congedi per malattia.
- I congedi per malattia che si sovrappongono, si susseguono senza
  interruzione o sono certificati di proseguimento formano un unico caso di
  malattia – anche se durante una malattia in corso ne subentra una nuova.
- Una nuova malattia che inizia solo dopo giorni lavorati parte con il diritto
  pieno.
- In caso di prosecuzione della malattia, per la stessa malattia nasce un nuovo
  diritto se la persona – nell'impostazione standard – non è stata inabile al
  lavoro per questa malattia per sei mesi, oppure se sono trascorsi dodici mesi
  dall'inizio della prima inabilità.

La lista di lavoro mostra la situazione nell'area **Malattia** sotto
**Continuazione della retribuzione**, con i giorni utilizzati e rimanenti.
**Fine prevista** compare solo finché il congedo per malattia è in corso; una
volta esaurito il diritto, viene mostrata invece la data da cui è esaurito. Il
report **Malattie** mostra la situazione per persona. Tutte le indicazioni sono
un orientamento, non una consulenza legale.

Come le ferie, i giorni con certificato di malattia non hanno un orario previsto: **Conto ore di lavoro**, **Bilancio lavoro**, **Presenza** e **Piano/effettivo** non li contano come scoperto. I certificati di malattia annullati non vengono conteggiati da nessuna parte, nemmeno nei conti ore.

**Richiedi correzione:** finché non è registrata alcuna approvazione, i
responsabili restituiscono una richiesta in sospeso con **Richiedi
correzione** (freccia indietro nella riga) e un’indicazione. La richiesta
passa allora a **Correzione richiesta**; la persona richiedente riceve una
notifica e una voce nella coda di lavoro, vede l’indicazione nella finestra
di modifica, modifica la richiesta e la presenta di nuovo salvando. Fino ad
allora non può essere né approvata né rifiutata; la persona può ritirarla
annullandola.

**Dopo la prima approvazione:** con l’approvazione in due fasi la richiesta
mostra **Prima approvazione concessa** dopo la prima. Da quel momento non può
più essere modificata né eliminata, perché l’approvazione vale esattamente per
quel periodo. Per un altro periodo annulli la richiesta e ne presenti una nuova.
