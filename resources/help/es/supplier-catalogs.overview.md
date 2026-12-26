---
title: "Catálogos de proveedores"
topic: supplier-catalogs.overview
version: 5
keywords:
    - DATANORM
    - BMEcat
    - importar tarifa
    - mayorista
    - importación de catálogo
    - precios de compra
    - actualizar precios
    - grupos de descuento
    - OCI
    - IDS Connect
    - Open Masterdata
    - tienda online del proveedor
audience: []
modules:
    - module.lager
related:
    - articles.master
    - procurement.orders
---

Los catálogos de proveedores mantienen en el sistema las listas de
precios de sus proveedores — separadas del maestro de artículos propio,
pero vinculables con él.

**Fuentes de catálogo:** Por proveedor se crean una o varias fuentes.
Los formatos admitidos son DATANORM, BMEcat y CSV con mapeo de columnas
de libre asignación (número de artículo, denominación, precio de compra,
moneda, GTIN, número de fabricante, grupo de mercancías, disponibilidad,
plazo de entrega). Los archivos llegan por carga manual o por
recuperación remota automática en un intervalo seleccionable; una
shopinfo.xml cargada rellena previamente el mapeo, el juego de
caracteres y el separador. El mapeo se guarda en la fuente y se
reutiliza en recuperaciones posteriores.

**DATANORM en detalle:** Se admiten las versiones 4 y 5 — además de los
archivos de artículos (DATANORM.nnn), también grupos de descuento
(DATANORM.RAB), grupos de mercancías (DATANORM.WRG) y archivos de
precios (DATPREIS.nnn). Los precios de lista (indicador 1) se convierten
en precios netos de compra mediante el grupo de descuento; los archivos
de cambios no tocan las existencias (modo de procesamiento seleccionable
en el diálogo de importación). En archivos de precios específicos del
cliente, el registro de control K se comprueba contra el número de
cliente guardado en la fuente. El juego de caracteres suele ser CP850.
Los archivos con precios en marcos alemanes se rechazan.
En sentido inverso, la lista de artículos exporta el propio maestro como
catálogo DATANORM o archivo de precios DATPREIS (también por acceso de
catálogo B2B con precios del cliente). La versión 4 solo admite dos
decimales; el archivo DATAINFO.TXT adjunto indica qué precios se
redondearon.

**BMEcat en detalle:** Como precio de compra vale su precio de cliente
(`net_customer`) o, si falta, el precio neto de lista (`net_list`). Los
precios brutos de lista y los precios recomendados no se adoptan; si el
archivo solo contiene esos, el artículo queda sin precio de compra. Los
precios por 100 o por 1.000 se convierten a la unidad de pedido. Los
archivos de cambios y de precios solo modifican los artículos que
nombran; los que se comunican como eliminados quedan descatalogados.

**Importación:** Cada ejecución resume cuántos artículos de catálogo se
crearon, se actualizaron, cambiaron de precio o se marcaron como
descatalogados. Los artículos de catálogo llevan, además del precio de
compra, precios escalonados.

**Vinculación (fuentes de suministro):** Los artículos de catálogo se
vinculan manualmente o mediante propuesta por GTIN/EAN con artículos
propios (también variantes). Solo esta vinculación establece la fuente
de suministro — el maestro de artículos en sí no se ve afectado por la
importación. Las vinculaciones pueden deshacerse en cualquier momento.

**Cotejo de precios con aprobación:** Si una importación modifica el
precio de compra de un artículo vinculado, se genera una advertencia de
cálculo que debe revisarse y confirmarse. A partir de las reglas de
margen, el sistema calcula propuestas de precio de venta directamente en
el artículo de catálogo. La aceptación en el artículo nunca es
automática: en el modo directo la realiza el tramitador de forma
expresa; en el modo de cuatro ojos se genera en su lugar una solicitud
de aprobación que una segunda persona debe aprobar o rechazar.
Si el catálogo y el artículo están en monedas distintas, no hay
sugerencia.

**Salto a la tienda (OCI o IDS-Connect):** Las fuentes con acceso de
tienda registrado permiten el salto directo a la tienda web del
proveedor. El protocolo se elige en la fuente; IDS-Connect, como lo
ofrecen los mayoristas de electricidad y fontanería, requiere además su
número de cliente en el mayorista. El carrito llenado allí regresa como
borrador de pedido para el almacén de destino elegido. Se toman las
posiciones cuyo número de artículo del proveedor está asignado a un
artículo; las indicaciones de la tienda (como plazos de entrega o
artículos bloqueados) aparecen como aviso. Si la tienda indica que el
carrito ya se ha pedido, no lo pida una segunda vez. En las fuentes IDS,
el símbolo de tienda en la lista de artículos abre la página del
artículo directamente en la tienda.

**Open Masterdata:** Una fuente en formato «Open Masterdata» no lee un
archivo, sino que consulta el servicio web del mayorista por artículo,
mediante número de mayorista, GTIN o fabricante y número de fabricante.
La consulta muestra precio, disponibilidad, imágenes y documentos;
«Añadir al catálogo» crea el artículo de catálogo, que luego se vincula
o se pasa al maestro de artículos como cualquier otro. Con un intervalo
de consulta, workDiary pide periódicamente al mayorista los precios y la
disponibilidad de los artículos del catálogo; «Actualizar precios» lo
hace de inmediato. La URL del token, la URL de productos, el ID de
cliente y los datos de acceso los emite el mayorista; si el número de
cliente forma parte del inicio de sesión, lo indica su carta de acceso.

La lectura es posible con permisos de lectura de almacén; crear,
importar y vincular requieren permisos de contabilización de almacén.

## Ignorar posiciones

Las posiciones no vinculadas pueden **no adoptarse** de forma deliberada (icono de ojo en la fila). Las posiciones ignoradas quedan excluidas de las propuestas, la adopción masiva y la actualización de precios; el mismo icono las vuelve a incluir. Elimine primero el vínculo de una posición vinculada.
