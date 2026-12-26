<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AttachmentTextFailure.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Attachments;

use App\Enums\Document\DocumentTextFailure;

/**
 * Warum ein Anhang einer abgelegten Mail keinen eigenen Volltext trägt
 * (MVP-2081). Die Gründe der Textgewinnung übernimmt er von
 * {@see DocumentTextFailure}; dazu kommen gesperrte Anhänge, die nie gelesen
 * werden, und Anhänge, deren Text das DMS-Dokument derselben Datei trägt.
 */
enum AttachmentTextFailure: string {
    case Missing = 'missing';
    case Unsupported = 'unsupported';
    case Empty = 'empty';
    case Failed = 'failed';
    case TooLarge = 'too_large';
    case TooManyPages = 'too_many_pages';

    /** Echtheitsprüfung (Feature 214): gesperrt, ausführbar oder getarnt. */
    case Blocked = 'blocked';

    /** Als DMS-Dokument abgelegt — dort im Index, hier nicht ein zweites Mal. */
    case FiledAsDocument = 'filed_as_document';

    /** Lesen abgebrochen (Zeitlimit, Absturz). */
    case Aborted = 'aborted';

    public static function fromDocument(DocumentTextFailure $failure): self {
        return match ($failure) {
            DocumentTextFailure::VersionMissing => self::Missing,
            DocumentTextFailure::Unsupported => self::Unsupported,
            DocumentTextFailure::Empty => self::Empty,
            DocumentTextFailure::Failed => self::Failed,
            DocumentTextFailure::TooLarge => self::TooLarge,
            DocumentTextFailure::TooManyPages => self::TooManyPages,
        };
    }

    /** Gründe, die der Nachlauf mit `--retry-failed` erneut versucht. */
    public function retryable(): bool {
        return in_array($this, [self::Missing, self::Failed, self::Aborted], true);
    }

    /** @return list<string> */
    public static function retryableValues(): array {
        return array_values(array_map(
            static fn (self $case): string => $case->value,
            array_filter(self::cases(), static fn (self $case): bool => $case->retryable()),
        ));
    }
}
