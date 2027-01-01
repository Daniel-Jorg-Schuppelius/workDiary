---
title: "Conciliación de pagos"
topic: finance.reconciliation
version: 7
keywords:
    - conciliación bancaria
    - importar extracto bancario
    - casar pagos
    - cobros recibidos
    - factura pagada
    - movimientos bancarios
    - CAMT
    - MT940
    - descuento por pronto pago
    - pago parcial
    - referencia RF
    - punteo
    - moneda extranjera
    - diferencia de cambio
    - factura recibida pagada
audience: []
modules:
    - module.finance
related:
    - finance.transfers
    - roles.buchhaltung
    - glossary.core
---

La **Conciliación de pagos** importa extractos bancarios en formato
**CAMT.053** (preferido) o **MT940** (alternativa), normaliza los
movimientos bancarios en un **área de revisión** y propone facturas
abiertas o gastos aprobados para su asignación. **La importación por sí
sola no modifica ningún documento**: solo la **confirmación** establece
`Factura → pagada` (con fecha de pago) o marca un gasto como reembolsado.

## Procedimiento

1. **Importar:** subir el archivo bancario (opcionalmente, elegir una
   cuenta bancaria propia; de lo contrario, se asigna automáticamente a
   través del IBAN). Los archivos idénticos se rechazan como duplicados
   mediante el hash del archivo; los movimientos ya conocidos se omiten en
   una nueva importación.
2. **Revisar:** en el detalle del extracto, cada movimiento muestra un
   estado (Abierto/Asignado/Apartado/No asignable) y, si está abierto,
   **Sugerencias de asignación** con puntuación de coincidencia y
   justificación (número de factura, importe, descuento por pronto pago,
   coincidencia de IBAN, proximidad de fechas).
3. **Confirmar:** con *Confirmar* se crea la asignación y se aplica su
   efecto sobre el documento. Como alternativa, *Apartar* (p. ej.
   comisión bancaria) o *No asignable*.
4. **Deshacer:** una asignación confirmada es **reversible**: se anula y
   el efecto sobre el documento (pagada/reembolsado) solo se revierte si
   este movimiento era el pago. **El movimiento bancario en sí nunca se
   modifica.**

La lista muestra los extractos del período de la cabecera; los extractos con
movimientos abiertos siguen siempre visibles. Las tarjetas **Abierto** y
**Asignado** filtran los extractos con esos movimientos.

## Casos prácticos

- **Buscar justificante:** si ninguna sugerencia encaja, **Buscar
  justificante** en el movimiento abierto muestra la lista de todas las
  facturas abiertas, los gastos aprobados y las cuentas de cliente. Se elige
  el justificante, el importe (menor = pago parcial, mayor = pago en exceso)
  y, si se desea, el tipo y una nota.
- **Movimiento sin justificante:** con contabilidad local, una comisión
  bancaria, intereses, una retirada privada o una compensación se contabilizan
  directamente banco a cuenta contable con **Contabilizar en cuenta
  contable**, si se desea con código de impuesto (el movimiento es el importe
  bruto) y centro de coste. Después el movimiento se considera apartado y
  contabilizado. Siguen disponibles **Contabilizar en cuenta de aclaración** y
  el traspaso interno.
- **Descuento por pronto pago:** un pago inferior dentro de la tolerancia de
  descuento se considera pago completo con descuento. Si la factura tiene
  condiciones de descuento propias, se aplican su importe y su plazo; si no, la
  tolerancia de descuento de la organización (3 % por defecto).
- **Tolerancia de céntimos:** las diferencias de redondeo hasta la tolerancia
  de céntimos de la organización (0,02 por defecto) no impiden una sugerencia.
  Ambas tolerancias se configuran en los ajustes de la organización, en
  **Conciliación bancaria**.
- **Gastos:** los cargos solo se proponen para reembolsar gastos aprobados
  pagados de forma privada; la tarjeta de empresa, la caja y la transferencia
  bancaria son fondos de la empresa.
- **Pago parcial/pago en exceso:** se gestionan como un tipo de asignación
  propio; en caso de pago parcial, la factura sigue abierta.
- **Cadena de saldos:** se comprueba el saldo inicial + la suma de los
  movimientos frente al saldo final; las diferencias se indican como
  advertencia.
- **Facturas recibidas:** los cargos también se proponen para facturas recibidas
  aprobadas, con el descuento del proveedor mientras dure el plazo. El pago
  figura después en la página de la factura recibida, y la propuesta de pago lo
  tiene en cuenta.
- **Justificante en moneda extranjera:** si la factura está en una moneda distinta
  a la del pago, al confirmar cuenta el **importe del justificante**: el importe
  en la moneda de la factura que el pago compensa. El importe abierto viene
  rellenado. Un pago que encaja con el último tipo guardado aparece como
  propuesta y vale como pago completo; la desviación admitida se fija en los
  ajustes de la organización, en **Conciliación bancaria**, como **Desviación del
  tipo (%)**. La contabilidad registra la ganancia o pérdida de cambio junto con
  el pago.
