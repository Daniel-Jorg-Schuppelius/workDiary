---
title: "Plataforma de aprendizaje"
topic: learning.overview
version: 8
keywords:
    - e-learning
    - LMS
    - curso en línea
    - crear un curso
    - cuestionario
    - examen
    - banco de preguntas
    - certificado
    - libro de calificaciones
    - matriz de competencias
    - importar LearnDash
    - formación en línea
    - catálogo de cursos
audience: []
related:
    - training.overview
    - safety.overview
    - learning.standards
    - learning.subtitles
---

La plataforma responde a **cómo se aprende y cómo se evalúa**. *Qué* debe
cursar cada persona y hasta cuándo permanece en la gestión de formación:
ambos encajan sin duplicarse.

## Construir cursos

Todos los cursos están en el menú **Aprendizaje** → **Catálogo de cursos**,
como lista o mosaicos y con los filtros **Tipo**, **Categoría**, **Etiquetas**
y **Estado**. Con el permiso **Crear y editar cursos**, usted crea allí un
curso nuevo mediante **Crear curso**.

Un curso se compone de secciones y unidades. Una unidad es contenido, un
examen, una tarea, una sesión presencial o material externo. El contenido se
construye con bloques (texto, título, aviso, lista de control, imagen,
galería, archivo, vídeo, audio, inserción, código, acordeón, tabla, artículo de
conocimiento, procedimiento, pregunta de comprensión, separador); el HTML libre
no está disponible a propósito.

**Cada bloque se puede usar sin ver, sin oír y sin ratón.** Las imágenes y cada
imagen de una galería necesitan un texto alternativo, el audio una
transcripción y las columnas de una tabla un encabezado. El acordeón y la
solución de una pregunta de comprensión se abren con el teclado. Una pregunta
de comprensión no se califica: en el editor, las respuestas correctas empiezan
con `*`. El bloque de procedimiento muestra la versión vigente; el
procedimiento se inicia desde una entrada del diario.

**Las inserciones requieren un host permitido.** De lo contrario la política
de seguridad bloquearía la página en silencio dentro del curso; por eso el
editor rechaza de inmediato y de forma visible un host no permitido. Los hosts
permitidos se gestionan en los ajustes.

**Un vídeo puede llevar una parte obligatoria.** En el campo «Visto al menos
(%)» usted define qué parte de un vídeo subido debe haberse visto antes de que
la unidad pueda completarse. Solo cuentan los tramos realmente reproducidos —
avanzar y saltar no cuentan, y el mismo tramo cuenta una sola vez. El estado
aparece bajo el vídeo («Visto: 40 % – requerido: 80 %»); «Marcar como hecha» permanece
bloqueado hasta entonces. Solo se guarda la parte alcanzada por persona y
vídeo, sin rastro de reproducción. No puede fijarse una parte obligatoria para
inserciones externas porque su progreso no es medible; el acceso sin cuenta de
usuario no reproduce vídeos y no puede completar esas unidades.

Al seleccionar un vídeo, el editor indica el **espacio de almacenamiento
previsto**: el original más las versiones convertidas. Todo cuenta para la
cuota de almacenamiento — así el orden de magnitud se conoce antes de la
carga, y no solo al llegar a la cuota.

Los tipos de unidad **Procedimiento**, **Encuesta** y **Externa** apuntan a un
destino fuera del curso; usted elige la referencia al crear la unidad, donde
es obligatoria. Una unidad de procedimiento se considera hecha en cuanto la
persona finaliza una ejecución de la plantilla de procedimiento elegida (como
persona ejecutora o asignada). Una unidad de encuesta abre el cuestionario
elegido; al enviarlo, la unidad queda hecha. Una unidad externa indica una
dirección, y la persona confirma «hecha» — si se desea, solo con un
justificante cargado, que la lista de participantes del curso ofrece para su
descarga. Estas unidades no pueden marcarse a mano; no están disponibles en el
portal de clientes ni con el acceso sin cuenta de usuario.

Un curso puede tener **requisitos previos** (todos, o basta con uno): bloquean
el inicio, no la asignación — las inscripciones obligatorias están exentas. Un
**examen sin curso** es un curso de tipo «examen» con exactamente una unidad de
prueba; quien aprueba obtiene la convalidación del curso de destino configurado —
con el mismo retorno a certificado, constancia de instrucción y cualificación.

Con **Orden fijo**, un curso libera cada unidad solo cuando la anterior está
completada; las unidades bloqueadas muestran «Tras la unidad anterior». La fecha
de publicación de la unidad se aplica además.

