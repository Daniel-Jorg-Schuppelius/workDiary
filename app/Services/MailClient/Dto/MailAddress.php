<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAddress.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

/** Adresse mit optionalem Anzeigenamen. */
final readonly class MailAddress {
    public function __construct(
        public string $address,
        public ?string $name = null,
    ) {}

    /** @return array{address: string, name: string|null} Speicherform in den `*_addresses`-Spalten */
    public function toArray(): array {
        return ['address' => $this->address, 'name' => $this->name];
    }
}
