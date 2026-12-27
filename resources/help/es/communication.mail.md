---
title: "Correo en su buzón"
topic: communication.mail
version: 6
keywords:
    - correo electrónico
    - buzón
    - buzón compartido
    - IMAP
    - Microsoft 365
    - bandeja de entrada
    - borrador
    - responder
    - responsabilidad
    - archivo
    - espacio de trabajo
    - enviar
    - bandeja de salida
    - archivar
    - diagnóstico
    - categorías
    - carpeta de búsqueda
    - libreta de direcciones
    - seguimiento
    - invitación
    - reglas
    - ausencia
    - delegación
    - plantillas
    - migración
audience: []
modules:
    - module.mailclient
related:
    - communication.chat
    - communication.notes
---

En «Correo electrónico» usted lee y gestiona sus buzones directamente en WorkDiary.
Una cuenta personal solo la ve usted. Un buzón compartido solo lo ven las
personas inscritas como miembros; tampoco los administradores tienen
acceso sin ser miembros. Su servidor de correo sigue encargándose de la
recepción y la entrega; WorkDiary solo guarda una copia de trabajo
limitada.

## Conectar una cuenta

Conecte una cuenta mediante Microsoft 365 o mediante IMAP y SMTP. Con
Microsoft 365 inicia sesión en el proveedor; si más adelante cambia la
dirección de un buzón compartido, deberá iniciar sesión de nuevo. Con
IMAP, WorkDiary comprueba el servidor de correo antes de conectarse. Solo
se conecta de forma cifrada y siempre verifica el certificado. Los
servidores internos de su propia red requieren la autorización de la
administración.

WorkDiary sincroniza los correos en segundo plano, a partir del periodo
que usted elige al conectar. La búsqueda solo abarca los correos ya
sincronizados; la página indica desde cuándo se sincroniza y cuándo fue
la última recuperación. Los correos no leídos aparecen
independientemente del periodo elegido.

## Lectura y adjuntos

WorkDiary carga el texto de un correo la primera vez que lo abre. Los
correos con formato se muestran en una zona aislada: las imágenes
externas, los scripts y los formularios permanecen bloqueados. «Solo
texto» muestra únicamente la versión de texto. Descargue los adjuntos
cuando los necesite; un nombre de archivo que aparenta otro tipo se
señala con una advertencia. WorkDiary reconoce los correos relacionados
por sus referencias de respuesta, no por el asunto.

Cuando abre un correo, se considera leído, también en el proveedor. En
un buzón compartido, este estado es el mismo para todos los miembros.

## Organizar

Marcar, mover, archivar y «Mover a la papelera» actúan directamente en
el buzón del proveedor. Puede procesar correos sueltos o una selección
de la lista. Si el proveedor rechaza un cambio, la vista no cambia y
recibe un aviso. WorkDiary nunca elimina un correo de forma definitiva.

## Redactar y borradores

Redacte correos nuevos, respuestas y reenvíos en un cuadro de diálogo.
El borrador se guarda mientras escribe, de modo que puede continuarlo
tras recargar la página; la página del buzón muestra los borradores
abiertos. Solo usted ve sus borradores, también en un buzón compartido.
Si trabaja en el mismo borrador en dos ventanas, WorkDiary le avisa en
lugar de sobrescribir sin decir nada. Su firma y el pie de página de la
organización se añaden al enviar.

## Envío y bandeja de salida

Con «Enviar», WorkDiary guarda el borrador y entrega el correo a su
servidor de correo. Un doble clic no envía dos veces. Solo puede enviar
desde buzones en los que tenga el derecho Enviar; WorkDiary lo comprueba
de nuevo justo antes de la entrega. Con Microsoft 365, el proveedor
archiva él mismo el correo enviado en «Enviados»; con IMAP lo hace
WorkDiary.

