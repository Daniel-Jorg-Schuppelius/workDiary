---
title: "Existencias y escaneo"
topic: inventory.stock
version: 11
keywords:
    - stock
    - almacén
    - entrada de mercancía
    - salida de stock
    - traslado de stock
    - reserva
    - punto de pedido
    - stock mínimo
    - bloquear lote
    - gestión de lotes
    - FEFO
    - escanear código de barras
    - valor del stock
    - coste de entrada
audience: []
modules:
    - module.lager
related:
    - warehouses.manage
    - inventory.counts
    - inventory.labels
    - articles.master
---

La vista de existencias muestra por almacén las cantidades disponibles,
físicas y reservadas de cada variante, el precio medio móvil, el valor
del stock y el punto de pedido. Con permiso de contabilización
registra movimientos manuales (entrada, salida, reserva, liberación) y
define stocks mínimos y de aviso por variante y almacén; las salidas a
negativo solo son posibles si las permite expresamente. Los lotes se
gestionan en la lista de lotes, donde pueden dividirse y fusionarse. La
vista de escaneo resuelve un código (número de serie, lote, GTIN o SKU)
y contabiliza directamente una acción. Todos los movimientos se
escriben en el diario continuo y no son reversibles; las correcciones
se hacen mediante contraasientos.

Un lote puede **bloquearse** y volver a **liberarse** en la lista de lotes —
siempre con un motivo; ambas acciones quedan en el registro de auditoría. Las
existencias de un lote bloqueado permanecen en el almacén, pero la lista de
picking deja de proponerlo; dividir y fusionar solo es posible tras la
liberación. Al fusionar, las existencias del lote de origen pasan al lote de
destino mediante contraasientos (traslado salida/entrada); el lote fusionado
queda cerrado y ya no admite entradas.

**Salida por lote.** Si el almacén tiene existencias en lotes, el
formulario de movimientos ofrece el campo «Lote (salida)»: si lo deja
vacío, la salida sigue FEFO (primero la fecha de caducidad más próxima,
como en la lista de picking); de lo contrario se retira exactamente el lote
elegido. Para entrada, reserva y liberación el campo no tiene efecto. Los
artículos con lote pueden retirarse así mientras sus lotes cubran la
cantidad — para ellos no se retiran existencias sin lote; la entrada sigue
pasando por la recepción de mercancías. Un traslado por escaneo lleva los
lotes al almacén de destino; un código de lote escaneado contabiliza
exactamente ese lote.

**Bloqueo en las existencias.** Bloquear un lote contabiliza sus
existencias en el estado «bloqueado»: permanecen en el almacén, pero dejan
de contar como disponibles y aparecen en la vista de existencias en la
columna «Bloqueado». Un lote bloqueado no admite recepciones; las
devoluciones y reubicaciones en él siguen bloqueadas. La liberación
contabiliza de vuelta las existencias bloqueadas. Dividir un lote también
es un asiento: la cantidad dividida pasa al nuevo lote en el diario de
movimientos.

**Depurar existencias antiguas.** Hasta octubre de 2026 las salidas no
llevaban lote; por eso las existencias de un lote pueden superar lo que
realmente queda de él. Su administrador lo comprueba con el comando
`inventory:lots:repair`: sin opciones es una simulación con una tabla por
lote (saldo contable, resto de las capas de valoración, diferencia); con
`--apply` traspasa la diferencia a «sin lote» en valoración FIFO o FEFO, y
las existencias totales no cambian. No revisa los lotes con precio medio móvil —allí
la valoración no lleva capas por lote—; los lotes bloqueados solo se
traspasan tras su liberación.

