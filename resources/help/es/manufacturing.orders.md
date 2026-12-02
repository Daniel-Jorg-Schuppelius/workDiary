---
title: "Órdenes de fabricación"
topic: manufacturing.orders
version: 7
keywords:
    - orden de producción
    - lista de materiales
    - receta
    - necesidades de material
    - MRP
    - declaración de producción
    - rechazos
    - subcontratación
    - documentos aduaneros
    - factura proforma
    - factura comercial
    - albarán
    - etiqueta de envío
    - estado del envío
    - anular envío
    - documentos relacionados
    - cadena de documentos
    - número de albarán
audience: []
modules:
    - module.lager
related:
    - manufacturing.work-centers
    - procurement.orders
    - articles.master
    - inventory.stock
---

Las órdenes de fabricación representan la producción de un artículo a
partir de su lista de materiales o receta; solo son seleccionables los
artículos marcados como fabricables, y el sistema deriva la necesidad de
material de la cantidad objetivo, la variante y la lista de materiales.
Al liberar la orden se guarda una instantánea de la lista de materiales,
de modo que cambios posteriores no afectan a la orden en curso. El flujo
sigue una máquina de estados (borrador, liberada, en curso, en espera,
bloqueada, completada, anulada): el material se bloquea contra el stock
con **«Reservar»**, las notificaciones parciales registran cantidades
producidas, buenas, de desecho y de retrabajo, y con **«Entregar»** el
producto terminado se contabiliza como stock. Desde la página de detalle
la orden puede asignarse a un puesto de trabajo o subcontratarse a un
proveedor (genera un pedido); anular es irreversible y crear, notificar
y entregar requieren el permiso **Registrar movimientos de stock**.

**Consumo de material valorado:** el consumo de material registrado —a través de la reserva o, sin ella, directamente del almacén— sale según el método de valoración del artículo: FIFO y FEFO consumen las capas de valoración, el precio medio ponderado reduce su libro. El movimiento de existencias cita la orden como documento, y el coste real de material de la línea es el coste de esta salida; entra en el cálculo posterior. El material de existencias de terceros queda sin valorar.

**Entrada valorada del producto terminado:** la cantidad buena de un parte entra en el almacén a su coste de fabricación —consumo real de material más tiempo de trabajo a la tarifa interna, dividido entre la cantidad buena—. Con partes parciales, cada parte registra el aumento desde el anterior, de modo que todas las entradas juntas suman el coste de fabricación de la orden. El tiempo de trabajo registrado solo después del último parte queda fuera del valor de existencias.

## Finalizar, poner en espera, bloquear

Una orden en curso solo muestra en la cabecera las acciones que permite su
estado:

- **Finalizar**: termina una orden *en curso*. Solo es posible cuando se ha
  notificado una **cantidad buena**; de lo contrario aparece un aviso. Al
  finalizar se registra la fecha de cierre, se congela el **comprobante de
  fabricación** y se liberan las reservas de material no consumidas.
  Después la orden ya no se puede modificar y cuenta en el **cálculo
  posterior** del artículo.
- **Poner en espera**: interrumpe la orden, por ejemplo hasta que llegue el
  material.
- **Bloquear**: detiene la orden, por ejemplo por un problema de calidad.
- **Reanudar**: devuelve una orden en espera o bloqueada al estado *en
  curso*. La ejecución del procedimiento iniciada al comenzar continúa.

Finalizar, poner en espera, bloquear y reanudar requieren el permiso
**Registrar movimientos de stock**.

## Envío en la entrega

Con una conexión de envío activa (consulte «Conexiones de envío DHL, UPS y
FedEx») crea en una entrega con cliente, mediante **Enviar**, una orden de envío
con su etiqueta. A continuación la entrega muestra el estado, por ejemplo
**Envío: Etiqueta creada**, con la empresa de paquetería y el número de
seguimiento. Al pasar el ratón sobre el estado ve cuándo se comprobó por última
vez con la empresa de paquetería. Junto al estado encontrará:

- **Descargar etiqueta**: vuelve a descargar la etiqueta de envío.
- **Consultar estado del envío**: consulta de inmediato la situación actual a
  la empresa de paquetería; ya no aparece con **Entregado** o **Cancelado**.
  Además, WorkDiary comprueba por sí mismo con regularidad los envíos abiertos.
