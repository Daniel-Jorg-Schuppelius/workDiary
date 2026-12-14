<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : dienstleistung.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

// Textbausteine für laufende und projektbezogene Dienstleistungen (Feature 186, MVP-2013).
return [
    [
        'code' => 'bedingungen_leistungsumfang',
        'name' => 'Bedingungen: Leistungsumfang',
        'name_i18n' => ['en' => 'Terms: scope of services', 'fr' => 'Conditions : étendue des prestations', 'es' => 'Condiciones: alcance del servicio', 'it' => 'Condizioni: ambito delle prestazioni'],
        'slot' => 'terms',
        'documents' => ['quote', 'order_confirmation'],
        'texts' => [
            'de' => 'Wir beginnen nach Ihrer schriftlichen Beauftragung. Leistungen außerhalb des vereinbarten Umfangs stimmen wir vorher mit Ihnen ab und berechnen sie nach Aufwand.',
            'en' => 'We start after receiving your written order. Services beyond the agreed scope are coordinated with you in advance and charged on a time basis.',
            'fr' => 'Nous commençons après réception de votre commande écrite. Les prestations hors du cadre convenu sont définies avec vous au préalable et facturées au temps passé.',
            'es' => 'Comenzamos tras su encargo por escrito. Los servicios fuera del alcance acordado se consultan previamente con usted y se facturan según el tiempo empleado.',
            'it' => 'Iniziamo dopo il Suo incarico scritto. Le prestazioni oltre l’ambito concordato vengono preventivamente definite con Lei e fatturate a tempo.',
        ],
    ],
    [
        'code' => 'position_monatlich',
        'name' => 'Position: monatliche Leistung',
        'name_i18n' => ['en' => 'Line: monthly service', 'fr' => 'Ligne : prestation mensuelle', 'es' => 'Línea: servicio mensual', 'it' => 'Riga: prestazione mensile'],
        'slot' => 'line',
        'documents' => ['quote', 'invoice'],
        'texts' => [
            'de' => 'Monatliche Leistung laut Leistungsbeschreibung',
            'en' => 'Monthly service according to the service description',
            'fr' => 'Prestation mensuelle selon le descriptif',
            'es' => 'Servicio mensual según la descripción',
            'it' => 'Prestazione mensile come da descrizione',
        ],
    ],
];
