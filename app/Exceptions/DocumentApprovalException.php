<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentApprovalException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Vorlage zur Kundenfreigabe (Feature 218, MVP-2073) nicht möglich. */
class DocumentApprovalException extends RuntimeException {
    public static function notPresentable(): self {
        return new self((string) __('portal_flow.approvals.error.not_presentable'));
    }

    public static function noCustomer(): self {
        return new self((string) __('portal_flow.approvals.error.no_customer'));
    }

    public static function fileMissing(): self {
        return new self((string) __('portal_flow.approvals.error.file_missing'));
    }

    public static function checksumMismatch(): self {
        return new self((string) __('portal_flow.approvals.error.checksum'));
    }

    public static function notPending(): self {
        return new self((string) __('portal_flow.approvals.error.not_pending'));
    }

    public static function replyNotMatching(): self {
        return new self((string) __('portal_flow.approvals.error.reply'));
    }
}
