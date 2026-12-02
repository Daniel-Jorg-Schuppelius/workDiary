---
title: "Inventario físico"
topic: inventory.counts
version: 5
keywords:
    - recuento de existencias
    - toma de inventario
    - conteo de stock
    - inventario cíclico
    - inventario anual
    - hoja de conteo
    - contar existencias
    - diferencias de inventario
    - contabilizar diferencias
    - clase ABC
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - warehouses.manage
    - articles.master
---

En esta página realiza inventarios por almacén. Puede abrir un
inventario completo o un recuento cíclico parcial por clase ABC que
solo incluye las variantes pendientes. En la vista de detalle registra
las cantidades contadas por línea, también mediante escaneo; mientras
el inventario esté abierto, los resultados pueden completarse y
modificarse. Contabilizar las diferencias genera asientos de corrección
en el stock y cierra el inventario; esta acción requiere un permiso de
aprobación específico y es irreversible, así que revise los valores
antes de aplicarla.

## Recuento en unidades y aprobación

Si un artículo tiene otras unidades, la cantidad contada puede registrarse en una de ellas por línea en la lista de recuento, al escanear y en el recuento móvil; se guarda en la unidad base. Contar y aprobar son permisos independientes. Si la aprobación de cuatro ojos está activada, las diferencias a partir del umbral no las aprueba quien las contó.

**Contar sin conexión con una unidad:** incluso sin red, la vista móvil cuenta en la unidad elegida (por ejemplo, caja). Al enviarlo, el servidor la convierte a la unidad base, igual que en línea.

## Terminar, reabrir o descartar el recuento

**Terminar el recuento** congela las cantidades contadas para la revisión; después ya no se puede registrar nada. Quien aprueba las diferencias puede **reabrir el recuento** para corregir, contabilizar las diferencias o **descartar el inventario**; un inventario descartado no contabiliza nada. El paso de revisión es opcional; también se puede aprobar directamente desde el recuento.

**Diferencias valoradas:** las diferencias en las existencias propias libres se valoran. Un excedente entra como una entrada manual (precio de compra de la variante; si no, la media del almacén) y un faltante sale según el método de valoración: con FIFO y FEFO de las capas más antiguas o que caducan antes, con el precio medio ponderado al precio medio. Las diferencias en existencias reservadas o bloqueadas y en existencias de terceros no cambian el valor del stock. La aprobación a cuatro ojos mide el valor así contabilizado; si se aplica, no se contabiliza nada.

**Lote, ubicación y propietario:** la lista de recuento contiene, por variante, una línea por cada lote, ubicación y –en material del cliente– propietario con existencias; una variante en tres lotes aparece en tres líneas. La diferencia de una línea se registra exactamente con esas características; después, las existencias por lote y por ubicación coinciden con el recuento. Las existencias sin lote o sin ubicación tienen su propia línea. Al escanear, un código de lote llega a la línea de su lote. Si una variante está en varios lotes o ubicaciones, el inventario no acepta un escaneo sin lote: introduzca entonces la cantidad en la línea correspondiente de la lista de recuento. Los recuentos abiertos antes de esta regla conservan sus líneas sin lote ni ubicación.

**Un recuento por existencia:** en un almacén solo puede haber abierto un inventario de las mismas existencias. Un inventario completo solo puede abrirse cuando ya no queda abierto ningún recuento del almacén; un ciclo, solo cuando ningún recuento abierto abarca las mismas variantes. Dos ciclos sobre variantes distintas discurren en paralelo. Contabilice las diferencias del recuento abierto o descártelo (derecho de aprobación); los recuentos abiertos aparecen en la lista con independencia del periodo elegido. El ciclo programado omite las variantes que se están contando. Si siguen abiertos de antes dos recuentos de las mismas existencias, la segunda aprobación solo contabiliza lo que la primera aún no contabilizó; la lista de recuento muestra la diferencia restante. Si no puede asignarse por otros lotes, ubicaciones o propietarios, no se contabiliza nada: descarte entonces el inventario y vuelva a contar.
