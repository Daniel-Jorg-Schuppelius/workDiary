<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecipientSuggestion.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\AddressBook\Dto;

/**
 * Ein Empfängervorschlag. `$source` nennt die Herkunft
 * (`personal`, `shared`, `customer`, `supplier`, `external`, `mail`), `$hint`
 * die Firma oder Partei zur Unterscheidung gleicher Namen.
 */
final readonly class RecipientSuggestion {
    public function __construct(
        public string $address,
        public ?string $name,
        public string $source,
        public ?string $hint = null,
    ) {}

    /** @return array{address: string, name: string|null, source: string, hint: string|null} */
    public function toArray(): array {
        return ['address' => $this->address, 'name' => $this->name, 'source' => $this->source, 'hint' => $this->hint];
    }
}
