---
title: "Facturas recibidas"
topic: finance.incoming-invoices
version: 20
keywords:
    - varios tipos impositivos
    - factura de proveedor
    - factura de compra
    - facturas entrantes
    - buzón de facturas
    - facturas recibidas
    - recibir XRechnung
    - ZUGFeRD
    - Factur-X
    - validar factura electrónica
    - asignar factura
    - proveedor colectivo
    - cliente colectivo
    - documento no reconocido
    - aprobación de facturas
    - cuentas por pagar
    - liberación de pago
    - EN 16931
    - traspaso a Lexware
    - categoría contable
    - entrada duplicada
    - factura duplicada
    - carpeta de facturas
    - vista previa de la factura
    - corregir el reconocimiento
audience: []
modules:
    - module.vertrieb
related:
    - invoices.manage
    - finance.datev-bookings
---

**Facturas recibidas** (menú Facturación → Facturas recibidas) recibe
facturas, las asigna a proveedores o clientes y las lleva por la revisión y
la liberación de pago, sin afectar a la soberanía de facturación de su
programa de contabilidad o facturación principal.

**Canales de entrada:** Las facturas llegan por el buzón de facturas, la
carga de archivos, Peppol o el almacenamiento en la nube. Todos los canales
siguen el mismo proceso: control de duplicados, control de seguridad, lectura
de la factura electrónica o reconocimiento a partir de PDF o imagen,
validación y desviaciones. El original sin cambios se guarda como documento
de tipo factura en el DMS.

**Buzón de facturas:** En Administración → Datos e interfaces → Recepción de
correo, abra el buzón con «Editar» (o cree uno nuevo) y active en el diálogo,
bajo «Uso», el interruptor «Buzón de facturas». La lista de buzones muestra
después la etiqueta «Facturas». Cada correo se evalúa por facturas, no por
adjuntos:

- Una XRechnung (XML) es el original. Un PDF de la misma factura enviado con
  ella se adjunta como archivo complementario.
- Otros adjuntos, como condiciones generales o albaranes, pasan a ser
  archivos complementarios.
- Los logotipos incrustados y las imágenes de firma no se procesan.
- Si un correo no contiene ninguna factura reconocible, el adjunto pasa a ser
  un **documento no reconocido**: el original se conserva y usted introduce
  los valores.
- Si al servidor le faltaba el reconocimiento de texto cuando llegó el correo,
  la acción masiva «Reconocer de nuevo» en la lista de documentos por asignar
  repite el reconocimiento de los documentos no reconocidos seleccionados a
  partir del original conservado. Los valores introducidos y los documentos
  transferidos o rechazados no cambian.
- Si el XML y la factura en PDF de la misma factura llegan en un correo, el
  XML sigue siendo el original y el PDF pasa a ser archivo complementario,
  aunque el XML lleve un número más largo. Si el XML no indica vendedor,
  NIF-IVA ni datos bancarios, el PDF aporta esos valores; la página de detalle
  nombra los campos completados.
- «Comprobar de nuevo» repite la comprobación de esquema y KoSIT de las
  facturas electrónicas sobre el original conservado, por ejemplo si el
  validador faltaba en la recepción. Los valores, la asignación y la
  transferencia no cambian.
- «Aprobar» como acción masiva en la pestaña «Por revisar» aprueba los
  documentos seleccionados. Los documentos sin parte, con un estado no
  admitido o con obstáculos en el control de transferencia (totales,
  destinatario, posible duplicado) se mantienen; el mensaje indica los motivos.
- Su propia organización nunca es la contraparte: los remitentes y dominios de
  correo de sus propios buzones, cuentas de usuario y datos maestros de
  factura electrónica no cuentan ni como sugerencia ni como registro similar,
  tampoco en correos reenviados.
- Los correos sin ningún adjunto de factura (por ejemplo, solo con un enlace
  de descarga) van a la bandeja de asignación de la Administración, marcados
  como buzón de facturas.
- Un correo reenviado como adjunto se abre; la factura que contiene cuenta
  como un adjunto directo.

**Consulta y correos existentes:** Los correos se consultan a partir del día
indicado en «Consultar desde», según su estado — incluidos los que alguien ya
ha leído. Elija preferiblemente una carpeta propia en la que una regla
clasifique las facturas (subcarpetas separadas con «/», p. ej. Bandeja de
entrada/Facturas). «Recuperar correos anteriores» en la administración de
buzones recupera facturas más antiguas; la misma factura no se crea dos veces.
Si un correo con factura está en otro buzón, «Pasar a factura recibida» en la
bandeja de asignación incorpora sus adjuntos.

