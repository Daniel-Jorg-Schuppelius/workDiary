<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingSuggestions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Filing;

use App\Models\Customer\Customer;
use App\Models\Project\Project;

/**
 * Vorschläge für das Ziel einer Übernahme (MVP-2044) aus dem Matching des
 * Mail-Eingangs; sie belegen den Dialog nur vor, die Person bestätigt.
 */
final readonly class MailFilingSuggestions {
    /**
     * @param  list<array{customer: Customer, reasons: list<string>}>  $customers  stärkster zuerst
     * @param  list<Project>  $projects  Projekte, deren Nummer in der Mail steht
     */
    public function __construct(
        public array $customers = [],
        public array $projects = [],
    ) {}

    /** Nur ein eindeutiger Nummerntreffer wird vorbelegt. */
    public function project(): ?Project {
        return count($this->projects) === 1 ? $this->projects[0] : null;
    }

    /** Der Kunde des vorbelegten Projekts, sonst der stärkste Vorschlag. */
    public function customerId(): ?int {
        $project = $this->project();
        if ($project !== null && $project->customer_id !== null) {
            return (int) $project->customer_id;
        }

        return isset($this->customers[0]) ? (int) $this->customers[0]['customer']->getKey() : null;
    }
}
