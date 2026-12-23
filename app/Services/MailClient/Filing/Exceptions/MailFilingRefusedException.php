<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingRefusedException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Filing\Exceptions;

use RuntimeException;

/**
 * Übernahme abgelehnt, bevor etwas angelegt wurde (MVP-2044). Die Meldung nennt
 * keinen Inhalt; den Anhangsnamen trägt nur {@see $attachmentName} für die
 * Oberfläche, den Grund {@see $reason} für die Übersetzung.
 */
final class MailFilingRefusedException extends RuntimeException {
    public const string BODY_UNAVAILABLE = 'body_unavailable';

    public const string ATTACHMENT_UNAVAILABLE = 'attachment_unavailable';

    public const string ATTACHMENT_REJECTED = 'attachment_rejected';

    public const string ATTACHMENT_TOO_LARGE = 'attachment_too_large';

    public const string TOTAL_TOO_LARGE = 'total_too_large';

    public function __construct(
        public readonly string $reason,
        public readonly ?string $attachmentName = null,
        /** Code des Anbieters bzw. des Lesens, wenn der Text nicht geladen werden konnte. */
        public readonly ?string $failure = null,
    ) {
        parent::__construct('Mail filing refused: ' . $reason);
    }
}