La «Bandeja de salida» se abre desde el menú de la página del buzón.
Muestra sus correos que aún están en camino o necesitan su decisión. Si
no puede saberse con certeza si un correo salió, por ejemplo tras un
tiempo de espera agotado, WorkDiary no lo vuelve a enviar por su cuenta.
Si aparece en «Enviados», cuenta como enviado. Si no, elija «Confirmar
como enviado», «Enviar de nuevo» o «Marcar como resuelto». Si solo falla
el archivo en «Enviados», repita solo ese paso; el correo no se envía
otra vez.

## Buzones compartidos

Quien gestiona un buzón compartido inscribe a los miembros y asigna por
separado los derechos leer, editar, enviar y gestionar. Para cada correo
puede indicarse quién es responsable y si está resuelto; esto es
independiente de leído y no leído. Los correos abiertos asignados
aparecen en la lista de trabajo.

Antes de que usted responda, WorkDiary comprueba si algo ha cambiado
desde que lo abrió, por ejemplo la respuesta de una compañera o una
nueva responsabilidad. Usted confirma el aviso de forma expresa antes de
enviar.

## Archivar en un expediente

Con «Archivar» guarda un correo como nota de comunicación en un pedido,
un proyecto o un cliente. WorkDiary propone destinos adecuados a partir
del remitente y de los números del texto. Los adjuntos los añade, a su
elección, a la nota o a los documentos. El mismo correo se guarda una
sola vez por destino, aunque ya se haya registrado mediante la recepción
de correo. Quien ve la nota ve el texto copiado, no su buzón.

## Desconectar, eliminar y diagnóstico

«Desconectar» detiene la recuperación y el envío y elimina la contraseña
y el inicio de sesión; los correos que aún esperan ya no se envían. La
copia de trabajo se conserva por ahora y se elimina a los 30 días. Una
cuenta desconectada puede volver a conectarse o eliminarse con «Eliminar
definitivamente»; los correos archivados en expedientes se conservan. Si
cambia el servidor o el usuario de una cuenta, la sincronización empieza
de nuevo; con un servidor distinto vuelve a introducir la contraseña.

Quien gestiona un buzón ve su estado en «Diagnóstico»: la última y la
próxima recuperación y los errores más recientes. Cuando alguien deja la
organización, sus cuentas personales se desconectan; un buzón compartido
que solo gestionaba esa persona se traspasa o queda en pausa hasta que
alguien lo asuma.

## Categorías, favoritos y carpetas de búsqueda

Ordena los correos con categorías por buzón. Con Microsoft 365 las
categorías aparecen también en Outlook y al revés. Si lo desea, la lista
muestra todos los buzones y carpetas a la vez y filtra por categoría.
Guarda una búsqueda como carpeta de búsqueda y una carpeta como favorito;
solo usted los ve. La búsqueda global encuentra correos por asunto y
remitente, pero solo en los buzones de los que es miembro.

## Tareas y seguimientos

Desde un correo crea una tarea o un seguimiento privado. WorkDiary solo
adopta el asunto y el texto si los marca. El correo sigue vinculado
mientras la tarea o el seguimiento estén abiertos; así encuentra el
camino de vuelta al correo. Un seguimiento privado solo lo ve usted.

## Libreta de direcciones y destinatarios

Al escribir, WorkDiary propone destinatarios de su libreta de
direcciones, de la libreta común y, con el derecho correspondiente, de
clientes, proveedores y participantes externos. Los contactos personales
solo los ve quien los creó, ni siquiera la administración. Con «Compartir
con todos» un contacto pasa a la libreta común; si la persona ya está
allí, decide si completa esa entrada o crea una propia. Importa contactos
desde vCard o un archivo CSV de Outlook o Google; antes de guardar ve una
vista previa.

Si alguien solicita acceso a sus datos según el art. 15 RGPD, la
respuesta incluye también las entradas con su dirección de correo de las
libretas personales. Usted recibe entonces una notificación sin
contenido.

## Espacio de trabajo

La barra sobre el buzón une correo, hoy, calendario, contactos, lista de
trabajo y notas. Desde un correo, «Cita, tarea, nota …» crea una cita,
una tarea, un seguimiento o una nota, o guarda el remitente en la libreta
de direcciones; se mantiene el camino de vuelta al correo. El texto del
correo solo se adopta si lo elige expresamente.

