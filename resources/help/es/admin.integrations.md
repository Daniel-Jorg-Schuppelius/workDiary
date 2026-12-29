---
title: "Gestionar integraciones"
topic: admin.integrations
version: 7
keywords:
    - interfaces
    - conectores
    - plugins
    - terminal de fichaje
    - reloj de fichar
    - modo quiosco
    - tarjeta NFC
    - fichaje con QR
    - PIN de terminal
    - SSO
    - Nextcloud
    - Stripe
    - buzón de correo
    - carpeta de facturas
    - recuperar correos anteriores
    - buzón compartido
audience:
    - admin
    - buchhaltung
related:
    - admin.plugins
    - admin.lexoffice
---

Esta ayuda se aplica a todas las páginas de administración de
integraciones — como CalDAV, WebDAV, Todoist, Zammad, Kimai/Clockify,
entrada de correo, telefonía, mensajería de equipo, terminales de
fichaje, envíos y SSO. Todas las conexiones siguen los mismos
principios básicos.

**Terminales de fichaje, quiosco y puntos de check-in:** Al registrar un
terminal se muestran dos direcciones una sola vez: la de ingesta para terminales
físicos y la del quiosco, que convierte el navegador de una tableta en terminal.
Ambas contienen el mismo token; si se pierde, rote el token o bloquee el
terminal. Las tarjetas leídas con el chip NFC de la propia tableta (Chrome en
Android) deben registrarse como identificador hexadecimal sin separadores. Los
puntos de check-in son códigos QR o etiquetas NFC en ubicaciones y vehículos: la
vista de impresión ofrece el código y la misma dirección puede grabarse en una
etiqueta con una app NFC. Un código puede fotografiarse: para acreditar la
presencia, fije un radio. La posición solo se comprueba, no se guarda.

Las tarjetas pueden sustituirse por un **PIN de terminal**: la administración lo
asigna por persona con número de personal; solo se guarda un hash y, tras cinco
intentos fallidos, se bloquea 15 minutos y puede desbloquearse aquí.

**Por organización:** Las integraciones se activan y configuran por
organización. La activación, las credenciales, el estado de salud y el
historial de errores se refieren siempre solo a la organización actual;
en otra organización la misma conexión puede tener un estado
completamente distinto.

**Credenciales:** Los tokens, contraseñas e identificadores de
dispositivo se registran en la configuración del plugin correspondiente.
Los valores sensibles se almacenan cifrados y tras guardarse ya no
aparecen en texto claro — ni en la interfaz ni en el registro de
auditoría.

**Healthcheck y desactivación automática:** Cada conexión se supervisa
de forma continua en busca de errores de conexión. Si los errores se
acumulan por encima del umbral configurable, la conexión se desactiva
automáticamente para que no produzca errores en cascada. Las
integraciones desactivadas automáticamente siguen visibles en la vista
general y quedan marcadas como tales — una vez resuelta la causa (p. ej.
renovado un token caducado) puede volver a activarlas. Un único plugin
defectuoso nunca arrastra consigo a la aplicación: los errores se
registran de forma aislada.

**Datos entrantes — Inbox-First:** Las importaciones no asumen nada a
ciegas. Los registros entrantes llegan primero a la bandeja de entrada
de integraciones, se cotejan con los datos existentes y solo se
incorporan tras una coincidencia inequívoca o su decisión manual. Los
casos dudosos y los conflictos permanecen como entradas abiertas en la
bandeja hasta que usted los resuelva o los descarte.

**Importaciones de tiempo y meses aprobados:** Una importación de
tiempo no escribe en un mes aprobado. Si el sistema externo crea,
modifica o elimina allí un registro de tiempo, el estado local no cambia
y el caso aparece como conflicto en la bandeja de entrada. Cuando usted
reabre el mes, la siguiente sincronización adopta el estado externo y
cierra el caso; de lo contrario, dese por enterado con «Mantener
local».

**Cambios salientes — Outbox:** Los cambios hacia el sistema externo
pasan por una bandeja de salida con reintento automático. Si una
transmisión falla, se vuelve a intentar; los conflictos detectados
(p. ej. si el sistema externo cambió entretanto) vuelven a la bandeja de
entrada para su aclaración. Así no se pierde ningún cambio y nada se
escribe dos veces.

