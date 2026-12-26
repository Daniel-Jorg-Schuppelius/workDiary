---
title: "Consultas del sitio web"
topic: sales.web-inquiries
version: 1
keywords:
    - Consulta web
    - Formulario de consulta
    - Formulario de contacto
    - Inserción
    - iframe
    - Acuse de recibo
    - Rechazo
    - Aviso de privacidad
    - Cuestionario de alta
    - Enlace
audience: []
modules:
    - module.vertrieb
related:
    - sales.leads
    - sales.lead-intakes
    - admin.text-blocks
---

Con un **formulario de consulta**, los interesados le escriben desde su sitio
web; cada envío se convierte en un **lead** con el origen «Sitio web». No hace
falta ningún servicio de terceros (captcha, proveedor de formularios).

## Crear un formulario

**Ajustes → Reglas y procesos → Formularios de consulta del sitio web** (permiso
«Gestionar los formularios de consulta del sitio web»). Cada formulario pide
nombre, apellidos, empresa, correo electrónico, teléfono, mensaje y
consentimiento; los campos propios se añaden con el editor de campos, sin campos
de archivo ni de firma.

- **Equipo de destino:** todos los miembros reciben aviso de las nuevas
  consultas; sin equipo, la persona que creó el formulario. El lead lleva el
  equipo.
- **Bloques de texto:** el acuse de recibo y el rechazo proceden de los bloques
  de texto de los tipos «Consulta web: acuse de recibo» y «Consulta web:
  rechazo»; sin selección se aplica el texto estándar.
- **Aviso de privacidad:** sin él no es posible activar el formulario. El texto
  aparece sobre el consentimiento y se guarda con cada consulta.
- **Dominios permitidos para la inserción:** una dirección https por línea. Solo
  esas páginas pueden incrustar el formulario; sin entrada solo puede abrirse
  directamente.

La lista ofrece el **enlace** y el **código de inserción** (iframe) para
copiarlos. La dirección contiene una clave aleatoria larga.

## Protección frente a robots

El formulario funciona sin cookies. Un campo invisible para las personas, un
tiempo mínimo de tres segundos entre la apertura y el envío (una marca de tiempo
cifrada, válida una sola vez por visita) y un límite por dirección y por
formulario mantienen alejados a los robots. Los robots detectados ven la misma
página de agradecimiento, pero no se crea ningún lead.

## Recepción

El lead recoge nombre, empresa, correo electrónico, teléfono y mensaje; todos los
datos, incluidos los campos del formulario, quedan congelados como **datos a la
recepción**. Si ya existen clientes o leads con la misma dirección, el lead lo
indica. El **acuse de recibo** al remitente solo menciona el formulario y la
empresa, nunca sus propios datos, y se envía como máximo dos veces al día por
dirección.

## Aceptar o rechazar

En el lead aparecen **Aceptar** y **Rechazar**:

- **Aceptar** abre el expediente de alta (o lo crea) y pone el lead en
  «Cualificado».
- **Rechazar** abre el correo del bloque de texto como vista previa; usted revisa
  y modifica el texto antes de enviarlo. Después el lead queda descartado, el
  correo figura en las notas de comunicación y corre el plazo de supresión: al
  vencer, se eliminan los datos junto con la consulta congelada.

## Cuestionario de alta mediante enlace

En el expediente de alta, **Crear enlace** genera un enlace temporal (14 días por
defecto, 60 como máximo), si lo desea enviado directamente al lead por correo.
La dirección se muestra una vez para copiarla; solo se guarda su huella. Un
enlace nuevo revoca el anterior; **Revocar** lo bloquea al instante.

El interesado solo ve los **campos habilitados** de los paquetes de verificación
activos, ningún campo interno y ningún dato de otros leads. Cada dato se guarda
al salir del campo. Los documentos se suben en PDF, JPG o PNG (como máximo 10 MB
por archivo); el interesado no vuelve a ver los archivos subidos. La **copia del
documento de identidad** solo existe con el paquete de prevención del blanqueo,
y a nivel interno solo la ven las personas con el permiso para datos de
identidad. Los datos sensibles ya registrados no se vuelven a mostrar.

**Finalizar** cierra el enlace; la persona responsable recibe un aviso sin
contenido. La revisión y la decisión siguen siendo internas. Los enlaces
revocados, vencidos o finalizados solo muestran una página vacía.

## Privacidad

El derecho de acceso del art. 15 RGPD incluye los datos a la recepción y los del
cuestionario de alta; la anonimización del lead borra ambos y los enlaces.
