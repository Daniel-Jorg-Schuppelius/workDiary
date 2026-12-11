---
title: "Sistema heredado (Legacy)"
topic: legacy.overview
version: 12
keywords:
    - vista clásica
    - sistema antiguo
    - datos antiguos
    - migración de datos
    - servicio de guardia
    - servicio de urgencias
    - acceso call center
    - archivo histórico
    - entradas antiguas
    - usuarios del sistema antiguo
    - modo heredado
    - empleados del sistema antiguo
    - portal de soporte
    - clientes del portal
    - pedidos de clientes del sistema antiguo
    - aviso por correo
related:
    - auth.login
    - admin.tenants
---

El área Legacy es un puente hacia el sistema antiguo: mantiene
disponibles sus datos y funciones hasta que estén completamente
migrados a WorkDiary. El acceso solo es posible para usuarios con un
identificador del sistema antiguo asignado y para administradores.
Incluye el **diario** (vista semanal, crear/editar/eliminar entradas),
**servicio de urgencia y guardias**, el **archivo** de solo lectura, la
**gestión de usuarios** del sistema antiguo y un acceso propio de
**call center** con plan de urgencias, además del **portal de soporte**
con los pedidos y accesos de los clientes. Las funciones de lectura están
siempre disponibles; las acciones de escritura y el cambio de contraseña
solo si el acceso de escritura al sistema antiguo está activado. Los
administradores disponen además de un panel de migración para trasladar
los datos.

## Central y Empleados

En el **Modo heredado** – que se activa en el menú de usuario (clic en su nombre
en la cabecera) si usted tiene acceso a ambas áreas – la navegación principal
muestra **Vista semanal**, **Lista de trabajo** y **Central**.

**Central** es el panorama de situación del sistema antiguo:

- Mosaicos **Problemas**, **Abierto**, **Confirmado** y **Hecho (7d)**, además
  de **Vencido**, **Vence hoy** y **Próximos 7 d**; un clic abre la lista de
  trabajo con el filtro correspondiente.
- El **Plan semanal** con **Servicio de urgencia** y **Disponibilidad**, a
  partir de ayer; se navega con **Semana anterior**, **Próxima semana** y
  **Semana actual**.
- **Fin de semana y festivos**, **Nuevas entradas (14 días)**, **Principales
  responsables (abiertos)**, **Próximos días festivos (30 días)** y **Avisos
  abiertos**.

Los planes de servicio los ve todo el mundo. Los datos del diario de todas las
personas los ven los administradores del sistema antiguo, la operación de la
plataforma y el rol **Contabilidad**; los demás solo ven los suyos. El acceso
del call center lleva a la misma página.

**Nueva entrada** está disponible para toda persona cuya cuenta de usuario esté
vinculada a una cuenta del sistema antiguo; solo los administradores del
sistema antiguo crean entradas para otras personas. El archivo, el servicio de
urgencia y las guardias los gestionan los administradores del sistema antiguo y
la operación de la plataforma.

En el modo heredado, **Empleados** se abre con el icono del mismo nombre en la
cabecera; la página lista los usuarios del sistema antiguo con **Nombre** y
**Correo electrónico**:

- **Nuevo empleado** crea una persona con **Nombre**, **Correo electrónico** y
  **Contraseña**; al editar, la contraseña no cambia si el campo queda vacío.
- Las tres primeras cuentas del sistema antiguo (administradores) no aparecen y
  aquí no se pueden modificar.
- **Eliminar** solo es posible mientras no existan entradas de diario, de
  servicio de urgencia o de disponibilidad de la persona.
- Crear, modificar y eliminar requieren acceso de escritura al sistema antiguo.

**Permiso:** la página **Empleados** está abierta a los administradores del
sistema antiguo y a la operación de la plataforma; el rol de administrador de la
organización por sí solo no basta.

## Portal de soporte

**Portal de soporte** en la navegación principal del modo heredado muestra los
pedidos que los clientes hicieron en el portal de clientes del sistema
antiguo:

