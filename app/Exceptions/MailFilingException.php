<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Abgewiesene Schritte der automatischen Ablage und der Anhangverteilung (Feature 215). */
class MailFilingException extends RuntimeException {
    public static function notUndoable(): self {
        return new self((string) __('mail_filing.error.not_undoable'));
    }

    public static function documentInUse(string $title): self {
        return new self((string) __('mail_filing.error.document_in_use', ['title' => $title]));
    }

    public static function caseNotReopenable(): self {
        return new self((string) __('mail_filing.error.case_not_reopenable'));
    }

    public static function notAcknowledgeable(): self {
        return new self((string) __('mail_filing.error.not_acknowledgeable'));
    }
}