Quien viene de LearnDash adopta el **ZIP de exportación** (**Catálogo de cursos** → «Importación de LearnDash»): cursos, lecciones, temas y exámenes se crean como borradores, las preguntas van al catálogo con su categoría. Imágenes y medios no se copian (marcadores para completar), los vídeos de lección solo de hosts permitidos. Los cursos finalizados se anotan como inscripciones «importadas» para personas con correo coincidente — sin certificado ni registro de instrucción, porque una finalización importada no es prueba propia. La prueba muestra de antemano lo que se crearía.

El editor sube los archivos grandes por partes. Si se corta la conexión, al guardar de nuevo se reanuda desde la primera parte que falta; las partes que nunca se completan se eliminan al cabo de un día.

## Publicar congela el contenido

Al publicar se crea una versión del curso con una imagen completa del
contenido. Las participaciones en marcha permanecen en su versión: la materia
no cambia bajo quien ya está a mitad de camino. Tras la publicación el
contenido queda bloqueado; las correcciones pasan por una versión posterior.

Si el curso está vinculado a una formación obligatoria, la publicación
registra allí también la versión. La prueba posterior lleva entonces el mismo
número.

Las opciones del curso gobiernan el recorrido: un **plan de desbloqueo** (días
desde la inscripción y/o fecha fija — se aplica la posterior) bloquea una
unidad hasta ese día en cada punto de finalización — reproductor, portal,
acceso externo y sincronización sin conexión —, no solo en la vista. Una
**permanencia mínima** cuenta desde la primera apertura de la unidad o por el
tiempo de aprendizaje. Las **unidades de vista previa** se leen en el portal
sin inscripción (solo texto). Las **categorías** de los ajustes ordenan el
catálogo, las **etiquetas** añaden un eje transversal y se pueden cambiar tras
la publicación; la **ventana de disponibilidad** solo rige la
autoinscripción — la administración puede seguir asignando. El **límite de
participantes** rige también para las asignaciones de la administración; solo
las inscripciones obligatorias lo omiten. Las tareas llevan **reglas de
archivos** (extensiones, número, tamaño — nunca más laxas que el sistema) y,
opcionalmente, una **aprobación automática** con puntos completos, incompatible
con el principio de cuatro ojos.

En el plan de liberación de una unidad también se puede elegir una **unidad previa** y una **sesión presencial** del curso. Con unidad previa, la unidad solo se abre cuando esta se ha completado (indicación «Después de …»). Con sesión presencial, se abre el día de la sesión y cambia con ella si se mueve. De días, fecha y sesión vale la más tardía.

En la **gestión de participantes**, **Pasar a la versión …** pasa todas las inscripciones abiertas a la versión actual del curso. La vista previa muestra, por versión de origen, qué unidades quedan sin cambios, han cambiado, son nuevas o desaparecen. El progreso se mantiene en cada unidad que existe en ambas versiones; las nuevas unidades obligatorias quedan abiertas. El cambio figura con su motivo en el historial de cada inscripción; las inscripciones finalizadas permanecen en su versión.

## El tiempo de aprendizaje es jornada laboral

La formación obligatoria debe realizarse **dentro de la jornada laboral**
(§ 12 ap. 1 ArbSchG). Por eso cada curso lleva una política de tiempo:

- **Solo durante la jornada** (predeterminado en cursos obligatorios): se
  rechaza iniciar fuera de ella.
- **Cuenta siempre como jornada**: para formación ordenada.
- **Fuera de jornada solo con aprobación**.
- **Voluntario, no remunerado**: solo para ofertas realmente adicionales;
  bloqueado en cursos con vínculo obligatorio.

El tiempo **dentro** de la jornada no se cuenta dos veces: ya está registrado
por la presencia. El tiempo **fuera** crea un tramo de presencia para que se
comprueben descanso, jornada máxima y trabajo nocturno.

## Exámenes

Un intento congela las preguntas planteadas. Si una pregunta cambia después,
un resultado antiguo sigue siendo explicable, que es justo lo que pregunta un
inspector tras un incidente. Los intentos nunca se eliminan; una corrección se
añade junto al valor original en lugar de sustituirlo.

Los ensayos los califica una persona. La IA propone cursos y preguntas y
responde dudas en el contexto del curso: **no puede calificar ni decidir**.

Las preguntas viven en el **banco de preguntas** de la organización (menú
«Formación» → «Banco de preguntas») con categoría y nombre corto; una prueba
apunta a preguntas del banco y la misma pregunta puede aparecer en varias
pruebas. Además de la lista fija, las **reglas de extracción** eligen en cada
intento un número de preguntas aleatorias de una categoría («5 de protección
contra incendios»). Quitar una pregunta de una prueba la deja en el banco; solo
se elimina lo que no se usa — y un intento realizado conserva siempre su propia
copia de las preguntas.