**Ajustar el libro de valoración.** Hasta noviembre de 2026 algunas entradas llegaban al almacén sin valor (entrada manual, excedente de inventario, entrada en lote con precio medio móvil); por eso el libro de valoración puede quedar por debajo de las existencias. Su administrador lo comprueba con el comando `inventory:valuation-check`: una tabla por variante y almacén con existencias propias, cantidad en el libro de valoración y diferencia, sin valores. Con `--align` añade la cantidad que falta sin movimiento de almacén —al precio de compra de la variante; si no, a la media del almacén—. Ese valor es una estimación; la auditoría del almacén registra cantidad y coste unitario. Con FIFO y FEFO, la cantidad añadida sale primero, como la más antigua. El comando notifica además un libro de valoración por encima de las existencias, una media igual o inferior a cero con existencias positivas y un libro en una moneda distinta de la moneda predeterminada de la organización. Con `--repair` (consúltelo antes con `--dry-run`) baja al nivel de las existencias un libro que las supera —con FIFO y FEFO, los restos de capas sobrantes salen en el orden del método— y deduce del diario de almacén una media igual o inferior a cero, si el diario da la misma cantidad que el libro. Ambas cosas quedan en la auditoría del almacén; no se borra nada. Lo que no puede deducirse de forma inequívoca solo se indica. Con FIFO y FEFO, `--repair` reduce las capas del lote al que le falta la cantidad cuando las existencias del lote y el resto de las capas lo señalan de forma inequívoca; de lo contrario, las capas salen en el orden del método y el resultado lo indica. La ejecución de prueba muestra el mismo veredicto.

## Unidades, diario de almacén y ajustes

**Registrar en una unidad del artículo.** Si un artículo tiene otras unidades con factor de conversión (por ejemplo, 1 rollo = 100 m), el formulario de movimientos y la vista de escaneo ofrecen la selección **Unidad** junto a la cantidad. Siempre se contabiliza en la unidad base; la cantidad introducida y su unidad quedan en el movimiento. El redondeo es comercial a cuatro decimales. Se rechazan una cantidad que equivale a cero en la unidad base y una unidad no definida en el artículo.

**Diario de almacén.** La pestaña **Diario de almacén** lista todos los movimientos con fecha y hora, almacén, tipo de movimiento, cantidad en unidad base y la columna **Registrado como** (cantidad y unidad introducidas). La búsqueda, el almacén y el periodo superior acotan la lista.

**Caducidad.** Si un artículo tiene la propiedad «caducidad obligatoria», el almacén solo acepta su entrada mediante la recepción de mercancía de un pedido, con lote y fecha de consumo preferente. Se rechazan las entradas manuales y por escaneo. Un lote ya conocido aporta su fecha. El aviso de caducidad lista los lotes con existencias en el diario de almacén cuya fecha cae dentro del plazo previo, sea cual sea el método de valoración; los lotes agotados no se notifican.

**Ajustes de almacén.** Con el permiso de configuración de almacén, usted abre los **ajustes de almacén** en la vista de existencias. Allí elige el **método de valoración** de la organización (promedio móvil, FIFO o FEFO) y el **momento de la reserva** en fabricación (al liberar o al iniciar). Al cambiar a FIFO o FEFO, las existencias reciben una capa inicial al precio medio anterior. Solo se puede volver al promedio móvil cuando ya no queden existencias en capas, porque el promedio no se actualizó durante ese tiempo.

## Permisos, reservas y números de artículo

**Permisos separados.** Contabilizar movimientos, contar inventario, aprobar diferencias de inventario, modificar reservas y compensar asientos externos son permisos independientes. Quien podía contabilizar conserva contar, reservar y compensar; su administrador puede separar los permisos por rol.

**Modificar una reserva.** Con el permiso de reservas, el icono de lápiz de una reserva activa abre un diálogo con la cantidad reservada, retirada y pendiente. Allí usted fija la prioridad (un número menor significa mayor prioridad) y libera una cantidad parcial, por ejemplo para asignarla a otra orden.

**Aprobación de cuatro ojos.** En los ajustes de almacén puede activarse la aprobación de cuatro ojos para diferencias de inventario, con un umbral para el valor de existencias de la diferencia por línea. A partir del umbral no aprueba quien contó. El umbral y quien aprueba constan en el registro de auditoría.

**SKU y GTIN.** Los ajustes de almacén muestran quién gestiona el número de artículo, el SKU de las variantes y el GTIN. Se elige en la página «Rangos de numeración», rango «Artículo». Si un sistema de gestión de mercancías gestiona los números, los campos quedan bloqueados en el maestro de artículos y llegan con la sincronización.

