---
title: "Planificar rutas"
topic: tours.manage
version: 3
keywords:
    - planificación de rutas
    - propuesta de ruta
    - optimizar ruta
    - itinerario
    - paradas
    - orden de visitas
    - despacho
    - vista de mapa
    - ruta de reparto
    - planificación de intervenciones
    - visitas a clientes
    - viajes al libro de registro
audience: []
modules:
    - module.planung
related:
    - contacts.manage
    - planning.shifts
    - travel-expenses.manage
---

Las rutas agrupan paradas e intervenciones en un orden planificado; la
vista de mapa ayuda a revisar y optimizar el recorrido.

**Coordenadas:** las intervenciones necesitan coordenadas para poder
planificarse. Se obtienen de la dirección de la intervención al salir de
los campos de dirección; sin dirección propia se aplica la dirección del
cliente. Las paradas sin coordenadas permanecen en la ruta, al final, y se
marcan como tales. Si el servicio de direcciones no está disponible, puede
guardar igualmente; workDiary lo intenta después de nuevo en segundo plano.

**Propuesta en lugar de automatismo:** «Calcular propuesta» determina un
orden con horas de llegada y salida por parada. Tiene en cuenta el tiempo
de conducción, las franjas horarias de las intervenciones, la ventana de
trabajo del turno o la disponibilidad, las pausas obligatorias y las
cualificaciones. La propuesta muestra la comparación con el estado actual,
esperas, pausas e intervenciones no planificables con su motivo. Solo
«Adoptar» escribe orden y horarios en la ruta; «Rechazar» exige un motivo.
Cada propuesta queda trazable en el historial de la ruta.

**Hora y punto de inicio:** la hora de inicio de la ruta y el punto de
inicio (domicilio, centro o una dirección) determinan las horas de llegada.

**Viajes al libro de registro:** desde una ruta iniciada, sus tramos pueden
adoptarse como viajes. Los kilómetros por carretera provienen de la ruta
calculada; sin ruta se aplica la línea recta y el viaje se marca como tal.
Para un vehículo en modo libro de registro se solicita la lectura del
cuentakilómetros y las lecturas de los viajes se suceden sin huecos. La
adopción solo es posible una vez por ruta.

**En ruta:** la vista de conductor de la ruta muestra la siguiente parada con
navegación, «Iniciar ruta», en cada parada «Llegado», «Hecho» o «No
encontrado» y «Finalizar ruta»; las horas pasan a ser el real de las paradas.
«Replanificar el resto» en una ruta en curso conserva las paradas terminadas y
solo replanifica las abiertas a partir de la última terminada.

**Plan y real:** el informe «Rutas previsto/real» compara la llegada y la
permanencia planificadas y reales por parada, con desviaciones por conductor y
tipo de pedido; de ahí salen valores de experiencia para la duración del
servicio en propuestas futuras.

Coordine los cambios en rutas en curso con las personas implicadas.
