---
title: "Ofertas"
topic: quotes.overview
version: 9
keywords:
    - crear presupuesto
    - presupuesto
    - cotización
    - propuesta comercial
    - enviar oferta
    - aceptación online
    - aceptación parcial
    - plazo de validez
    - confirmación de pedido
    - convertir en factura
    - partidas opcionales
    - nueva versión
    - documentos relacionados
    - cadena de documentos
    - número de oferta
    - oferta a Lexoffice
    - número de confirmación
    - albarán
    - entrega parcial
    - número de albarán
audience: []
modules:
    - module.vertrieb
related:
    - invoices.manage
    - admin.text-blocks
---

Las ofertas recorren un ciclo de vida fijo: borrador → aprobación →
envío → decisión del cliente → conversión en una factura. La vista
general filtra por cliente y estado (borrador, aprobada, enviada,
aceptada, aceptada parcialmente, rechazada, vencida).

**Borrador:** Una oferta se crea con cliente, proyecto opcional, plazo
de validez y texto de condiciones. Las partidas (descripción, cantidad,
unidad, precio unitario, tipo impositivo) solo pueden añadirse,
modificarse y eliminarse en el borrador; los totales se recalculan
automáticamente al hacerlo. Algunas partidas pueden marcarse como
opcionales — si el cliente rechaza solo estas, sigue tratándose de una
aceptación completa.

**Aprobación y envío:** Tras la aprobación, la oferta se marca como
enviada. En ese momento se genera un enlace de aceptación para el
cliente: se muestra en texto claro exactamente una vez y solo se
almacena un valor de verificación — el enlace debe por tanto copiarse de
inmediato y enviarse con el mensaje de la oferta (correo electrónico o
carta). Desde el envío, el estado es funcionalmente inmutable; los
cambios se realizan exclusivamente mediante una nueva versión que
referencia a la anterior. La cadena completa de versiones permanece
visible en la oferta.

**Decisión del cliente:** A través del enlace, el cliente puede
consultar la oferta sin iniciar sesión y aceptarla, aceptarla
parcialmente (selección de partidas concretas) o rechazarla. Como
alternativa, el tramitador documenta internamente una decisión
comunicada por teléfono o por escrito, en caso de rechazo con motivo
opcional. Vencido el plazo de validez ya no es posible la aceptación;
las ofertas vencidas, rechazadas o enviadas pueden convertirse en una
nueva versión y ofrecerse de nuevo.

**Factura:** Las ofertas aceptadas o parcialmente aceptadas se
convierten con un clic en una factura en borrador. Se transfieren
exclusivamente las partidas aceptadas; a continuación, la factura
recorre el proceso normal de facturación (revisar, emitir, enviar). En
la oferta quedan enlazadas las facturas surgidas de ella, de modo que el
camino desde la oferta hasta el documento es trazable.

Los borradores de oferta sin envío pueden eliminarse; todo lo posterior
al envío se conserva como historial.

**Facturado en el programa contable:** si una oferta aceptada se factura en
el programa contable y no aquí, márquela desde el menú de la página de la
oferta con **Facturado en el programa contable**, si lo desea con el número
de factura utilizado allí. La oferta sale así de la lista **Presupuestos
aceptados sin factura**; la marca puede quitarse de nuevo. La acción está
disponible mientras no exista ninguna factura para la oferta.

**PDF:** cada oferta puede descargarse como PDF (con marcado de opciones
y desglose de impuestos); las ofertas enviadas conservan permanentemente el
diseño del momento del envío. La confirmación de pedido es un documento propio
(véase más abajo).

## Documentos relacionados

Al final de la página, **Documentos relacionados** muestra todos los
documentos vinculados a este: la oferta y sus versiones, facturas, anticipos y
factura final, abonos y anulaciones, albaranes, órdenes de fabricación y
traspasos. Si un programa de contabilidad ha asumido un documento, su
contraparte aparece allí con el número del programa. También aparecen las
relaciones que comunica el propio programa, por ejemplo un anticipo creado en
Lexoffice. La columna **Relación** indica qué es el documento respecto a este;
«a través de …» nombra el documento por el que existe la relación.

## Número de oferta del programa de contabilidad

Si en la página **Series numéricas** elige un programa de contabilidad
(Lexoffice, easybill u orgaMAX) para **Oferta**, una oferta nueva lleva primero un
número provisional. Al **enviarla**, WorkDiary crea la oferta en el programa,
la cierra allí y adopta su número; solo entonces se genera el PDF. Si la
transferencia falla, la oferta sigue aprobada y puede repetir el envío. Una
nueva versión es en el programa una oferta nueva con su propio número.
Lexoffice marca las posiciones opcionales como opcionales; easybill las
incluye sin cálculo; orgaMAX no las toma.

## Confirmación de pedido

Para una oferta aceptada, **Crear confirmación de pedido** crea un documento
propio con las posiciones aceptadas. La confirmación de pedido tiene su propia
serie numérica (**Series numéricas**, serie «Confirmación de pedido»). Con
**Confirmar** recibe su número; si un programa de contabilidad (Lexoffice, easybill u orgaMAX) asigna el número, WorkDiary la transfiere en ese momento. Después
están disponibles el PDF y el envío por correo. Anular la retira en WorkDiary;
en el programa se mantiene.

## Albarán

Una confirmación de pedido confirmada ofrece **Crear albarán**. El albarán
toma las cantidades aún no entregadas, sin precios. Para una entrega parcial,
ajuste las cantidades en **Editar cantidades**; 0 quita una posición de este
albarán, que queda pendiente para el siguiente. **Entregar** fija el número de
la serie «Albarán»; si un programa de contabilidad (Lexoffice o easybill)
asigna el número, WorkDiary transfiere el albarán en ese momento. Después están
disponibles el PDF y el envío por correo. Los albaranes de fabricación se crean
con cada entrega (véase órdenes de fabricación).

## Visto y firma

Cuando el cliente abre la oferta mediante el enlace o en el portal de clientes, la cabecera muestra **«Visto por el cliente el …»**; cuenta la primera apertura de una oferta enviada. Al aceptar, el cliente puede indicar opcionalmente su **nombre** y **firmar**. La firma se guarda como imagen en la oferta y queda registrada con nombre y fecha en el estado de aceptación congelado; aceptar sin firma sigue siendo posible.

**Emisor y persona de contacto** quedan fijados al enviar la oferta o al
confirmar la confirmación de pedido, igual que la factura al emitirla. Los cambios
posteriores en los datos de empresa, fiscales o de contacto no modifican el
documento enviado.

## Introducción, condiciones y cierre

Las ofertas, confirmaciones de pedido y albaranes nuevos toman los bloques estándar de
su tipo de documento (**Ajustes**, grupo **Finanzas y nómina**, **Bloques de texto**). En el borrador, los textos se
cambian con **Editar textos**; las condiciones indicadas en el diálogo de la oferta
tienen prioridad. WorkDiary rellena los marcadores, como el saludo o la fecha de
validez, al enviar la oferta, al confirmar la confirmación de pedido y al entregar el
albarán. Después, el texto queda fijado.
