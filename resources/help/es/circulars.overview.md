---
title: "Circulares a clientes"
topic: circulars.overview
version: 2
keywords:
    - mailing
    - envío masivo
    - correo masivo
    - newsletter
    - comunicado a clientes
    - aviso a clientes
    - combinación de correspondencia
    - informar a clientes
    - baja de comunicaciones
    - comunicación obligatoria
audience: []
related:
    - contacts.manage
    - invoices.manage
    - admin.contact-areas
---

Las circulares son comunicaciones comerciales a un grupo filtrado de
clientes — ajuste de precios, ventana de mantenimiento, horarios de guardia
modificados. No son un boletín: sin píxel de seguimiento y sin enlaces
reescritos.

**Destinatarios:** El grupo se determina con los filtros de clientes ya
existentes (búsqueda, ciudad, inicio del código postal, solo clientes con un
proyecto activo). Antes del envío se muestra el número de destinatarios con
la lista completa — un correo a todos los clientes no debe poder lanzarse
por descuido.

**Rechazo de envíos masivos:** Los clientes con la opción *Sin envíos
masivos* se omiten. Las circulares marcadas como *comunicación obligatoria*
les llegan igualmente; eso queda reservado a la información exigida
legalmente.

**Prueba:** Cada destinatario genera una línea — también los omitidos, con
su motivo (por ejemplo, una dirección de correo que falta). La comunicación
se archiva además como nota en el expediente del cliente y, si se desea,
aparece en el portal de clientes.

**Marcadores:** `:firma`, `:kunde` y `:ansprechpartner` se sustituyen para
cada destinatario. Si falta un valor, el hueco queda vacío — no se inventa
nada.

## Plantillas y adjunto

Al crear una circular se puede adjuntar un **archivo** que acompaña a cada correo. **Guardar como plantilla** (menú de la circular) crea una copia con texto, filtros, opciones y adjuntos. Las plantillas aparecen encima de la lista; **Crear desde la plantilla** abre el diálogo ya rellenado y se toman los adjuntos de la plantilla. Una plantilla nunca se envía.

## Listas de distribución, área y formato

Una **lista de distribución** es un grupo de destinatarios con nombre: filtros de clientes, clientes incluidos y excluidos expresamente y, si se desea, un área de las personas de contacto. Las listas aparecen encima de la tabla con su número actual de destinatarios. Al crear una circular, elegir una lista adopta su estado actual; los cambios posteriores en la lista no modifican una circular ya creada. Una lista solo admite clientes, nunca proveedores ni otros contactos.

**Área:** Si se elige un área (por ejemplo *Contabilidad*), el correo va a la persona de contacto con esa área; si un cliente no tiene ninguna, al contacto principal. La vista previa muestra para cada cliente la dirección a la que realmente se enviará.

**Formato:** El texto se compone en el editor (párrafos, resaltados, listas, enlaces). Se depura al guardarlo; cada correo incluye además una parte de texto sin formato. Cada destinatario recibe un correo propio, sin copia oculta, para que el justificante por destinatario sea correcto.
