<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RoutineCustomerSelection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Recurrence;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Woher eine Routine ihre Kunden nimmt (Feature 210, MVP-2048). Ohne Auswahl
 * legt die Regel wie bisher einen Auftrag je Termin an.
 */
enum RoutineCustomerSelection: string implements HasLabel {
    use HasOptions;

    /** Abfrage einer gespeicherten Filtervorlage der Kundenliste, beim Speichern kopiert. */
    case Filter = 'filter';
    /** Merkmal im gültigen Fristenprofil eines Regelsatzes. */
    case DeadlineTrait = 'deadline_trait';
    /** Leistung (Eintragsart, Produktgruppe) im Leistungsumfang des Kunden. */
    case Service = 'service';

    public function label(): string {
        return (string) __('enums.recurrence.routine_customer_selection.' . $this->value);
    }
}
