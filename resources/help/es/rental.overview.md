---
title: "Alquiler de equipos"
topic: rental.overview
version: 10
keywords:
    - arrendador
    - apartamento vacacional
    - arrendamiento
    - alquiler de maquinaria
    - alquiler de herramientas
    - renta de equipos
    - parque de alquiler
    - contrato de alquiler
    - fianza
    - reservar equipo
    - devolución
    - acta de entrega
    - calendario de disponibilidad
    - tarifa de alquiler
    - telemática
audience: []
modules:
    - module.rental
related:
    - claims.overview
---

El módulo gestiona el alquiler de equipos y máquinas como expedientes
trazables — desde la reserva y la entrega hasta la devolución, la fianza
y la facturación.

**Parque de equipos:** un perfil de alquiler hace alquilable un activo
(grupo, tiempos de margen, accesorios, tarifa predeterminada).

**Disponibilidad:** el calendario muestra reservas, alquileres y ventanas
de mantenimiento. Las dobles reservas y los equipos bloqueados se
impiden de forma visible. Se aplica el período de la cabecera, con una pestaña por
mes.

**Expediente de alquiler:** cada operación recibe un número (VER-…); la
versión de la tarifa aplicada se congela como instantánea.
La persona de contacto se rellena desde el cliente al elegirlo y sigue siendo editable.

**Entrega y devolución:** protocolos separados documentan estado,
accesorios, contadores, fotos y firma; la devolución lleva la decisión
posterior (limpieza, reparación/bloqueo, reclamación).

**Puntos del acta:** los formularios de entrega y devolución registran,
además del estado general, una lista de comprobación, los accesorios, puntos
de estado y, en la devolución, el consumo. Los puntos de control y los
accesorios proceden del perfil de alquiler; desmarque un accesorio que falte.
El expediente muestra los puntos en «Mostrar los puntos», y también el portal
del cliente, sin observaciones internas.

**Estado mínimo:** en el perfil de alquiler usted define la sede habitual, el
estado mínimo y el estado actual. Cada devolución toma el estado del acta. Si
es inferior al mínimo, el equipo no puede reservarse ni usarse como sustituto
hasta que ajuste el estado en el perfil tras la reparación.

**Limpieza:** «Limpieza necesaria» en el acta de devolución crea una franja de
limpieza; durante ella el equipo no puede asignarse. «Limpieza terminada» en
el expediente lo libera antes de que termine la franja.

**Prerreservas:** si otro expediente tiene una prerreserva en el periodo, el
expediente muestra un aviso con los expedientes afectados. La reserva sigue
siendo posible.

**Facturación:** las partidas se aprueban y facturan localmente o se
transfieren al sistema de facturación principal. La fianza es una
operación financiera separada.

**Lugar de uso y geocerca:** Cuando llegan posiciones de equipos por
importación (por ejemplo, de una exportación telemática), WorkDiary
comprueba durante un alquiler si el equipo está en el lugar de uso: en la
ubicación del alquiler con el radio fijado en la configuración o, si no,
dentro de las geocercas del cliente. Si lo abandona, se notifica a la
persona responsable y a la jefatura de equipo.

## Viviendas y alquiler vacacional

El perfil **Arrendadores** recomienda el módulo de alquiler. La vista utiliza el período global y muestra también viviendas libres. Los arrendamientos guardan inquilino, inicio, fin opcional, alquiler, gastos y fianza. Un arrendamiento confirmado bloquea hasta el último día incluido, indefinidamente si no hay fin. Indique la fecha al salir; cancelar elimina toda la ocupación.

Aceptar una solicitud vacacional crea una reserva firme. La tarifa diaria representa el precio por noche y la limpieza final es opcional. Se comprueban capacidad, estancia mínima y horarios. Publique la vivienda y habilite las solicitudes para el cliente. Alquileres y fianzas son datos administrativos del MVP, sin facturación automática.

El perfil incluye además tres procedimientos (**Entrega de vivienda**, **Inspección de salida**, **Cambio de huéspedes**), el **acta de entrega de la vivienda** con lecturas de contadores y llaves, plantillas de contrato para el arrendamiento de vivienda con y sin renta indexada y para las condiciones de alquiler de un apartamento vacacional, con plazos como la liquidación anual de gastos, y campos propios de la vivienda (superficie, habitaciones, planta, mascotas, certificado energético). Un arrendamiento solicitado se confirma, rechaza o cancela; uno confirmado se puede cancelar. Los arrendamientos cancelados o rechazados no se modifican.

## Reserva directa con pago anticipado en línea

Si en «Organización y configuración» está definido un **Pago anticipado en la
reserva directa** (o el objeto de alquiler tiene un porcentaje propio), la
reserva directa en el portal de clientes lleva a la página de pago del
proveedor de pagos:

- El importe es la parte configurada del precio bruto de la lista de precios
  estándar. El IVA incluido sigue el lugar de la prestación del servicio
  estándar de la organización, como la factura posterior del expediente (por
  ejemplo «Servicio relacionado con un inmueble» para apartamentos vacacionales
  o «Servicio del catálogo» para equipos alquilados); la contabilidad registra
  el mismo IVA con el pago.
- El expediente se reserva de inmediato y retiene el equipo hasta el **plazo de
  pago**. Hasta entonces la reserva figura como **pago pendiente** en
  **Solicitudes de alquiler**.
- Al recibir el pago (aviso del proveedor o regreso del cliente), la reserva
  queda **aceptada**; solo entonces recibe usted el aviso.
- Sin pago dentro del plazo, la reserva **caduca**, el expediente se cancela y
  el equipo vuelve a quedar libre. Si un pago llega después, WorkDiary no
  confirma nada, sino que se lo comunica para un reembolso o una nueva
  reserva.
- El expediente muestra el pago anticipado abonado. Al traspasar las posiciones
  de alquiler a la factura, se asigna a la factura y la cubre. La anulación de
  esa factura lo libera; la siguiente factura lo descuenta.
- Si un programa de contabilidad gestiona las facturas, el pago anticipado se
  considera descontado con el traspaso de las posiciones de alquiler: el
  expediente y el registro del traspaso indican el importe que debe descontar
  allí en la factura, y un traspaso posterior no lo vuelve a contar.
- Si WorkDiary lleva la contabilidad, la bandeja de contabilización registra
  el pago anticipado en la fecha de pago como anticipo recibido, con IVA: el
  impuesto nace con el cobro (tributación mínima por lo percibido), no solo
  con la factura. La factura de WorkDiary que lo descuenta liquida el
  anticipo: su crédito es solo el resto pendiente, y el IVA del anticipo se
  compensa con el impuesto de la factura, de modo que nace una sola vez. Una
  factura de anulación revierte la liquidación; el anticipo vuelve a quedar
  pendiente hasta que la siguiente factura lo descuente. Un reembolso después
  de contabilizar devuelve el pago y la factura a la bandeja de
  contabilización (anular y volver a contabilizar). Para ello, la asignación
  de cuentas necesita el rol «Anticipos recibidos» (incluido en las
  plantillas SKR03 y SKR04).

**Estado mínimo en la entrega:** el estado mínimo del perfil de alquiler también se aplica en la entrega. Si el estado ha empeorado desde la reserva, WorkDiary rechaza la entrega hasta que el equipo esté reparado y el estado actualizado en el perfil.

## Condonar una fianza

Una fianza solicitada que aún no se ha recibido se puede **condonar** con un motivo. Después muestra **Renunciado**; el motivo queda en el registro del alquiler.
