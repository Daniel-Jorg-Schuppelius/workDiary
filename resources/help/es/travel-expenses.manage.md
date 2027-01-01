---
title: "Viajes, gastos y dietas"
topic: travel-expenses.manage
version: 10
keywords:
    - nota de gastos
    - gastos de viaje
    - liquidación de gastos
    - libro de ruta
    - kilometraje
    - manutención
    - escanear ticket
    - recibo
    - reembolso de gastos
    - coche de empresa
    - retribución en especie
    - tiempos de conducción
    - libro de viajes
    - registrar un viaje
audience: []
modules:
    - module.spesen
related:
    - invoices.manage
    - exports.payroll
    - reports.overview
---

El libro de viajes, los gastos y las dietas documentan los
desplazamientos de trabajo por separado, pero con periodo y
justificantes comunes. Flujo típico: registrar el viaje con fecha,
trayecto, motivo, vehículo y kilometraje; añadir gastos con categoría,
importe, forma de pago y justificante; en viajes de varios días dejar
calcular la dieta a partir de horarios y destino; revisar y enviar a
aprobación o liquidación. Justificantes, kilometrajes y horarios deben
ser plausibles; los registros aprobados o liquidados no se modifican en
silencio.

## Registrar un viaje

Un viaje nuevo se crea con **Nuevo …** en la barra lateral: en el grupo
**Planificación**, **Libro de viajes** abre el diálogo **Registrar nuevo
viaje**. Todos los viajes registrados están en **Viajes y gastos** → **Libro de
viajes**.

- **Viaje:** **Fecha**, **Vehículo** (tipo de vehículo con su tarifa por
  kilómetro), **Vehículo de flota (opcional)**, **Tipo de trayecto** y además
  **Desde (dirección)** y **Hacia (dirección)**.
- **Distancia y tarifa:** **Distancia (km, solo ida)** es obligatoria. Si
  **Tarifa €/km (opcional)** queda vacía, se aplica la tarifa del vehículo de
  flota y, si no, la del tipo de vehículo. Se añaden **Cuentakilómetros inicio
  (km)**, **Cuentakilómetros final (km)**, **Inicio (hora)** y **Fin (hora)**;
  si el viaje termina después de medianoche, introduzca simplemente la hora
  menor.
- **Asignación:** **Proyecto (opcional)**, **Cliente (opcional)** y
  **Finalidad**. Al elegir el cliente se rellena el destino con su dirección, y en las dietas el lugar y el país; sus propias entradas se mantienen.
- **Opciones y notas:** **Ida y vuelta (duplica km)**, **Reembolsable**
  (preseleccionado) y **Notas**.

**Registrar** guarda el viaje a su nombre y vuelve a la lista. Si están
indicados el inicio y el fin, WorkDiary crea por defecto un registro de tiempo
no facturable para el tiempo de viaje. Un cuentakilómetros final más alto se
traslada al vehículo de flota. Si el vehículo de flota está en **Modo libro de
viajes**, los kilometrajes son obligatorios y el viaje se fija tras el fin del
día. Cualquier persona con sesión iniciada puede registrar viajes si su
organización usa el módulo; un viaje pertenece siempre a quien lo registró.

## Dieta: con o sin pernoctación

Si un viaje pasa de medianoche, el formulario pregunta **¿Pernoctó fuera?**. El valor
propuesto es Sí a partir de 24 horas; si no, No. Puede cambiarlo.

- **Con pernoctación:** una tarifa parcial para el día de salida y otra para el de
  regreso, y días completos entre ambos.
- **Sin pernoctación,** por ejemplo en trabajo nocturno, se aplica el más favorable de dos
  cálculos.
- **Cada día por separado:** una tarifa parcial por cada día con más de 8 horas, una
  tarifa completa por cada día con 24 horas.
- **Los dos días juntos** (solo con una medianoche): una tarifa parcial con más de 8 horas,
  una tarifa completa a partir de 24 horas. Vale para el día con la ausencia más larga.

