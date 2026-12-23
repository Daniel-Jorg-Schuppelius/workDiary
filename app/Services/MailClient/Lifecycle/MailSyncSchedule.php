<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSyncSchedule.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Lifecycle;

use App\Models\MailClient\MailAccount;
use Carbon\{CarbonImmutable, CarbonInterface};

/**
 * Takt des Abgleichs (Feature 209): einzige Quelle für `mailclient:sync` und
 * die Diagnose. Ohne Fehlschlag ist ein Konto im Grundtakt nach dem letzten
 * Abruf fällig; nach Fehlschlägen verdoppelt sich der Abstand bis zur
 * Obergrenze, gemessen ab dem letzten Versuch (`updated_at`, den der Abgleich
 * mit dem Fehlerstand hinterlässt).
 */
final class MailSyncSchedule {
    public const int INTERVAL_MINUTES = 5;

    public const int MAX_BACKOFF_MINUTES = 60;

    /** Der Befehl läuft im Grundtakt: Ohne Schlupf verschöbe ein Abruf kurz nach dem Takt den nächsten um eine ganze Runde. */
    private const int SCHEDULE_SLACK_SECONDS = 60;

    /** Abstand zum letzten Versuch in Minuten: Grundtakt oder Backoff. */
    public static function intervalMinutes(MailAccount $account): int {
        $failures = (int) $account->consecutive_failures;

        return $failures === 0 ? self::INTERVAL_MINUTES : min(self::INTERVAL_MINUTES * 2 ** min($failures, 10), self::MAX_BACKOFF_MINUTES);
    }

    /**
     * Frühester nächster Lauf; null, wenn der Status keinen Abgleich zulässt.
     * Ein Zeitpunkt in der Vergangenheit heißt: beim nächsten Takt des Befehls.
     */
    public static function nextRunAt(MailAccount $account): ?CarbonImmutable {
        if (! $account->status->allowsSync()) {
            return null;
        }
        $last = self::lastAttempt($account);

        return $last === null ? CarbonImmutable::now() : CarbonImmutable::instance($last)->addMinutes(self::intervalMinutes($account));
    }

    public static function isDue(MailAccount $account, CarbonImmutable $now): bool {
        $last = self::lastAttempt($account);

        return $last === null || $last->lte($now->subMinutes(self::intervalMinutes($account))->addSeconds(self::SCHEDULE_SLACK_SECONDS));
    }

    private static function lastAttempt(MailAccount $account): ?CarbonInterface {
        return (int) $account->consecutive_failures === 0 ? $account->last_synced_at : ($account->updated_at ?? $account->last_synced_at);
    }
}
