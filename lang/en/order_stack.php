<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : order_stack.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// “To assign” stack (Feature 212, MVP-2052/2053).

return [
    'title' => 'To assign',
    'subtitle' => 'Open orders without a responsible person — sorted by deadline, readiness and receipt of the last document',
    'take' => 'Take next',
    'untitled' => 'Order without title',

    'kpi' => [
        'total' => 'To assign',
        'ready' => 'Ready to start',
    ],

    'filter' => [
        'all_teams' => 'All teams',
        'all_types' => 'All entry types',
        'team' => 'Team',
        'entry_type' => 'Entry type',
    ],

    'columns' => [
        'order' => 'Order',
        'deadline' => 'Deadline',
        'readiness' => 'Ready to start',
        'created' => 'Created',
    ],

    'readiness_none' => 'No documents',
    'empty_title' => 'Nothing to assign',
    'empty_message' => 'All open orders you may take have a responsible person.',

    'flash' => [
        'empty' => 'The stack currently holds no order you may take.',
        'taken' => 'You are now responsible for “:title”.',
        'given_back' => 'The order is back in the stack.',
        'give_back_failed' => 'This order cannot go back to the stack.',
    ],

    'give_back' => [
        'action' => 'Back to the stack',
        'title' => 'Back to the stack',
        'reason' => 'Reason',
        'reason_hint' => 'The reason is shown in the order history.',
        'submit' => 'Give back',
    ],

    'settings' => [
        'title' => '“To assign” stack',
        'enabled' => 'Enable stack',
        'enabled_hint' => 'Open orders without a responsible person go to the stack; with “Take next” a person takes over the next one. When disabled, distribution stays as it is.',
        'teams' => 'Teams per entry type',
        'teams_hint' => 'Without a team, anyone with the permission may take; with teams, only their members.',
        'no_teams' => 'No teams yet — anyone with the permission may take.',
        'saved' => 'Stack settings saved.',
        'open' => 'Stack settings',
    ],

    'work_queue' => [
        'label' => 'To assign',
        'title' => '{1} :count order to assign|[2,*] :count orders to assign',
        'detail' => '{0} none ready to start|{1} :count ready to start|[2,*] :count ready to start',
    ],

    'widget' => [
        'title' => 'To assign',
        'description' => 'Open orders without a responsible person in the stack, and how many are ready to start.',
        'open' => 'Go to stack',
    ],
];