**Reconocimiento:** Una factura electrónica (XRechnung o ZUGFeRD/Factur-X)
aporta valores vinculantes. En PDF y foto, los valores se reconocen y son una
propuesta que usted comprueba con el original. Si una factura del tráfico B2B
nacional no es una factura electrónica, aparece un aviso: solo se admite de
forma transitoria, hasta finales de 2026 o, para emisores pequeños, hasta
finales de 2027. El aviso no bloquea nada; las facturas de pequeño importe de
hasta 250 € están exentas.

**Dirección:** Si usted es el comprador, se trata de un documento de entrada
con un proveedor como contraparte. Si es el vendedor —por ejemplo, con copias
de facturas de una tienda o caja, o con abonos en el procedimiento de
autofacturación—, se trata de un documento de salida con un cliente como
contraparte. Los documentos de salida nunca aparecen en propuestas de pago,
remesas de pago ni retenciones. Si una factura indica un comprador ajeno, la
comprobación avisa «no dirigida a nosotros»; también se avisa de la copia de
una factura propia ya registrada.

**Lista de trabajo:** Las pestañas «Por asignar» y «Por revisar» muestran
todos los documentos abiertos; «Todos», el período seleccionado. La entrada
del menú cuenta los documentos por asignar. Contabilidad recibe una
notificación por la mañana mientras quede algo por asignar.

**Número de registro del vendedor:** Si una factura electrónica indica el
número de registro del vendedor (registro mercantil, BT-30), la página de
detalle lo muestra con los datos de la factura. No es un número fiscal y no
cuenta para la asignación; hasta esta actualización, WorkDiary lo leía de las
facturas UBL como número fiscal.
La explotación corrige una vez las entradas anteriores con
`php artisan incoming-invoices:repair-seller-ids`: vuelve a leer el número
fiscal y el número de registro del original archivado, deja intactas las
asignaciones, decisiones y transferencias y vuelve a ofrecer las entradas
abiertas para su asignación. Las entradas asignadas por el número fiscal mal
leído se listan para su revisión.

**Asignación:** Un documento se asigna automáticamente solo si exactamente
una parte coincide con un identificador exacto del documento: NIF-IVA,
número fiscal o IBAN. Si coinciden varias, el documento queda por asignar y
la comprobación indica los candidatos. Los identificadores propios de su
organización nunca cuentan como coincidencia. Con «Asignar» usted elige:

- una parte existente (las sugerencias aparecen primero),
- el proveedor colectivo o el cliente colectivo,
- una parte nueva, rellenada a partir de los datos del documento,
- «No es una factura»: el documento se rechaza con un motivo.

Ahí también puede corregir la dirección. Con «Recordar remitente», el sistema
asigna los correos futuros de ese remitente a la misma parte, siempre que el
propio documento no indique otra parte. En documentos no reconocidos,
introduzca número, fecha e importes con «Introducir valores»; modifique los
valores reconocidos o ya introducidos con «Corregir valores», también
directamente en la tarjeta «Datos de la factura». Asigne juntos en la lista
varios documentos de la misma parte.

**Varios tipos impositivos:** si el importe se compone de varios tipos,
introduzca en el diálogo una línea por tipo con neto e impuesto («Añadir tipo
impositivo»). El diálogo muestra el total y avisa si no coincide con el bruto;
el neto y el impuesto de la factura son los totales de las líneas. Si el
documento solo indica un tipo y ningún importe (factura simplificada «IVA del
19 % incluido»), basta con el tipo y el bruto: neto e impuesto se calculan a
partir de él. Si el sistema reconoce en el documento varias líneas de impuesto
que suman el bruto, las líneas aparecen rellenadas.

**Original junto a los valores:** la página de detalle muestra el original
junto a los datos de la factura, para que los errores de reconocimiento salten
a la vista: PDF y fotos (JPEG, PNG, GIF, WebP) tal como llegaron, escaneos
TIFF como PDF, una XRechnung o el XML de una factura electrónica como factura
legible. Al desplazarse, el original permanece fijo; «Abrir en una pestaña
nueva» lo muestra en grande. El diálogo «Corregir valores» también lo muestra
junto a los campos. Si un escaneo TIFF no se puede convertir, aparece un
aviso; abra entonces el original mediante «Original (XML/PDF)». La consulta de
un documento confidencial se registra como una descarga. Los valores de una
factura electrónica no se pueden modificar; su XML es el original.

