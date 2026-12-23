---
title: "Bandeja de conciliación"
topic: admin.integration-inbox
version: 8
keywords:
    - bandeja de integraciones
    - conflictos de importación
    - emparejar registros
    - asignar registros
    - registros sin asignar
    - conflicto de campo
    - conflicto de sincronización
    - número desconocido
    - dispositivos desconocidos
    - consulta sobre factura
    - comprobación de autenticidad
audience: []
related:
    - admin.integrations
    - admin.import
    - contacts.manage
    - finance.open-times
---

La bandeja de conciliación reúne **las importaciones recibidas que no se
pudieron asignar automáticamente** – de sistemas conectados, de la
importación CSV y de la entrada de correo. Nada se crea a ciegas: usted
decide en cada entrada.

**Tres casos:**

- **Sin asignar** – no existe un registro que corresponda al recibido.
- **Ambiguo** – hay varios registros posibles.
- **Conflicto de campo** – el registro es conocido, pero el estado local y el
  remoto se contradicen. Ambos estados se muestran uno junto al otro.
  En los clientes también cuenta la dirección de entrega; adoptar lo remoto
  solo escribe los campos divergentes, el resto de la dirección y de los datos
  bancarios se conserva.

**Número ya asignado:** un caso especial de conflicto de campo. Un
programa de contabilidad asignó a un cliente o proveedor un número que otro
registro ya lleva en WorkDiary. El caso indica el titular. Cambie allí el
número y elija **Adoptar lo remoto**; la siguiente sincronización también lo
adopta por sí sola.

**Cita eliminada en el origen:** una suscripción de calendario indica que falta
en el calendario una cita ya contabilizada. No hay ningún estado remoto que
adoptar. Abra el registro de tiempo, elimínelo (con los mismos permisos que en
la lista de tiempos; un tiempo ya facturado se mantiene) o dese por enterado
del aviso si el tiempo debe quedarse.

**Decidir:** asigna una entrada a un registro existente, la crea como nueva o
la descarta. En un conflicto de campo elige si se mantiene el estado local o
se aplica el remoto. La decisión queda visible en la entrada (Asignado,
Creado, Mantener local, Remoto aplicado, Descartado); con el filtro de estado
recupera las entradas ya resueltas.

**Grupos:** las entradas relacionadas aparecen arriba como grupo y se deciden
en un solo paso:

- **Tiempos importados** de un proyecto desconocido: elegir o indicar el
  cliente, opcionalmente el cliente final, y el proyecto, y contabilizar el
  grupo.
- **Dispositivos desconocidos** de la asistencia remota: vincularlos a un
  dispositivo y contabilizar.
- **Números de teléfono desconocidos:** asignarlos a un cliente; «Recordar el
  número de forma permanente» vale para llamadas futuras, un número
  compartido solo para esta.
- **Usuarios desconocidos** de una importación de tiempos: asignarlos a un
  usuario.
- **Citas periódicas** de calendarios: crear todo como citas.
- **Pedidos** del catálogo B2B: registrar como pedido.

«Mostrar entradas» despliega el contenido de un grupo. Un grupo también se
puede descartar por completo.

**Filtros:** las pestañas separan por fuente; el número indica las entradas
abiertas. Además filtra por estado, caso y entidad. Las listas de selección
muy largas se limitan a 1000 entradas – el campo de búsqueda de arriba a la
derecha acota la selección.

**Gestionar asignaciones:** WorkDiary recuerda una asignación realizada; las
importaciones posteriores del mismo registro pasan entonces sin preguntar. En
«Gestionar asignaciones» consulta y elimina esos vínculos.

**Correos:** Una entrada procedente de la recepción de correo puede
registrarse como nota de comunicación en el cliente, como ticket de
servicio, en el archivo de documentos o como factura entrante. Si WorkDiary
reconoció un número de factura o de documento pero no asignó el correo por
sí mismo (varios números, remitente desconocido), la entrada muestra los
candidatos; **Registrar como consulta sobre la factura** toma el correo con
el número indicado como consulta sobre la factura o sobre el documento del
programa de contabilidad. **Registrar como nota en el pedido** adjunta el
correo a un pedido abierto, por ejemplo cuando un cliente responde a la
factura pero se refiere al pedido.