Ejemplos sin pernoctación, tarifas de Alemania: de 20:00 a 06:00 son 10 horas, es decir,
14 euros. De 22:00 a 05:00 son 7 horas, es decir, nada. De 08:00 a 14:00 del día siguiente
son más de 8 horas en ambos días, es decir, dos veces 14 euros.

El día sin tarifa propia sigue en la lista. Anote allí las comidas que recibió ese día. En
un viaje de dos días reducen la única tarifa. Al cambiar la respuesta, las comidas se
conservan.

Los viajes antiguos sin este dato se calculan como con pernoctación. Si alguno sigue
siendo un borrador, el formulario pregunta la próxima vez que lo edite. Los viajes
enviados quedan como están. Un viaje creado a partir de un trayecto tampoco tiene el
dato al principio: complételo en el diálogo que se abre.

## Plazo de tres meses

Para el mismo lugar de trabajo, la dieta exenta solo corresponde durante tres meses. La
casilla **Regla de 3 meses** indica el último día.

- El plazo empieza solo en una semana en la que estuvo allí al menos tres días. Con un máximo
  de dos días por semana no corre.
- Cuatro semanas completas sin ningún día allí lo reinician, sea cual sea el motivo de la
  pausa.
- WorkDiary le avisa si hay días del viaje posteriores al final. No se bloquea nada.

## Anular un viaje

Si anula un viaje enviado, también se anula su gasto abierto. Si el gasto ya está aprobado,
reembolsado, facturado o corregido, el viaje se mantiene.

## Recibo obligatorio

Si la categoría exige un recibo, el gasto solo se puede enviar con él. Después:

- **Sustituir un recibo:** mientras el gasto está enviado, siempre queda al menos
  un recibo adjunto. Suba primero el nuevo y borre después el antiguo.
- **Cambiar la categoría:** tras el envío solo puede pasar a una categoría con
  recibo obligatorio cuando el recibo esté subido.
- **Aprobar:** la aprobación vuelve a comprobar el recibo. Si falta, la persona
  lo añade o el gasto se rechaza.
- **Tras la aprobación** ya no se puede borrar ningún recibo, tampoco los
  administradores.

En un borrador y tras un rechazo, los recibos se pueden borrar. Las dietas no
necesitan recibo.

Solo se pueden presentar borradores y gastos rechazados, también para los
administradores. El rechazo en bloque omite los gastos propios e indica el motivo; los
demás se rechazan.

## Vincular un gasto con un comprobante contable

Si el mismo gasto ya figura como comprobante de entrada en la contabilidad,
vincúlelo al gasto en el diálogo del comprobante. Se proponen comprobantes con
el mismo importe bruto (con una diferencia máxima de dos céntimos) cuya fecha
se aleja como máximo 14 días de la fecha del gasto. **Vincular** confirma que
se trata de la misma operación: a partir de entonces solo cuenta el
comprobante en el flujo de comprobantes. Un comprobante pertenece a un único
gasto; el vínculo se elimina en el mismo diálogo.

Funciona con Lexoffice y con cada programa cuyos comprobantes de entrada
refleja WorkDiary (sevDesk, Akaunting, Invoice Ninja). La transferencia de un
gasto como comprobante nuevo (abajo) solo existe para Lexoffice.

## Transferir un gasto a la contabilidad como comprobante

Un gasto **aprobado** puede transferirse directamente desde el diálogo de
comprobantes al sistema contable principal como comprobante de compra — en
lugar de registrarlo allí por segunda vez. El ID externo vuelve al crearlo; el
duplicado no puede ni surgir.

Tres reglas:

- **Solo gastos aprobados.** La transferencia es irrevocable — el sistema de
  destino no conoce ni modificación ni borrado de comprobantes. Las
  correcciones se hacen allí con un contracomprobante.
- **Sin categoría contable no hay transferencia.** La asignación se mantiene
  por categoría de gasto (Administración → Categorías de gasto); una categoría
  adivinada sería peor que el mensaje de error.
- **Desde la transferencia manda el comprobante.** El vínculo ya no puede
  deshacerse — el comprobante existe, vinculado o no.

Los archivos del gasto se suben también — sin archivo, el comprobante no vale
nada para la contabilidad.

### Corrección con contracomprobante

