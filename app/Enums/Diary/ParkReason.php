<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ParkReason.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Diary;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Grund, aus dem ein offener Auftrag geparkt ist (Feature 210, MVP-2046). */
enum ParkReason: string implements HasLabel {
    use HasOptions;

    case WaitingDocuments = 'waiting_documents';
    case WaitingThirdParty = 'waiting_third_party';
    case Deferred = 'deferred';
    case Other = 'other';

    public function label(): string {
        return (string) __('enums.diary.park_reason.' . $this->value);
    }
}