## Invitaciones y reuniones

Una invitación aparece como tarjeta «Invitación» encima del texto del
correo: con IMAP a partir del adjunto de calendario, con Microsoft 365 a
partir de la convocatoria de reunión. La tarjeta muestra los asistentes
obligatorios y opcionales, las salas con su ocupación, sus propios
solapamientos y, con una conexión al calendario de Microsoft 365, la
disponibilidad de sus compañeras y compañeros. Las reuniones en línea se
marcan según el proveedor.

«Aceptar», «Provisional» y «Rechazar» abren un diálogo. Muestra lo que
ocurrirá en el calendario, y usted elige el buzón para la respuesta. La
respuesta se envía al organizador como respuesta de calendario; si no
envía ninguna, el organizador no se entera. La cita se crea como cita
privada en su calendario, las series con sus excepciones, con
recordatorios como en sus propias citas. Una versión más reciente del
organizador la adopta respondiendo de nuevo; las versiones anteriores no
cambian nada. «Aplicar cancelación» marca la cita o una sola repetición
de una serie como cancelada. Si el calendario no puede incorporar todas
las fechas de una invitación, la tarjeta las indica; introdúzcalas
entonces manualmente.

Solo los correos del organizador cuya invitación usted respondió
modifican la cita. Si un cambio llega de otro remitente, aparece una
advertencia. Si otro sistema gestiona su calendario o usted no puede
crear citas propias, solo se envía la respuesta.

## Texto con formato y plantillas

En el diálogo de redacción puede usar negrita, cursiva y subrayado,
listas y enlaces. Los enlaces solo son posibles con «https:» o
«mailto:». El contenido pegado se limpia, y la parte de texto sin
formato del correo la genera WorkDiary.

Las plantillas se insertan al redactar. Las plantillas personales solo
las ve usted; las plantillas compartidas las mantiene quien tiene el
permiso de facturación. Los adjuntos de una plantilla se copian en el
borrador. Los marcadores se rellenan para el primer destinatario si es
un cliente que usted puede ver.

La prioridad y la confirmación de lectura se eligen en cada correo. Si
llega una confirmación lo decide el destinatario. Si alguien le pide una
confirmación de lectura, WorkDiary nunca la responde por sí solo.

## Enviar más tarde y deshacer

Con «Enviar más tarde» elige una hora de envío en su hora local, como
máximo con un año de antelación. Hasta entonces el correo espera en la
bandeja de salida y el borrador queda bloqueado; el envío se cancela en
la bandeja de salida. Si un correo programado lleva más de 24 horas de
retraso, por ejemplo tras una avería, WorkDiary ya no lo envía por sí
solo; la bandeja de salida lo muestra para que usted decida. Si pierde
el permiso Enviar, tampoco salen sus correos programados.

Después de «Enviar» dispone de 10 segundos para «Deshacer». Después, el
correo está en el servidor de correo y no hay recuperación.

## Reglas y acciones rápidas

Las reglas se configuran en el menú de la página del buzón, en «Reglas y
acciones rápidas». Una regla actúa por sí sola tras cada sincronización
sobre los correos nuevos de la bandeja de entrada, desde que se guarda.
Una acción rápida es personal y solo se ejecuta cuando usted la activa
en un correo.

Las condiciones comprueban remitente, destinatario, asunto y si hay un
adjunto; deben cumplirse todas o al menos una. Como efecto, una regla
archiva el correo en el expediente de un cliente o proyecto, crea una
tarea, lo reenvía, asigna una categoría, lo asigna en un buzón
compartido, lo marca, lo mueve o lo archiva. Reenviar requiere el
permiso Enviar. «Ninguna otra regla después» termina la cadena, igual
que una regla que mueve el correo.

