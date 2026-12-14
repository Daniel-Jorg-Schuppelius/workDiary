<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : veranstaltung.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

// Textbausteine für Veranstaltungen (Feature 186, MVP-2013).
return [
    [
        'code' => 'bedingungen_personenzahl',
        'name' => 'Bedingungen: Personenzahl',
        'name_i18n' => ['en' => 'Terms: number of guests', 'fr' => 'Conditions : nombre de personnes', 'es' => 'Condiciones: número de personas', 'it' => 'Condizioni: numero di persone'],
        'slot' => 'terms',
        'documents' => ['quote', 'order_confirmation'],
        'texts' => [
            'de' => 'Bitte nennen Sie uns die endgültige Personenzahl spätestens fünf Werktage vor der Veranstaltung. Sie ist Grundlage der Rechnung.',
            'en' => 'Please tell us the final number of guests at least five working days before the event. It is the basis for the invoice.',
            'fr' => 'Veuillez nous indiquer le nombre définitif de personnes au plus tard cinq jours ouvrables avant l’événement. Il sert de base à la facture.',
            'es' => 'Indíquenos el número definitivo de personas a más tardar cinco días laborables antes del evento. Es la base de la factura.',
            'it' => 'La preghiamo di comunicarci il numero definitivo di persone al più tardi cinque giorni lavorativi prima dell’evento. È la base della fattura.',
        ],
    ],
    [
        'code' => 'position_auf_abbau',
        'name' => 'Position: Auf- und Abbau',
        'name_i18n' => ['en' => 'Line: set-up and dismantling', 'fr' => 'Ligne : montage et démontage', 'es' => 'Línea: montaje y desmontaje', 'it' => 'Riga: montaggio e smontaggio'],
        'slot' => 'line',
        'documents' => ['quote', 'invoice'],
        'texts' => [
            'de' => 'Auf- und Abbau am Veranstaltungsort',
            'en' => 'Set-up and dismantling at the venue',
            'fr' => 'Montage et démontage sur le lieu de l’événement',
            'es' => 'Montaje y desmontaje en el lugar del evento',
            'it' => 'Montaggio e smontaggio sul luogo dell’evento',
        ],
    ],
];
