---
title: "Crear el periodo siguiente"
topic: diary-entries.follow-up
version: 3
keywords:
    - Rutina
    - periodo siguiente
    - año siguiente
    - orden periódica
    - orden anual
    - orden mensual
audience: []
related:
    - diary-entries.review
    - carry-forward.notes
    - customers.deadlines
---

Las órdenes con **periodo** (por ejemplo «Impuesto sobre la renta 2025») no se
vuelven a registrar para el periodo siguiente: **Crear el periodo siguiente**
crea la orden con un clic.

## Qué se copia

- cliente, tipo de entrada y grupo de productos,
- responsable, revisión obligatoria y persona revisora nombrada,
- los procedimientos de la orden como nuevas ejecuciones.

Las **notas para el próximo periodo** aparecen solas en la nueva orden. No se
copian el contenido y las notas, los tiempos ni el resultado.

## Vencimiento según los plazos del cliente

El vencimiento de la nueva orden procede de los **plazos del cliente**: la
fecha más temprana de los plazos del cliente en el nuevo periodo que el
conjunto de reglas asigna al tipo de entrada y al grupo de productos de la
orden. Los plazos que no proceden no cuentan. Sin un plazo adecuado, el
vencimiento queda vacío.

## Individual o en bloque

- **Individual:** en la orden, con **Crear el periodo siguiente**.
- **En bloque:** en el libro de órdenes, con **Periodo siguiente en bloque**,
  elija tipo de entrada y periodo. La vista previa muestra qué órdenes se
  crearán y cuáles ya existen; solo entonces se crean.

## Sin duplicados

Por cliente, tipo de entrada, grupo de productos y periodo hay como máximo una
orden. Si ya existe, se indica la existente en lugar de crear una segunda. Las
órdenes canceladas no cuentan.

## Rutinas: pedidos por cliente y periodo

En **Rutinas** (menú Registro) usted crea pedidos recurrentes sin proyecto.
Una rutina se aplica a un cliente fijo o a una **selección de clientes**:

- un filtro guardado de la lista de clientes (se copia al guardar),
- una característica de un conjunto de reglas de plazos, por ejemplo
  «Prórroga permanente: sí»,
- un servicio del plan de servicios.

Con selección de clientes se crea exactamente un pedido por cliente y
periodo, aunque la ejecución se inicie varias veces; un pedido eliminado no
vuelve. Una rutina con selección no recupera fechas pasadas. Es responsable
el **responsable del cliente** según los plazos del cliente; si no, la persona
de la rutina; si no hay ninguno, el pedido va a la pila «Por asignar». Una
plantilla de procedimiento inicia su ejecución en el pedido al crearlo.

**¿A quién afecta?** muestra antes de la primera ejecución qué clientes
reciben un pedido en la próxima fecha y quién será responsable. Las fechas
previstas aparecen también en el calendario. Los perfiles sectoriales aportan
rutinas como sugerencias inactivas; solo se activan cuando usted las edita y
las activa.