El desarrollo se configura por prueba: todas las preguntas en una página o una
pregunta por página, permitir volver y saltar, respuestas obligatorias, textos de
resultado por rango porcentual y una pista por pregunta. Las respuestas se guardan
al cambiarlas — nada se pierde tras un corte de conexión; vencido el tiempo solo
cuenta lo guardado a tiempo. El resumen muestra las preguntas respondidas y
marcadas.

Los evaluadores consultan el **expediente del intento** (preguntas de la copia
congelada, respuestas dadas, puntos, correcciones) — cada consulta queda
registrada. Cada prueba tiene **estadísticas** (intentos, tasa de aprobados,
tiempo, tasa de error por pregunta — tasas solo a partir del grupo mínimo).
Desde la lista de participantes se puede conceder un **intento adicional** pese
al límite o la espera, una sola vez y con motivo.

El **libro de calificaciones** por curso muestra alumnado × componentes. Sin componentes suma los puntos de exámenes y tareas; si la formación define **componentes** (examen, tarea, nota manual) puede asignar pesos — todos suman 100 o ninguno. Las notas manuales son aditivas: una corrección es una entrada nueva, cuenta la más reciente. El **boletín** (PDF) y la exportación CSV salen del mismo cálculo; mientras algo siga abierto, el boletín lleva la marca «provisional».

Usted mantiene la **escala de notas** en los ajustes de la plataforma de
aprendizaje: un nivel por línea con la forma «denominación = porcentaje
mínimo», o una plantilla (notas escolares 1–6, letras A–F, aprobado/no
aprobado) que puede ajustar después. Se aplica el nivel más alto cuyo
porcentaje mínimo se alcanza; sin escala, el libro de calificaciones, el CSV y
el boletín solo muestran el porcentaje.

El **expediente de cualificaciones** (Aprendizaje → Expediente de
cualificaciones) puede acotarse por equipo, persona, proyecto y sede; las
selecciones se combinan. La selección de una sola persona solo existe en el
expediente nominal (con motivo). Un proyecto comprende a sus miembros individuales y a
los miembros de sus equipos; se considera desplegada en una sede a quien ha
fichado en un punto de control de la sede en el periodo o posee un medio de
acceso para la sede.
Las personas empleadas al inicio del periodo que han causado baja después
figuran en el expediente con la nota «baja el …» — cuenta la situación en la
fecha de referencia. Cuentan las fechas de alta y de baja; sin fecha de baja, el
día en que se bloqueó la cuenta. Los accesos de clientes al portal no figuran en
el expediente. Con un motivo, el expediente está disponible además como
**ZIP**: el expediente en PDF y JSON, cada certificado en su propio archivo
PDF y un archivo de índice (CSV) que asigna cada línea a su archivo. Con más
de 300 certificados, acote la selección.

Matices por pregunta: las opciones de respuesta pueden llevar **puntos propios** («Etiqueta {3}», también negativos) — cuenta entonces la opción elegida en vez de todo o nada; una **autoevaluación** es una escala sin respuesta correcta, el nivel elegido es el valor; una **redacción** admite texto, archivo o ambos — el archivo está disponible en la evaluación. Por examen puede exigirse además el aprobado **en puntos** y fijarse el subconjunto por intento **en porcentaje** de las preguntas disponibles.

Con **Importar preguntas** en el catálogo de preguntas se cargan preguntas desde un archivo CSV o Excel. Las columnas **kind** (tipo, como código corto, p. ej. single, o como denominación) y **prompt** son obligatorias; **options** contiene las líneas de respuesta una debajo de otra en una sola celda, con la misma escritura que en el editor. Son opcionales **title**, **category** (las categorías que faltan se crean), **points**, **explanation** y **hint**. La misma pregunta (tipo y texto) se omite en una segunda carga; las preguntas de zona activa necesitan una imagen y no pueden importarse desde un archivo.

Un **tiempo por pregunta** marca el ritmo del examen: las preguntas aparecen de una en una y sin volver atrás. Cuando se agota el tiempo de una pregunta, la respuesta se guarda y se muestra la siguiente; la suma es también el plazo total. Como **ajuste razonable**, la gestión de participantes fija por persona una **ampliación de tiempo** en porcentaje, con el motivo en el historial. Se aplica al plazo total y al tiempo por pregunta.

Si el último intento permitido no se supera y no queda ninguna autorización de intento abierta, la persona y su jefatura de equipo reciben la notificación **Examen no superado definitivamente**. La inscripción permanece abierta para que siga siendo posible autorizar otro intento.

