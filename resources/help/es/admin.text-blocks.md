---
title: "Bloques de texto"
topic: admin.text-blocks
version: 1
keywords:
    - bloque de texto
    - texto estándar
    - introducción
    - texto de cierre
    - condiciones de pago
    - texto de oferta
    - texto de factura
    - texto de reclamación
    - texto de correo
    - correo de seguimiento
    - marcador
    - saludo
    - despedida
audience:
    - admin
    - buchhaltung
related:
    - admin.invoice-mail-templates
    - quotes.overview
    - invoices.manage
    - finance.dunning
---

Los bloques de texto son los textos recurrentes de sus documentos y correos:
introducción, condiciones, cierre, textos de línea y textos de acompañamiento. Se
mantienen una vez por idioma; al crear un documento, los bloques estándar ya figuran
en el texto.

## Crear un bloque

1. Indique un **nombre**. La **clave** se forma a partir de él y después ya no se
   puede cambiar.
2. Elija la **posición**: introducción, condiciones, cierre, texto de línea, texto de
   correo o seguimiento.
3. Marque los **tipos de documento** a los que se aplica, por ejemplo oferta y
   confirmación de pedido.
4. Rellene el texto al menos en un idioma. Decide el idioma de documentos del cliente.
   Si falta en el bloque, se aplica el texto en el idioma de su organización.
5. Marque **Estándar** si el bloque debe rellenar los documentos nuevos. Varios bloques
   estándar de una misma posición aparecen uno debajo de otro, según el **orden**.
   WorkDiary nunca rellena por sí solo los textos de línea; se eligen en el diálogo de
   la línea.

La **vista previa** muestra el texto con valores de ejemplo en cada idioma y un
documento de ejemplo en PDF.

## Marcadores

Los marcadores se escriben entre llaves dobles, por ejemplo `{{salutation}}` para el
saludo o `{{due_date}}` para la fecha de vencimiento. El diálogo indica cuáles existen
para cada tipo de documento. WorkDiary rechaza un marcador desconocido al guardar. Lo
que está vacío en el documento se omite en el texto.

## Qué ocurre en el documento

- El borrador conserva el texto con sus marcadores. Con **Editar textos** puede
  adaptarlo para ese documento, también con otro bloque.
- El texto queda fijado al emitir la factura, al enviar la oferta, al confirmar la
  confirmación de pedido y al entregar el albarán.
- Un cambio en el bloque se aplica a partir del siguiente documento. Los documentos
  existentes conservan su texto, también los borradores.
- Los documentos de anulación no llevan bloques de texto.

Si un programa de contabilidad asigna el número del documento, la introducción, las
condiciones y el cierre se transfieren con él. En ese momento el número aún no se
conoce; un marcador para el número de documento queda vacío allí.

## Correos, seguimiento y reclamaciones

- El **texto de correo** rellena el texto de acompañamiento en el diálogo de envío.
- En las plantillas de correo, `{{block:clave}}` inserta un bloque en el idioma del
  correo.
- **Seguimiento** es el texto del correo que se envía desde la lista de seguimiento.
- En las **reclamaciones de pago**, un bloque puede valer para un solo **nivel de
  reclamación**; entonces sustituye a los generales.
- Los bloques del tipo de documento **Entrega a contabilidad** figuran en el
  justificante de una entrega.

## Sugerencias, exportación e importación

Un perfil sectorial aporta bloques como sugerencia. Están activos, pero no son
estándar; un perfil nunca sobrescribe sus propios bloques. En **Transferencia de datos**
puede exportar los bloques y volver a importarlos. Se reconocen por su clave.

Un bloque citado en una plantilla de correo no se puede eliminar, solo desactivar. La
gestión requiere el mismo permiso que las plantillas de correo.
