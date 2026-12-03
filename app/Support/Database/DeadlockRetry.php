<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DeadlockRetry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Sleep;
use PDOException;
use Throwable;

/**
 * Versuche einer Transaktion, die sich mit einer anderen verklemmt hat (MVP-1926): `DB::transaction($callback,
 * DeadlockRetry::ATTEMPTS)`. Wiederholt wird nur an der äußersten Transaktion; der Callback muss deshalb jedes von
 * außen übergebene Modell gesperrt neu lesen, bevor er es ändert — sonst hält er den Stand des ersten Durchlaufs.
 *
 * Laravel wiederholt sofort; die Verbindungen ({@see PausesBeforeRetry}) warten vorher kurz und zufällig, sonst treffen
 * dieselben Vorgänge gleich wieder aufeinander (gemessen in MVP-1944).
 */
final class DeadlockRetry {
    public const int ATTEMPTS = 5;

    private const int PAUSE_MS = 20;

    /** Fehlernummer von MySQL und MariaDB: auf die Sperre gewartet, bis die Frist ablief. */
    private const int LOCK_WAIT_TIMEOUT = 1205;

    /**
     * Pause vor dem nächsten Versuch, je Versuch doppelt so lang. Nach Ablauf der Sperrwartezeit gibt es keinen: der
     * Nutzer hat schon so lange gewartet, jeder weitere Versuch wartete noch einmal so lange.
     */
    public static function beforeNextAttempt(Throwable $e, int $attempt): void {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof PDOException && (int) ($cause->errorInfo[1] ?? 0) === self::LOCK_WAIT_TIMEOUT) {
                throw $e;
            }
        }
        $longest = self::PAUSE_MS * 2 ** min($attempt, 5);
        Sleep::for(random_int(self::PAUSE_MS, $longest))->milliseconds();
    }
}
