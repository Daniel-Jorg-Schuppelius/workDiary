---
title: "Presupuestos de obra GAEB"
topic: boq.overview
version: 4
keywords:
    - mediciones
    - importar mediciones
    - exportar presupuesto
    - GAEB DA XML
    - X83
    - X86
    - licitación
    - pliego
    - medición
    - modificados de obra
    - precio unitario
    - presentación de oferta
audience: []
modules:
    - module.bau
related:
    - projects.manage
    - invoices.manage
---

Los presupuestos de obra (Leistungsverzeichnisse, LV) representan de
forma estructurada las prestaciones de construcción — desde el
intercambio de datos GAEB importado, pasando por la medición y el
cálculo, hasta la exportación del estado actual.

**Importación con preflight:** Se leen archivos GAEB-DA-XML de la
versión 3.x en las fases de intercambio X81 a X86 (presupuesto de obra,
estimación de costes, solicitud de oferta, presentación de oferta,
oferta alternativa, adjudicación del encargo). Antes de escribir, un
preflight comprueba la versión, la fase de intercambio, la estructura,
la unicidad de los números de orden y la plausibilidad de cantidades y
unidades. Los hallazgos bloqueantes generan únicamente un protocolo de
importación — no se escribe nada. Una reimportación a un LV existente se
cancela si fuera a sobrescribir partidas con referencias de ejecución o
de facturación.

**Estructura y estados de precios:** Un LV consta de una cabecera,
secciones jerárquicas con números de orden y partidas con texto corto y
largo, cantidad, unidad y precio unitario. Cada importación deposita
snapshots de precios, de modo que los estados de precios anteriores
siguen siendo trazables. Un LV puede asignarse a un proyecto; las
partidas pueden vincularse con artículos o material.

**Medición y cálculo posterior:** Los avances se registran de forma
aditiva por partida (cantidad, fuente, nota). Las partidas con una
primera medición pasan automáticamente a «en ejecución». El cálculo
posterior contrapone lo previsto (cantidad prevista × precio unitario),
lo real (cantidad medida × precio unitario), la prestación restante y el
grado de avance — es un análisis y no sustituye la facturación.

**Flujo de trabajo:** El LV y las partidas individuales recorren
transiciones de estado dirigidas, desde la licitación pasando por la
oferta y el encargo hasta la ejecución y el cierre; los saltos no
válidos se rechazan. Los adicionales se gestionan como partidas propias,
y la vista de prestación restante muestra lo que sigue pendiente.

**Exportación:** El estado actual del LV puede descargarse como
GAEB-DA-XML en una fase de intercambio seleccionable (estándar:
adjudicación del encargo). La exportación es determinista y se registra
con un hash de contenido — el mismo estado produce de forma reproducible
el mismo hash.

Si el LV llegó en GAEB 90, GAEB 2000 o como DA11, se devuelve en ese
formato, con la misma estructura de los números de posición. «Como DA XML»
lo descarga en su lugar como DA XML; también ayuda cuando un número de
posición es demasiado largo para el formato antiguo.

## Observaciones preliminares y comprobación antes de la entrega

Si el archivo GAEB contiene **observaciones preliminares** (textos contractuales antes de las partidas), la vista del presupuesto las muestra en una sección desplegable, un texto por bloque y sin cambios. Una reimportación las sustituye con el archivo. Se leen de GAEB 90 y de DA XML (textos adicionales del bloque de adjudicación).

La **comprobación antes de la entrega** avisa además de partidas con precio en otra moneda que el presupuesto y de un IVA que no corresponde al tipo sobre el total neto o que, sumado a este, no da el total bruto (al céntimo).

## Comentarios del licitador

En la solicitud de oferta, el cliente decide si los licitadores pueden comentar las partidas. La vista del presupuesto muestra lo que indica el archivo. Si no se permiten comentarios, la importación no los toma (el registro de importación indica cuántos) y la oferta no contiene ninguno. Reimportar la oferta no cambia lo fijado en la solicitud.

## Avance con documento y hallazgos de la importación

Además de la entrada rápida de cantidad, el icono de cinta métrica de una partida abre el diálogo **Registrar avance**. Allí usted elige además un **consumo de material** del proyecto o un **acta** del proyecto. El documento elegido determina el origen del registro y queda unido a él; el diálogo muestra los registros anteriores con su referencia. Un consumo de material solo puede asignarse a una partida; su coste se imputa a esa partida en la evaluación de rentabilidad. Para asignar solo costes, introduzca la cantidad 0.

El **historial de importaciones** muestra los hallazgos de cada ejecución. Una reimportación rechazada aparece allí con el estado «conflicto» e indica, por cada partida protegida, la cantidad y el precio unitario existentes junto a los valores del archivo. No modifica nada en el presupuesto de obra.

El acta misma ofrece también en su menú **Registrar avance de una partida del presupuesto** si el proyecto del acta tiene un presupuesto de obra con partidas abiertas. El registro recibe el origen «acta» y remite a esta acta.
