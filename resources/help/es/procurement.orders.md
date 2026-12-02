---
title: "Compras y pedidos"
topic: procurement.orders
version: 6
keywords:
    - orden de compra
    - pedido a proveedor
    - recepción de mercancía
    - entrega parcial
    - aviso de envío
    - propuestas de reposición
    - punto de pedido
    - cantidad mínima de pedido
    - entregas previstas
    - reponer stock
audience: []
modules:
    - module.lager
related:
    - inventory.stock
    - articles.master
    - manufacturing.orders
    - contacts.manage
---

Los pedidos de compra registran la compra de artículos a un proveedor
para un almacén de destino. Los encontrará en **Ventas y facturación** →
**Aprovisionamiento y catálogos** → **Pedidos de compra**. Con **Nuevo
pedido** se crea primero un borrador con **Proveedor**, **Almacén** y,
opcionalmente, **Fecha de entrega** y **Nota**. Con **Añadir línea**
completa las líneas del pedido (**Artículo**, **Cantidad** y,
opcionalmente, **Precio unitario**) y después realiza el pedido con
**Pedir**. Solo se pueden pedir los artículos marcados como
**Comprable**. El estado pasa por «Borrador», «Pedido», «Parcialmente
recibido», «Recibido» o «Cancelado».

La **Entrada de mercancía** se registra contra cada línea del pedido y
aumenta el stock de forma valorada; se admiten entregas parciales y en
exceso, y las columnas **Pedido** y **Recibido** muestran el avance.
Como alternativa, con **Registrar aviso de entrega** puede anotar las
cantidades anunciadas para un pedido y registrar después la entrada a
partir de él con **Registrar entrada**. La pestaña **Entradas previstas**
abre la vista «Entradas previstas», que enumera las líneas abiertas de
los pedidos realizados, ordenadas por fecha de entrega.

La pestaña **Sugerencias de pedido** determina, tras **Seleccionar
almacén**, la **Necesidad** a partir del punto de pedido y de las
solicitudes abiertas y propone cantidades (**Sugerido**) teniendo en
cuenta la cantidad mínima de pedido y el proveedor preferido. **Crear
pedidos** genera a partir de ellas borradores por proveedor, que conviene
revisar antes de pedir. Crear, pedir y registrar requieren el permiso
**Registrar movimientos de stock**; **Cancelar** un pedido es
irreversible.

## Semáforo de justificantes

Si el proveedor debe aportar justificantes obligatorios (por ejemplo, certificado de exención o seguro), la cabecera del pedido muestra su **semáforo**: verde si todo es válido, amarillo si algo vence pronto, rojo si faltan o han caducado. Al hacer clic se abre el resumen de justificantes. Si el rojo bloquea el envío lo sigue determinando el ajuste de los justificantes.

## Respuesta del proveedor por GAEB

Además de la confirmación openTRANS, **Importar respuesta del proveedor** también lee archivos comerciales GAEB. Un **X97** (confirmación del pedido X96) guarda cantidad, precio y fecha confirmados por línea e informa de desviaciones sin cambiar el pedido. Un **X94** (oferta de precios a la solicitud X93) aplica los precios unitarios ofertados al pedido mientras sea borrador. Las líneas se asignan por el número de artículo del proveedor; el archivo debe corresponder al número del pedido. La propia solicitud de precios (**Solicitud de precios (GAEB X93)**) y el campo para la oferta están en el pedido en borrador.

## Unidad de pedido y recepción de mercancía

Si el artículo tiene otras unidades, usted elige la **unidad de pedido** al añadir la posición (por ejemplo, rollo en lugar de metro). La cantidad y el precio unitario se entienden entonces por unidad de pedido, al igual que las cantidades pedida y recibida de la línea. La recepción convierte a la unidad base: el almacén recibe la cantidad en unidad base, el precio de coste se lleva por unidad base y el diario de almacén muestra el registro en la unidad de pedido. El tamaño de envase de un artículo de proveedor sigue siendo una magnitud de redondeo de las propuestas de pedido en unidad base.

Los artículos con la propiedad «caducidad obligatoria» exigen lote y fecha de consumo preferente en la recepción; un lote ya conocido aporta su fecha.

**Registrar y anular un aviso de entrega:** la entrada de mercancía de un aviso de entrega se registra una sola vez. Un aviso registrado ya no se puede anular porque su entrada figura en las existencias; un error se corrige con un asiento contrario en el almacén. Solo se puede anular un aviso abierto.

**Pedido en moneda extranjera:** la recepción de un pedido en una moneda distinta de la del libro de valoración se convierte al tipo mensual del día del registro; el precio en la moneda del pedido y el tipo quedan en el movimiento de almacén (diario de almacén). Si falta el tipo del mes, la recepción se rechaza hasta que se mantenga en la contabilidad, en «Reglas contables» → «Tipos de cambio»; nunca se registra 1:1. También puede indicar el tipo directamente en la recepción: en una línea en moneda extranjera aparece allí el campo **Tipo de cambio** (unidades de la moneda del pedido por 1 unidad de la moneda del libro), rellenado con el tipo mensual si hay uno registrado. El tipo indicado prevalece sobre el tipo mensual; así puede registrar la recepción incluso sin el módulo financiero. El mismo campo aparece en la recepción desde un aviso de entrega, una vez por par de monedas; el tipo vale allí para todas las líneas de ese par.

## Tipos de acreditación y propuesta de pedido

En **Acreditaciones obligatorias → Tipos de acreditación** usted gestiona los tipos propios de la organización: denominación, validez habitual, preaviso, comportamiento si falta la acreditación y si el tipo es obligatorio. Con etiquetas, la obligación solo se aplica a los proveedores que tengan una de ellas (oficio, tipo de servicio). Los tipos del catálogo son plantilla y pueden adoptarse como tipo propio; los tipos propios se desactivan en lugar de eliminarse.

Su gestión requiere el permiso **Gestionar los tipos de justificantes de proveedores** (por defecto: administración y dirección). No basta con poder editar proveedores, porque un tipo de justificante puede bloquear el envío de pedidos a todos los proveedores de la organización.

La **propuesta de pedido** redondea al tamaño de envase del artículo del proveedor. Si el artículo tiene una unidad con exactamente ese factor, la propuesta pide en esa unidad y convierte el precio por unidad de pedido.
