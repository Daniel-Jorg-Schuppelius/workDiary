<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : order_routines.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Routines: recurring orders without a project (Feature 210, MVP-2048).

return [
    'title' => 'Routines',
    'subtitle' => 'Recurring orders without a project — for a fixed customer or for each customer of a selection',
    'new' => 'New routine',
    'edit' => 'Edit routine',
    'save' => 'Save routine',
    'empty' => 'No routines yet.',
    'empty_hint' => 'A routine creates orders in every cycle: for a fixed customer, or exactly one for each customer of a selection.',

    'columns' => [
        'name' => 'Routine',
        'customers' => 'Customers',
        'rhythm' => 'Cycle',
        'next' => 'Next date',
        'assignee' => 'Responsible',
        'procedure' => 'Procedure',
        'status' => 'Status',
    ],

    'status' => [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'suggestion' => 'Suggestion from the industry profile',
    ],

    'fixed_customer' => 'Fixed customer: :name',
    'no_customer' => 'No customer',
    'assignee_responsibility' => 'Customer responsibility, otherwise :name',
    'assignee_responsibility_stack' => 'Customer responsibility, otherwise stack',
    'assignee_stack' => '“To assign” stack',

    'actions' => [
        'preview' => 'Who is affected?',
        'run' => 'Generate now',
        'delete' => 'Delete routine',
        'delete_confirm' => 'Delete routine? Orders already created are kept.',
        'settings' => 'Stack settings',
    ],

    'flash' => [
        'created' => 'Routine created.',
        'updated' => 'Routine saved.',
        'deleted' => 'Routine deleted.',
        'run' => '{0} No new orders.|{1} :count order created.|[2,*] :count orders created.',
    ],

    'form' => [
        'description' => 'Description',
        'defaults' => 'Order',
        'title_hint' => 'Placeholders: {date}, {iso_date}, {year}, {month}, {week}, {customer}',
        'title_placeholder' => 'VAT return {month}/{year} – {customer}',
        'assignee' => 'Responsible where no customer responsibility exists',
        'assignee_hint' => 'With a customer selection, the customer responsibility is in charge. If neither exists, the order goes to the “To assign” stack.',
        'procedure' => 'Procedure from template',
        'procedure_hint' => 'Starts a procedure run on the order when it is created.',
    ],

    'selection' => [
        'legend' => 'Customers',
        'kind' => 'Customer selection',
        'kind_none' => 'No selection (fixed customer or no customer)',
        'kind_hint' => 'With a customer selection, exactly one order is created per customer and period. Archived customers never count.',
        'customer' => 'Fixed customer (without selection)',
        'filter' => 'Saved customer filter',
        'filter_all' => 'All active customers',
        'filter_hint' => 'The filter is copied when saving; later changes to your filter have no effect.',
        'trait' => 'Characteristic',
        'trait_none' => 'No rule set with selectable characteristics is enabled.',
        'service' => 'Service',
        'service_none' => 'No services in the service plan yet.',
        'yes' => 'yes',
        'invalid' => 'This selection is not available.',
        'none' => 'No customer selection',
        'describe' => [
            'filter' => 'Customer filter “:name”',
            'trait' => 'Characteristic: :label',
            'service' => 'Service: :label',
        ],
    ],

    'preview' => [
        'title' => 'Who is affected?',
        'next' => 'Date :date, period :period',
        'none' => 'No date within the next :days days.',
        'empty' => 'The selection currently matches no customer.',
        'single' => 'Without a customer selection, one order is created per date.',
        'customer' => 'Customer',
        'assignee' => 'Responsible',
        'state' => 'State',
        'exists' => 'Order exists',
        'new' => 'Will be created',
        'count' => '{1} :count customer affected|[2,*] :count customers affected',
        'inactive' => 'The routine is inactive; orders are only created once it is activated.',
    ],

    'calendar' => [
        'title' => 'Routine: :name',
    ],
];
