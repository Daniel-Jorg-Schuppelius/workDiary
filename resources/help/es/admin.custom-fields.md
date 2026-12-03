---
title: "Campos propios"
topic: admin.custom-fields
version: 2
keywords:
    - campos personalizados
    - campos adicionales
    - campos libres
    - campos definidos por el usuario
    - añadir campo
    - atributos personalizados
    - custom fields
    - ampliar formulario
audience:
    - admin
related:
    - admin.handbook
    - admin.branch-profiles
    - contacts.manage
---

En **Campos propios** amplía clientes, pedidos, activos, artículos y
proyectos con campos que su organización necesita adicionalmente — por
ejemplo un número de cliente de la compañía eléctrica, un intervalo de
inspección en el activo o un centro de costes en el proyecto.

Por cada objeto mantiene una lista de campos: etiqueta, tipo (texto,
número, fecha, selección, casilla, escala, …), obligatoriedad, opciones,
unidad y rango de valores. Los campos aparecen en el formulario como
sección «Campos adicionales», en la página de detalle y en las
exportaciones; los valores de texto alimentan la búsqueda.

Indicaciones:

- **Desactivar en lugar de borrar**: si ya existen valores, desactive la
  lista — los valores guardados se conservan y pueden mostrarse de nuevo,
  aunque el registro se guarde entretanto.
- **Quitar un solo campo**: sus valores quedan guardados, pero ya no se ven en
  ningún sitio: ni en el formulario, ni en la búsqueda, ni en la exportación. Si
  vuelve a crear el campo con la misma etiqueta, reaparecen. Si un valor no
  encaja con el nuevo tipo, el campo queda vacío hasta que introduzca uno nuevo.
  Otro campo nunca muestra los valores antiguos. La información según el art. 15
  del RGPD los sigue indicando como «campo que ya no se usa»; la anonimización
  también los elimina.
- **Las claves se derivan de la etiqueta** y permanecen estables aunque
  cambie la etiqueta más tarde.
- **Los perfiles sectoriales** aportan campos adecuados; sus propios campos
  nunca se sobrescriben.
- Aquí no hay campos de archivo, foto ni firma — para ello utilice adjuntos
  y formularios.

**Lista, exportación y búsqueda:** hay campos propios para clientes, proveedores, leads, pedidos, activos, artículos y proyectos. Los campos con columna de lista aparecen en la vista general correspondiente. La exportación CSV de clientes, proveedores y pedidos añade los campos como columnas; la búsqueda global encuentra los valores tal como se muestran — también selecciones, fechas y números. La transferencia de datos para reimportar no contiene campos propios.
