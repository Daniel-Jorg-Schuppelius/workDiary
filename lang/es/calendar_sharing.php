<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : calendar_sharing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'level' => [
        'availability' => 'Solo disponibilidad',
        'read' => 'Leer detalles',
        'edit' => 'Editar',
    ],
    'level_hint' => [
        'availability' => 'Solo ve cuándo está usted ocupado — sin título, lugar ni participantes.',
        'read' => 'Ve sus citas con título, lugar y participantes. Las citas privadas siguen como «ocupado».',
        'edit' => 'Además puede crear y modificar citas en su calendario. Las citas privadas siguen como «ocupado».',
    ],
    'busy' => 'Ocupado',
    'busy_of' => 'Ocupado · :name',
    'conflict' => 'Mientras tanto, otra persona ha modificado la cita. Cierre el cuadro de diálogo y vuelva a abrir la cita para ver el estado actual.',
    'page' => [
        'subtitle' => 'Sus citas, los calendarios compartidos, las guardias, el servicio de emergencia y los plazos de un vistazo.',
    ],
    'layer' => [
        'label' => 'Calendarios',
        'own' => 'Mis citas',
        'duty' => 'Servicios',
        'modules' => 'Plazos',
    ],
    'legend' => [
        'own' => 'Mis citas',
        'shared' => 'Calendarios compartidos',
    ],
    'action' => [
        'new_appointment' => 'Cita',
        'shares' => 'Compartir calendario',
        'edit' => 'Editar',
        'cancel' => 'Cancelar cita',
        'delete' => 'Eliminar',
    ],
    'flash' => [
        'created' => 'Cita creada.',
        'updated' => 'Cita guardada.',
        'cancelled' => 'Cita cancelada.',
        'deleted' => 'Cita eliminada.',
        'shared' => 'Calendario compartido con :name.',
        'share_updated' => 'Uso compartido para :name modificado.',
        'revoked' => 'Uso compartido para :name retirado.',
    ],
    'error' => [
        'owner' => 'No puede añadir citas a este calendario.',
        'grantee' => 'Esta persona no puede recibir el calendario.',
        'room' => 'Esta sala no existe o no se puede reservar.',
        'room_private' => 'Una cita privada no reserva sala: la ocupación de salas no muestra las citas privadas. Quite «Privada» o deje la sala vacía.',
        'room_series' => 'Solo una cita individual puede reservar una sala. Para una serie con sala, cree un evento.',
    ],
    'field' => [
        'title' => 'Título',
        'description' => 'Descripción',
        'period' => 'Periodo',
        'started_at' => 'Inicio',
        'ended_at' => 'Fin',
        'is_all_day' => 'Todo el día',
        'is_all_day_hint' => 'Abarca los días completos desde el inicio hasta el fin en la zona horaria de la cita.',
        'is_private' => 'Privada',
        'is_private_hint' => 'Los demás solo ven «ocupado» — incluidos los administradores y las personas con uso compartido. Las citas privadas no se envían a ningún calendario conectado.',
        'timezone' => 'Zona horaria',
        'category_id' => 'Categoría',
        'recurrence_rule' => 'Repetición (iCal RRULE)',
        'recurrence_rule_hint' => 'Opcional, p. ej. FREQ=WEEKLY;BYDAY=MO para cada lunes.',
        'series_until' => 'Serie hasta',
        'owner' => 'Calendario',
        'owner_self' => 'Mi calendario',
        'room_id' => 'Sala',
        'room_id_hint' => 'Opcional. Reserva la sala durante la cita; si ya está ocupada, no se guarda nada.',
        'rooms_fixed' => 'Las salas de esta cita se gestionan en el evento.',
        'cancel_reason' => 'Motivo de la cancelación',
        'grantee' => 'Persona',
        'level' => 'Uso compartido',
    ],
    'dialog' => [
        'eyebrow' => 'Calendario',
        'title_create' => 'Nueva cita',
        'title_edit' => 'Editar cita',
        'create' => 'Crear',
        'save' => 'Guardar',
        'group_appointment' => 'Cita',
        'group_series' => 'Serie',
        'occurrence_hint' => 'Esta cita forma parte de una serie. Los cambios solo se aplican a esta cita.',
        'series_hint' => 'Esta es la primera cita de una serie. Si cambia la hora o la regla, todas las citas futuras se crean de nuevo; las citas futuras modificadas individualmente se descartan.',
    ],
    'badge' => [
        'private' => 'Privada',
    ],
    'show' => [
        'status' => 'Estado',
        'cancelled' => 'Cancelada',
        'series' => 'Serie',
        'occurrence' => 'Cita de una serie',
        'series_master' => 'Primera cita de la serie',
        'owner' => 'Calendario de',
        'rooms' => 'Salas',
        'participants' => 'Participantes',
    ],
    'confirm' => [
        'cancel' => '¿Cancelar la cita?',
        'cancel_series' => '¿Cancelar la serie? También se cancelarán todas las citas futuras de la serie.',
        'delete' => '¿Eliminar la cita?',
        'delete_series' => '¿Eliminar la serie? También se eliminarán todas las citas futuras de la serie; las pasadas quedan como citas individuales.',
    ],
    'shares' => [
        'title' => 'Calendarios compartidos',
        'subtitle' => 'Quién puede ver o editar su calendario.',
        'back' => 'Volver al calendario',
        'hint' => 'Nadie salvo usted y los participantes ve las citas privadas, ni siquiera con uso compartido. Retirar un uso compartido surte efecto de inmediato.',
        'direction' => [
            'granted' => 'Compartido por mí',
            'received' => 'Compartido conmigo',
        ],
        'empty' => 'Sin calendarios compartidos. No ha compartido su calendario con nadie y nadie le ha compartido un calendario.',
        'column' => [
            'person' => 'Persona',
            'direction' => 'Dirección',
            'level' => 'Uso compartido',
            'actions' => 'Acciones',
        ],
        'badge' => [
            'deactivated' => 'Desactivado',
            'until' => 'hasta el :date',
            'expired' => 'vencida',
        ],
        'action' => [
            'add' => 'Compartir',
            'edit' => 'Modificar el uso compartido para :name',
            'revoke' => 'Retirar el uso compartido para :name',
            'revoke_short' => 'Retirar',
            'open' => 'Abrir el calendario de :name',
        ],
        'confirm' => [
            'revoke' => '¿Retirar el uso compartido para :name? Sus citas desaparecen de inmediato de la vista de calendario de esta persona.',
        ],
        'dialog' => [
            'title_add' => 'Compartir calendario',
            'title_edit' => 'Modificar uso compartido',
            'add' => 'Compartir',
            'save' => 'Guardar',
            'no_candidates' => 'No hay ninguna otra persona con la que pueda compartir su calendario.',
        ],
    ],
];