## Pruebas

Un curso superado surte efecto en un único punto: certificado con código de
verificación, prueba de formación en el registro de seguridad, obligación
cumplida y cualificación prolongada. No se crea un segundo mundo de pruebas.

Los certificados se verifican mediante un enlace. La página muestra curso,
fecha, vigencia y emisor; el nombre solo abreviado.

**Revocar un certificado:** la lista de participantes de un curso muestra el
número de certificado junto a la persona. Con el derecho **Gestionar el
aprendizaje** usted revoca allí un certificado emitido por error mediante
«Revocar el certificado» — el motivo es obligatorio. La revocación no puede
deshacerse: la página de verificación, la credencial legible por máquina, la
impresión y la expediente de cualificaciones la muestran desde su fecha, la persona
recibe una notificación con el motivo, y el justificante obligatorio reflejado
del subcontratista termina el mismo día. El registro de instrucción y la
cualificación permanecen en sus registros y se corrigen allí. El **enlace de
acceso** de una persona externa se invalida en el mismo lugar mediante
«Invalidar el enlace de acceso»; deja de funcionar de inmediato.

Los datos de aprendizaje pertenecen a la persona: el **informe al
interesado** (módulo de protección de datos) enumera inscripciones, intentos,
certificados, tiempo de aprendizaje y reservas como contadores con periodo —
nunca los textos de las preguntas ni las respuestas. El **plan de
conservación** propone borrar las inscripciones finalizadas sin certificado una
vez vencido el plazo regional (intentos y tiempo de aprendizaje van con ellas);
los certificados permanecen más tiempo como prueba y luego se reducen a
iniciales — el enlace de verificación sigue respondiendo.

Junto a la dirección y el código de verificación, el certificado lleva un **código QR** que lleva directamente a la página de verificación desde el móvil.

## Competencias

La **matriz de competencias** (Aprendizaje → Competencias) muestra
el nivel alcanzado por cada persona en cada competencia. Los niveles surgen de
dos formas: un curso vinculado a una competencia acredita su nivel al
completarse — repetirlo nunca lo rebaja y, en cursos con periodo de validez, el
nivel solo vale durante ese periodo. Una **evaluación** de la gestión de
aprendizaje, en cambio, también puede rebajar un nivel.

Por rol se puede fijar un **nivel requerido**. Si una persona queda por debajo,
la matriz marca la brecha; los niveles caducados no cuentan. Las competencias no
bloquean nada: el bloqueo sigue en las cualificaciones.

## Quién aprende

Además de la plantilla, los clientes pueden formarse por el portal y los
participantes externos sin cuenta de usuario. Estos reciben un enlace de un
solo uso con caducidad; su prueba es la misma que la interna.

Los participantes de un curso se gestionan desde la ficha del curso en
«Participantes»: inscribir personas de la organización o externas, cambiar
vencimiento y acceso con un motivo, cancelar (nunca las inscripciones
obligatorias) y crear el enlace de acceso para externos — un enlace nuevo
invalida el anterior. Una reserva confirmada envía el enlace automáticamente.

La **configuración de la plataforma** (**Catálogo de cursos**, derecho de gestión) contiene
el interruptor de puntos y clasificación, los hosts de inserción permitidos y la
**vista de formador**: si está activa, las personas con derecho de autoría o
evaluación solo ven los cursos propios o a los que están asignadas — catálogo de cursos,
panel de evaluación, estadísticas y analítica siguen la misma regla. La gestión
sigue viéndolo todo.

En el reproductor cada persona guarda **notas privadas** sobre la unidad o el
curso — visibles solo para ella, ni siquiera para la administración, y ausentes
de la búsqueda de actividad; «Mis cursos» las reúne. Una **pregunta al
formador** llega a la persona responsable y a los formadores del curso: como
ticket con el módulo helpdesk, si no por correo — ambos reciben además una
notificación. Dos mosaicos del panel (ocultos por defecto) muestran los cursos
abiertos propios y las evaluaciones pendientes; la búsqueda de actividad
encuentra los cursos publicados — el alumnado los suyos, la autoría todos.

El **Catálogo de cursos** puede verse como lista o mosaicos (la elección se guarda por persona) y lleva una **valoración con estrellas** de la encuesta del curso — solo a partir de cinco respuestas, para que nada sea atribuible a personas. El portal muestra además el **precio** del artículo vinculado. En el reproductor, el **modo concentración** oculta la barra lateral; «Duplicar» crea un nuevo borrador a partir de un curso — material sí, inscripciones y registros no.