Con «Tratar igual también los otros documentos abiertos» resuelve todos los
documentos abiertos de la misma contraparte en un paso, tanto al asignar como
al rechazar. En «No es una factura» decide qué ocurre con los futuros
documentos de esta contraparte: «archivar automáticamente como no es una
factura» o «no incorporar (descartar)». Descartar elimina el documento, su
archivo y los adjuntos; queda la entrada de auditoría con suma de
verificación, número, vendedor, remitente y motivo. WorkDiary crea para ello
una regla de bandeja de entrada.

Las **reglas de bandeja de entrada** son reglas de automatización del
desencadenante «Factura recibida». Las ve en «Reglas», en el menú de la
página, junto con las reglas de remitente; las desactiva, activa y elimina;
los administradores editan condiciones y acciones en la página de
automatizaciones. Las condiciones comprueban, entre otros, el vendedor
(`seller_name_key`, normalizado), el NIF-IVA (`seller_vat_id`), el remitente
(`sender_email`, `sender_domain`), el asunto (`mail_subject`), los nombres de
los adjuntos (`attachment_names`), el nombre de archivo (`file_name`), el país
(`country`), el importe bruto (`amount_gross`) y el reconocimiento
(`recognition`); los operadores incluyen «es», «contiene», «empieza por»,
«termina en» y «coincide con» (expresión regular). Acciones: descartar,
archivar como no es una factura, asignar a una parte. Gana la primera regla
que coincide; las reglas se aplican en la recogida, en la subida y en el
nuevo reconocimiento.

**No es una factura: eliminar:** elimine publicidad, albaranes o imágenes de
firma en un solo paso: con el icono de papelera de la fila, con «No es una
factura: eliminar» para la selección o en la página de detalle. Se eliminan
el comprobante, el documento y los archivos, y antes se anula cualquier
asignación; se conserva la entrada de auditoría. Solo es posible con entradas
abiertas: las aprobadas, las transferidas y las retenidas legalmente
permanecen.

WorkDiary recuerda un archivo eliminado de este modo: si el mismo archivo
llega con un correo posterior, por ejemplo las condiciones generales, no
vuelve a admitirse. En «Reglas» figuran los archivos eliminados con «Volver a
permitir»; una subida manual también lo vuelve a permitir. La lista se pagina
y se puede buscar por nombre de archivo; una entrada cuyo archivo no ha
llegado durante dos años se elimina sola.

**Adjuntar a factura:** adjunte un recordatorio de pago u otro escrito
relativo a una factura a esa factura en el diálogo «Asignar» mediante la vía
«Adjuntar a factura»; la factura puede estar ya aprobada o transferida. El
comprobante figura después entre los adjuntos de la factura y su propia
entrada desaparece. Si la factura aún no ha llegado, indique su número: el
comprobante espera en la pestaña «Espera factura» y se adjunta en cuanto una
entrada lleve ese número. En los comprobantes del buzón, la tarjeta «Entrada»
indica remitente, asunto, hora de recepción, buzón y adjuntos del correo.

El texto del correo se lee en la tarjeta «Original» mediante el conmutador
«Correo»; para entradas anteriores, recárguelo en la tarjeta «Entrada» con
«Recargar correo del buzón» mientras el buzón conserve el mensaje. Siete años
después de la decisión sobre el documento, el sistema borra el texto del
correo junto con el asunto, el nombre del remitente y los nombres de los
adjuntos; el documento, la dirección del remitente, la hora de recepción y el
buzón se conservan. Un texto borrado no se vuelve a cargar. El operador ajusta
el plazo (`INVOICING_MAIL_TEXT_RETENTION_DAYS`, 0 = nunca).
El registro de auditoría del documento no contiene el asunto, el nombre del
remitente ni los nombres de los adjuntos; en las entradas más antiguas, el
mismo proceso los oculta y lo deja anotado en el registro de ocultaciones.
Esto vale también para las entradas eliminadas («No es una factura», rechazo
con eliminación): allí el mismo plazo corre desde la última entrada del
registro, por lo general la eliminación.

