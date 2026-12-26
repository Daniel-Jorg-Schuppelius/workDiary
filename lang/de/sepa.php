<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : sepa.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

return [
    'title' => 'Zahlläufe',
    'subtitle' => 'Sammelüberweisungen und Sammeleinzüge als SEPA-Datei',
    'empty' => 'Noch kein Zahllauf angelegt.',
    'no_items' => 'Keine Positionen im Lauf.',
    'run_created' => 'Zahllauf angelegt.',
    'direct_debit_created' => 'Lastschrifteinzug angelegt.',
    'direct_debit_title' => 'Lastschrifteinzug',
    'direct_debit_hint' => 'Einzug aus einem aktiven Mandat; das früheste Ausführungsdatum ergibt sich aus der Vorlauffrist.',
    'direct_debit_mandate' => 'Mandat',
    'direct_debit_amount' => 'Betrag',
    'direct_debit_reference' => 'Verwendungszweck',
    'direct_debit_submit' => 'Einzug anlegen',
    'direct_debit_invoice' => 'Rechnung',
    'direct_debit_invoice_none' => '— ohne Rechnungsbezug —',
    'direct_debit_from_invoice' => 'Per Lastschrift einziehen',
    'run_released' => 'Zahllauf freigegeben.',
    'run_cancelled' => 'Zahllauf storniert.',
    'item_removed' => 'Position entfernt.',
    'item_adjusted' => 'Zahlbetrag angepasst.',
    'confirm_release' => 'Zahllauf mit :count Position freigeben?|Zahllauf mit :count Positionen freigeben?',
    'confirm_cancel' => 'Zahllauf stornieren? Die Rechnungen werden wieder zahlbar.',
    'released_by' => 'Freigegeben von',
    'file_hash' => 'Datei-Hash (SHA-256)',
    'execution_hint' => 'Vorschlagsdatum; die Bank führt frühestens an diesem Tag aus.',
    'discount_used' => 'Skonto :percent %',
    'adjust_hint' => 'Rechnungsbetrag: :gross. Ein geringerer Zahlbetrag braucht einen Grund.',
    'reference' => 'Rechnung :number',
    'reference_unknown' => 'Rechnung ohne Nummer',
    'document_description' => 'SEPA-Datei des Zahllaufs :id',

    'proposal' => [
        'title' => 'Zahlungsvorschlag',
        'subtitle' => 'Freigegebene Eingangsrechnungen mit wirtschaftlichstem Ausführungsdatum',
        'empty' => 'Keine offenen, zur Zahlung freigegebenen Rechnungen.',
    ],

    'action' => [
        'confirm_iban' => 'IBAN bestätigen',
        'proposal' => 'Zahlungsvorschlag',
        'create_run' => 'Zahllauf anlegen',
        'show' => 'Ansehen',
        'release' => 'Freigeben',
        'export' => 'SEPA-Datei',
        'cancel' => 'Stornieren',
        'adjust' => 'Betrag anpassen',
        'remove_item' => 'Position entfernen',
    ],

    'column' => [
        'label' => 'Bezeichnung',
        'kind' => 'Art',
        'account' => 'Bankkonto',
        'execution_date' => 'Ausführung',
        'positions' => 'Positionen',
        'total' => 'Summe',
        'status' => 'Status',
        'creditor' => 'Empfänger',
        'invoice_number' => 'Rechnung',
        'due_date' => 'Fällig',
        'execute_on' => 'Zahlen am',
        'gross' => 'Rechnungsbetrag',
        'amount' => 'Zahlbetrag',
        'note' => 'Hinweis',
        'reference' => 'Verwendungszweck',
        'deduction' => 'Abzug',
    ],

    'status' => [
        'draft' => 'Entwurf',
        'released' => 'freigegeben',
        'exported' => 'exportiert',
        'cancelled' => 'storniert',
    ],

    'iban_confirmed' => 'Die abweichende IBAN wurde bestätigt — die Position ist jetzt zahlbar.',

    'blocked' => [
        'missing_iban' => 'IBAN fehlt',
        'invalid_iban' => 'IBAN ungültig',
        'missing_name' => 'Name des Zahlungsempfängers fehlt',
        'zero_amount' => 'Betrag 0',
        'iban_differs' => 'IBAN weicht vom Stammsatz oder von den bisherigen Angaben des Absenders ab',
        'girocode_differs' => 'IBAN aus dem GiroCode ungeprüft — Bestätigung nötig',
        'bundle_unresolved' => 'Sammel-PDF noch nicht aufgeteilt',
        'disputed' => 'Offener Posten strittig',
        'already_paid' => 'Bereits bezahlt',
        'foreign_currency' => 'Fremdwährung — von Hand überweisen',
        // Phase 206: Echtheitsprüfung (Feature 214, MVP-2096)
        'mail_trust_red' => 'Echtheit der Herkunfts-Mail rot — Freigabe am Beleg nötig',
        'iban_changed' => 'IBAN seit dem Zusammenstellen geändert — Position neu aufnehmen',
        'amount_changed' => 'Offener Betrag seit dem Zusammenstellen gesunken — Position neu aufnehmen',
    ],

    'error' => [
        'no_iban_deviation' => 'Die Rechnungs-IBAN weicht nicht (mehr) vom Lieferanten-Stammsatz ab.',
        'no_positions' => 'Der Zahllauf enthält keine Positionen.',
        'not_draft' => 'Der Zahllauf ist kein Entwurf mehr.',
        'not_released' => 'Der Zahllauf ist nicht freigegeben.',
        'four_eyes' => 'Vier-Augen-Prinzip: Wer den Zahllauf zusammengestellt hat, gibt ihn nicht selbst frei.',
        'girocode_unconfirmed' => 'Die Rechnung :number trägt einen GiroCode mit abweichender IBAN. Bestätigen Sie die Abweichung an der Position des Laufs oder entfernen Sie die Position.',
        'position_held' => 'Die Rechnung :number ist zur Zahlung gesperrt (:reason). Eine abweichende IBAN bestätigen Sie an der Position des Laufs; andere Gründe klären Sie am Beleg, oder Sie entfernen die Position.',
        'position_held_released' => 'Die Rechnung :number ist zur Zahlung gesperrt (:reason). Klären Sie den Grund am Beleg; einen freigegebenen Lauf können Sie auch stornieren und neu zusammenstellen.',
        'confirmation_stale' => 'Die Lage hat sich seit dem Laden der Seite geändert — bitte prüfen und erneut bestätigen.',
        'exported_final' => 'Ein exportierter Zahllauf wird nicht mehr storniert.',
        'invalid_amount' => 'Der Zahlbetrag muss über 0 und darf nicht über dem Rechnungsbetrag liegen.',
        'reason_required' => 'Ein gekürzter Zahlbetrag braucht einen Grund.',
        'zero_amount' => 'Der Betrag muss über 0 liegen.',
        'account_without_iban' => 'Für das gewählte Bankkonto ist keine IBAN hinterlegt.',
        'missing_creditor_id' => 'Es ist keine Gläubiger-Identifikationsnummer hinterlegt (Einstellung finance.sepa_creditor_id).',
        'mandate_unusable' => 'Das Mandat ist widerrufen oder seit über 36 Monaten ungenutzt.',
        'item_without_mandate' => 'Eine Einzugsposition ohne Mandat kann nicht ausgegeben werden.',
        'unavailable' => 'Der SEPA-Export ist in dieser Installation nicht freigeschaltet. Freischaltung über :contact.',
        'invoice_not_collectable' => 'Die Rechnung gehört nicht zum Kunden des Mandats oder ist nicht mehr offen.',
        'file_rejected' => 'Die Bank würde diese Datei zurückweisen: :reason',
        'invalid_creditor_id' => 'Die Gläubiger-Identifikationsnummer ist ungültig – Aufbau oder Prüfziffer stimmt nicht.',
        'purpose_too_long' => 'Der Verwendungszweck hat im SEPA-Zeichensatz :length Zeichen (aus „ä“ wird „ae“), erlaubt sind 140.',
    ],

    'mandate' => [
        'title' => 'SEPA-Mandate',
        'subtitle' => 'Lastschriftmandate der Kunden',
        'empty' => 'Noch kein Mandat erfasst.',
        'created' => 'Mandat angelegt.',
        'revoked' => 'Mandat widerrufen.',
        'confirm_revoke' => 'Mandat widerrufen? Ein Einzug ist danach nicht mehr zulässig.',
        'not_usable' => 'nicht einziehbar',
        'reference_hint' => 'Eindeutig je Gläubiger; erscheint auf dem Kontoauszug des Kunden.',

        'action' => [
            'create' => 'Mandat erfassen',
            'revoke' => 'Widerrufen',
        ],

        'column' => [
            'reference' => 'Mandatsreferenz',
            'customer' => 'Kunde',
            'kind' => 'Art',
            'signed_on' => 'Unterschrieben am',
            'last_collected_on' => 'Letzter Einzug',
            'status' => 'Status',
            'iban' => 'IBAN',
            'bic' => 'BIC',
            'account_holder' => 'Kontoinhaber',
            'note' => 'Notiz',
        ],
    ],
    // Einbehalte an Eingangsrechnungen (MVP-953).
    'retention' => [
        'title' => 'Einbehalte',
        'empty' => 'Keine Einbehalte',
        'hint' => 'Ein Einbehalt mindert die Zahlung, bis er freigegeben ist.',
        'add' => 'Einbehalt anlegen',
        'release' => 'Freigeben',
        'confirm_release' => 'Einbehalt freigeben? Er wird danach im Zahlungsvorschlag zur Auszahlung angeboten.',
        'confirm_remove' => 'Einbehalt entfernen?',
        'due' => 'fällig',
        'in_run' => 'im Zahllauf',
        'select' => 'Einbehalt auszahlen',
        'retained' => 'Einbehalt :amount €',
        'payable_title' => 'Freigegebene Einbehalte',
        'deduction' => 'Einbehalt',
        'reference' => 'Einbehalt Rechnung :number',
        'field' => [
            'kind' => 'Art',
            'percent' => 'Prozent',
            'amount' => 'Betrag',
            'due_on' => 'Freigabe am',
            'released_on' => 'Freigegeben am',
            'note' => 'Notiz',
        ],
        'percent_hint' => 'Vom Bruttobetrag :amount.',
        'amount_hint' => 'Fester Betrag statt Prozentsatz.',
        'error' => [
            'in_run' => 'Die Rechnung steckt bereits in einem Zahllauf.',
            'outgoing' => 'Ausgangsbelege aus dem Rechnungspostfach haben keinen Einbehalt.',
            'rejected' => 'Abgelehnte Eingänge haben keinen Einbehalt.', // Sicherheitsaudit 2026-11-02, sec-07
            'amount' => 'Bitte einen Prozentsatz oder Betrag größer 0 angeben.',
            'exceeds' => 'Die Einbehalte übersteigen den Rechnungsbetrag.',
            'not_open' => 'Nur offene Einbehalte lassen sich freigeben.',
            'locked' => 'Der Einbehalt lässt sich nicht mehr entfernen.',
        ],
        'flash' => [
            'saved' => 'Einbehalt angelegt.',
            'released' => 'Einbehalt freigegeben.',
            'removed' => 'Einbehalt entfernt.',
        ],
        'notification' => [
            'title' => 'Einbehalt :supplier (:number)',
            'due' => 'Freigabe des Einbehalts am :date.',
            'overdue' => 'Freigabe des Einbehalts war am :date fällig.',
        ],
    ],
    'partial_payment' => [
        'deduction' => 'Teilzahlung',
        'paid' => ':amount € bezahlt',
    ],
];
