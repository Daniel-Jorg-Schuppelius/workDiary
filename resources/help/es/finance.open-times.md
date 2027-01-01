---
title: "Tiempos abiertos"
topic: finance.open-times
version: 5
keywords:
    - tiempo no facturado
    - horas no facturadas
    - horas facturables
    - control de facturación
    - trabajo en curso
    - preparar facturación
    - horas por cliente
    - marcar como facturado
audience: []
modules:
    - module.finance
related:
    - finance.transfers
    - roles.buchhaltung
    - glossary.core
---

La lista de trabajo **Tiempos abiertos** muestra todos los registros
de tiempo de la organización que **aún no se han facturado** —
independientemente de quién los haya registrado. Es el instrumento de
control de contabilidad para que ningún tiempo se pierda antes de un
ciclo de facturación.

¿Qué cuenta como «abierto»? Un registro que aún no ha sido consumido
por ningún canal de facturación — ni por una factura local, ni por el
cierre de la cuenta del cliente, ni por una transferencia de
facturación.

Los clientes con saldo corriente (condiciones especiales en modo «cuenta
de cliente» o «cuota fija») **no** aparecen en la lista: sus tiempos no
se facturan, sino que se liquidan mediante el bloque mensual de la ficha
del cliente — aquí serían huéspedes permanentes. Una nota sobre la lista
indica cuántos registros quedan ocultos así. Los clientes en modo
«factura mensual» siguen visibles, pasan por la facturación normal.

Funciones:

1. **Indicadores** arriba: número de registros abiertos, tiempo
   abierto (formato reloj y decimal), ingreso neto previsto. Las
   fichas de aviso «Rezagados» y «Más de 45 días» cuentan siempre
   sobre todo el pendiente — independientemente del período
   seleccionado.
2. **Período**: la lista sigue la selección global de período en la
   cabecera de la página. Los parámetros de/hasta en la barra de
   direcciones (marcadores) la sustituyen.
3. **Filtros**: cliente, proyecto, empleado/a y el conmutador
   «facturable». Con «Solo no facturables» se pueden revisar los
   tiempos marcados como no facturables de forma deliberada o por
   error. Los tiempos de **proyectos internos** (sin cliente) se
   consideran no facturables —no hay nadie a quien facturarlos— y por
   eso aparecen solo en esta vista, salvo que el proyecto esté
   marcado expresamente como «facturable».
4. **Totales por cliente & proyecto** en un bloque desplegable sobre
   la lista detallada.
5. **Exportación CSV** con la duración en ambos formatos (H:MM y
   decimal).
6. **Marcar como facturado**: para la puesta en marcha cierra todos
   los tiempos abiertos hasta una fecha de corte que ya se facturaron
   fuera del sistema — opcionalmente para un solo cliente y, si se
   desea, incluyendo los registros no facturables. La acción está
   reservada a administración y contabilidad y no se puede deshacer
   con un clic.
7. **Preparar el traspaso**: abre el diálogo del traspaso de
   facturación con el cliente filtrado y el periodo de la lista. La
   misma acción está disponible por cliente en los totales. **Ir a los
   traspasos pendientes** lleva a la creación conjunta para varios
   clientes.
8. Las marcas **en borrador** y **en traspaso** indican que un registro
   ya figura en un traspaso y llevan a él. Los traspasos confirmados
   retienen sus tiempos; no se pueden traspasar por segunda vez.
9. **Traspasar la selección**: marque tiempos concretos. Por cada
   cliente de la selección se crea un borrador solo con esos tiempos.
   Se pueden marcar los tiempos facturables con cliente que no retiene
   ningún traspaso confirmado.

Un clic en una ficha de aviso filtra la lista a esas entradas y cambia a «Todo»; la barra de filtros ofrece el mismo valor.

La página es visible para los roles con el permiso «ver todos los
registros de tiempo» (por defecto contabilidad, dirección y
administración).