Si una transmisión sigue fallando tras los reintentos, aparece como caso
en la bandeja de entrada. Con «Enviar de nuevo» la vuelve a lanzar allí;
el caso se cierra en cuanto el sistema externo confirma. Si no está claro
si la operación llegó (enviada, sin respuesta), WorkDiary exige antes una
confirmación expresa: compruebe primero en el sistema externo; de lo
contrario, la operación quedará duplicada. Las conexiones con
comprobación propia en el caso, como orgaMAX, conservan sus acciones.

Un caso de transferencia fallida no ofrece ni aceptar el estado remoto ni
mantener el local: no conoce ningún estado remoto. Quedan el reenvío, el
descarte y las acciones propias de la integración.

Si se pierde la tarea de entrega, por ejemplo por un fallo, WorkDiary
también notifica la transferencia como caso al cabo de 24 horas. A partir
de entonces ya no se envía por sí sola. Si la cola solo va con retraso
porque el servidor estaba apagado, WorkDiary espera y entrega más tarde.

**Recomendación:** Tras configurar una nueva conexión, compruebe el
healthcheck, observe durante unos días la bandeja de entrada en busca de
conflictos inesperados y solo entonces configure procesos automatizados
sobre ella.

## Buzones de correo

En Administración → Recepción de correo conecta buzones IMAP y buzones de
Microsoft 365.

- **Consulta según el estado:** Los correos se consultan a partir del día
  indicado en «Consultar desde», incluidos los que alguien ya ha leído. Cada
  correo se procesa una vez y después se marca como leído o se mueve a la
  carpeta de procesados, nunca se elimina.
- **Carpetas:** Con Microsoft 365 elige la carpeta en la lista del buzón; se
  recarga al cambiar la dirección del buzón y la bandeja de entrada se llama
  allí INBOX. Con IMAP la lista aparece tras el primer guardado; hasta entonces
  separe las subcarpetas con «/», p. ej. INBOX/Facturas. Si falta una carpeta, el aviso aparece en el buzón.
- **Un buzón, varias carpetas:** El mismo buzón puede registrarse varias
  veces, cada entrada con su propia carpeta y su propio uso; por ejemplo,
  info@ una vez para la bandeja de entrada y otra para la carpeta de facturas.
  La misma carpeta solo se permite una vez por buzón.
- **Recuperar correos anteriores:** retrasa la fecha de inicio; las próximas
  consultas procesan los correos por lotes, solo en la carpeta de esta
  entrada. Los correos y archivos ya incorporados no se crean dos veces.
- **Microsoft 365:** Sin dirección de buzón se aplica el buzón de la cuenta
  conectada. Para un buzón compartido, introduzca su dirección; la cuenta
  conectada necesita acceso completo. El inicio de sesión en el plugin de
  Microsoft 365 solicita los permisos necesarios; si falta alguno, vuelva a
  conectar allí el envío de correo. Los buzones compartidos llegan mediante la
  consulta periódica, sin notificación inmediata.
- **Facturas:** Con la opción «Buzón de facturas», cada archivo PDF, XML o de
  imagen de un correo se convierte en una entrada de las facturas recibidas.
  «Pasar a factura recibida» en la bandeja de asignación incorpora facturas de
  otros buzones.
- **Comprobación de autenticidad:** En «Identificador del propio servicio de
  verificación (authserv-id)» indique el nombre con el que su servidor de
  entrada empieza su línea «Authentication-Results». Solo cuenta esa línea;
  las líneas de verificación que envía el propio remitente se ignoran. Sin
  este dato, ningún correo se considera confirmado y ningún dato bancario
  pasa a ser conocido con el tiempo. Para Microsoft 365, cuya línea de
  verificación no lleva identificador, active «Aceptar la línea de
  verificación superior sin identificador». Este interruptor solo existe ahí:
  con IMAP, la línea de un remitente quedaría arriba si su servidor no escribe
  una propia.
