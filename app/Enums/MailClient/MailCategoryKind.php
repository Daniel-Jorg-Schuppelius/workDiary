<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCategoryKind.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Herkunft einer Postfachkategorie (MVP-2088): nur in workDiary oder beim
 * Anbieter an der Nachricht geführt (Graph `categories`). Anbieterkategorien
 * folgen dem Abgleich; lokale sieht kein anderes Mailprogramm.
 */
enum MailCategoryKind: string implements HasLabel {
    use HasOptions;

    case Local = 'local';
    case Provider = 'provider';

    public function label(): string {
        return (string) __('mailclient_organize.kind.' . $this->value);
    }

    public function icon(): string {
        return match ($this) {
            self::Local => 'label',
            self::Provider => 'cloud_sync',
        };
    }
}
