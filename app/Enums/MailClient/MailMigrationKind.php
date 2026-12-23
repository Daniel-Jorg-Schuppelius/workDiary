<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationKind.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Bestand eines Umstiegs (Feature 209, MVP-2091). */
enum MailMigrationKind: string implements HasLabel {
    use HasOptions;

    case Mail = 'mail';
    case Contacts = 'contacts';
    case Calendar = 'calendar';
    case Tasks = 'tasks';
    case Notes = 'notes';

    public function label(): string {
        return (string) __('mailclient_migration.enum.kind.' . $this->value);
    }

    /** @return list<string> Dateiendungen, die der Import annimmt */
    public function extensions(): array {
        return match ($this) {
            self::Mail => ['eml', 'msg', 'mbox', 'zip'],
            self::Contacts => ['vcf', 'csv', 'txt'],
            self::Calendar => ['ics'],
            self::Tasks => ['csv', 'txt', 'ics'],
            self::Notes => ['csv', 'txt', 'zip'],
        };
    }

    /** Export im Umstieg selbst; die übrigen Bestände exportieren ihre Bereiche (Adressbuch, Kalender-Abo). */
    public function exportsHere(): bool {
        return $this === self::Mail;
    }
}