- **Semáforo de tono:** El botón «Semáforo de tono» activa la valoración de
  los correos nuevos (desactivada por defecto). Cada correo recibe verde,
  amarillo o rojo con una frase de motivo, solo para ese correo y nunca para
  el cliente. La valoración usa la capacidad de IA «Entrada de correo:
  semáforo de tono» a través del enrutamiento de IA, con una llamada por
  correo. Sin conexión adecuada, ante un fallo o con el presupuesto de tiempo
  agotado deciden palabras clave como «rescisión» o «abogado»; sin
  coincidencia el correo queda sin semáforo. El rojo se comunica al instante
  con la notificación «Correo recibido con semáforo de tono en rojo» a los
  roles de la regla de notificación (por defecto administración y contabilidad, que pueden abrir la bandeja),
  sin remitente ni asunto. Los correos en amarillo aparecen en el resumen
  diario de quienes ven la bandeja de asignación. El texto del correo no se guarda para ello; las respuestas
  automáticas y los correos con autenticidad en rojo no reciben semáforo.

## Qué integraciones existen

La oferta crece; la siguiente lista nombra las integraciones disponibles por
finalidad, para que no tenga que adivinar dónde encaja cada cosa:

- **Contabilidad y facturación:** lexoffice, orgaMAX, sevDesk, easybill,
  BuchhaltungsButler, InvoicePlane, Invoice Ninja, Akaunting, Firefly III y el
  punto de acceso Peppol para enviar
  facturas electrónicas.
- **DATEV Online:** lotes contables por importación EXTF e imágenes de
  justificantes directamente a DATEV Unternehmen online; el inicio de
  sesión se hace con DATEV.
- **Pago en línea:** Stripe, Mollie y SumUp para el enlace de pago en la
  factura, en el correo y en el portal del cliente; el proveedor se elige
  en la configuración de la organización.
- **Telefonía y mensajes:** sipgate y FRITZ!Box para llamadas entrantes y
  salientes, la guía telefónica para nombres de números desconocidos (como
  sugerencia, mediante un servicio de consulta de su elección), seven.io para
  SMS a destinatarios críticos.
- **Envíos:** DHL, FedEx y UPS para etiquetas y seguimiento.
- **Archivos y copias de seguridad:** Nextcloud, WebDAV, Dropbox, Google Drive,
  SharePoint y S3 como destino de almacenamiento o respaldo, Paperless-ngx como
  fuente de justificantes, Seafile como fuente de justificantes y destino de respaldo.
- **Calendario, contactos y correo:** Microsoft Graph, Google Calendar, CalDAV,
  CardDAV y Calendly para citas reservadas.
- **Proyectos y tiempos:** Todoist, Jira, Asana, OpenProject, GitHub, GitLab,
  Gitea/Forgejo, Redmine, Vikunja, Kanboard, Plane, Taiga, Leantime, Toggl,
  Clockify, Kimai, SendHelp, Zammad, FreeScout, GLPI.
- **Comercio y ERP:** JTL-Wawi, Billbee, Etsy, WooCommerce, Shopware, PrestaShop.

Una integración que falte en esta lista no existe: ante la duda, pregunta en
lugar de guardar credenciales donde no corresponde.

**Eventos recurrentes de calendarios:** Los eventos recurrentes de CalDAV,
Google Calendar o Microsoft 365 aparecen en la bandeja como eventos
individuales dentro de la ventana de importación, con los eventos movidos
y cancelados tratados correctamente. Una serie puede crearse como citas o
descartarse de una vez como grupo.

## GitHub y GitLab: devolver la finalización y el tiempo

Las tareas procedentes de incidencias de GitHub y GitLab siguen gestionadas por
el sistema de origen. Usted activa por separado dos vías de retorno en la
tarjeta del plugin:

- **Devolver la finalización** (GitHub y GitLab): cuando la tarea se completa
  en WorkDiary, WorkDiary cierra la incidencia con una nota; al reabrir la
  tarea, la incidencia se reabre.
- **Devolver el tiempo registrado** (solo GitLab): cada tiempo que usted anota
  para una tarea vinculada lo registra WorkDiary una sola vez como tiempo
  dedicado en la incidencia. Un temporizador en marcha se registra con su
  duración al detenerse. Si después modifica o elimina el registro, WorkDiary
  no cambia el asiento en GitLab: GitLab no devuelve ningún identificador del
  asiento individual. Corrija entonces el tiempo dedicado en GitLab, en el
  informe de seguimiento de tiempo de la incidencia. El token necesita el
  scope `api`.

GitHub no ofrece seguimiento de tiempo en las incidencias; allí solo existe la
vía de retorno de la finalización.
