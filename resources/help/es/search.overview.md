---
title: "Búsqueda e investigación de actividades"
topic: search.overview
version: 5
keywords:
    - búsqueda de texto completo
    - búsqueda global
    - encontrar un registro
    - historial del cliente
    - trabajos realizados
    - operadores de búsqueda
    - frase exacta
    - excluir una palabra
    - errores tipográficos
    - sinónimos de búsqueda
    - filtrar por etiquetas
    - búsqueda aproximada
audience: []
related: []
---

La búsqueda responde sobre todo a una pregunta: **¿qué se hizo, cuándo y para
qué cliente?** Busca en registros de tiempo (también notas de asistencia remota
y líneas de partes de horas), encargos con comentarios, notas de partes de
horas, tickets, actas, puntos abiertos, notas de comunicación y artículos de
conocimiento, cada uno con proyecto, cliente final y cliente como contexto.
Debajo aparecen datos maestros y documentos: clientes, proveedores, leads,
proyectos, tareas, contratos, objetos, facturas, facturas recibidas, pedidos,
gastos, artículos, personas, documentos, formularios y adjuntos — cada uno solo
con el módulo activado y permiso de lectura.
Se suman los datos de los plugins: comprobantes de los programas contables y
pedidos de Etsy y Billbee (para la administración); las tareas importadas
indican su plugin, por ejemplo «GitHub Issues».

«Todos los resultados de este grupo» muestra un grupo solo con hasta 200
resultados. Periodo, persona y cliente también se aplican allí: las facturas se
filtran por fecha de factura, las tareas por persona asignada y los leads por
responsable. Si un grupo no conoce el filtro de persona o de cliente elegido
—por ejemplo proveedores o artículos—, se omite en lugar de aparecer sin
filtrar.

## Cómo funciona la búsqueda

- Todas las palabras deben aparecer, sin importar dónde: «smtp exchange»
  encuentra el registro «Sendeconnector cambiado a SMTP» en el proyecto
  «Migración Exchange».
- Se busca por el inicio de la palabra: «exch» encuentra «Exchange» y
  «Exchangeserver».
- Las palabras entre comillas («smtp relay») deben ir seguidas.
- Un signo menos excluye: «impresora -tóner».
- Se ignoran palabras de relleno como «cuándo hicimos …».
- Si una palabra no aparece en ningún sitio, la búsqueda incluye palabras de
  grafía parecida y lo indica. «Grafías similares» incluye variantes también
  para palabras conocidas, útil ante errores de escritura en las propias notas.
- La administración mantiene los sinónimos en Sistema › Organización ›
  Sinónimos de búsqueda.

## Resumen y filtros

«Clientes y clientes finales» muestra dónde hay resultados y en qué periodo; un
clic filtra por ello. La barra de filtros ofrece fuente, periodo, persona,
cliente (incluidos sus clientes finales), cliente final y orden. Sin término de
búsqueda pero con cliente, cliente final o proyecto aparecen las actividades más
recientes.

«Etiquetas en los resultados» cuenta las etiquetas de las entradas encontradas;
un clic acota a una de ellas y la cruz del filtro lo quita. Si puede ver
colecciones, la barra de filtros ofrece además **Colección**, que incluye sus
subcolecciones. Ambos filtros funcionan también sin término de búsqueda. Solo se
cuentan las entradas que puede abrir, así que no aparecen etiquetas de
contenidos confidenciales de otras personas.

## Texto en archivos

Los documentos y los adjuntos de los correos guardados también se encuentran
por su contenido: PDF (páginas escaneadas mediante reconocimiento de texto),
imágenes, archivos de texto y de Word. Los adjuntos de correo aparecen en el
área **Adjuntos**: archivos de notas de correo de la entrada de correo o del
buzón, así como los adjuntos de un archivo `.eml` o `.msg` guardado. Solo
aparecen si usted puede ver la nota o el registro.

- Se leen en segundo plano poco después de guardarse.
- Los adjuntos bloqueados (comprobación de autenticidad del correo) no se leen.
- Si un adjunto de correo también está guardado como documento en el módulo de
  documentos, aparece una sola vez: como documento.
- Documentos y adjuntos de correo comparten los mismos límites: los archivos de
  más de 50 MB no se leen; con más de 100 páginas solo cuenta el texto que ya
  contiene el PDF, sin reconocimiento de texto. La administración puede
  ajustar ambos valores.

## Puntos de entrada

Además del contenido y la respuesta, el campo de búsqueda de la lista de órdenes
encuentra también el título, la dirección, el cliente, el proyecto, el equipo,
el tipo, la etiqueta, la persona, el comentario, los campos propios y el número
(por ejemplo, «#123»).

La página del cliente, la del cliente final y el proyecto tienen su propio campo
de búsqueda o botón. Una llamada reconocida abre la búsqueda directamente con el
filtro de su cliente. Con el módulo de IA activo, «Respuesta IA» resume los
resultados.

La lista de resultados respeta los límites de módulos y permisos: solo se
muestra lo que el propio rol puede abrir.
