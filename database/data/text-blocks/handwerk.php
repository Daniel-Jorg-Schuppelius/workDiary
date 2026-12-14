<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : handwerk.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

// Textbausteine für Arbeiten am Einsatzort (Feature 186, MVP-2013).
return [
    [
        'code' => 'bedingungen_einsatzort',
        'name' => 'Bedingungen: Arbeiten vor Ort',
        'name_i18n' => ['en' => 'Terms: work on site', 'fr' => 'Conditions : travaux sur site', 'es' => 'Condiciones: trabajos en el lugar', 'it' => 'Condizioni: lavori sul posto'],
        'slot' => 'terms',
        'documents' => ['quote', 'order_confirmation'],
        'texts' => [
            'de' => 'Strom und Wasser stellen Sie uns am Einsatzort kostenfrei bereit. Arbeiten, die nicht im Angebot stehen, führen wir nur nach Absprache aus und berechnen sie nach Aufwand.',
            'en' => 'You provide electricity and water at the site free of charge. We carry out work not included in the quote only by agreement and charge it on a time and material basis.',
            'fr' => 'Vous mettez gratuitement à notre disposition l’électricité et l’eau sur le site. Les travaux non prévus au devis ne sont réalisés qu’après accord et facturés selon les dépenses réelles.',
            'es' => 'Usted pone a nuestra disposición gratuitamente electricidad y agua en el lugar. Los trabajos no incluidos en la oferta se realizan solo previo acuerdo y se facturan según el gasto real.',
            'it' => 'Lei mette a disposizione gratuitamente elettricità e acqua sul posto. I lavori non previsti nell’offerta vengono eseguiti solo previo accordo e fatturati a consumo.',
        ],
    ],
    [
        'code' => 'position_nach_aufwand',
        'name' => 'Position: nach Aufwand',
        'name_i18n' => ['en' => 'Line: time and material', 'fr' => 'Ligne : selon dépenses', 'es' => 'Línea: según gasto', 'it' => 'Riga: a consumo'],
        'slot' => 'line',
        'documents' => ['quote', 'invoice'],
        'texts' => [
            'de' => 'Zusätzliche Arbeiten nach Aufwand: Abrechnung nach geleisteten Stunden und verbrauchtem Material',
            'en' => 'Additional work on a time and material basis: charged by hours worked and material used',
            'fr' => 'Travaux supplémentaires selon dépenses : facturation des heures effectuées et du matériel utilisé',
            'es' => 'Trabajos adicionales según gasto: facturación por horas realizadas y material utilizado',
            'it' => 'Lavori aggiuntivi a consumo: fatturazione in base alle ore prestate e al materiale utilizzato',
        ],
    ],
];
