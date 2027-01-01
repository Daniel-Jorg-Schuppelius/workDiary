<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : expenses.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'error' => [
        'self_approval' => 'Der eigene Beleg kann nicht selbst freigegeben werden.',
        'receipt_required' => 'Die Kategorie „:category“ verlangt einen Beleg. Die Auslage ist gespeichert, aber nicht eingereicht — laden Sie den Beleg hoch und reichen Sie sie dann ein.',
        'receipt_required_change' => 'Die Kategorie „:category“ verlangt einen Beleg. Die Änderung ist nicht gespeichert — laden Sie zuerst den Beleg hoch und wechseln Sie dann die Kategorie.',
        'receipt_required_approve' => 'Die Kategorie „:category“ verlangt einen Beleg, an der Auslage hängt keiner. Lassen Sie den Beleg nachreichen oder lehnen Sie die Auslage ab.',
        'not_submittable' => 'Einreichen lassen sich nur Entwürfe und abgelehnte Spesen. Diese Spese hat den Status „:status“.',
        'invalid_transition' => 'Die Aktion :action ist im Status :status nicht möglich.',
        'exchange_rate_missing' => 'Die Spese „:expense“ lautet auf :currency, die Rechnung auf :target. Für :month ist kein Umrechnungskurs hinterlegt, deshalb wurde keine Spese übernommen. Pflegen Sie den Monatskurs in der Buchhaltung unter „Buchungsregeln“ → „Umrechnungskurse“ und fügen Sie die Spesen dann erneut hinzu.',
    ],
    'per_diem' => [
        'overnight' => 'Auswärts übernachtet?',
        'overnight_hint' => 'Zählt nur bei Reisen über Mitternacht. Ohne Übernachtung, zum Beispiel bei Nachtarbeit, gibt es einen Satz erst ab mehr als 8 Stunden. Gerechnet wird, was für Sie günstiger ist: jeder Tag für sich oder beide Tage zusammen.',
        'overnight_open' => 'Es ist nicht angegeben, ob auswärts übernachtet wurde. Gerechnet wird mit Übernachtung. Bitte ergänzen Sie die Angabe über „Bearbeiten“, bevor Sie die Reise einreichen.',
        'overnight_conflict' => 'Eine vom Arbeitgeber gestellte Übernachtung und eine Reise ohne Übernachtung schließen sich aus.',
        'with_overnight' => 'Mit Übernachtung',
        'without_overnight' => 'Ohne Übernachtung',
        'without_overnight_note' => 'Ohne Übernachtung gilt die günstigere Rechnung: jeder Tag für sich oder beide Tage zusammen (§ 9 Abs. 4a Satz 3 EStG, BMF-Schreiben vom 25.11.2020, Rz. 47). Steht bei zwei Tagen nur einem ein Satz zu, kürzen ihn die Mahlzeiten beider Tage.',
        'not_stated' => 'Nicht angegeben',
        'limit' => [
            'until' => 'bis :date',
            'not_running' => 'läuft nicht',
            'late' => '{1} Die Dreimonatsfrist für „:location“ lief vom :from bis :until. Ein Tag dieser Reise liegt danach; für ihn gibt es keine steuerfreie Pauschale mehr.|[2,*] Die Dreimonatsfrist für „:location“ lief vom :from bis :until. :count Tage dieser Reise liegen danach; für sie gibt es keine steuerfreie Pauschale mehr.',
        ],
        'cancel_blocked' => 'Die Spese zu dieser Reise ist schon genehmigt, erstattet, abgerechnet oder korrigiert. Die Reise lässt sich deshalb nicht mehr stornieren.',
        'nothing_due' => 'Für diese Reise fällt keine Verpflegungspauschale an. Sie lässt sich nicht als Spese einreichen.',
    ],
    'receipt' => [
        'no_vendor' => 'Ohne Anbieter',
        'link_title' => 'Buchungsbeleg',
        'link' => 'Zuordnen',
        'unlink' => 'Zuordnung lösen',
        'unlink_confirm' => 'Zuordnung zum Buchungsbeleg wirklich lösen? Die Auslage zählt danach wieder als eigener Aufwand.',
        'suggestions_hint' => 'Belege mit gleichem Betrag im Zeitfenster. Zuordnen bestätigt, dass es derselbe Vorgang ist — die Auslage zählt dann nicht mehr doppelt.',
        'no_suggestions' => 'Kein passender Beleg gefunden',
        'no_suggestions_hint' => 'Ohne Zuordnung wird die Auslage getrennt als interne Auslage ausgewiesen.',
        'no_provider' => 'Keine Buchhaltung angebunden',
        'no_provider_hint' => 'Ohne angebundenes Buchhaltungssystem gibt es weder Belegvorschläge noch eine Übergabe — die Auslage wird getrennt als interne Auslage ausgewiesen.',
        'linked' => 'Beleg :number zugeordnet.',
        'unlinked' => 'Zuordnung gelöst.',
        'voucher_unknown' => 'Der gewählte Beleg ist nicht bekannt oder kein Einkaufsbeleg dieser Organisation.',
        'voucher_taken' => 'Beleg :number belegt bereits eine andere Auslage.',
        'push_unsupported' => ':program übernimmt keine Auslagen als Beleg — ordnen Sie einen vorhandenen Beleg zu.',
        'push_unclear' => 'Die Buchhaltung hat nicht eindeutig geantwortet, der Beleg kann trotzdem angelegt sein. Bitte zuerst dort nachsehen und einen vorhandenen Beleg zuordnen, statt erneut zu übergeben.',
        'files_pending' => 'Der Beleg ist angelegt, aber die Quittung hängt noch nicht daran. „Dateien nachreichen“ holt nur die Dateien nach, ein zweiter Beleg entsteht nicht.',
        'files_retry' => 'Dateien nachreichen',
        'files_rejected' => 'Der Beleg ist angelegt. Die Buchhaltung nimmt diese Dateien wegen Format oder Größe nicht an, bitte dort von Hand hinzufügen: :files',
        'title' => 'Belegdatei',
        'hint' => 'Hinterlegen Sie die Quittung zur Auslage — ohne Beleg ist sie weder für sich prüfbar noch später in die Buchhaltung übernehmbar.',
        'required_hint' => 'Diese Kategorie verlangt einen Beleg. Speichern geht jederzeit; eingereicht werden kann die Auslage erst mit hinterlegtem Beleg (Aktion „Belegdatei“ in der Liste).',
        'replace_hint' => 'Beleg austauschen: zuerst den neuen hochladen, dann den alten löschen. Nach der Genehmigung lässt sich kein Beleg mehr löschen.',
        'required_present' => 'Diese Kategorie verlangt einen Beleg — er ist hinterlegt.',
    ],
    'title' => [
        'index'        => 'Spesen',
        'create'       => 'Spese erfassen',
        'edit'         => 'Spese bearbeiten',
        'inbox'        => 'Spesen-Genehmigung',
        'category_index'  => 'Spesenkategorien',
        'category_create' => 'Spesenkategorie anlegen',
        'category_edit'   => 'Spesenkategorie bearbeiten',
    ],

    'intro' => [
        'category' => 'Spesenkategorien gliedern Belege (z. B. Verpflegung, Übernachtung, Bewirtung) und steuern Voreinstellungen wie Steuersatz, Pflicht zum Beleg-Upload und ob die Spese standardmäßig an Kunden weiterverrechnet wird. Symbol und Farbe bestimmen die Darstellung in Listen und Auswertungen.',
    ],

    'field' => [
        'label'             => 'Bezeichnung',
        'slug'              => 'Slug',
        'icon'              => 'Icon (Material Symbol)',
        'color'             => 'Farbe',
        'description'       => 'Beschreibung',
        'sort'              => 'Sortierung',
        'is_active'         => 'Aktiv',
        'default_tax_rate'  => 'Steuersatz (Default, %)',
        'requires_receipt'  => 'Beleg-Upload verpflichtend',
        'default_billable'  => 'Standardmäßig an Kunden weiterverrechenbar',
        'date'              => 'Belegdatum',
        'category'          => 'Kategorie',
        'vendor'            => 'Händler / Anbieter',
        'amount_gross'      => 'Brutto-Betrag',
        'amount_net'        => 'Netto-Betrag',
        'tax_rate'          => 'Steuersatz (%)',
        'tax_amount'        => 'Steuerbetrag',
        'currency'          => 'Währung',
        'payment_method'    => 'Zahlungsweise',
        'project'           => 'Projekt',
        'customer'          => 'Kunde',
        'task'              => 'Aufgabe',
        'billable'          => 'An Kunden weiterverrechenbar',
        'notes'             => 'Notizen',
        'status'            => 'Status',
        'attachments'       => 'Belege',
        'reimbursement_reference' => 'Erstattungs-Referenz',
        'reject_reason'     => 'Ablehnungsgrund',
        'decided_at'        => 'Entschieden am',
        'reimbursed_at'     => 'Erstattet am',
    ],

    'action' => [
        'create_category' => 'Kategorie anlegen',
        'create'   => 'Spese erfassen',
        'submit'   => 'Zur Genehmigung senden',
        'approve'  => 'Genehmigen',
        'reject'   => 'Ablehnen',
        'cancel'   => 'Stornieren',
        'reimburse' => 'Als erstattet markieren',
        'export'   => 'CSV exportieren',
    ],

    'help' => [
        'color'          => 'Bestimmt die Akzentfarbe für Icon, Badge und Hervorhebungen in Listen.',
        'gross_first'    => 'Tragen Sie den Brutto-Wert vom Beleg ein. Netto- und Steuerbetrag werden automatisch berechnet.',
        'requires_receipt' => 'Wenn aktiv, ist beim Erfassen mindestens ein Beleg-Anhang (Foto/PDF) Pflicht.',
    ],

    'empty' => [
        'categories' => 'Keine Spesenkategorien vorhanden.',
        'expenses'   => 'Noch keine Spesen erfasst.',
    ],

    'confirm' => [
        'delete_category' => 'Spesenkategorie wirklich löschen?',
        'delete_expense'  => 'Spese wirklich löschen?',
    ],
];
