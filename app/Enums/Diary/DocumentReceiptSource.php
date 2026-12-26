<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentReceiptSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Diary;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Weg, auf dem eine angeforderte Unterlage eingegangen ist (Feature 211):
 * von Hand, aus der Mail-Ablage (Feature 215) oder über die Checkliste im
 * Kundenportal (Feature 218).
 */
enum DocumentReceiptSource: string implements HasLabel {
    use HasOptions;

    case Manual = 'manual';
    case Mail = 'mail';
    case Portal = 'portal';

    public function label(): string {
        return (string) __('enums.diary.document_receipt_source.' . $this->value);
    }
}
