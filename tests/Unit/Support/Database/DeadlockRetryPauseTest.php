<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DeadlockRetryPauseTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Support\Database;

use App\Support\Database\{DeadlockRetry, MariaDbConnection, MySqlConnection, PausesBeforeRetry};
use Illuminate\Database\{DeadlockException, SQLiteConnection};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use PDO;
use PDOException;
use Tests\TestCase;

/** MVP-1944: zwischen zwei Versuchen einer verklemmten Transaktion liegt eine zufällige Pause. */
final class DeadlockRetryPauseTest extends TestCase {
    private const string DEADLOCK = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction';

    private function connection(): SQLiteConnection {
        return new class(new PDO('sqlite::memory:')) extends SQLiteConnection {
            use PausesBeforeRetry;
        };
    }

    public function test_a_deadlock_is_repeated_after_a_growing_pause(): void {
        Sleep::fake();
        $runs = 0;

        $result = $this->connection()->transaction(static function () use (&$runs): string {
            if (++$runs < 4) {
                throw new DeadlockException(self::DEADLOCK);
            }

            return 'gebucht';
        }, DeadlockRetry::ATTEMPTS);

        $this->assertSame(['gebucht', 4], [$result, $runs]);
        Sleep::assertSleptTimes(3);
        Sleep::assertSlept(static fn ($pause): bool => $pause->totalMilliseconds >= 20 && $pause->totalMilliseconds <= 160, 3);
    }

    public function test_the_last_attempt_gives_up_without_a_pause(): void {
        Sleep::fake();
        $runs = 0;

        try {
            $this->connection()->transaction(static function () use (&$runs): never {
                $runs++;

                throw new DeadlockException(self::DEADLOCK);
            }, 2);
            $this->fail('Verklemmung verschluckt.');
        } catch (DeadlockException) {
            $this->assertSame(2, $runs);
        }
        Sleep::assertSleptTimes(1);
    }

    /** Wer das Zeitlimit abgewartet hat, wartet es nicht noch einmal ab. */
    public function test_an_expired_lock_wait_is_not_repeated(): void {
        Sleep::fake();
        $runs = 0;
        $timeout = new PDOException('SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction');
        $timeout->errorInfo = ['HY000', 1205, 'Lock wait timeout exceeded; try restarting transaction'];

        try {
            // Wie in einer inneren Transaktion: Laravel reicht den Fehler als Ursache weiter.
            $this->connection()->transaction(static function () use (&$runs, $timeout): never {
                $runs++;

                throw new DeadlockException($timeout->getMessage(), 0, $timeout);
            }, DeadlockRetry::ATTEMPTS);
            $this->fail('Zeitlimit verschluckt.');
        } catch (DeadlockException) {
            $this->assertSame(1, $runs);
        }
        Sleep::assertNeverSlept();
    }

    public function test_the_database_drivers_use_the_pausing_connection(): void {
        config(['database.connections.probe_mysql' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'x', 'username' => 'x', 'password' => '']]);
        config(['database.connections.probe_mariadb' => ['driver' => 'mariadb', 'host' => '127.0.0.1', 'database' => 'x', 'username' => 'x', 'password' => '']]);

        // Die Verbindung wird erst bei der ersten Abfrage geöffnet.
        $this->assertInstanceOf(MySqlConnection::class, DB::connection('probe_mysql'));
        $this->assertInstanceOf(MariaDbConnection::class, DB::connection('probe_mariadb'));
    }
}
