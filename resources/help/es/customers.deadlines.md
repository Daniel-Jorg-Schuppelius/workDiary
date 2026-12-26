---
title: "Plazos de clientes"
topic: customers.deadlines
version: 2
keywords:
    - Plazos de clientes
    - Plazos
    - Declaración anticipada del IVA
    - Prórroga permanente
    - Retenciones salariales
    - Declaración recapitulativa
    - Declaración anual
    - Justificante de cotizaciones
    - Visita de asesoramiento
    - Alcance de servicios
    - Publicación
    - Depósito
    - Cuentas anuales
    - Liquidación
    - Plazo de recurso
    - Notificación
    - Plazo propio
audience: []
related:
    - contacts.manage
    - work-queue.overview
    - delegations.manage
    - accounting.filings
---

Algunos plazos no dependen de un contrato, sino de las características del
cliente y de la ley: la declaración anticipada del IVA de un cliente de una
asesoría, el justificante de cotizaciones de un cliente de nóminas o la visita
de asesoramiento de un cliente de cuidados. workDiary calcula estos **plazos de
clientes** a partir de las características y del alcance de servicios del
cliente, avisa a tiempo y los marca como cumplidos en cuanto se completa la
orden correspondiente. La interfaz dice «cliente»; en workDiary «mandante»
designa a la organización.

## Conjuntos de reglas

Un **conjunto de reglas** contiene las normas legales de un sector. Está
activado cuando lo aporta el perfil sectorial o cuando lo activa en **Plazos
de clientes › Configuración**.

- **Asesoría fiscal:** declaración anticipada del IVA (día 10 tras el período,
  un mes más tarde con prórroga permanente), pago anticipado especial (10 de
  febrero en declaración mensual con prórroga), retenciones salariales (día 10,
  nunca prorrogadas), declaración recapitulativa (día 25, nunca prorrogada),
  declaraciones anuales por impuesto según el alcance de servicios (con
  asesoramiento hasta finales de febrero del segundo año siguiente, si no el 31
  de julio; plazos transitorios hasta 2024) y, con el servicio **nóminas**, el
  justificante y el vencimiento de las cotizaciones (antepenúltimo día hábil
  bancario; justificante dos días hábiles bancarios antes). Si un plazo fiscal
  cae en fin de semana o en un festivo **en la sede de la oficina tributaria**,
  rige el siguiente día hábil; con varias cajas de salud rige la fecha más
  temprana de todos los estados federados.
- **Cuidados a domicilio:** visita de asesoramiento según el § 37.3 SGB XI;
  obligatoria solo con prestación económica y grado 2 a 5, una vez por
  semestre; con grado 4 y 5, a petición, una vez por trimestre. workDiary lee
  el grado de la clasificación del cliente.

## Gestionar las características

En el **panel del cliente**, la tarjeta **Plazos de clientes** muestra las
características y los próximos plazos abiertos. **Características de plazos**
abre el diálogo, precargado como la versión vigente («como el año anterior»).
Un cambio rige desde el día elegido y cierra la versión anterior; los plazos
pasados conservan su base. workDiary recalcula después solo los plazos
**abiertos**; los cumplidos, prorrogados o requeridos por anticipado se
mantienen. No se genera nada que venciera antes del inicio de la primera
versión.

Si falta el **estado federado de la oficina tributaria** o de las entidades
recaudadoras, workDiary usa la región de festivos de la organización y marca
el plazo.

En **Alcance de servicios** figuran los servicios del cliente (tipo de entrada
y grupo de productos, obligatorio u opcional, tipo de período, vigencia). El
conjunto de asesoría fiscal toma de ahí las declaraciones anuales y las
nóminas; el plan de servicios los muestra por período.

Con el lápiz se modifica un servicio: grupo de productos, obligatorio u
opcional, tipo de período, vigencia y nota, también a posteriori. Un «Válido
hasta» vacío vuelve a abrir un servicio finalizado. El tipo de entrada solo se
puede cambiar mientras nada dependa del servicio. **Eliminar** está pensado
para errores de escritura y solo es posible mientras ninguna orden, ningún
dato del plan de servicios y ningún plazo cumplido o tramitado proceda del
servicio; en otro caso, **finalice** el servicio. Tras cada cambio, workDiary
recalcula los plazos abiertos del cliente.

## Trabajar con los plazos

Un clic en un plazo lo abre con su historial. Puede marcarlo como
**cumplido**, **prorrogarlo** (nueva fecha y motivo), marcarlo como
**requerido por anticipado** (la oficina tributaria exige la declaración antes,
§ 149.4 AO), indicar que **no procede** o **reabrirlo**. Una orden completada
con período cumple por sí sola el plazo correspondiente, por ejemplo una orden
de **visita de asesoramiento** de 2026-H1 la visita del primer semestre o una
orden de **nóminas** de marzo la declaración del impuesto sobre salarios y los
plazos de cotización de marzo. Si el cliente declara ese impuesto por
trimestre o por año, ninguna orden mensual cumple ese plazo: márquelo a mano o
use una orden de **declaración anticipada** con el grupo de productos impuesto
sobre salarios para el trimestre.

## Publicación de las cuentas anuales