- Se filtra por **Año** (está preseleccionado el año más reciente con
  pedidos), **Cliente** y texto de búsqueda; los mosaicos **Nuevo**,
  **Revisado**, **Cita fijada**, **Cita vencida**, **Terminado** y **Archivado**
  filtran la lista.
- **Editar** mantiene cliente, teléfono, emplazamiento, descripción, **Cita**,
  **Técnico**, **Mensaje para el cliente**, **Nota interna**, **Duración** y
  **Estado**. Una cita nueva cambia el estado a **Cita fijada**, salvo que se
  elija terminado o archivado. El cliente ve el mensaje, no la nota.
- **Crear pedido** registra un pedido para un cliente, por ejemplo tras una
  llamada.
- **Aviso por correo** activa la notificación de nuevos pedidos de clientes y
  fija el destinatario.
- **Archivo** lista los pedidos archivados; **Archivar** mueve allí los pedidos
  con estado **Archivado** anteriores a un día de corte. Después los clientes
  ya no los ven.

**Clientes del portal** (también un icono de la cabecera) administra los accesos
de los clientes con **Empresa**, **Nombre de usuario** y **Contraseña** (de 4 a
10 caracteres). Los clientes con pedidos en curso no se pueden eliminar.

La dirección de inicio de sesión para sus clientes aparece arriba en la página
**Clientes del portal**; **Copiar** la lleva al portapapeles.

Los clientes inician sesión en la página de acceso propia del portal de
clientes, ven solo sus propios pedidos con cita y respuestas, hacen pedidos
nuevos y cambian su contraseña. Si el acceso de escritura al sistema antiguo
está desactivado, el portal es de solo lectura.

**Permiso:** el portal de soporte y los clientes del portal están abiertos a los
administradores del sistema antiguo y a la operación de la plataforma.

## Vista clásica

Quien esté acostumbrado a las pantallas de los portales antiguos cambia a su
estructura con **Clásica** junto al menú de usuario – para el diario, el centro
de llamadas y el portal de soporte a la vez; **Nueva** vuelve atrás. El menú
antiguo aparece entonces en la cabecera de la aplicación en lugar de la
navegación nueva; debajo siguen los términos antiguos y la superficie amarilla,
renovados con la tipografía actual, iconos y puntos de color para el estado:

- **Diario** muestra la semana como antes: la oficina ve para cada día a todos
  los empleados con las horas de 7 a 21, y un clic en un nombre crea una
  entrada; los empleados ven su propia semana. La guardia y el servicio de
  urgencia colorean las columnas, el color junto a la orden indica el estado.
- **Resumen** pregunta primero por el periodo (desde hoy o hasta hoy) y el estado
  y luego muestra la lista.
- La fecha y la hora de una entrada se eligen en el calendario del navegador.
  Los empleados **responden** (lo que comunica un problema) o marcan **leído** y
  **hecho**.
- **Empleados**, **Guardia**, **Servicio de urgencia**, **Archivo**, **Eliminar**
  y **Contraseña** siguen las pantallas antiguas; **Eliminar** mueve al archivo
  las entradas antiguas o todas las entradas de un empleado.
- El **centro de llamadas** muestra el plan del servicio de urgencia desde ayer
  hasta dentro de cinco días, con hoy en amarillo.
- El **portal de soporte** muestra el estado como punto de color con texto; la
  cita consta de fecha y hora.

La superficie amarilla ocupa toda la pantalla. Las tablas largas se desplazan
dentro de su recuadro: las listas mantienen su fila de encabezado y la cuadrícula
semanal la columna con fecha y hora.
La contraseña y el cierre de sesión están en el menú de usuario.

Sin cuenta en la aplicación (portal de clientes, centro de llamadas) el
interruptor está arriba a la derecha. Los datos y permisos son los mismos. La
elección vale para el navegador; la operación fija el valor predeterminado. Las
vacaciones y la lista del archivo solo existen en la vista nueva.
