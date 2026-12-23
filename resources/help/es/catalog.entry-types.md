---
title: "Tipos de entrada"
topic: catalog.entry-types
version: 2
keywords:
    - tipos de orden
    - tipos de intervención
    - tipos de servicio
    - avería
    - mantenimiento
    - instalación
    - tipos de diario
    - duración predeterminada
    - campos obligatorios
    - valores predeterminados
audience:
    - admin
related:
    - diary-entries.create
    - admin.classifications
    - catalog.activity-categories
    - glossary.core
---

Los tipos de entrada definen las clases de entradas de diario y de
órdenes, como servicio, avería, mantenimiento o instalación; cada tipo
tiene un slug único, una denominación, un icono y un color, y aporta los
valores predeterminados para las entradas nuevas. Con los interruptores
de obligatoriedad y permiso se establece si un tipo exige cliente,
dirección, planificación o ruta y si se permiten prioridad o ruta; el
estado, la duración de servicio y la prioridad predeterminados se
aplican al crear. Los tipos inactivos desaparecen de la selección; un
tipo aún usado por entradas no puede borrarse — márquelo como inactivo.

## En el portal del cliente

En los tipos de entrada propios, el icono de la línea de tiempo abre el diálogo
**En el portal del cliente**:

- **Mostrar los encargos de este tipo en el portal como barra de etapas**: los
  clientes ven en **¿En qué punto está mi asunto?** el título, la etapa y la
  persona de contacto, sin notas ni importes. Además, el cliente necesita la
  habilitación del área correspondiente.
- **Etapas**: cada etapa agrupa uno o varios estados. Sin etapas propias se
  aplica «Recibido → En curso → Terminado».
- **Tras una aprobación del cliente**: estado al que pasa el encargo cuando se
  aprueba un documento presentado (**En curso** o **Completado**), o **No
  cambiar el estado**.

El perfil sectorial de asesoría fiscal incluye etapas desde «Documentación
recibida» hasta «Liquidación recibida»; usted mismo activa la visibilidad del
tipo en el portal.
