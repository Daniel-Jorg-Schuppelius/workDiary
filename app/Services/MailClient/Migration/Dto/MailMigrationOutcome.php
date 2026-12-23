<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationOutcome.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Dto;

use App\Enums\MailClient\MailMigrationItemState;
use Illuminate\Database\Eloquent\Model;

/** Ergebnis eines Eintrags: übernommen/exportiert, Dublette oder gescheitert mit Code. */
final readonly class MailMigrationOutcome {
    public function __construct(
        public MailMigrationItemState $state,
        public ?Model $record = null,
        public ?string $errorCode = null,
        public ?string $filePath = null,
    ) {}

    public static function done(?Model $record = null, ?string $filePath = null): self {
        return new self(MailMigrationItemState::Done, $record, null, $filePath);
    }

    public static function duplicate(?Model $record = null): self {
        return new self(MailMigrationItemState::Duplicate, $record);
    }

    public static function failed(string $errorCode): self {
        return new self(MailMigrationItemState::Failed, null, $errorCode);
    }
}
