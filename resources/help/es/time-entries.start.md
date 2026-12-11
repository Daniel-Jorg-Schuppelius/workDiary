---
title: "Iniciar el registro de tiempos"
topic: time-entries.start
version: 4
keywords:
    - cronómetro
    - iniciar temporizador
    - detener temporizador
    - registrar horas
    - fichar
    - fichaje
    - reloj de fichar
    - control horario
    - nueva entrada de tiempo
    - registro de jornada
    - imputar horas
audience: []
schema: process
related:
    - time-entries.edit
    - time-entries.day-close
    - diary-entries.create
    - reports.customer-analysis
---

## Objetivo y contexto

El registro de tiempos documenta cuándo y en qué se trabajó — base de
cuentas de horas, nómina y facturación a clientes. El registro
sistemático es obligatorio para las empresas; WorkDiary lo cubre con
fichaje, registros y correcciones trazables.

## Requisitos

- El **inicio** (fecha + hora) — mientras corre el cronómetro, el fin
  queda abierto.
- Un **proyecto** o **cliente** para la asignación.
- Una **categoría de actividad**.
- Para cuentas de horas: un modelo de jornada guardado.

## Procedimiento recomendado

1. Empiece con **Nuevo …** → **Registro de tiempo** en la barra lateral o
   con el **cronómetro** (también como mosaico del panel).
2. Asigne el tiempo en curso a un cliente, proyecto u orden — la
   asignación se puede cambiar después.
3. Al parar se crea el registro; revíselo en la vista semanal y
   divídalo si hace falta.
4. Las **pausas** se apuntan aparte en el cierre del día, no en el
   registro de tiempo.

![Vista de hoy con línea de cronómetro, balance diario y fichaje](media/zeit/heute-erfassung.png)
*La vista de hoy: iniciar el cronómetro, balance previsto/real y el fichaje de un vistazo.*

**Sin conexión:** la barra de entrada de «Hoy» guarda también sin red las reservas con duración o desde/hasta y las transmite en el siguiente contacto, con las mismas reglas que en línea. Si para entonces el día está cerrado o falta el proyecto, la reserva no se descarta en silencio, sino que aparece como conflicto en «Cambios sin conexión». El temporizador no está disponible sin conexión.

## Ejemplo práctico

Un técnico arranca por la mañana el cronómetro en «Mantenimiento sala
de servidores · Müller GmbH», al mediodía va al siguiente cliente y
ficha allí de nuevo. Por la tarde cada hora está en la orden correcta
— el cierre del día solo añade la pausa.

## Errores habituales

- **«Estimar» el fin** en vez de dejar correr el cronómetro — las
  correcciones cuestan más que parar.
- **Apuntar pausas en el registro:** van al cierre del día; si no,
  cuenta de horas y facturación no cuadran.
- **Registrarlo todo en un cliente colectivo:** sin asignación real
  el tiempo no se puede facturar después.

## Efectos y próximos pasos

Cada registro alimenta cuentas de horas, análisis y los tiempos
abiertos de facturación. Después: revisar los registros en la vista
semanal, llevar el cierre del día y usar el circuito de corrección
previsto en vez de recrear entradas.
