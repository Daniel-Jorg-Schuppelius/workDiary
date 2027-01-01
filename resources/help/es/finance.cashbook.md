---
title: "Libro de caja"
topic: finance.cashbook
version: 2
keywords:
    - caja chica
    - arqueo de caja
    - cobros en efectivo
    - pagos en efectivo
    - cierre diario
    - cierre de caja
    - pago en efectivo
    - descuadre de caja
    - diferencia de caja
    - anular asiento
audience:
    - admin
    - geschaeftsfuehrung
modules:
    - module.kasse
related:
    - invoices.manage
---

El **libro de caja** documenta ingresos y gastos en efectivo conforme a GoBD
(MVP-414). workDiary no es un sistema de caja (sin TPV, sin obligación TSE).

- **Inmutable**: los registros reciben un número correlativo y una cadena de
  hash; editar y borrar es técnicamente imposible.
- **Anulación en lugar de borrado**: las correcciones son contraasientos con
  motivo obligatorio; el original se conserva.
- **Cierre diario**: arqueo con previsto/contado/diferencia; después quedan
  bloqueados todos los registros hasta la fecha de cierre.
- **Pago en efectivo**: un ingreso puede referenciar una factura — la
  cobertura total la marca como pagada.
- El libro de caja forma parte de la **exportación GoBD Z3** (kassenbuch.csv).

## Libro de caja y contabilidad local

Si la organización lleva la contabilidad local, los justificantes de caja
aparecen en la bandeja contable. Se aplica lo siguiente:

- **Neto e impuesto por separado:** Un ingreso o un gasto en efectivo con
  tipo impositivo contabiliza el importe neto en la cuenta de ingresos o de
  gastos y el impuesto en la cuenta de impuestos.
- **Cobro en efectivo de una factura:** Si el ingreso nombra una factura,
  salda su crédito y no contabiliza un segundo ingreso. Si la factura aún no
  está contabilizada, el justificante de caja espera en la bandeja contable
  con el aviso de contabilizar primero la factura.
- **Anulación:** El contraasiento de un justificante de caja contabiliza las
  mismas cuentas que su justificante original con signo contrario; la
  anulación de un ingreso retira, por tanto, el ingreso.
- **Gasto con fecha anterior:** Un gasto con fecha anterior se rechaza si con
  ello el saldo de caja resultara negativo en un día posterior.
- **Aportación y retirada:** El efectivo procedente del banco o destinado al
  banco lo contabiliza como traspaso interno desde el justificante de caja;
  el justificante queda entonces vinculado al movimiento bancario y no se
  contabiliza por separado.