La prueba en seco muestra las coincidencias entre los últimos 200 correos de la
bandeja de entrada sin cambiar nada. Cada regla indica si se ejecuta en
WorkDiary o en el proveedor; las reglas del proveedor aquí solo se
pueden leer y no están disponibles para IMAP. Un correo se archiva una
sola vez por expediente, ya sea por regla o por acción rápida. Nunca se
reenvía a la dirección del propio buzón, y una regla omite sus propios
correos enviados. Una regla se ejecuta con sus permisos; sin acceso
queda en pausa, y los errores aparecen en la columna «Ejecuciones».

## Ausencia

La respuesta automática de ausencia de un buzón personal de Microsoft
365 se configura en «Ausencia», en el menú de la página del buzón. La
primera vez que la activa, Microsoft le pide una vez su consentimiento
para la configuración del buzón. Desde WorkDiary una ausencia siempre
tiene inicio y fin; se muestra el estado real en el proveedor. Si
alguien ha cambiado la respuesta en Outlook entretanto, recibe un aviso
en lugar de una sobrescritura silenciosa. También se muestra una
automatización de vacaciones activa.

En la página de categorías puede adoptar con Microsoft 365 los colores
de sus categorías de Outlook.

## Delegaciones

En «Delegaciones», en el menú de la página del buzón, concede una
delegación para un buzón compartido o para su calendario. En un buzón,
la persona delegada recibe como máximo los permisos Leer, Editar y
Enviar, nunca Administrar; en el calendario usted elige el alcance. Una
fecha límite es obligatoria, como máximo 366 días, y la delegación vale
hasta el final del día elegido. «Terminar» surte efecto de inmediato
para ambas partes. Una delegación en el área de personal no da permisos
sobre el correo ni el calendario.

## Migración y exportación

En «Migración y exportación», en el menú de la página del buzón, traslada
los datos de su programa anterior: correos (.eml, .msg, .mbox o ZIP),
contactos (vCard o CSV), calendario (ICS), tareas (CSV de Outlook o ICS) y
notas (TXT o ZIP). Primero una vista previa muestra todas las entradas;
desmarca lo que no deba trasladarse, guarda la selección e inicia el
traslado. Las entradas ya existentes se omiten: los correos por su
identificador, las citas y las tareas de ICS por su UID, los contactos por
correo electrónico o nombre.

Los correos van directamente a la carpeta elegida en el proveedor.
Microsoft 365 no ofrece ninguna vía para ello; allí traslada los correos
por IMAP o en Outlook. Si se interrumpe la conexión, el traslado se
detiene y «Reanudar» continúa en el mismo punto. Las entradas fallidas
aparecen en la lista con su motivo; «Reintentar los fallidos» repite
solo esas.

Un archivo .mbox contiene una carpeta entera, por ejemplo de Thunderbird
o de una exportación de Google; cada correo pasa a ser una entrada propia.
Thunderbird guarda las carpetas como archivos sin extensión en la carpeta
del perfil (por ejemplo «Inbox»): copie el archivo y añada «.mbox» al
nombre. Un correo demasiado grande o dañado aparece con su motivo en la
vista previa; los demás se trasladan igualmente. WorkDiary no lee
archivos PST; guarde antes los correos en Outlook como .msg o .eml.

Las tareas pasan a ser recordatorios privados. De un archivo .ics,
WorkDiary toma las tareas (VTODO) con vencimiento y estado de
finalización; la prioridad y las categorías figuran en el texto de la
nota. Un vencimiento a las 23:59:59 cuenta como «vence ese día». Las
citas del mismo archivo se trasladan en «Citas». Outlook no exporta por
sí mismo las tareas como .ics; estos archivos se crean, por ejemplo, con
Outlook CalDav Synchronizer o en Thunderbird.

La exportación agrupa los correos de una carpeta del periodo elegido
como archivos .eml en un ZIP. Los contactos y el calendario se exportan
mediante la libreta de direcciones y la suscripción al calendario. Los
archivos subidos se guardan cifrados y se eliminan 30 días después de
terminar; los traslados sin terminar, tras 14 días sin cambios.