- **Anular envío**: solo en el estado **Borrador** o **Etiqueta creada** y tras
  una confirmación. La etiqueta deja de ser válida. Después puede crear una
  nueva orden de envío, y los bultos de la entrega vuelven a ser editables.

Crear una orden de envío, consultar su estado y anular el envío requieren el
permiso **Registrar movimientos de stock**.

## Documentos aduaneros para envíos fuera de la UE

En cada entrega con destinatario, «Documentos aduaneros» crea una factura
comercial (en caso de venta) o una factura proforma (regalo, muestra,
devolución, reparación y otros motivos) en PDF. El diálogo muestra si el
destino está fuera de la UE y guarda el motivo elegido en la entrega. El
documento incluye la descripción de la mercancía, el código arancelario, el
país de origen, la cantidad, el peso neto y el valor; el peso bruto y el
número de bultos proceden de los bultos registrados. Mantenga el código
arancelario, el país de origen y el peso neto en el artículo, y el número
EORI del remitente en la configuración de la organización. Si falta algún
dato, el diálogo lo indica y no crea ningún documento. Los documentos
aduaneros no sustituyen una declaración de exportación electrónica.

La página **Albaranes** muestra todas las entregas del periodo elegido, con PDF
del albarán, envío por correo electrónico, documentos aduaneros y estado del
envío, sin pasar por cada orden de fabricación. El filtro «Sin envío» muestra lo
que aún espera una etiqueta.

Cada entrega crea un albarán como documento propio con un número de la
serie «Albarán» (**Series numéricas**). Si un programa de contabilidad asigna
el número y rechaza la transferencia, el movimiento de almacén se mantiene y el
albarán queda como borrador; **Entregar** en su página lo intenta de nuevo. Los
albaranes anteriores a este cambio conservan su número `LS-…`.

## Documentos relacionados

Al final de la página, **Documentos relacionados** muestra todos los
documentos vinculados a este: la oferta y sus versiones, facturas, anticipos y
factura final, abonos y anulaciones, albaranes, órdenes de fabricación y
traspasos. Si un programa de contabilidad ha asumido un documento, su
contraparte aparece allí con el número del programa. También aparecen las
relaciones que comunica el propio programa, por ejemplo un anticipo creado en
Lexoffice. La columna **Relación** indica qué es el documento respecto a este;
«a través de …» nombra el documento por el que existe la relación.

## Entrega sin cliente y cancelación

Una entrega sin cliente no requiere facturación; su estado de facturación muestra **No requerido**. Una orden cancelada cierra sus necesidades de material faltante abiertas: ya no pasan a las propuestas de pedido.

**Reservar de nuevo y consumir de más:** «Reservar material» crea otra reserva para una cantidad teórica aún abierta en cuanto hay existencias. El consumo de una línea de material se sirve de todas las reservas abiertas de la orden, la más antigua primero. Si consume más de lo reservado, el resto sale de las existencias libres; si no alcanza, no se registra nada. El cierre y la anulación liberan todas las reservas abiertas de la orden. Las reservas que dejaron cierres o anulaciones anteriores las libera su administrador con el comando `manufacturing:reservations:release-stale` (consulte antes `--dry-run`).

**Números de serie en la entrega:** «Entregar» abre un diálogo con los números de serie «En stock» de esta variante en el almacén de la orden. Marque los números, escríbalos o escanéelos. Si el artículo exige números de serie, elija exactamente tantos como la cantidad, y la cantidad es un número entero; si no, la selección es opcional. Los números elegidos cuentan después como entregados al cliente: los bultos, la devolución en el portal de clientes, la comprobación de garantía y la retirada los conocen. Si hay menos números registrados que mercancía en el almacén, registre los que faltan en el mismo diálogo con «Registrar números de serie». Los dispositivos entregados antes de esta regla siguen «En stock»; el diálogo avisa si hay más números que unidades. Compare entonces el número en el dispositivo.

**Números de serie montados:** Si un material exige números de serie, al registrar el consumo se abre un diálogo con la misma selección. Los números elegidos pasan a «Montado» y figuran en el material de la orden. La selección es opcional para que la fabricación continúe; si faltan números, el mensaje indica cuántos.