**Procesar en serie:** en las pestañas «Por asignar» y «Por revisar»,
«Procesar en serie» abre la primera entrada. El encabezado muestra la
posición («3 de 17») y «Siguiente» lleva a la próxima. Tras asignar, decidir
o eliminar, la siguiente entrada aparece por sí sola; mientras una entrada
siga en la pestaña, por ejemplo tras registrar los valores, permanece
abierta. Al final de la cola vuelven las entradas omitidas y después la
lista.

Los documentos rechazados figuran en la pestaña «Rechazado», donde puede
eliminarlos definitivamente. Tras el plazo configurado (30 días por defecto),
la conservación propone su destrucción; solo se eliminan tras la aprobación.

**Reconocimiento de PDF y escaneos:** WorkDiary lee etiquetas y valores
incluso cuando están en columnas separadas o en una fila de encabezado sobre
la fila de valores. Si falta la fecha de factura, cuenta «Lugar, fecha» del
membrete o una simple «Fecha»; una fecha de entrega solo se sugiere y se
señala en el diálogo «Introducir valores». Recordatorios de pago, albaranes,
confirmaciones de pedido, presupuestos y etiquetas de envío se reconocen como
tales: la lista muestra «Parece», el diálogo de asignación preselecciona «No es
una factura», y los recordatorios nombran las facturas afectadas con enlace.
Los administradores miden el reconocimiento con
`incoming-invoices:measure-recognition` sobre los textos guardados.

**Recurso de IA:** si en **Administración → Servicios de IA** hay una
conexión configurada y la capacidad «Facturas recibidas: leer los campos del
documento» está habilitada, la IA solo completa los campos principales que
faltan (número, fecha, vencimiento, importes, tipo impositivo, referencia del
comprador), comprobados en formato y plausibilidad, nunca para facturas
electrónicas y nunca sin su revisión. Sin conexión, el reconocimiento
funciona igual que antes. Si a un documento le falta el índice de texto (por
ejemplo tras un fallo de las herramientas de texto),
`search:extract-texts --retry-failed` lo vuelve a leer.

**Plantillas de documento:** Mediante «Plantilla» en la página del documento
traza, por campo, un rectángulo sobre la etiqueta y el valor en el documento
renderizado (número de factura, fecha, vencimiento, importes, NIF-IVA). La
etiqueta se convierte en ancla: el valor se lee a su lado, esté en la página
y a la altura que esté, porque los bloques de totales se desplazan con el
número de líneas. Sin etiqueta, la zona permanece en una posición fija. El rectángulo se conserva tal como lo dibujó y se desplaza al ancla
encontrada al aplicarse; desactive el ancla por zona si la posición debe
quedar fija. Por zona elige el ámbito (página fija, primera, última o
cualquiera) y puede añadir un patrón de línea para casos especiales
(expresión regular sobre el texto del rectángulo, línea a línea; el primer
grupo de captura es el valor, por ejemplo para extraer un valor concreto de un
rectángulo mayor). El
editor muestra las tres primeras páginas y la última. En el bloque de guardar
elige qué plantilla edita o crea una nueva; la lista de zonas pasa a ser el
estado de esa plantilla, las zonas quitadas desaparecen al guardar y la
plantilla memoriza la forma del encabezado del documento como variante
adicional. La prueba comprueba las
zonas dibujadas contra los documentos abiertos de la misma forma, sin
guardar. El proveedor de la plantilla se asigna a cada documento reconocido y
es el vendedor. La plantilla se guarda con una huella del encabezado y del
pie de la primera página; solo rellena facturas, nunca recordatorios ni
albaranes del mismo remitente, y solo valores plausibles (ningún porcentaje
como importe, ninguna fecha como número). Cada corrección en «Introducir
valores» aprende: el valor introducido se localiza en el documento y se
recuerda como zona junto con su etiqueta; tras la segunda coincidencia, la
zona aprendida se considera confirmada y prevalece sobre la heurística. La
página «Plantillas de documento» (desde «Reglas») lista todas las plantillas
con campos, coincidencias y último documento reconocido; allí renombra,
asigna el proveedor, abre el editor de zonas, inicia una prueba, fusiona
plantillas duplicadas y elimina. Las zonas solo existen para documentos PDF.
Si un documento no tiene ningún número de factura, lo sustituye el número de
pedido con un aviso.