**Existencias negativas a cuatro ojos:** si la organización exige en la configuración de almacén una aprobación a cuatro ojos para salidas a existencias negativas, una salida con «Permitir existencias negativas» se convierte en una solicitud en la bandeja de aprobaciones. Solo se registra cuando otra persona con el permiso «Autorizar existencias negativas» da su conformidad; solicitante y aprobador quedan en el registro de auditoría.

**Existencias por tipo de propiedad:** las salidas y las reservas comprueban las existencias del tipo de propiedad elegido. La mercancía del cliente, las existencias en consignación, del proveedor o del proyecto en el mismo almacén no cubren una salida de existencias propias, y viceversa. Tras una salida a existencias negativas, la siguiente entrada compensa primero el déficit; después solo se valora la cantidad que realmente queda en el almacén, al precio de coste de esa entrada. Si una entrada compensa un déficit, el diario de almacén muestra en su movimiento la diferencia de valoración: cantidad compensada × (precio de coste de la entrada − coste de las salidas anteriores); no se contabiliza. El libro de valoración de un almacén lleva una sola moneda por artículo: mientras el libro tenga existencias la conserva; un libro vacío lleva la moneda predeterminada de la organización. Una entrada en otra moneda se convierte al tipo mensual del día del registro.

**Propietario del material del cliente:** en el formulario de registro elige al cliente como propietario del material del cliente. Las salidas y las reservas con propietario comprueban solo su mercancía —la de otro cliente no las cubre— y con propietario no es posible una salida a stock negativo. Sin propietario, el material de clientes del almacén cuenta en conjunto, como hasta ahora. El diario de almacén indica el propietario en el movimiento.

**Existencias de terceros en la vista general:** debajo de cada variante, la vista general de existencias muestra las existencias de terceros en filas propias «de ello …», por tipo de propiedad y, en el material del cliente, por propietario, con la cantidad disponible, física y reservada. Las cantidades están incluidas en las cifras de la variante; las existencias de terceros no se valoran. Unas existencias saldadas no aparecen.

**Consumo de material en el parte de horas:** el material vinculado a un artículo con gestión de existencias registra, al anotarlo en el parte de horas o en «Hoy», la salida del almacén marcado como «Predeterminado» (si hay varios, el primero por nombre). El movimiento aparece en el diario de almacén con la cantidad y la unidad introducidas; un cambio registra la diferencia y eliminarlo lo devuelve. Rigen las reglas de esta página: existencias negativas solo con el permiso y, en su caso, cuatro ojos, lotes por fecha de caducidad, números de serie solo a través del almacén. El material que hasta ahora retiraba además aquí, en adelante regístrelo solo en el parte de horas; de lo contrario la salida cuenta dos veces.

**Variante del consumo de material:** si el artículo tiene varias variantes activas, el consumo registra la variante elegida en el parte de horas; sin elección, la variante predeterminada. Un cambio de variante devuelve la anterior y retira la nueva.

**Valoración de las salidas:** las salidas de existencias propias —en el formulario de registro, por escaneo, tras una aprobación a cuatro ojos, en el consumo de material de fabricación y al cumplir una reserva— se valoran según el método del artículo, como las entregas y el consumo de material: FIFO y FEFO consumen las capas de valoración, el precio medio ponderado reduce el libro de medias al precio medio actual. Las salidas de existencias de terceros (cliente, consignación, proveedor, proyecto) quedan sin valorar. La salida de almacén en la ficha del cliente también registra según el método del artículo; eliminar la asignación la devuelve como nueva capa al coste unitario de la salida en FIFO y FEFO, y al libro de medias con el precio medio ponderado.