Si algo no cuadra en un gasto ya transferido, lo corrige en el diálogo del
comprobante **con un contracomprobante**, indicando obligatoriamente el motivo.
Se transfiere una nota de abono de compra por el mismo importe que anula el
comprobante original en contabilidad. Al mismo tiempo se crea un nuevo gasto como
**borrador** con referencia al anterior; pasa por aprobación y transferencia como
cualquier otro.

Si el gasto original estaba aprobado pero aún no reembolsado, se anula; de lo
contrario se pagarían ambos. Si ya estaba reembolsado, el borrador avisa de que
solo debe reembolsarse la diferencia.

## Escanear el comprobante en vez de teclearlo

En lugar de introducir importe, fecha y comercio a mano, puede **fotografiar
el comprobante o subirlo como PDF**. El reconocimiento lee los campos
habituales y rellena el formulario.

El resultado es una **propuesta**, no un asiento terminado: compruebe importe,
fecha, tipo impositivo y comercio antes de guardar. Las fotos mal iluminadas,
el papel térmico y los comprobantes manuscritos son las fuentes más frecuentes
de lecturas erróneas.

El comprobante original queda adjunto sin cambios: el reconocimiento no lo
sustituye, solo le ahorra teclear.

## Libro de viajes: firma, corrección y comparación del 1 %

En modo libro de viajes, la persona que conduce cierra un trayecto **con su firma**;
el trayecto queda bloqueado. Un trayecto ya bloqueado al final del día todavía se
puede firmar. Si se corrige un trayecto en medio de la cadena mediante un trayecto
de anulación y cambia su lectura final del cuentakilómetros, el siguiente trayecto
empieza automáticamente allí, como corrección derivada; el original se mantiene.

La **comparación del 1 %** bajo el justificante del libro de viajes contrasta por
vehículo y año el método del libro de viajes con la regla del 1 %. El vehículo
necesita el precio bruto de catálogo y la distancia domicilio–trabajo; allí usted
introduce otros costes anuales (leasing, seguro, impuesto) y la energía procede de
los justificantes de repostaje y carga. Opcionalmente, un ajuste bloquea nuevos
trayectos mientras la inspección obligatoria de un vehículo esté vencida.

**Tiempos de conducción y descanso.** Si su organización aplica las normas de
tiempos de conducción, indique un segundo conductor en el viaje (conducción en
equipo) o marque las travesías en las que el vehículo viaja en ferry o tren.
El segundo conductor no acumula tiempo de conducción, pero su tiempo en el
vehículo no cuenta como descanso; en conducción en equipo bastan 9 horas de
descanso en 30 horas. Una travesía en ferry o tren no interrumpe el descanso.

**Recibo y reembolso:** si la categoría exige un recibo, el gasto sigue siendo un borrador hasta que se adjunte; súbalo mediante «Archivo del recibo» y luego envíelo. Al marcarlo como reembolsado, un diálogo pide la referencia del reembolso (por ejemplo, el concepto de la transferencia); aparece en la exportación de gastos.

**Referencia de reembolso y vehículo:** al reembolsar un gasto o una dieta introduce una referencia, por ejemplo el concepto de la transferencia. En el libro de viajes registra la matrícula o la denominación de vehículos privados o de terceros.

## Importe del justificante, impuesto y refacturación

- **El importe del justificante manda:** Es determinante el importe bruto del
  justificante. workDiary calcula el neto a partir del bruto y del tipo
  impositivo; el impuesto es el bruto menos el neto. Si cambia el tipo
  impositivo, el bruto se mantiene. El neto solo manda si usted cambia
  únicamente el neto o si no hay bruto registrado.
- **Refacturación al cliente:** Un gasto pasa a la factura como partida por
  su importe neto; el IVA lo calcula la factura. Las pequeñas empresas
  refacturan el importe bruto.
- **Moneda extranjera:** Si el gasto está en una moneda distinta de la de la
  factura, workDiary convierte al tipo mensual. Si falta el tipo, no se
  incorpora ningún gasto; el mensaje indica la moneda y el mes. Los tipos los
  mantiene en la contabilidad, junto a las reglas de contabilización, en
  «Tipos de cambio».