**Corregir asignaciones y acción masiva:** La acción masiva exige una
elección; «Nuevo a partir del documento (por contraparte)» crea una ficha por
contraparte a partir del primer documento o usa una parte existente con el
mismo NIF-IVA o nombre; el contacto colectivo va al final y pide confirmación
con los grupos de la selección. Elimine una asignación en el diálogo mediante
«Eliminar asignación» o como acción masiva mientras el documento no se haya
transferido; mover es volver a asignar, también en las pestañas «Por revisar»
y «Todos». En «Reglas», «Aparcado en el contacto colectivo» muestra los
documentos del proveedor o cliente colectivo por contraparte; «Crear y mover»
crea o usa la parte y mueve los documentos abiertos. Si hay un programa de
contabilidad conectado (Lexware Office, easybill, sevDesk, orgaMAX), el
diálogo busca allí por correo y nombre y ofrece las coincidencias como
«Adoptar de la contabilidad»: la ficha se crea a partir del contacto y se
vincula junto con el número de contacto. sevDesk no devuelve correo ni
dirección; los proveedores de orgaMAX no tienen NIF-IVA. Antes de «Nuevo a
partir del documento», el diálogo avisa de fichas similares; una parte
existente con el mismo NIF-IVA bloquea la creación. Si la contabilidad lleva
los datos maestros, el diálogo indica que la nueva ficha no se transfiere.

**Proveedor colectivo y cliente colectivo:** Para proveedores y clientes
ocasionales, cada organización tiene un contacto colectivo. El nombre de la
parte real permanece en el documento. Un contacto colectivo nunca se
transfiere a un sistema contable como contacto propio, no se puede fusionar,
no recibe acceso al portal ni factura propia. En la inversión del sujeto
pasivo (§ 13b), en operaciones intracomunitarias y con países terceros está
bloqueado: ahí se necesita un contacto de empresa real.

**Comprobación del IBAN:** Si el IBAN de la factura difiere de todos los datos
bancarios registrados del proveedor, la página lo indica y el pago requiere
una confirmación. Las facturas al proveedor colectivo requieren siempre esta
confirmación. Una factura nunca modifica los datos maestros.

**Duplicados:** Un contenido de archivo idéntico se registra una sola vez por
organización, también entre canales (una carga tras una entrada por correo
sigue siendo un duplicado).

**Posible entrada duplicada:** Si la misma factura llega una segunda vez como
otro archivo —por ejemplo, como PDF por correo y como XRechnung por Peppol—,
la recepción de facturas lo reconoce por el número de factura junto con la
identificación fiscal del emisor o la parte asignada. La entrada posterior no
se entrega a la contabilidad hasta que usted confirme «No es duplicado» o la
rechace. Un número solo no basta: «1001» existe en muchos proveedores.

**Validación y consistencia:** Cada factura electrónica se valida con el
esquema XML y, si está configurado, con las reglas KoSIT (EN 16931); se indica
si las comprobaciones estaban disponibles. Además, la comprobación de
desviaciones avisa de forma visible —nunca en silencio— de totales
contradictorios (neto + impuesto ≠ bruto) y de impuesto indicado sin
identificación fiscal del emisor.

**Flujo de revisión:** Un documento se aprueba, se somete a consulta o se
rechaza (el rechazo solo con motivo). La liberación de pago solo es posible
tras la aprobación. Cada decisión se registra con persona y momento.

**Traspaso a la contabilidad:** Si Lexware Office, sevDesk o DATEV Unternehmen
online está conectado y el traspaso está activado allí, un documento se traspasa en
cuanto se conoce su contraparte. La aprobación sigue siendo requisito del
pago, no del traspaso. Antes, el sistema comprueba: ningún documento no
reconocido sin valores, no rechazado, dirigido a nosotros, no es copia de una
factura propia, totales coherentes y ningún contacto colectivo en la inversión
del sujeto pasivo, operaciones intracomunitarias o países terceros.

- Lexware Office recibe el comprobante como «por revisar» con el original y,
  en una XRechnung, también con el PDF enviado. Si allí ya existe un
  comprobante con el mismo número para el mismo contacto, solo se vincula.
- Los importes solo se envían con una categoría contable —en el proveedor o
  cliente, o como predeterminada en la configuración del plugin—, en euros y
  con los tipos impositivos 0, 5, 7, 16 o 19 %, una partida por tipo — de la
  factura electrónica o de los tipos introducidos. Si no, el comprobante se
  envía sin importes y contabilidad los completa en Lexware.