La página está abierta a quienes pueden gestionar la facturación.

**Soberanía de datos:** Los casos marcados como «Soberanía de datos» los creó una integración que no gestiona el área (véase la página «Soberanía de datos»). El caso indica el sistema principal; no se escribió nada. **Asumir una vez** escribe exactamente una vez el estado retenido –por ejemplo, el ticket, la cita o el movimiento de existencias–; **Descartar** lo desecha y la misma operación no vuelve. El filtro de tipo «Soberanía de datos» muestra solo estos casos.

**Reabierto:** Un caso «Soberanía de datos» aplicado se vuelve a abrir cuando la integración quiere escribir un nuevo estado de la misma operación; uno descartado sigue descartado. Si la soberanía vuelve a permitir la escritura, la siguiente sincronización cierra por sí misma los casos abiertos como aplicados. Los casos de revisión anteriores «gestionado por otro sistema» se convierten en casos «Soberanía de datos» en la siguiente sincronización.

**Transferencia fallida:** WorkDiary no pudo enviar una operación al sistema conectado. Aquí no hay estado remoto. **Enviar de nuevo** lo intenta otra vez, **Descartar** cierra el caso. Si es seguro que no llegó nada (por ejemplo, porque la dirección se rechazó antes del envío), el botón envía de inmediato; en caso contrario le pedimos que lo compruebe antes en el otro sistema. El filtro de tipo «Transferencia fallida» muestra solo estos casos; ya no aparecen en «Conflicto de campo».

**Autenticidad:** Cada correo de la entrada de correo lleva una clasificación – «Auténtico», «Revisar» o «Precaución» – con sus motivos, por ejemplo un origen no confirmado, un dominio de remitente que se confunde con uno conocido, una dirección de respuesta distinta, un enlace cuyo texto indica otra dirección que su destino o unos datos bancarios que el remitente no había indicado antes. WorkDiary no procesa por sí solo los correos con «Precaución» (ni ticket ni factura recibida); esperan aquí su decisión. Se exceptúa una advertencia que solo afecta a los datos bancarios: una factura (por ejemplo, reenviada) sigue entonces su curso, y el bloqueo de pago la retiene en la remesa mientras su IBAN no coincida. Los adjuntos ejecutables o camuflados (como «factura.pdf.exe» o un nombre con caracteres invisibles) quedan bloqueados, también como fichero dentro de un archivo ZIP: no se pueden descargar ni procesar hasta que alguien con el permiso «Liberar adjuntos de correo bloqueados» los libere; la liberación queda registrada y la advertencia se mantiene. Compruebe unos datos bancarios nuevos a través de un número de teléfono del remitente que ya conozca, nunca con los datos del correo, y después registre **Comprobado por teléfono**. Sin este registro, unos datos bancarios indicados por primera vez se consideran conocidos a los 30 días; unos modificados, nunca. Una factura recibida cuyo IBAN contradice lo indicado antes por el remitente o por otra dirección del mismo proveedor solo entra en una remesa de pago cuando el IBAN se ha confirmado en la factura. WorkDiary solo muestra los cuatro últimos dígitos del IBAN. Se consideran dominios propios los de sus buzones de entrada, sus cuentas de correo compartidas y la dirección de contacto para facturas electrónicas. Si su organización escribe también con una segunda terminación (por ejemplo «empresa.com» junto a «empresa.de»), introdúzcala en la página «Recepción de correo» en **Dominios propios** (solo administradores de la organización); de lo contrario, los correos de allí cuentan como imitación. La lista rechaza los proveedores de correo gratuito y los dominios de sus clientes o proveedores. También para los dominios introducidos la comprobación sigue avisando cuando un correo llega desde un servidor ajeno o indica datos bancarios.
