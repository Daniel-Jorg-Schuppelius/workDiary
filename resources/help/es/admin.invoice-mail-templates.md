---
title: "Plantillas de correo de facturas"
topic: admin.invoice-mail-templates
version: 2
keywords:
    - plantilla de email
    - texto del correo de factura
    - enviar factura por correo
    - correo de acompañamiento
    - marcadores de posición
    - variables
    - asunto del correo
    - plantilla predeterminada
audience:
    - admin
    - buchhaltung
related:
    - invoices.manage
    - admin.handbook
    - admin.notification-rules
    - admin.text-blocks
---

Las plantillas de correo de facturas definen los textos de e-mail para
el envío de facturas; cada plantilla consta de nombre, asunto y un
contenido HTML y otro de texto. Puede **crear/editar**, **buscar**,
**eliminar** y **definir como predeterminada** una plantilla —solo una
es la predeterminada por ámbito. En asunto y contenido se pueden usar
**marcadores de posición** que se sustituyen al enviar, como
`customer_name`, `invoice_number`, `due_date`, `total` o
`company_name`. Las plantillas son por organización, su gestión
requiere el permiso de facturación y el envío se realiza en el área de
facturas (ver **Gestionar facturas**).

**Bloques de texto:** `{{block:clave}}` inserta un bloque de texto en el idioma del
correo. El diálogo muestra los bloques existentes; WorkDiary rechaza una clave
desconocida al guardar. Mientras una plantilla cite un bloque, este no se puede eliminar.
