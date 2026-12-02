---
title: "Editar una orden"
topic: diary-entries.edit
version: 5
keywords:
    - cambiar orden
    - detalles de la orden
    - expediente
    - cambiar estado
    - cerrar orden
    - completar trabajo
    - añadir adjunto
    - añadir comentario
    - clasificación obligatoria
    - tamaño máximo de adjuntos
audience: []
related:
    - diary-entries.create
    - protocols.create
---

Pulse el título de la orden en la lista del libro de órdenes para abrir
la vista de detalle (expediente). La edición directa se realiza en las
distintas secciones (comentarios, adjuntos, tiempos, protocolos). Las
clasificaciones obligatorias deben completarse antes de cambiar el
estado a **Resuelto**. Las notas de comunicación se muestran en orden
cronológico bajo la orden y permanecen visibles durante toda su vida.
Los adjuntos pueden tener hasta **25 MB**; los archivos mayores deben
referenciarse mediante almacenamiento externo.

La **Duración prevista (HH:MM)** se cambia en la ventana de edición, sección
**Período**. Si vacía el campo, vuelve a aplicarse la duración del servicio de una orden planificada; si no, la duración de la franja
horaria o de la cita.

**Ciclo de vida:** devuelva una orden aceptada con **Devolver la aceptación** e
indique el motivo; la orden vuelve a «Planificado». **Pausar** y **Cancelar**
detienen los cronómetros en marcha de la orden y registran el tiempo. **Cerrar**
requiere que no haya ningún cronómetro en marcha; el mensaje indica quién sigue
activo. Una cancelación archiva los protocolos abiertos e interrumpe los
procedimientos en curso; los protocolos firmados se conservan. En la recepción
se registra la persona que firmó en el cliente; si el protocolo no lleva firma
del cliente, el diálogo pide el nombre.

**Facturado:** cuando emite una factura que factura tiempos de una orden
recepcionada, o traspasa esos tiempos a su programa de contabilidad, la orden pasa
por sí sola a «Facturado» y nombra el documento. Si el documento se anula, la
orden vuelve a «Recepcionado». Si el documento ya existe antes de la recepción,
esta pasa la orden directamente a «Facturado». La introducción manual sigue siendo
posible.

**Material:** del mismo modo, una factura de material o el traspaso de material
factura la orden si el material figura en una hoja de horas con tiempos de esta
orden.

**Filtrar el historial:** encima del historial elija período, uno o varios
tipos, una persona y «Solo relevante para el cliente».
