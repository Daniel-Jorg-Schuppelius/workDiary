---
title: "Pagos salientes SEPA"
topic: finance.sepa
version: 5
keywords:
    - transferencia masiva
    - remesa de pagos
    - fichero de transferencias
    - SEPA XML
    - pagar proveedores
    - pagar facturas
    - descuento por pronto pago
    - domiciliación
    - recibo domiciliado
    - mandato de adeudo
    - identificador de acreedor
    - referencia del mandato
audience: []
modules:
    - module.finance
related:
    - finance.incoming-invoices
    - invoices.manage
    - contacts.manage
---

La remesa agrupa las facturas recibidas aprobadas en una transferencia SEPA
conjunta. workDiary genera un **fichero, no una orden de pago**: el pago se
lanza en el programa bancario con su propia autorización.

**Propuesta de pago:** La lista contiene todas las facturas recibidas
abiertas aprobadas para el pago. Para cada una se propone la fecha de
ejecución más ventajosa — la fecha de descuento mientras sea alcanzable y, en
otro caso, el vencimiento. El importe ya viene entonces reducido por el
descuento. Cada posición puede desmarcarse; una factura sin IBAN, con un IBAN
no válido o sin el nombre del beneficiario se muestra como bloqueada y no entra en
la remesa. Lo que la conciliación ya conoce como
pagado no se propone de nuevo: un pago parcial reduce el importe y una factura
pagada por completo desaparece. Las facturas en moneda extranjera están bloqueadas
porque la transferencia SEPA se hace en euros; transfiéralas en el programa
bancario.

**GiroCode y PDF agrupado:** Si el IBAN del GiroCode de una factura difiere de
la factura o de los datos maestros del proveedor, la posición queda bloqueada
hasta que alguien con permiso de autorización confirme la diferencia con
**Confirmar IBAN**; la aprobación de una remesa lo vuelve a comprobar. Si la
diferencia surge después de componer la remesa, **Confirmar IBAN** aparece en
la posición de la remesa; no hace falta quitar la posición. Un PDF
agrupado cuyos límites de factura aún no se han decidido no se paga.

**Tres pasos:** componer (borrador) → aprobar → exportar. La aprobación es un
permiso propio: quien compone la remesa no tiene por qué poder aprobarla.
Tras la exportación la remesa es inmutable; la anulación solo es posible
antes y devuelve las facturas al estado pagadero. Antes de la aprobación,
workDiary comprueba si se puede generar un fichero válido; si no, la remesa sigue
en borrador y el mensaje indica el motivo. Los acentos y caracteres especiales de
nombres y conceptos se transcriben para el banco («ä» pasa a ser «ae»).

**Deducción:** Algunas posiciones pueden fijarse a un importe menor mientras
la remesa sea un borrador — por ejemplo, ante una retención por defectos
frente al proveedor. Un importe reducido exige un motivo; importe facturado e
importe pagado quedan entonces uno junto al otro.

**Prueba:** El fichero generado se archiva como documento confidencial y su
hash SHA-256 queda registrado en la remesa. Una segunda descarga devuelve el
mismo fichero — nunca uno nuevo con otro identificador de mensaje, que el
banco podría entender como un segundo pago.

**Mandatos y adeudo:** Para el adeudo directo, el registro de mandatos guarda
la referencia, la fecha de firma y el tipo (puntual/recurrente). Un mandato
nunca se borra, sino que se revoca — la revocación es la prueba de desde
cuándo ya no se podía adeudar. Tras 36 meses sin adeudos, un mandato caduca.
El plazo de preaviso es de cinco días hábiles bancarios para el primer adeudo
y de dos para los siguientes. El adeudo requiere el identificador de acreedor
de la organización (ajuste «identificador de acreedor» en el registro de ajustes).

**Módulo adicional:** La generación del fichero pertenece al módulo de pago
de formatos bancarios. Sin él, la remesa y el registro de mandatos siguen
siendo utilizables; solo falta la exportación.

Una domiciliación puede referirse a una factura abierta del cliente del mandato:
«Cobrar por domiciliación» en la factura abre el cobro con importe y concepto
prerrellenados. Con referencia a la factura, la previsión de tesorería cuenta
el importe una sola vez: en la remesa y no además como cuenta por cobrar.

## Caducidad a los 36 meses

Según el reglamento SEPA, un mandato caduca si no se ha presentado ningún cobro durante 36 meses. El plazo empieza con el último cobro; si un mandato nunca se ha utilizado, empieza con la fecha de firma. La remesa de pagos ya no utiliza ese mandato; la revisión diaria de plazos lo pasa además a **Caducado** y lo anota en el registro. Para nuevos cobros, obtenga un nuevo mandato.

## Vinculación a la remesa, descuento por pronto pago y cobro

- **Justificantes pagables:** La propuesta de pago solo contiene justificantes
  que deben pagarse. Faltan los abonos del proveedor, los recordatorios de
  pago y otros tipos de justificante sin importe a pagar.
- **Posiciones omitidas:** Si la remesa no admite una factura seleccionada, el
  mensaje la nombra con el motivo: no aprobada para el pago, no es un
  justificante pagable o ya está en una remesa cuyo pago sigue pendiente.
- **Vinculada hasta la asignación:** Una factura de una remesa exportada sigue
  vinculada hasta que su pago esté asignado en la conciliación de pagos.
  Hasta entonces la propuesta de pago no vuelve a ofrecerla. Después, el
  resto de un pago parcial vuelve a ser pagable. La previsión de liquidez
  también cuenta la remesa hasta esa asignación.
- **Descuento en el día de ejecución:** Si el descuento por pronto pago se
  aplica lo decide el día de ejecución de la remesa, no el día en que se
  compuso. Si el plazo del descuento ha vencido el día de ejecución, la
  posición queda retenida: ajuste el importe o elimine la posición.
- **Adeudo directo de una factura:** Se cobra como máximo el importe abierto,
  solo en euros y no junto a un cobro en curso de la misma factura. Si la
  factura ya está en una remesa de adeudos, el mensaje indica su estado y su
  día de ejecución.
- **Mandato:** Con el fichero, el cobro cuenta en el mandato: el siguiente
  cobro es un adeudo recurrente y los 36 meses corren desde ese día. Un
  mandato puntual admite exactamente un cobro. Si un mandato está revocado,
  caducado o agotado, no se genera ningún fichero hasta que elimine la
  posición o anule la remesa.
