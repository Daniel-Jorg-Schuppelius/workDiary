---
title: "Cambios comunicados desde el portal del cliente"
topic: customer.change-requests
version: 2
keywords:
    - cambio comunicado
    - cambio de dirección
    - cambio de cuenta bancaria
    - nuevo IBAN
    - principio de los cuatro ojos
    - llamada de verificación
    - comprobado por teléfono
    - portal del cliente mis datos
audience: []
related:
    - customer.intakes
    - customer.queries
---

En el portal, en **Mis datos**, los clientes comunican cambios de dirección,
dirección de entrega, cuenta bancaria, datos de contacto y personas de
contacto. Ninguna comunicación modifica directamente los datos maestros: solo
se aplica después de su confirmación. Pueden revisarlas las personas con el
permiso **Revisar y aplicar cambios comunicados desde el portal del cliente**.
Las comunicaciones abiertas aparecen además en la cola de trabajo, en la
bandeja de aprobaciones y en el cockpit del cliente.

La lista muestra siempre las comunicaciones abiertas y las cerradas dentro del
periodo elegido en la cabecera. El IBAN aparece allí solo con sus cuatro
últimos dígitos.

## Revisar

**Revisar** abre la comunicación con **Cambio comunicado**: para cada campo, el
valor en el momento de la comunicación y el valor comunicado. Si los datos
maestros han cambiado desde la comunicación, la página muestra además **Datos
maestros hoy**. La aplicación sobrescribe ese estado, por lo que usted confirma
expresamente la diferencia en el diálogo de confirmación. Una comunicación así
no se puede confirmar desde la bandeja de aprobaciones.

- **Aplicar** escribe los valores comunicados en los datos maestros; el cambio
  figura en el historial de cambios del cliente.
- **Rechazar** exige un motivo, que el cliente lee en el portal.

Si una persona de contacto con áreas asignadas, como facturas o reclamaciones
de pago, recibe una nueva dirección de correo, la página de revisión le avisa:
tras la aplicación, los correos de esas áreas van a la nueva dirección.

Si el programa de contabilidad lleva los datos maestros, introduzca el cambio
también allí; de lo contrario, la próxima sincronización lo sobrescribe.

## Cuenta bancaria: cuatro ojos y llamada de verificación

Una nueva cuenta bancaria necesita dos confirmaciones de dos personas
distintas. La **Primera confirmación** aún no modifica los datos maestros;
quien la dio no puede dar la segunda, tampoco desde la bandeja de
aprobaciones.

Compruebe antes el cambio por teléfono. La tarjeta **Llamada de verificación de
la cuenta bancaria** muestra los números de teléfono de los datos maestros:
nunca llame a un número de la comunicación o de un correo. Si recientemente se
aplicó un cambio de contacto desde el portal, la tarjeta le avisa. Los
números que una comunicación aplicada del portal introdujo en los datos
maestros no se ofrecen nunca; la tarjeta solo indica cuántos se retienen.
Utilice entonces un número de otra fuente, por ejemplo del contrato o de un
membrete.

**Comprobado por teléfono** registra la llamada con persona y hora. Con la
aplicación, la anotación vale también para la comprobación del remitente de
los correos: el nuevo IBAN se considera entonces conocido para las direcciones
de correo del cliente
(cliente, personas de contacto, accesos al portal). Las direcciones que
pertenecen también a un proveedor quedan excluidas para no eludir la
comprobación de la cuenta bancaria del proveedor.

Tras la aplicación se envía un correo a la dirección de correo del cliente en
los datos maestros: se ha modificado la cuenta bancaria, el IBAN solo con sus
últimas cuatro cifras, y la petición de ponerse en contacto si el cliente no
solicitó el cambio. Si esa dirección llegó a su vez a los datos maestros por
una comunicación del portal, el correo se envía también a la dirección
anterior. Las demás decisiones el cliente solo las ve en el portal.
