<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : calendar.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'view' => [
        'day' => 'Día',
    ],
    'empty' => 'No hay citas en este período.',
    'tabs_truncated' => 'El período tiene :total secciones. Se muestran :shown en torno a la seleccionada; para las demás, acote el período en el encabezado.',
    'privacy' => [
        'title' => 'Calendario',
        'family' => [
            'events' => 'Citas propias (usted es responsable)',
            'participations' => 'Participaciones en citas',
            'invitations' => 'Respuestas a invitaciones por correo electrónico',
            'shares_granted' => 'Calendarios compartidos por usted',
            'shares_received' => 'Calendarios compartidos con usted',
            // Phase 208
            'availability' => 'Su disponibilidad',
            'reminders' => 'Sus recordatorios de citas',
            'appointments_assigned' => 'Solicitudes de cita asignadas a usted',
            'appointment_requests' => 'Sus solicitudes de cita',
        ],
        'column' => [
            'started_at' => 'Inicio',
            'ended_at' => 'Fin',
            'title' => 'Título',
            'type' => 'Tipo',
            'visibility' => 'Visibilidad',
            'status' => 'Estado',
            'cancelled_at' => 'Cancelado el',
            'role' => 'Rol',
            'responded_at' => 'Respondido el',
            'attended_at' => 'Asistencia el',
            'note' => 'Nota',
            'organizer' => 'Invitación de',
            'response' => 'Respuesta',
            'event' => 'Cita',
            'location' => 'Lugar',
            'mailbox' => 'Buzón',
            'person' => 'Persona',
            'level' => 'Nivel',
            'valid_until' => 'Limitado hasta',
            'created_at' => 'Creado',
            // Phase 208
            'description' => 'Descripción',
            'topic' => 'Tema',
            'external_contact_note' => 'Contacto externo',
            'cancel_reason' => 'Motivo de la cancelación',
            'weekday' => 'Día de la semana',
            'date' => 'Fecha',
            'start_time' => 'Desde',
            'end_time' => 'Hasta',
            'priority' => 'Prioridad',
            'valid_from' => 'Válido desde',
            'remind_at' => 'Recordatorio el',
            'channel' => 'Canal',
            'sent_at' => 'Enviado el',
            'service' => 'Servicio',
            'invitee' => 'Solicitado por',
            'email' => 'Dirección de correo electrónico',
            'requested_at' => 'Solicitado el',
            'answers' => 'Sus datos',
            'tracking' => 'Origen de la reserva',
            'proposed_start_at' => 'Inicio propuesto',
            'proposal_note' => 'Nota sobre la propuesta',
            'decided_at' => 'Decidido el',
            'decline_reason' => 'Motivo del rechazo',
        ],
    ],
];
