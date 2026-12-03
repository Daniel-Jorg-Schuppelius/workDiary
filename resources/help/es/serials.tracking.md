---
title: "Números de serie"
topic: serials.tracking
version: 1
keywords:
    - identificador de equipo
    - trazabilidad
    - seguimiento de equipos
    - pasaporte del equipo
    - verificar autenticidad
    - bloquear equipo
    - equipo robado
    - retirada de producto
    - desguace
    - comprobación de garantía
    - ciclo de vida
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - articles.master
    - manufacturing.orders
---

Los números de serie siguen cada dispositivo durante todo su ciclo de
vida; cada número es único por artículo y pasa por los estados
creado, en almacén, reservado, entregado, devuelto, bloqueado o
desguazado. La vista general se filtra por estado y número; la página
de detalle muestra el pasaporte del dispositivo con origen, orden de
fabricación, envío y estado, útil para comprobaciones de garantía y
fraude. La verificación comprueba la autenticidad y el estado actual de
un número introducido. Bloquear marca un dispositivo como no disponible
y es reversible; desguazar es definitivo y requiere, igual que bloquear
y desbloquear, el permiso de movimientos de inventario.

Un número de serie es único por artículo; el mismo número puede existir en dos artículos. La verificación y el pasaporte público del dispositivo muestran entonces cada coincidencia con su artículo. La vista de escaneo y el escaneo de inventario no registran un número así y piden el código del artículo o de la variante. Si un artículo asigna números de serie según un esquema propio, el contador se salta un número que ya se haya introducido a mano.

**Estado:** Además de los estados citados existen «En el proveedor» (tras la devolución al proveedor) y «Montado» (como pieza en una orden de fabricación). Desbloquear restablece el estado que el número tenía antes del bloqueo: un dispositivo enviado sigue enviado. Una vez registrado el reingreso al almacén, el número queda libre y ya no está vinculado al cliente anterior. Si un contraasiento anula un movimiento de almacén, el número lo sigue. Desechar en esta gestión solo cambia el estado, no el stock.

**Registrar números de serie:** Si hay mercancía en el almacén sin número, o su número figura todavía en otro almacén, introdúzcalo con «Registrar números de serie»: un número por línea, con variante y almacén. El stock no cambia. Puede registrar como máximo tantos números como unidades de esta variante haya en el almacén. Una pieza desmontada o una unidad que vuelve del proveedor regresa al almacén de la misma forma. Al traspasar por escaneo, un número de serie escaneado por separado se mueve solo.

**Retirada para un cliente:** Si retira artículos con número de serie mediante «Retirar del almacén» en la ficha del cliente, elija primero el artículo en la lista «Artículos con número de serie» e indique después tantos números como piezas. Los números quedan como «Enviado» en poder del cliente; la comprobación de garantía, el portal del cliente y la retirada de productos los encuentran. Con «Devolver al almacén» en la línea indica qué piezas vuelven; los costes de material bajan en consecuencia. Si elimina la línea, vuelven todos los números que siguen en poder del cliente. Las retiradas antiguas sin números se pueden seguir devolviendo completas.

**Número en la entrada de mercancías:** La entrada de mercancías registra la pieza con su número. Si esa entrada se anula con un contraasiento, el número queda como «Creado» sin almacén.
