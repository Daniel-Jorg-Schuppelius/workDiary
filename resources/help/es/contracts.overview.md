---
title: "Gestión de contratos"
topic: contracts.overview
version: 3
keywords:
    - contratos
    - plazo de preaviso
    - duración del contrato
    - renovación del contrato
    - renovación automática
    - contrato de mantenimiento
    - contrato de alquiler
    - contrato marco
    - recordatorio de vencimiento
    - indexación
audience: []
modules:
    - module.contracts
related:
    - asset-finance.overview
    - documents.manage
---

El módulo gestiona contratos generales (alquiler, mantenimiento, software, contratos marco) como expedientes propios con plazo, preaviso, lógica de renovación e indexación.

**Plazos bajo control:** las fechas de rescisión y renovación generan recordatorios mediante las reglas de notificación (escalado multinivel, canal de calendario opcional).

**Obligaciones:** las obligaciones recurrentes (pagos, revisiones, comunicaciones) se registran por contrato y aparecen en el calendario (menú «Calendario»), junto con el fin del contrato, la prórroga y la revisión del índice.

**Completar o finalizar la serie:** «Completado» marca una obligación como cumplida; en una obligación periódica se crea de inmediato el siguiente vencimiento. Si una obligación periódica ya no debe aplicarse, elija **Finalizar la serie**: la obligación se cierra sin obligación posterior y deja de aparecer en el calendario.

**Modificar o eliminar una obligación:** Con el lápiz de una obligación abierta puede cambiar el título, el vencimiento, el preaviso, la repetición, la persona responsable y la nota; el tipo se mantiene. Si cambia el vencimiento o el preaviso después de haberse enviado un recordatorio, workDiary envía un nuevo recordatorio para la nueva fecha; los recordatorios anteriores quedan registrados y el aplazamiento figura en el historial del contrato. Una obligación incumplida vuelve a estar abierta con un vencimiento a partir de hoy (prórroga). Solo puede eliminar una obligación abierta mientras nada dependa de ella: ningún recordatorio enviado, ninguna nota para el periodo siguiente y ninguna obligación anterior cumplida de la misma serie. En caso contrario, cierre la obligación sin cumplirla en el mismo diálogo. Las fechas de suscripción de la reventa las gestiona la suscripción y no se pueden modificar aquí.

**Obligaciones antiguas «visita de asesoramiento cada tres meses»:** si la lista de trabajo señala obligaciones de este tipo procedentes de la plantilla anterior del contrato de cuidados, el aviso lleva a la lista de contratos filtrada. **Cerrar obligaciones antiguas** cierra allí todas las obligaciones afectadas de una vez y sin obligación posterior, también en contratos finalizados; desde entonces el plazo lo calcula el conjunto de reglas de cuidados a domicilio de los plazos de clientes.

**Vínculos:** los contratos de leasing/financiación de la gestión de activos pueden asociarse a un contrato; los documentos se adjuntan al expediente.

**Nota sobre una obligación:** para cada obligación contractual (plazo, deber) puede guardar una nota, por ejemplo qué hay que hacer o a quién informar.