- DATEV Unternehmen online recibe el original como imagen del comprobante.
- sevDesk recibe el comprobante como borrador con el original; la
  contabilidad lo confirma allí. sevDesk solo acepta un archivo XRechnung o
  ZUGFeRD a partir de la versión contable 2.0; con la 1.0 se envía el PDF
  adjunto. Si allí ya existe un comprobante con el mismo número para el
  mismo contacto, solo se vincula; sin número, el traspaso propone un
  comprobante con la misma fecha e importe. Si falta el contacto, el
  traspaso busca una coincidencia inequívoca por nombre y, si no la hay, lo
  crea cuando WorkDiary gestiona los datos maestros. Por cada tipo
  impositivo (0, 7 o 19 %) se crea una posición con la cuenta contable de la
  dirección indicada en los ajustes del plugin. Sin cuenta contable, en
  moneda extranjera, con otros tipos y en inversión del sujeto pasivo, casos
  intracomunitarios o exportaciones, el traspaso espera con un aviso:
  registre entonces el comprobante en sevDesk y el siguiente traspaso lo
  vincula mediante el número de factura.
- Si falta el número de factura, el traspaso busca en Lexware por contacto,
  fecha del comprobante e importe. Una coincidencia no se vincula
  automáticamente: usted elige «Vincular con este comprobante» u «Otro
  comprobante – crear nuevo».
- A través de la interfaz no se pueden buscar comprobantes existentes en
  DATEV. Por eso no envíe las mismas facturas además por el correo de carga de
  DATEV; allí la protección contra duplicados recae solo en la recepción de
  facturas.
- Un comprobante creado allí ya no se puede eliminar por la interfaz.
- No envíe las mismas facturas también a la dirección de correo de
  comprobantes de Lexware: los comprobantes reconocidos allí no tienen número
  al principio y escapan a la comprobación de duplicados.

El estado por destino figura en la página de detalle; las pestañas «Traspaso
pendiente» y «Traspaso fallido» reúnen lo que está atascado. El sistema
reintenta los traspasos fallidos cada hora hasta cinco veces; «Reintentar» los
inicia en cualquier momento. Sin un sistema contable conectado, «Entregar a
contabilidad» registra el traspaso como prueba tras la aprobación; una segunda
llamada no cambia nada.

**Descarga de XML:** El XML de la factura puede extraerse del original en
cualquier momento (en ZUGFeRD, del adjunto PDF). Cada descarga se registra
con una suma de verificación como prueba.

## Caso fiscal

En las facturas recibidas, la tarjeta **Entrada** muestra el **caso fiscal**:
IVA soportado de la factura, inversión del sujeto pasivo según el § 13b UStG
(apdo. 1 para servicios de otro país de la UE, apdo. 2 p. ej. para obras de
construcción, limpieza de edificios, chatarra, teléfonos móviles y entregas con
instalación de empresas extranjeras) o adquisición intracomunitaria. WorkDiary
lo determina por la categoría fiscal de la factura electrónica (`AE` inversión
del sujeto pasivo, `K` adquisición intracomunitaria) y el país del proveedor,
si no por el valor **Caso fiscal de sus facturas recibidas** del proveedor –
mientras la factura no muestre impuesto. **Cambiar caso fiscal** lo fija a
mano; **Automático** vuelve a la determinación. El caso fiscal se aplica a la
próxima contabilización en la contabilidad local: si la factura ya figura allí
como borrador o asiento, descarte primero el borrador o anule el asiento.
Registre un tipo reducido – p. ej. 7 % al adquirir libros – en el diálogo
**Introducir valores**; sin tipo se aplica el tipo general.

## Documentos incrustados

Si una factura electrónica recibida lleva documentos justificativos –por
ejemplo, un justificante de servicios en PDF–, WorkDiary los guarda como
archivos acompañantes de la entrada y los muestra en la tarjeta **Documentos
incrustados**. Cada archivo pasa la misma comprobación antivirus que el
original; WorkDiary compara el tipo indicado con el contenido y marca
diferencias y PDF protegidos con contraseña. Los documentos por encima del
límite (organización, por defecto 15 MB por archivo, 50 MB en total) solo se
anotan por su nombre. Si la factura lleva un enlace a un documento externo,
WorkDiary lo muestra pero nunca lo abre por sí mismo; las plataformas suelen
conservar estos archivos solo 60 días.

