---
title: "Conflictos con sistemas externos (existencias)"
topic: inventory.conflicts
version: 5
keywords:
    - discrepancia de stock
    - diferencia de inventario
    - error de sincronización
    - sincronización fallida
    - ERP
    - asiento de compensación
    - conciliar existencias
    - datos no coinciden
audience:
    - admin
    - geschaeftsfuehrung
    - teamleitung
modules:
    - module.lager
related:
    - inventory.stock
    - warehouses.manage
---

Si un sistema externo tiene la soberanía sobre las existencias (por
ejemplo, un ERP de mercancías), WorkDiary replica allí cada movimiento
de almacén contabilizado localmente. Esta página muestra los casos en
los que la replicación ha fracasado definitivamente — son el lugar para
el retrabajo funcional.

**Transferencia con idempotencia:** Cada movimiento genera como máximo
una orden de entrega en una cola persistente. Si el mismo proceso se
lanza varias veces, aun así solo se produce una transferencia — las
contabilizaciones duplicadas en el sistema externo quedan por tanto
excluidas. Los errores transitorios se reintentan automáticamente.

**Cuándo surge un conflicto:** Si la entrega de un movimiento fracasa
definitivamente — por ejemplo porque el sistema externo lo rechaza —,
surge un conflicto. La contabilización local se mantiene, pero las
existencias externas divergen. Cada conflicto aparece aquí con
referencia al movimiento subyacente y espera una decisión consciente.

**Resolución:** Por conflicto existen dos vías. *Mantener local* acepta
expresamente la divergencia y cierra el conflicto sin ninguna
contabilización adicional — razonable cuando el estado local es
funcionalmente correcto. *Compensar* neutraliza el movimiento local
mediante un contraasiento por el mismo importe en las mismas
existencias. Nunca se borra a posteriori ni se revierte técnicamente; el
diario de almacén permanece sin lagunas y cada decisión se registra con
persona y momento.

**Permisos y filtros:** La pestaña «Conflictos» de la barra de pestañas
del almacén muestra el número de conflictos abiertos. Para consultar basta
el permiso de lectura de existencias; la resolución requiere el permiso de
contabilización, porque la compensación es una contabilización real de
almacén. La lista puede filtrarse por conflictos abiertos o todos.

Los conflictos abiertos deben revisarse con prontitud: mientras existan,
las existencias locales y externas divergen — con consecuencias para
disponibilidades, propuestas de pedido y valoración.

**Valoración de la compensación:** el contraasiento en las existencias propias libres se valora. Una salida compensada vuelve a entrar a su coste unitario, de modo que el valor del stock queda como antes; sin valor de coste se aplica el precio de compra y, si no, la media. Una entrada compensada sale según el método de valoración. Los contraasientos en otros estados y en existencias de terceros quedan sin valor.

**Número de serie en la compensación:** si el movimiento lleva un número de serie, el contraasiento también lo lleva. Si la pieza ha vuelto a entrar desde una salida que se anula, el contraasiento se rechaza; de lo contrario, el número de serie estaría dos veces en el stock. En ese caso mantenga el estado local o corrija el stock manualmente.

**Números de serie:** Si al movimiento le corresponde un número de serie, su estado sigue al contraasiento: una unidad desechada o devuelta vuelve a estar «En stock». Si el contraasiento anula una entrega completa, esto vale para todos sus números; si es solo una parte de la entrega, siguen en «Enviado», porque no se sabe qué unidad volvió.

**Transferencias detenidas:** Si se pierde la tarea de una transferencia o no hay un plugin adecuado, también se crea un conflicto, como muy tarde al cabo de un día. Bajo el estado se indica si la transferencia con seguridad no llegó o si no está claro. Si no está claro, compruébelo en el sistema externo antes de un contraasiento; de lo contrario, la cantidad falta allí dos veces o figura dos veces.

**Varios números de serie:** Un movimiento de varias piezas (producto terminado, entrega, consumo) conoce sus números; el contraasiento los retira juntos. Si se anula una entrada, todas sus piezas deben seguir en el almacén: una pieza ya entregada, montada o trasladada no se da de salida por segunda vez. Después solo queda el número («Creado»); si la pieza llega finalmente, la entrada de mercancías la acepta de nuevo. En los asientos de versiones anteriores no constan los números de un movimiento.
