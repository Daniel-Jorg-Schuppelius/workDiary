<?php
/*
 * Created on   : Sun Aug 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : GuaranteeDeadlineScan.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Guarantee\DeadlineScans;

use App\Enums\Notification\NotificationEvent;
use App\Models\Guarantee\Guarantee;
use App\Models\Platform\User;
use App\Services\Guarantee\GuaranteeService;
use App\Services\Notification\DeadlineScans\{AbstractDeadlineScan, DeadlineScanOptions};
use App\Services\Notification\NotificationDispatcher;
use App\Support\Tz;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Bürgschaften (Feature 114, MVP-603).
 *
 * Zwei gegenläufige Risiken, deshalb zwei Zweige:
 *  - **Befristung läuft ab** (`due`): Bei einer ERHALTENEN Bürgschaft ist
 *    danach die Sicherheit weg; bei einer gestellten muss sie ggf.
 *    verlängert werden.
 *  - **Rückgabe fällig** (`overdue`): Eine GESTELLTE Bürgschaft, deren
 *    abgelöster Einbehalt freigegeben oder deren gekoppelte Gewährleistung
 *    beendet ist, gehört zurückgefordert — sonst läuft die Avalprovision
 *    weiter ({@see Guarantee::scopeReturnDue()}).
 */
class GuaranteeDeadlineScan extends AbstractDeadlineScan {
    public function __construct(private readonly GuaranteeService $guarantees) {}

    public function key(): string {
        return 'guarantees';
    }

    public function run(NotificationDispatcher $dispatcher, DeadlineScanOptions $options): int {
        $today = Tz::today();
        $expiringDays = $options->expiringDays;
        // Befristung überschritten: Die Sicherheit besteht nicht mehr, der Status folgt (MVP-1561).
        Guarantee::query()->pastExpiry()->lazyById(200)->each(function (Guarantee $guarantee): void {
            try {
                $this->guarantees->markExpired($guarantee);
            } catch (RuntimeException) {
                // Inzwischen von Hand entschieden (zurück, gezogen, verlängert): nichts zu tun.
            }
        });

        $active = static fn () => Guarantee::query()
            ->where('status', \App\Enums\Guarantee\GuaranteeStatus::Active->value);

        return $this->runScan($dispatcher, [
            'affected' => fn (Guarantee $guarantee): ?User => $guarantee->responsible_user_id === null
                ? null
                : User::query()->find($guarantee->responsible_user_id),
            'due' => [
                'query' => fn () => $active()
                    ->whereNotNull('expires_on')
                    ->whereDate('expires_on', '<=', $today->copy()->addDays($expiringDays)->toDateString()),
                'event' => NotificationEvent::GuaranteeExpiring,
                'payload' => fn (Guarantee $guarantee): array => $this->guaranteePayload($guarantee, 'guarantee_expiring', $guarantee->expires_on),
            ],
            'overdue' => [
                'query' => fn () => Guarantee::query()->returnDue(),
                'event' => NotificationEvent::GuaranteeReturnDue,
                'payload' => fn (Guarantee $guarantee): array => $this->guaranteePayload($guarantee, 'guarantee_return_due', $guarantee->expires_on),
            ],
        ]);
    }

    /** @return array{title: string, message: string, url: string|null, due_at: \Illuminate\Support\Carbon|null} */
    private function guaranteePayload(Guarantee $guarantee, string $messageKey, ?Carbon $dueAt): array {
        $params = [
            'reference' => (string) ($guarantee->reference ?? '–'),
            'issuer' => $guarantee->issuerLabel(),
            'amount' => $guarantee->amount->format(withSymbol: false),
            'date' => $dueAt?->format('d.m.Y') ?? '–',
        ];

        return [
            'title' => (string) __('notification.message.guarantee_title', ['reference' => $params['reference']]),
            'title_key' => 'notification.message.guarantee_title',
            'title_params' => ['reference' => $params['reference']],
            'message' => (string) __('notification.message.' . $messageKey, $params),
            'message_key' => 'notification.message.' . $messageKey,
            'message_params' => $params + ['date' => $dueAt?->toDateString() ?? '–'],
            'url' => route('guarantees.index'),
            'due_at' => $dueAt,
        ];
    }
}
