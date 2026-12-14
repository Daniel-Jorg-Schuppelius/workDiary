<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : transport.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

// Textbausteine für Fahrten und Transporte (Feature 186, MVP-2013).
return [
    [
        'code' => 'bedingungen_wartezeit',
        'name' => 'Bedingungen: Wartezeit',
        'name_i18n' => ['en' => 'Terms: waiting time', 'fr' => 'Conditions : temps d’attente', 'es' => 'Condiciones: tiempo de espera', 'it' => 'Condizioni: tempi di attesa'],
        'slot' => 'terms',
        'documents' => ['quote', 'order_confirmation'],
        'texts' => [
            'de' => 'Wartezeiten und Umwege auf Ihren Wunsch berechnen wir nach Aufwand.',
            'en' => 'Waiting times and detours at your request are charged on a time basis.',
            'fr' => 'Les temps d’attente et les détours à votre demande sont facturés au temps passé.',
            'es' => 'Los tiempos de espera y los desvíos a petición suya se facturan según el tiempo empleado.',
            'it' => 'I tempi di attesa e le deviazioni su Sua richiesta vengono fatturati a tempo.',
        ],
    ],
    [
        'code' => 'position_wartezeit',
        'name' => 'Position: Wartezeit',
        'name_i18n' => ['en' => 'Line: waiting time', 'fr' => 'Ligne : temps d’attente', 'es' => 'Línea: tiempo de espera', 'it' => 'Riga: tempo di attesa'],
        'slot' => 'line',
        'documents' => ['quote', 'invoice'],
        'texts' => [
            'de' => 'Wartezeit am Einsatzort',
            'en' => 'Waiting time on site',
            'fr' => 'Temps d’attente sur place',
            'es' => 'Tiempo de espera en el lugar',
            'it' => 'Tempo di attesa sul posto',
        ],
    ],
];
