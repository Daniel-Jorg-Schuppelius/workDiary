<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMembershipException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Exceptions;

use RuntimeException;

/** Unzulässige Mitgliedschaft an einem Postfach (Feature 209). */
final class MailMembershipException extends RuntimeException {
    public static function personalAccount(): self {
        return new self((string) __('mailclient.error.personal_membership'));
    }

    public static function foreignOrganization(): self {
        return new self((string) __('mailclient.error.foreign_member'));
    }

    public static function accountMissing(): self {
        return new self((string) __('mailclient.error.account_missing'));
    }
}
