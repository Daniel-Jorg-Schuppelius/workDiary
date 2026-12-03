<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PausesBeforeRetry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Support\Database;

use Throwable;

/** Pause zwischen zwei Versuchen einer verklemmten Transaktion ({@see DeadlockRetry}). */
trait PausesBeforeRetry {
    /**
     * @param int $currentAttempt
     * @param int $maxAttempts
     */
    protected function handleTransactionException(Throwable $e, $currentAttempt, $maxAttempts): void {
        // Kehrt nur zurück, wenn ein weiterer Versuch folgt.
        parent::handleTransactionException($e, $currentAttempt, $maxAttempts);
        DeadlockRetry::beforeNextAttempt($e, $currentAttempt);
    }

    /**
     * @param int $currentAttempt
     * @param int $maxAttempts
     */
    protected function handleCommitTransactionException(Throwable $e, $currentAttempt, $maxAttempts): void {
        parent::handleCommitTransactionException($e, $currentAttempt, $maxAttempts);
        DeadlockRetry::beforeNextAttempt($e, $currentAttempt);
    }
}
