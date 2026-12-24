<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : work_questions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Fragen an eine Person am Vorgang (Feature 179, MVP-2057).
return [
    'title' => 'Pregunta a una persona',
    'subject_untitled' => 'Asunto sin título',
    'item_title' => 'Pregunta de :name: :question',
    'panel' => [
        'title' => 'Preguntas',
        'ask' => 'Hacer una pregunta',
        'empty' => 'No hay preguntas sobre este asunto que usted pueda ver.',
        'meta' => ':asker a :addressee · :date',
        'more' => 'Más respuestas',
    ],
    'dialog' => [
        'ask_title' => 'Hacer una pregunta a una persona',
        'ask_submit' => 'Preguntar',
        'ask_hint' => 'Solo usted, la persona preguntada y su sustituto ven la pregunta. La notificación solo muestra su nombre.',
        'ask_legend' => 'Pregunta',
        'choose_person' => 'Elija una persona',
        'question_hint' => 'Breve y que se pueda responder con sí, no o una nota.',
        'forward_title' => 'Transferir la pregunta',
        'forward_submit' => 'Transferir',
        'forward_legend' => '¿A quién?',
        'forward_hint' => 'La persona debe poder abrir el asunto.',
    ],
    'field' => [
        'addressee' => 'Persona preguntada',
        'question' => 'Pregunta',
        'subject' => 'Asunto',
        'asked_at' => 'Formulada el',
        'asker' => 'Preguntada por',
        'snoozed_until' => 'Aplazada hasta',
        'note' => 'Nota',
        'forward_to' => 'Nueva persona',
    ],
    'show' => [
        'subtitle' => 'De :asker a :addressee',
        'answer_title' => 'Responder',
        'history' => 'Historial',
    ],
    'action' => [
        'forward' => 'Transferir',
        'withdraw' => 'Retirar',
        'withdraw_confirm' => '¿Retirar la pregunta? Desaparece de la cola de trabajo de la persona preguntada.',
        'snooze' => 'Más tarde',
        'answer_note' => 'Responder con una nota',
    ],
    'flash' => [
        'asked' => 'La pregunta está con :name.',
        'answered' => 'Respuesta guardada.',
        'forwarded' => 'La pregunta está ahora con :name.',
        'snoozed' => 'La pregunta queda aplazada hasta mañana.',
        'withdrawn' => 'Pregunta retirada.',
    ],
    'error' => [
        'note_required' => 'Escriba una nota, por favor.',
        'not_open' => 'La pregunta ya no está abierta.',
        'subject_missing' => 'El asunto de esta pregunta ya no existe.',
        'same_person' => 'La pregunta ya está con esta persona.',
        'self' => 'No puede preguntarse a sí mismo.',
        'not_member' => 'Esta persona no pertenece (ya) a la organización.',
        'cannot_see' => ':name no puede abrir este asunto.',
    ],
    // Phase 209: offene Fragen beim Austritt (MVP-2106).
    'offboarding' => [
        'label' => '{1} Una pregunta abierta dirigida a la persona|[2,*] :count preguntas abiertas dirigidas a la persona',
    ],
    'since' => [
        'asked' => ':asker pregunta a :addressee',
        'answered' => ':name responde: :answer',
    ],
    'notification' => [
        'asked_title' => 'Pregunta de :name',
        'asked_message' => 'Tiene una nueva pregunta sobre un asunto.',
        'answered_title' => 'Respuesta de :name',
        'answered_message' => 'Su pregunta sobre un asunto ha sido respondida.',
    ],
];