**Valoración de las entradas:** una entrada en existencias propias —en el formulario de registro y por escaneo— se valora como la recepción de un pedido de compra. En el campo **Coste de entrada por unidad** indique el precio por unidad introducida (por ejemplo, por caja), con coma o punto; se registra por unidad base. Si queda vacío, se aplica el precio de compra de la variante (sin uno propio, el del artículo); sin precio de compra, la media actual del almacén, y sin ninguna valoración, cero. El precio está en la moneda en la que la valoración lleva el artículo en el almacén; si no, en la de la organización; un precio de compra en otra moneda se convierte al tipo mensual del día del registro. Si falta el tipo, la entrada se rechaza: mantenga el tipo en la contabilidad, en «Reglas contables» → «Tipos de cambio», o introduzca el precio de coste. El diario de almacén muestra el valor de cada movimiento y, en las entradas convertidas, el precio en la moneda del documento y el tipo. Con FIFO y FEFO la entrada crea una capa de valoración; con el precio medio ponderado recalcula la media. Las entradas en existencias de terceros quedan sin valorar. La recepción de mercancía de un pedido en un lote también sigue el método: con el precio medio móvil entra en el libro de la media; con FIFO y FEFO se convierte en una capa con lote y fecha de caducidad.

**Moneda y tipo de cambio en la entrada:** si el coste de entrada está en una moneda distinta de la del libro de valoración, elija en el formulario de registro la **moneda del precio** e indique en el campo **Tipo de cambio** las unidades de esa moneda por 1 unidad de la moneda del libro (por ejemplo, 1,0823 USD por 1 EUR). El tipo indicado prevalece sobre el tipo mensual de la contabilidad y queda, junto con el precio en la moneda del documento, en el movimiento de almacén; si el campo queda vacío, se aplica el tipo mensual. Sin tipo del campo ni de la contabilidad, la entrada se rechaza; nunca se registra 1:1. Así puede registrar una entrada en moneda extranjera incluso sin el módulo financiero. Sin moneda elegida se aplica la del libro de valoración.

**Redistribuir reservas:** en el diálogo «Modificar reserva» cede la cantidad abierta a otra reserva del mismo artículo, almacén y propiedad, por ejemplo a una orden con mayor prioridad. Una reserva más reciente nunca desplaza en silencio a una más antigua; la redistribución queda en el registro de auditoría y la línea de material de una orden de fabricación la sigue.

**Liberación manual:** el movimiento «liberación» solo libera la cantidad que usted reservó con el movimiento «reserva» sin registro de reserva, en el mismo almacén, la misma ubicación y el mismo tipo de propiedad (en material del cliente, del mismo propietario). Lo que exceda se rechaza y el mensaje indica la cantidad reservada libremente. La cantidad que mantiene una reserva (por ejemplo, una orden de fabricación) se libera en la lista «Reservas» mediante el icono de lápiz de la reserva.

**Valor del stock según el método:** El precio medio y el valor del stock de
la vista siguen el método de valoración del artículo: con el precio medio móvil,
del libro de medias; con FIFO y FEFO, de las capas de valoración abiertas (valor
de las cantidades restantes, media = valor ÷ cantidad). La clasificación ABC del
inventario cíclico usa los mismos valores.

**Valoración de traspasos y correcciones:** un traspaso se lleva su valor. El almacén de origen da salida según su método y el almacén de destino recibe el mismo valor: con FIFO y FEFO, una capa por cada capa consumida con su coste unitario, su fecha de entrada y su fecha de caducidad; con el precio medio ponderado, el almacén de destino recalcula su media. El valor del stock en todos los almacenes no cambia. Las correcciones de las existencias propias libres también se valoran —diferencias de inventario, el contraasiento de un conflicto con el sistema externo y el inventario de traspaso al dejar un sistema de gestión de mercancías—: un excedente como una entrada manual (precio de compra; si no, la media), un faltante según el método. El contraasiento de una salida valorada vuelve a entrar a su coste unitario. Las reservas, los bloqueos, la cuarentena y las existencias de terceros no cambian el valor del stock.

**Cambio de método con existencias antiguas:** al pasar de la media móvil a FIFO o FEFO rige el libro de la media: la capa inicial toma su cantidad y su media. Las capas restantes de entradas por lote de versiones anteriores se ponen a cero (queda en la auditoría del almacén, no se borra nada). Al volver a la media móvil, el libro asume unas existencias propias negativas al último coste conocido; la siguiente entrada compensa primero el descubierto.