El resumen muestra además el periodo o la fecha de prestación y un
identificador del objeto si la factura los contiene. Para las facturas recibidas
antes de esta función, el comando
`php artisan incoming-invoices:extract-documents --dry-run` extrae los
documentos después (primero como prueba, luego sin la opción).

## PDF agrupado y GiroCode

**PDF agrupado:** Si un PDF sin datos de factura electrónica, subido o recibido
por correo, tiene varias páginas, WorkDiary comprueba en segundo plano si
contiene varias facturas. Indicios de una factura nueva son otro número de
factura, un nuevo remitente (NIF-IVA o IBAN), «Página 1 de …», un bloque de
totales en la página anterior y otro membrete. Hasta que usted decida, esperan
el traspaso a la contabilidad y el pago. **Revisar límites** muestra cada página
como imagen de vista previa y le permite marcar dónde empieza una nueva
factura; **Dividir** crea una entrada propia con su propio PDF parcial por
factura. **Es una sola factura** mantiene la entrada tal como está.

El original se conserva sin cambios en la gestión documental y muestra sus
partes; cada parte remite al original con su rango de páginas. Cada parte pasa
por la comprobación de duplicados: se detecta el mismo archivo de nuevo o el
mismo número de factura del mismo remitente, así como una nueva subida del PDF
agrupado completo. Mientras existan partes,
el original no se puede eliminar. Se comprueban PDF de hasta 60
páginas; solo se pueden dividir entradas abiertas que aún no se hayan
traspasado.

**GiroCode:** Si una factura lleva un GiroCode (código QR EPC), WorkDiary lo lee
en segundo plano — en las tres primeras páginas y en la última. Si el propio
documento no indica ningún IBAN, se adopta el IBAN del código cuando sus dígitos
de control son correctos. La tarjeta **GiroCode** muestra beneficiario, IBAN,
importe y concepto y los compara con la factura: el importe y el nombre del
beneficiario solo generan un aviso. Si el IBAN del código difiere de la factura
o de las cuentas bancarias del proveedor, el diálogo de asignación avisa y la
propuesta de pago bloquea la factura hasta que alguien con permiso de
autorización confirme la diferencia — unos datos bancarios cambiados son un
patrón de fraude conocido. La confirmación queda registrada y solo vale
mientras el IBAN y el proveedor no cambien. Si falta en el servidor la
herramienta de lectura (zbarimg), la tarjeta muestra «GiroCode no legible».

**Prueba y nuevos datos bancarios:** Tras la división, la entrada agrupada se
conserva como prueba con el estado «Dividida»; no aparece en ninguna lista de
trabajo y no se traspasa ni se paga. El original no se puede eliminar mientras
existan partes. Se separan como máximo 30 facturas por PDF agrupado, y las
partes en conjunto no pueden ser mucho mayores que el original. Un IBAN del
GiroCode solo se adopta mientras la entrada no esté aprobada. Si para el
proveedor no hay ninguna cuenta bancaria registrada, cuenta como dato bancario
nuevo y debe confirmarse antes del pago; solo pasa a los datos maestros del
proveedor si alguien lo introduce allí expresamente. Cada confirmación vale
solo para el IBAN confirmado: si cambia, la propuesta de pago vuelve a
bloquear.

Si la herramienta de lectura `zbarimg` no estaba disponible al recibir la
entrada, la tarjeta muestra «GiroCode no legible» con el botón «Leer de
nuevo»; tras la instalación, el despliegue recupera la lectura de las entradas
abiertas (`php artisan incoming-invoices:read-girocodes`).

## Datos obligatorios de la factura

Para las facturas que llegan como PDF o imagen, la página de detalle muestra
la tarjeta **Datos obligatorios de la factura (§ 14 UStG)**: una lista de
comprobación de los datos exigidos por el § 14, apartado 4, de la UStG —
nombre y dirección del emisor y del destinatario, número fiscal o NIF-IVA del
emisor, fecha de emisión, número de factura, cantidad y naturaleza de la
prestación, momento de la prestación, contraprestación por tipo impositivo, y
tipo y cuota del impuesto o la indicación de una exención. Cada dato figura
como «encontrado», «no encontrado» o «dudoso» junto con el valor leído. Es
dudoso, por ejemplo, un NIF-IVA con un dígito de control erróneo, una
dirección del destinatario que difiere de sus datos de vendedor para facturas
electrónicas o un valor completado por la IA. La lista no comprueba la
indicación sobre la obligación de conservación (solo en prestaciones a
particulares).