Las personas externas con fecha de vencimiento reciben dos **recordatorios de plazo** por correo electrónico: uno dentro de la antelación de la comprobación de plazos y otro el día anterior al vencimiento, cada uno con un enlace de acceso nuevo. Si cambia la fecha, los recordatorios empiezan de nuevo.

Como quinta vía de asignación, la automatización **Inscribir en el curso** inscribe a personas en un curso elegido: con **Persona empleada creada**, a la nueva persona; con **Equipo entregado**, a quien recibe el equipo. La inscripción lleva el origen «Regla».

En los ajustes se puede activar la **racha de aprendizaje**: en «Mis formaciones» cada persona ve cuántos días seguidos ha completado una unidad, solo para sí misma y sin compararse con otras. **Imprimir configuración** (catálogo, menú) genera un PDF con fecha y **versión de la configuración**: interruptores de la organización, regla de tiempo de aprendizaje por curso y plazos de conservación, por ejemplo como anexo a un acuerdo de empresa. Cada cambio de los ajustes aumenta la versión y queda registrado con los valores anteriores y posteriores en el registro de auditoría.

## Itinerarios de aprendizaje

Un itinerario de aprendizaje fija una secuencia de cursos con plazos,
pensada para la incorporación. No es un segundo catálogo de formaciones
obligatorias: las formaciones obligatorias y sus objetivos siguen en la
gestión de formación. Encontrará los itinerarios en **Aprendizaje** →
**Itinerarios**.

**Crear itinerario** (arriba en la página): **Código del curso** (el código
corto del itinerario) y **Título** son obligatorios; **Rol destinatario** y
**Duración (días)** son opcionales. La lista inferior muestra **Código del
curso**, **Título**, **Rol destinatario** y el número de **Etapas**; un clic
en el título abre el itinerario.

En el itinerario:

- **Añadir etapa**: elija un **Curso** e indique opcionalmente un **Plazo
  (días)**. Las etapas nuevas se añaden al final; **Quitar etapa** elimina una
  etapa del itinerario.
- **Asignar itinerario**: elija una persona activa de su organización. Por
  cada etapa se crea una inscripción habitual en el curso, todas a la vez; una
  inscripción ya existente no se toca. Para las inscripciones nuevas rigen las
  notificaciones habituales de asignación.

**Plazos:** el plazo de una etapa cuenta desde el día de la asignación, no
desde el final de la etapa anterior; si alguien se queda atascado en una
etapa, el resto del itinerario no se desplaza. Si una etapa no tiene plazo
propio, se aplica la **Duración (días)** del itinerario; si también falta, la
inscripción queda sin vencimiento.

**Asignar por rol** (botón en la lista) asigna cada itinerario con rol
destinatario a todas las personas activas de ese rol. Como rol destinatario
introduzca el identificador del rol tal como figura también en la matriz de
obligaciones. La operación puede repetirse cuantas veces quiera: quien ya
está inscrito no se inscribe dos veces. El mensaje indica los itinerarios
revisados y las inscripciones creadas.

**Límites:** los cursos que aún no están publicados se omiten al asignar. Si
un curso del itinerario ha alcanzado su límite de participantes, la
asignación se interrumpe con un mensaje.

**Permiso:** **Gestionar el aprendizaje (asignaciones, grupos, catálogo)**.

## Analítica y cogestión

La analítica muestra tasas y anomalías, no perfiles personales. Las tasas
aparecen a partir de cinco inscripciones para que no se pueda inferir a
personas. La exportación en PDF, CSV o Excel respeta el mismo umbral y
requiere el permiso **Exportar los informes**; los administradores pueden
exportar siempre. Puntos, insignias y clasificación están desactivados de fábrica; la
clasificación solo muestra a quien lo consiente expresamente.

Las notificaciones siguen las reglas de la organización: asignación,
vencimiento próximo, retraso (con escalado), entrega recibida, evaluación
disponible, certificado, ascenso desde la lista de espera, decisión de
reserva y aprobación del tiempo de aprendizaje. La IA tiene tres entradas —
borrador de esquema y de preguntas en el editor, tutor en el reproductor — y
solo propone; la adopción y la evaluación son manuales. Puntos e insignias
aparecen en «Mis formaciones»; la clasificación solo muestra a quien lo
consintió.

**Acceso de invitado con medios:** los externos sin cuenta ven todos los bloques de contenido como en el reproductor: imágenes, archivos, audio y vídeos se cargan a través de su acceso y se omiten los enlaces a páginas internas. Los vídeos con parte obligatoria siguen sin poder completarse allí.
