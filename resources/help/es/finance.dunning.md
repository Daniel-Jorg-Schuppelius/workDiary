---
title: "Reclamación de pagos"
topic: finance.dunning
version: 3
keywords:
    - recordatorio de pago
    - carta de reclamación
    - nivel de reclamación
    - gastos de reclamación
    - intereses de demora
    - facturas vencidas
    - facturas impagadas
    - gestión de cobros
    - morosidad
    - periodo de gracia
    - aviso de pago
audience:
    - admin
    - buchhaltung
modules:
    - module.finance
related:
    - invoices.manage
    - finance.reconciliation
    - finance.open-times
    - admin.text-blocks
---

La reclamación persigue **facturas impagadas** en hasta tres niveles. Hay dos
vías: la **reclamación individual** desde la factura y la **tanda de
reclamaciones**, que recoge de una vez todas las partidas vencidas.

## Qué es una reclamación y qué no

Una reclamación es una **carta, no un documento contable**. No genera
**ningún asiento** ni una nueva factura; solo cambia el estado de reclamación
de la factura existente. Esto importa para la conciliación: el importe
pendiente sigue siendo el mismo, incluso tras el tercer nivel.

**Los intereses de demora se indican, no se contabilizan.** Si en la
organización hay un tipo mayor que cero, el sistema lo calcula día a día
desde el vencimiento (base 365 días) y lo expone en la carta. Si se reclama
realmente y cuándo lo decide la contabilidad; por eso no nace de ello ningún
derecho de cobro.

## Niveles y periodo de cortesía

Los días de cortesía, la tasa y el plazo de pago por nivel proceden de los
ajustes de la organización. La cortesía evita que una factura se reclame al
día siguiente de su vencimiento mientras la transferencia sigue en camino.

## Antes de reclamar

Compruebe la **conciliación bancaria**. La reclamación evitable más frecuente
va dirigida a quien pagó hace tiempo: el cobro simplemente aún no se había
asignado.

## Textos de la reclamación

La introducción y el cierre de la carta de reclamación y el texto del correo proceden de
los bloques de texto del tipo de documento **Aviso de pago**. Un bloque puede valer para
un solo nivel. En el diálogo de reclamación de una factura se pueden cambiar los textos;
la ejecución conjunta usa los bloques estándar del nivel correspondiente. Sin bloques de
texto se mantiene el texto estándar anterior.

## Bloqueo de reclamación

Una factura con **bloqueo de reclamación** no se reclama ni individualmente ni
en una ejecución de reclamaciones. El bloqueo surge de tres maneras: a mano con
un motivo en la factura, mediante **Marcar como en disputa** en la partida
abierta y por una **Baja** del crédito como incobrable. WorkDiary levanta los
dos últimos por sí mismo en cuanto se retira la marca o se anula la baja; un
bloqueo establecido a mano solo lo levanta usted. Un crédito dado de baja puede
seguir cobrándose a través de una agencia de cobro, pero ya no mediante los
niveles de reclamación.