- **Movimiento en moneda extranjera:** si el propio movimiento bancario está en
  otra moneda (cuenta en divisa), se puede asignar a un justificante, pero no
  contabilizar. La contabilización directa en una cuenta contable o de aclaración
  y las propuestas de contabilización no lo admiten, porque el importe figuraría
  sin convertir en la moneda contable. Registre a mano el importe convertido.

## Protección de datos

Los datos bancarios de carácter personal (nombre, IBAN, concepto de la
contraparte) se almacenan **cifrados**. La conciliación se realiza
exclusivamente a partir de derivados no cifrados (hash del IBAN, números
de factura extraídos, importes, fechas). Cada acción de asignación se
registra a prueba de auditoría en una cadena de hash.

## Permisos

- **Importar archivo bancario** y **confirmar/deshacer asignaciones:**
  rol *Contabilidad* (además de la administración).
- **Gestionar cuentas bancarias propias:** solo la administración.

## Referencia de pago RF

Si la referencia de pago RF está activada en la configuración de la
organización, cada factura lleva una referencia de acreedor RF
(ISO 11649) derivada de su número, en las indicaciones de pago y en el
GiroCode como referencia estructurada. Si el cliente realiza la
transferencia con esta referencia, la conciliación de pagos reconoce la
factura gracias a ella, incluso escrita en grupos de cuatro.

## Extractos provisionales y enlace con el extracto anterior

**CAMT.052** (extracto intradía), **CAMT.054** (aviso de movimiento), **MT942** (informe intermedio) y las órdenes de pago propias **PAIN.001/PAIN.008** se importan como **provisionales**. Sus movimientos aparecen en el extracto como vista previa, pero no se concilian ni se contabilizan y no cuentan en la liquidez ni en los indicadores. Cuando llega el extracto definitivo (**CAMT.053** o **MT940**) de la misma cuenta, los extractos provisionales hasta su fecha final se consideran **sustituidos**; solo se concilia el extracto definitivo.

Cada extracto definitivo se comprueba además con su **extracto anterior** de la misma cuenta: el saldo inicial debe coincidir con el saldo final del anterior y no pueden faltar días hábiles entre ambos. La lista lo muestra como **Enlace con el extracto anterior** (enlaza, hueco, no enlaza, primer extracto). Un hueco suele indicar que falta importar un extracto; al añadirlo, se vuelve a comprobar el enlace del extracto siguiente.

## Sentido, resto de un movimiento y abonos

- **Sentido:** Un ingreso salda facturas emitidas y cuentas de cliente; un
  cargo salda facturas recibidas y gastos. workDiary rechaza con un mensaje una
  asignación en el sentido equivocado.
- **Las facturas parciales, de anticipo y finales** aparecen en las
  sugerencias y en **Buscar justificante** como cualquier otra factura.
- **Devolver un abono:** Si reembolsa a un cliente el saldo de un abono
  (factura rectificativa), asigne el cargo a ese abono. Las sugerencias y
  **Buscar justificante** ofrecen los abonos emitidos mientras quede un
  importe por devolver. Puede devolverlo por partes, en total como máximo
  hasta el importe del abono. Un ingreso no puede asignarse a un abono.
- **Resto de un movimiento:** Las asignaciones de un movimiento no pueden
  superar en conjunto su importe. Si queda un resto, el movimiento sigue
  abierto y muestra el importe aún sin asignar. Asigne el resto a otro
  justificante o, con contabilidad local, contabilícelo con **Contabilizar el
  resto en cuenta contable**, por ejemplo la comisión de una devolución.
  **Contabilizar en cuenta puente** solo existe para un movimiento sin
  asignaciones.
- **Después de un asiento en suspenso:** Si más adelante asigna a un
  justificante un movimiento que está en la cuenta puente, la contabilidad
  toma el dinero de la cuenta puente y no otra vez del banco. Mientras el
  asiento en suspenso no esté contabilizado en firme, el pago espera en la
  bandeja contable.
- **Devoluciones:** Cuando una devolución ha anulado un pago, su asignación
  queda como justificante y no puede deshacerse mientras exista la
  compensación de la devolución.
- **Extractos solapados:** Si un fichero contiene movimientos que un extracto
  definitivo anterior de la misma cuenta ya conoce, no se crean de nuevo. El
  extracto indica cuántos son; los saldos valen para todo el fichero. Un
  fichero que solo contiene movimientos conocidos se rechaza. Se compara por
  cuenta según día, importe, sentido, moneda, referencia, cuenta de la
  contraparte y concepto. Dos movimientos iguales en un mismo fichero siguen
  siendo dos.
