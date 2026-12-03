<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : manufacturing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Fertigung',

    'capacity' => [
        'title' => 'Kapazität',
        'subtitle' => 'Arbeitsplätze und Last (inkl. Rüstzeit) im gewählten Zeitraum',
        'day' => 'Tag',
        'period_note' => 'Auslastung über den Header-Zeitraum :from – :to (Kapazität = Tageskapazität × Tage).',
        'add' => 'Arbeitsplatz anlegen',
        'empty' => 'Keine Arbeitsplätze angelegt.',
        'work_center' => 'Arbeitsplatz',
        'code' => 'Kürzel',
        'capacity' => 'Kapazität',
        'planned' => 'Geplant',
        'free' => 'Frei',
        'utilization' => 'Auslastung',
        'setup' => 'Rüstzeit',
        'assign' => 'Arbeitsplatz zuweisen',
        'minutes' => 'Minuten',
        'flash' => [
            'created' => 'Arbeitsplatz angelegt.',
            'assigned' => 'Arbeitsplatz zugewiesen.',
            'assign_failed' => 'Zuweisung nicht möglich.',
        ],
    ],

    'planning' => [
        'title' => 'Fertigungsplanung',
        'subtitle' => 'Mehrstufiger Materialbedarf (MRP) und Qualitätskennzahlen',
        'explode' => 'Bedarf auflösen',
        'requirements' => 'Materialbedarf',
        'no_bom' => 'Keine Stückliste hinterlegt.',
        'level' => 'Stufe',
        'source' => 'Bezug',
        'make' => 'Eigenfertigung',
        'buy' => 'Zukauf',
        'gross' => 'Brutto',
        'net' => 'Netto',
        'quality' => 'Qualitätskennzahlen',
        'yield' => 'Ausbeute',
        'scrap_rate' => 'Ausschussquote',
        'rework_rate' => 'Nacharbeitsquote',
        'spc' => 'SPC (Mess-Schritte)',
        'measurement' => 'Messung',
        'out_of_spec' => 'Außerhalb Toleranz',
    ],

    'procurement_mode' => [
        'in_house' => 'Eigenfertigung',
        'purchase' => 'Zukauf',
        'subcontract' => 'Fremdfertigung',
    ],

    'quantity_kind' => [
        'fixed' => 'Feste Menge',
        'per_unit' => 'Menge pro Stück',
        'ratio' => 'Anteil (Rezeptur)',
    ],
    'delivery_note' => [
        'title' => 'Lieferschein',
        'date' => 'Lieferdatum',
        'order' => 'Auftrag',
        'recipient' => 'Empfänger',
        'warehouse' => 'Lagerort',
        'no_customer' => 'Kein Kunde hinterlegt',
        'footer_note' => 'Reiner Übergabenachweis — keine Rechnung. Bitte Empfang bestätigen.',
        'col' => [
            'sku' => 'Artikel-Nr.',
            'name' => 'Bezeichnung',
            'qty' => 'Menge',
            'unit' => 'Einheit',
        ],
    ],
    'record' => [
        'title' => 'Fertigungsnachweis',
        'generated_at' => 'Erstellt am',
        'reported_at' => 'Zeitpunkt',
        'reported_by' => 'Gemeldet von',
        'no_reports' => 'Noch keine Rückmeldungen.',
        'procedure' => 'Prozedur / Arbeitsplan',
        'footer_note' => 'Fertigungsnachweis auf Basis der erfassten Teilrückmeldungen — kein Faktura-Beleg.',
    ],
    'parameter_type' => [
        'number' => 'Zahl',
        'measure' => 'Maß (mit Einheit)',
        'choice' => 'Auswahl',
        'text' => 'Text',
        'date' => 'Datum',
        'bool' => 'Ja/Nein',
    ],
    'parameter' => [
        'error' => [
            'required' => 'Pflichtparameter „:param" fehlt.',
            'invalid' => 'Parameter „:param" hat einen ungültigen Wert.',
        ],
    ],

    'status' => [
        'draft' => 'Entwurf',
        'released' => 'Freigegeben',
        'in_progress' => 'In Arbeit',
        'waiting' => 'Wartet',
        'blocked' => 'Blockiert',
        'completed' => 'Abgeschlossen',
        'cancelled' => 'Abgebrochen',
    ],

    'facturation_status' => [
        'pending' => 'Offen',
        'handed_over' => 'Übergeben',
        'invoiced' => 'Fakturiert',
        'failed' => 'Fehlgeschlagen',
        'not_required' => 'Nicht erforderlich',
    ],

    'bom_override' => [
        'disable' => 'Deaktivieren',
        'override_qty' => 'Menge überschreiben',
        'add' => 'Hinzufügen',
    ],

    'substitute_status' => [
        'requested' => 'Beantragt',
        'approved' => 'Genehmigt',
        'rejected' => 'Abgelehnt',
    ],

    'procurement_status' => [
        'open' => 'Offen',
        'ordered' => 'Bestellt',
        'closed' => 'Geschlossen',
    ],

    'order' => [
        'title' => 'Fertigungsaufträge',
        'subtitle' => 'Fertigungs-/Montageaufträge planen, freigeben und rückmelden.',
        'empty' => 'Noch keine Fertigungsaufträge.',
        'materials_empty' => 'Für diesen Auftrag ist kein Material geplant.',
        'action' => [
            'create' => 'Auftrag anlegen',
            'release' => 'Freigeben',
            'start' => 'Starten',
            'reserve' => 'Material reservieren',
            'report' => 'Rückmeldung',
            'deliver' => 'Ausliefern',
            'subcontract' => 'Fremdfertigung vergeben',
            'cancel' => 'Abbrechen',
            'complete' => 'Abschließen',
            'complete_confirm' => 'Auftrag abschließen? Danach ist er unveränderlich, nicht verbrauchte Reservierungen werden freigegeben.',
            'wait' => 'Auf Warten setzen',
            'block' => 'Sperren',
            'block_confirm' => 'Auftrag sperren? Er bleibt gesperrt, bis Sie ihn wieder aufnehmen.',
            'resume' => 'Wieder aufnehmen',
            'consume' => 'Verbrauch buchen',
            'procedure_run' => 'Prozedurlauf',
        ],
        'field' => [
            'target_qty' => 'Sollmenge',
            'good' => 'Gutmenge',
            'scrap' => 'Ausschuss',
            'rework' => 'Nacharbeit',
            'produced' => 'Produziert',
            'quantity' => 'Menge',
            'materials' => 'Material',
            'reports' => 'Rückmeldungen',
            'article' => 'Artikel',
            'deliveries' => 'Auslieferungen',
            'facturation_status' => 'Faktura-Status',
            'consumed' => 'Verbraucht',
            'actual_cost' => 'Ist-Kosten',
            'installed_serials' => 'Verbaut: :serials',
        ],
        'flash' => [
            'created' => 'Auftrag angelegt.',
            'released' => 'Auftrag freigegeben.',
            'started' => 'Auftrag gestartet.',
            'reserved' => 'Material reserviert.',
            'reported' => 'Rückmeldung erfasst.',
            'delivered' => 'Ausgeliefert.',
            'subcontracted' => 'An Lieferanten vergeben (Bestellung angelegt).',
            'subcontract_failed' => 'Fremdvergabe nicht möglich.',
            'cancelled' => 'Auftrag abgebrochen.',
            'completed' => 'Auftrag abgeschlossen.',
            'waiting' => 'Auftrag wartet.',
            'blocked' => 'Auftrag gesperrt.',
            'resumed' => 'Auftrag wieder in Arbeit.',
            'deliver_needs_variant_warehouse' => 'Auslieferung benötigt Variante und Lagerort.',
            'consumed' => 'Verbrauch gebucht.',
            'consumed_without_serials' => 'Verbrauch gebucht, aber nicht zu jedem Stück eine Seriennummer genannt (:chosen von :qty). Nicht genannte Nummern stehen weiter „Auf Lager“.',
            'consume_not_allowed' => 'Verbrauch ist nur bei freigegebenen oder laufenden Aufträgen möglich.',
        ],
        'error' => [
            'complete_needs_good_qty' => 'Ein Auftrag lässt sich erst abschließen, wenn eine Gutmenge zurückgemeldet ist.',
            'resume_not_paused' => 'Nur wartende oder gesperrte Aufträge lassen sich wieder aufnehmen.',
        ],
    ],
    'delivery_list' => [
        'title' => 'Lieferscheine',
        'subtitle' => 'Alle Auslieferungen mit Lieferschein, Versand und Zollpapieren.',
        'search' => 'Artikel oder Kunde',
        'empty' => 'Keine Auslieferungen im Zeitraum.',
        'filter' => [
            'all' => 'Alle',
            'open' => 'Ohne Versand',
            'shipped' => 'Versendet',
        ],
    ],
];
