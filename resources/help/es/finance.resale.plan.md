---
title: "Plantillas periódicas (plan)"
topic: finance.resale.plan
version: 2
keywords:
    - plantillas periódicas
    - factura recurrente
    - propuesta de plantillas
    - comprobación del plan
    - estado de ejecución
    - suscripción sin plantilla
audience: []
modules:
    - module.reselling
related:
    - finance.resale
    - finance.resale.accounts
    - finance.resale.periods
---

Las **plantillas periódicas** son las facturas recurrentes del programa de
contabilidad; el registro las refleja, asigna sus líneas a las suscripciones
y comprueba el inventario frente al plan. La página «Propuesta de plantillas»
indica qué plantillas faltan por crear.

**Plantillas periódicas (plan):** Si un programa de contabilidad emite las
facturas, las facturas recurrentes se crean allí como plantillas periódicas. El
registro las refleja (Lexoffice: a diario y tras la sincronización de
comprobantes, solo lectura) y muestra en la cuenta de licencias por plantilla su
estado, ritmo, próxima ejecución y las posiciones de licencia con las
suscripciones que facturan. La asignación suscripción ↔ posición la propone la
ejecución — primero por la factura que la plantilla creó por última vez y que
está asignada a un periodo, si no por mismo destinatario, artículo y cantidad
(con varios clientes finales de un socio solo si se nombran): usted confirma, asigna a mano o quita. Los periodos que
factura una plantilla activa quedan fuera de la propuesta de factura; lo que
termina antes de su primera ejecución permanece. Así los años antiguos pueden
facturarse aunque la plantilla ya exista. Las
**comprobaciones existencias ↔ plan** avisan antes de la factura: suscripción
sin plantilla, plantilla sin suscripción («Crear suscripción desde la plantilla»
toma artículo, cantidad, ritmo y precio), cantidad distinta, plantilla que sigue
tras el fin de la suscripción, plantilla pausada o finalizada con suscripción
activa, próxima ejecución a más de siete días del inicio del periodo, última
ejecución fallida: en el mosaico, el resumen semanal y la cola de trabajo. Cada
factura reflejada lleva la referencia a su plantilla.

**Propuesta de plantillas y estado de ejecución:** La página «Propuesta de
plantillas» (desde la lista de periodos) lista, por destinatario con
facturación externa, las suscripciones sin plantilla asignada con artículo,
texto de línea, cantidad, unidad, precio unitario, intervalo y primera
ejecución; los destinatarios cubiertos por la ejecución periódica del registro
están marcados. La plantilla se crea en el programa de contabilidad, el
siguiente reflejo propone la asignación. Por plantilla, la cuenta de licencias
muestra qué fue de la última ejecución — factura pagada, abierta (comprobar
el envío en el programa) o falta — y, si falló, el mensaje del programa como
tooltip; la API de Lexoffice no sabe si una factura salió por correo. Una
línea de plantilla admite como máximo tantas licencias como factura; las
suscripciones de dominio solo se asignan si el dominio se nombra exactamente.

**La plantilla como ancla de la asignación:** cuando una línea de plantilla
está asignada a una suscripción (confirmada, puesta a mano o tomada de un
vínculo de factura), las facturas de esa línea van al año de licencia de esa
suscripción o de una de sus predecesoras que contiene la fecha de la factura,
aunque otra suscripción del mismo producto empiece más cerca de esa fecha.
Estos vínculos se consideran seguros y llevan la plantilla como nota. La línea
no se propone a una suscripción fuera de esta cadena; si no encuentra sitio,
aparece en «líneas sin suscripción». Si la asignación no es correcta, cambie
la asignación de la línea de plantilla y no el vínculo cada año. El ancla no
se aplica cuando el artículo de la factura difiere del de la línea de
plantilla o la factura es anterior a la suscripción. Para cada asignación, el
bloque de plantillas muestra la **ejecución de facturación**: el año de
licencia de la última ejecución y si está vinculado al comprobante de esa
ejecución. «Comprobante sin asignar» lleva directamente a la asignación.

**La suscripción termina, la plantilla sigue:** si una suscripción tiene un
fin (cancelada o terminada) y la plantilla asignada volvería a ejecutarse
después, el registro lo avisa desde la cancelación, no solo tras la última
ejecución regular. La incidencia indica el fin de la suscripción, la primera
ejecución posterior y si la plantilla puede terminar: si ninguna otra
suscripción en curso la usa, fije en el programa de contabilidad la fecha de
fin de la plantilla en el fin de la suscripción; si otras suscripciones pasan
por ella, retire solo las líneas de esta suscripción. Con una fecha de fin
adecuada, la incidencia desaparece. La página de la suscripción también marca
la plantilla y la abre en el programa de contabilidad.

**La plantilla termina, la suscripción continúa:** si una plantilla tiene una
fecha de fin en los próximos 90 días y la suscripción asignada sigue más allá,
el registro lo avisa con antelación. Cree la plantilla siguiente; de lo
contrario, el próximo año de licencia queda sin factura. **Periodo parcial:**
una cantidad de meses que no es múltiplo del ritmo («7 meses» en una plantilla
anual) cuenta como una licencia durante esos meses.

**Antes de la próxima ejecución:** las incidencias de las plantillas muestran
cuándo se ejecuta la plantilla la próxima vez y qué importe facturará entonces
la línea. Si una plantilla con incidencia se ejecuta en los próximos 30 días,
aparece en el resumen en «Revisar las plantillas antes de la próxima
ejecución». **Producto finalizado:** si una plantilla factura un artículo cuya
suscripción ha terminado para el destinatario, la incidencia indica el fin y,
si hubo cambio de producto, la suscripción activa desde entonces. **Precio
distinto:** el precio de la línea por licencia se compara con el precio de
venta de la suscripción (tolerancia 5 %, al menos 1 €).