El conjunto de reglas de asesoría fiscal lleva la **publicación** de las
cuentas anuales de los clientes obligados: sociedades de capital y sociedades
mercantiles de personas sin persona física como socio de responsabilidad
ilimitada (§ 264a HGB, p. ej. una GmbH & Co. KG). El plazo termina **un año
después de la fecha de cierre** (§ 325 apdo. 1a HGB), aunque ese día sea
sábado, domingo o festivo: workDiary no lo traslada. Una fecha de cierre del
29.02. termina el 28.02. del año siguiente. Las microempresas **depositan**
en lugar de publicar (§ 326 apdo. 2 HGB); el plazo se llama entonces
«depósito» y es el mismo.

Lo determinan las características **Obligada a publicar**, **Categoría de
tamaño** y **Fecha de cierre** (DD.MM, vacío 31.12.). Si «Obligada a
publicar» queda vacío, workDiary solo reconoce una sociedad de capital cuando
es seguro –por un número de registro mercantil de la sección B (HRB) o por
la forma jurídica al final del nombre (GmbH, UG (haftungsbeschränkt), AG, SE,
KGaA)– y solo si el cliente tiene el servicio de **cuentas anuales**.
workDiary no reconoce por sí solo una GmbH & Co. KG: elija allí «Sociedad
mercantil de personas según § 264a HGB». La publicación se marca como
realizada a mano.

## Liquidaciones y plazo de recurso

**Registrar liquidación** en el resumen o en el cockpit del cliente abre un
diálogo: tipo de impuesto (los grupos de productos de la organización),
período, fecha de la liquidación, día de **entrega a correos o puesta a
disposición** (vacío: fecha de la liquidación) y una nota. workDiary calcula:

- la **notificación** el cuarto día tras la entrega a correos (§ 122 apdos. 2
  y 2a AO; para liquidaciones enviadas hasta el 31.12.2024, el tercer día).
  Si cae en sábado, domingo o festivo, es el siguiente día hábil;
- el **fin del plazo de recurso** un mes después de la notificación (§ 355
  apdo. 1 AO), el día del mismo número o –si no existe– el último día del
  mes, trasladado al siguiente día hábil.

Los festivos se aplican en la sede de la oficina tributaria según las
características; si falta, la región de la organización (el plazo queda
marcado). El plazo de recurso figura en el mismo registro que todos los
plazos de cliente, con calendario, tareas pendientes, aviso y alerta
temprana. En el plazo, workDiary muestra el cálculo, p. ej. «Entrega
27.11.2025 · notificación 01.12.2025 (regla de cuatro días) · fin 02.01.2026
en lugar de 01.01.2026 por Año Nuevo». Si lo desea, se crea un **encargo de
revisión** «Revisar liquidación» para el cliente y la persona responsable,
con vencimiento al inicio del preaviso.

Si el **archivo de correo** reconoce una liquidación en un adjunto archivado,
su registro ofrece **Registrar liquidación** ya rellenado. workDiary solo lee
el texto ya reconocido en segundo plano y nunca registra nada por sí solo.

## Plazos propios

**Plazo propio** crea un plazo libre: cliente, título, fecha, preaviso en
días (vacío: valor de la organización), persona responsable y nota. También
figura en el registro. El recálculo de los conjuntos de reglas no toca las
liquidaciones ni los plazos propios.

## Resumen, avisos y sustituciones

- **Plazos de clientes** muestra todos los plazos con semáforo, filtros por
  conjunto de reglas, tipo, responsable y estado, y exportación a CSV o Excel. Se
  ven los plazos del período de la cabecera; los anteriores siguen visibles
  mientras estén abiertos.
- La **persona responsable** recibe un aviso agrupado cuando los plazos entran
  en el preaviso (7 días por defecto, ajustable por conjunto) y otro al
  vencer. Los plazos hasta el fin de semana y los vencidos aparecen en su
  **bandeja de trabajo** y en el **calendario**.
- Durante una **sustitución**, la persona sustituta ve estos plazos y avisos
  con la indicación «En sustitución de …». En caso de baja o traspaso
  definitivo, la responsabilidad pasa a la persona sucesora.

Pueden ver los plazos las personas con el permiso **Ver los plazos de
clientes**; características, servicios y todos los plazos los gestiona quien
tenga **Gestionar los plazos de clientes y sus características**. La persona
responsable trabaja también con sus propios plazos con el permiso de lectura.

## Plazos en el portal del cliente

En la configuración de los plazos de clientes, elija en **Mostrar en el portal
del cliente** qué tipos de plazos ven los clientes en **Qué hay pendiente**. Por
defecto no se muestra ninguno. Los clientes solo ven sus propios plazos
abiertos de los tipos elegidos y solo con la habilitación del área «Qué hay
pendiente»; las liquidaciones y los plazos propios no aparecen allí.

## Lo que workDiary no hace

No envía nada a ELSTER, DATEV ni a las cajas de dependencia y no lleva la
contabilidad de los clientes. Los plazos pactados siguen siendo obligaciones
contractuales; los de equipos, planes de inspección.

workDiary no publica cuentas anuales en el registro de empresas ni presenta
recursos; solo registra una liquidación cuando usted lo hace.
