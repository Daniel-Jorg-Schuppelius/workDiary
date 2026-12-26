<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationEntry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Dto;

use App\Enums\MailClient\MailMigrationItemState;

/**
 * Ein gelesener Eintrag vor dem Speichern: Vorschau (nur Arrays und Skalare),
 * Kennung für die Dublettenprüfung, Befund und optional der Pfad der schon
 * verschlüsselt abgelegten Rohdatei.
 */
final readonly class MailMigrationEntry {
    /** @param  array<string, mixed>  $preview */
    public function __construct(
        public array $preview,
        public ?string $identity = null,
        public MailMigrationItemState $state = MailMigrationItemState::Pending,
        public ?string $filePath = null,
        public ?string $errorCode = null,
    ) {}

    /** @param  array<string, mixed>  $preview */
    public static function failed(array $preview, string $errorCode): self {
        return new self($preview, null, MailMigrationItemState::Failed, null, $errorCode);
    }

    /** @param  array<string, mixed>  $preview */
    public static function duplicate(array $preview, ?string $identity): self {
        return new self($preview, $identity, MailMigrationItemState::Duplicate);
    }

    /** Vorausgewählt wird nur, was übernommen werden kann. */
    public function selected(): bool {
        return $this->state === MailMigrationItemState::Pending && ! ($this->preview['deselect'] ?? false);
    }
}
