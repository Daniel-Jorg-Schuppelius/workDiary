---
title: "Archivado automático de correos"
topic: communication.mail-filing
version: 1
keywords:
    - archivado automáticamente
    - archivado de correos
    - simulación
    - deshacer
    - referencia en el asunto
    - repartir adjuntos
    - ZIP
    - regla de remitente
    - buzón de entrada
audience: []
related:
    - communication.notes
    - admin.integration-inbox
    - diary-entries.edit
---

La entrada de correo puede archivar por sí misma los correos en el pedido
correcto cuando la coincidencia es segura. El archivado sigue el mismo camino
que a mano: una nota de comunicación en el pedido, los adjuntos en el archivo
de documentos del pedido y las posiciones correspondientes de la lista de
solicitudes como recibidas.

## Cuándo se archiva un correo

Una coincidencia es segura en dos casos:

- **Referencia en el asunto.** Los correos de un pedido (solicitud,
  recordatorio, respuesta a una nota) llevan al final del asunto una referencia
  entre corchetes, por ejemplo «[#a1B2c3D4e5-0f1e2d3c]». Se conserva cuando el
  cliente responde. La referencia se comprueba: una referencia copiada o
  modificada y la de otra organización no se reconocen.
- **Remitente.** El remitente pertenece a exactamente un cliente, y este
  cliente tiene exactamente un pedido abierto o exactamente uno que espera
  documentos.

Nunca se archivan correos sin comprobación de autenticidad en verde, correos
generados automáticamente (respuestas de ausencia, informes de entrega),
correos de buzones de facturas, llamadas o tickets ni correos de buzones
personales del cliente de correo.

Un correo solo pasa a verde cuando en el buzón de entrada figura el
«Identificador del propio servicio de verificación (authserv-id)». Sin este
dato, todo correo se queda en «Revisar» y el archivo automático no archiva nada.

## Activar

En la administración de la entrada de correo, **Archivado automático** abre los
ajustes:

1. **Nivel**: «Desactivado» (predeterminado), «Simulación» o «Activado». En la
   simulación no se archiva nada, pero el registro muestra lo que se habría
   archivado. Observe primero en simulación.
2. **Umbral**: de 85 a 100. Una referencia cuenta 100, un remitente con
   exactamente un pedido abierto 90, con exactamente un pedido en espera 85.
3. Puede elegir otro nivel por **buzón**. «Desactivado» para la organización
   desactiva todos los buzones.

## Registro «Archivado automáticamente»

La lista en **Notas de comunicación → Archivado automáticamente** muestra hora,
cliente, pedido, destinatario, motivo, autenticidad y semáforo de tono. Los
archivados abiertos aparecen siempre; los vistos y deshechos, dentro del
periodo de la cabecera. La persona responsable del pedido, o en su defecto la
responsable del cliente, encuentra cada archivado en su lista de trabajo y lo
marca con **Visto**.

## Deshacer

**Deshacer** restablece el estado anterior al archivado: el caso vuelve a estar
abierto en la entrada, la nota y los documentos se eliminan y las posiciones
vuelven a estar abiertas. Si elige el cliente correcto, WorkDiary registra allí
el correo como nota y, si lo desea, recuerda el remitente para ese cliente.
Para ello necesita el permiso «Ver y deshacer los archivados automáticos de
correos de todas las personas».

## Repartir adjuntos

En un correo de la entrada y en una nota de comunicación, **Repartir adjuntos**
abre un diálogo: para cada adjunto elige cliente, pedido o posición de una
lista de solicitudes y el tipo de documento, o lo deja sin archivar. Los
archivos ZIP se abren con un máximo de 100 ficheros y 50 MB por archivo. Los
archivos comprimidos dentro de otro quedan cerrados. El origen indica el
correo y la ruta dentro del archivo. Los adjuntos bloqueados por la
comprobación de autenticidad solo se pueden repartir tras su liberación.
