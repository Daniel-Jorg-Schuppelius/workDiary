<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderFlowException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\Diary\DocumentRequestStatus;
use RuntimeException;

/** Abgewiesene Schritte an Parken und Unterlagen eines Auftrags (Features 210/211). */
class OrderFlowException extends RuntimeException {
    public static function orderClosed(): self {
        return new self((string) __('order_flow.error.order_closed'));
    }

    public static function notParked(): self {
        return new self((string) __('order_flow.error.not_parked'));
    }

    public static function parkEndMissing(): self {
        return new self((string) __('order_flow.error.park_end_missing'));
    }

    public static function triggerNotOpen(): self {
        return new self((string) __('order_flow.error.trigger_not_open'));
    }

    public static function statusChange(DocumentRequestStatus $from, DocumentRequestStatus $to): self {
        return new self((string) __('order_flow.error.status_change', ['from' => $from->label(), 'to' => $to->label()]));
    }

    public static function nothingOpen(): self {
        return new self((string) __('order_flow.error.nothing_open'));
    }

    public static function noRecipient(): self {
        return new self((string) __('order_flow.error.no_recipient'));
    }

    public static function foreignOrder(): self {
        return new self((string) __('order_flow.error.foreign_order'));
    }
}
