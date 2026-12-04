---
title: "Retiradas de productos"
topic: recalls.overview
version: 2
keywords:
    - campaña de retirada
    - iniciar una retirada
    - producto defectuoso
    - números de serie
    - clientes afectados
    - avisar a los clientes
    - tasa de devolución
    - notificación a la autoridad
    - seguridad de productos
    - trazabilidad
    - bloquear stock
    - aviso de seguridad
    - recall
audience: []
modules:
    - module.lager
related:
    - serials.tracking
    - claims.overview
    - customer-portal.overview
---

Una retirada determina qué clientes recibieron un producto defectuoso, les
informa y sigue las devoluciones. Encontrará las retiradas en «Siniestros y
retiradas»; cada retirada recibe un número (RUF-…).

## Delimitar y activar

Una retirada se refiere a una variante de artículo. Se delimita mediante
órdenes de fabricación, un período de entrega y números de serie; los
criterios indicados se aplican juntos, los vacíos no limitan. En borrador,
el expediente muestra una vista previa de las entregas afectadas. Al
activar se crea una posición por entrega (por número en el caso de números
de serie); si lo desea, se bloquea el stock aún no entregado del ámbito.
Una cancelación levanta exactamente esos bloqueos. Si otra retirada afecta a
la misma unidad, esta sigue bloqueada para ella.

## Retirada de una pieza

Una retirada también puede afectar a una pieza. Si la pieza se montó con su
número de serie en una orden de fabricación, el expediente nombra además los
aparatos de esa orden: los aparatos entregados pasan a ser posiciones y los
que están en almacén se bloquean si se desea. La columna «Afectado porque»
indica qué pieza y qué número son el motivo. Si una orden fabricó varios
aparatos, todos cuentan como afectados, porque no se sabe cuál contiene la
pieza. La delimitación por números de serie se refiere entonces a los números
de las piezas. La retirada no encuentra piezas montadas sin número de serie.

## Informar a los clientes y devoluciones

«Informar a los clientes» envía a cada cliente afectado un correo con el
producto y los números de serie y crea un justificante de envío. Los
clientes sin dirección de correo válida quedan pendientes y se notifican. El
portal del cliente muestra un aviso sobre la retirada. Para cada posición
abre una reclamación para la devolución; el expediente muestra el número
por estado y la tasa de devolución.

## Notificación a la autoridad

Registre los datos de notificación (peligro, nivel de riesgo, medida,
países, autoridad, número de expediente, contacto) en el diálogo
«Notificación a la autoridad». El formulario en PDF contiene además
cantidades, clientes informados y devoluciones y sirve de plantilla para la
notificación en el portal de la autoridad.
