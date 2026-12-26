---
title: "Editar una orden"
topic: diary-entries.edit
version: 6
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
    - solicitar documentos
    - esperando al cliente
    - recordatorio amable
    - aparcar orden
    - seguimiento
    - lista para empezar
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

## Documentos y lista para empezar

En la sección **Documentos y seguimiento** mantiene la lista de documentos que
espera del cliente para esta orden. **Desde la ficha** añade los documentos
registrados para este cliente y este servicio (si no, las plantillas de la
organización); **Copiar del año anterior** copia la lista de la última orden del
mismo tipo. Cada posición está «esperada», «solicitada», «recibida» o «no
necesaria»; al recibirla registra la fecha y, si lo desea, el documento.

El semáforo **Lista para empezar** se pone en verde cuando está todo, en amarillo
cuando aún falta algo y en rojo cuando falta un documento marcado como
importante. Sin lista no hay semáforo. El semáforo no bloquea nada: siempre puede
empezar. En el libro de órdenes, las órdenes listas para empezar aparecen
primero y el filtro **Lista para empezar** acota la lista. La **Ficha de
documentos** de un cliente se abre desde el cockpit del cliente o desde la lista
**Esperando al cliente** (permiso «Gestionar la ficha de documentos esperados»).

## Solicitar documentos y recordar

**Solicitar documentos** abre un correo al cliente con el texto predefinido y la
lista de posiciones que faltan. Tras el envío, las posiciones quedan
«solicitadas» y la orden aparece en la lista **Esperando al cliente**. El estado
de la orden solo cambia si elige «Poner la orden en ‹Esperando al cliente›».

La lista **Esperando al cliente** muestra por orden qué falta, cuántos días lleva
esperando y cuándo se recordó por última vez, las más antiguas primero. Si el
cliente responde (correo, subida en el portal, consulta), la fila muestra
**Respuesta recibida – ver**; la fila permanece hasta que lleguen los documentos
o termine la espera. **Recordar amablemente** envía un correo sin plazo, si lo
desea para todas las órdenes en espera de un cliente a la vez; cada orden
conserva su constancia. En la lista ajusta tras cuántos días propone la bandeja
de trabajo un recordatorio (14 días por defecto). Solo se recuerda cuando usted
lo inicia.

## Aparcar una orden

**Aparcar** aparta una orden abierta con motivo y nota hasta un día o hasta que
llegue un documento concreto. Hasta entonces no aparece en el libro de órdenes ni
en la bandeja de trabajo; **Mostrar aparcadas** la muestra. El día elegido (desde
la medianoche de su zona horaria) o al recibir el documento vuelve como
**Seguimiento pendiente** y se avisa a la persona responsable. **Dejar de
aparcar** la recupera en cualquier momento. Aparcar no cambia el estado.

## Presentar para aprobación

En la sección **Aprobaciones del cliente** usted presenta al cliente un
documento del encargo para su aprobación, por ejemplo la declaración terminada.
**Presentar para aprobación** abre un diálogo con **Documento**, **Nota para el
cliente** y **Vía**. Se presenta la versión actual con su suma de control
(SHA-256); los documentos confidenciales y los expedientes de personal no se
pueden presentar. Una nueva presentación del mismo documento sustituye a la
abierta y necesita una nueva aprobación.

- **Portal del cliente**: el cliente ve la presentación en **Aprobaciones**,
  abre la versión y la aprueba o formula una pregunta. Antes de la aprobación,
  workDiary vuelve a comprobar la suma de control. Una pregunta aparece como
  consulta en el encargo.
- **Correo electrónico**: la versión se envía como adjunto con la referencia
  del encargo en el asunto. Si el cliente responde, la respuesta aparece en la
  sección; si contiene palabras como «apruebo», se marca **Parece una
  aprobación**. Solo queda aprobada cuando usted elige **Registrar como
  aprobación**.

Tras la aprobación, la persona y la hora quedan registradas en el encargo y en
el historial del documento, y se avisa a quien lo presentó. Si el tipo de
entrada define un estado tras la aprobación del cliente, el encargo pasa a él
por la vía de estados permitida; si el paso no está permitido, se queda como
está y el historial indica el motivo. **Retirar** termina una presentación
abierta.