- **Factura simplificada:** Hasta 250 € brutos, el § 33 UStDV solo exige
  nombre y dirección del emisor, fecha de emisión, cantidad y naturaleza de
  la prestación, y contraprestación e impuesto en una sola suma con el tipo
  impositivo o la indicación de exención. En inversión del sujeto pasivo,
  entregas intracomunitarias e importes en moneda extranjera se aplica la
  lista completa.
- **Autofactura:** Si el documento lleva el título «Gutschrift», la
  prestación la realizó usted; la lista comprueba los papeles en
  consecuencia y exige la palabra «Gutschrift».
- **Transición a la factura electrónica (§ 27, apartado 38, UStG):** En
  facturas nacionales de más de 250 € con prestación en 2027, la lista indica
  que una factura en papel o PDF solo es admisible si el emisor facturó como
  máximo 800 000 € el año anterior o si la factura llega por EDI. Para
  prestaciones a partir de 2028 avisa. Sin fecha de prestación cuenta la fecha
  de la factura.
- La lista es una indicación y no bloquea nada: la aprobación, el traspaso y
  el pago siguen su curso. Si la deducción del IVA soportado procede lo
  deciden usted o su asesoría fiscal.

La lista se crea al recibir la factura a partir del texto que el
reconocimiento lee de todos modos. Si falta el texto, inicie la comprobación
con **Comprobar datos obligatorios**; se ejecuta en segundo plano con los
límites del reconocimiento de texto del DMS (número de páginas, tamaño del
archivo). Si el documento recibe una nueva versión, la comprobación se repite
la próxima vez que se abre. Las facturas electrónicas (XRechnung, ZUGFeRD) no
tienen esta lista; sus datos los comprueba la validación.

## Autenticidad del correo de origen

Si una factura llegó por correo — por el buzón de facturas o con «Pasar a
factura recibida» en la bandeja de asignación —, adopta el veredicto de
autenticidad del correo. La lista marca los veredictos amarillos y rojos, y
la página de detalle muestra la tarjeta **Autenticidad del correo de origen**
con los motivos. Las partes de un PDF agrupado dividido heredan el veredicto.

- **Rojo** bloquea el pago: la propuesta de pago no incluye la factura, una
  remesa que la contenga no se puede aprobar y WorkDiary vuelve a comprobar
  antes de la ejecución. Con el permiso «Aprobar una remesa de pagos» levanta
  el bloqueo mediante **Liberar para el pago**, idealmente tras llamar al
  remitente a un número que ya conozca. El motivo es obligatorio; persona,
  momento y motivo quedan en el registro de la comprobación de autenticidad y
  en el registro de cambios. La liberación solo vale para este veredicto: si
  cambia, la factura vuelve a quedar bloqueada.
- **Amarillo** es solo una indicación; el pago no se bloquea.
- Las facturas subidas y las recibidas antes de esta actualización no tienen
  veredicto.

## Facturas recibidas en la contabilidad local

- **Valores tras la aprobación:** Cuando una factura recibida está aprobada
  para el pago o figura en la contabilidad como borrador o asiento, sus
  valores quedan bloqueados. Descarte primero el borrador o anule el asiento.
- **Comprobación antes del libro mayor:** Una entrada que la transferencia
  retiene – por ejemplo un duplicado, una contradicción en los totales o un
  caso por aclarar – tampoco puede contabilizarse en la contabilidad local.
  La bandeja contable indica el motivo.
- **Tipos de justificante:** Se contabilizan facturas y abonos. Los
  recordatorios de pago, albaranes y presupuestos no aparecen en la bandeja
  contable.
- **Abono del proveedor:** Se contabiliza en sentido contrario al de una
  factura y reduce el gasto y el IVA soportado. La propuesta de pago no lo
  transfiere.
- **Proveedor en la partida:** La partida abierta de una factura recibida
  nombra al proveedor; las partidas abiertas pueden evaluarse por proveedor.
- **Tipo impositivo sin desglose:** Si la factura solo indica neto e impuesto,
  la contabilidad deduce de ellos el tipo impositivo.
