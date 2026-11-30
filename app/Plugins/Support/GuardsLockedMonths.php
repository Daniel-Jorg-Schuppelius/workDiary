<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : GuardsLockedMonths.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Support;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Platform\{Organization, User};
use App\Models\Time\TimeEntry;
use App\Plugins\Support\Contracts\MonthLockProbe;
use App\Support\{MorphMap, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

/**
 * Monatssperre der Zeit-Importe: ein freigegebener Monat wird von keinem
 * Import mehr beschrieben. Was deshalb liegen bleibt, steht als Fall im
 * Integrations-Eingang und wird beim nächsten Lauf erneut geprüft.
 */
trait GuardsLockedMonths {
    /** @var array<int, User|null> */
    private array $lockOwners = [];

    /** Plugin-Id, unter der die Fälle abgelegt werden. */
    abstract protected function pluginId(): string;

    /**
     * Liegt einer der Kalendertage für die Person in einem gesperrten Monat?
     * Zeitpunkte gehören vorher über {@see organizationDay()} in die Ortszeit.
     */
    protected function monthLocked(?int $userId, ?CarbonImmutable ...$localDays): bool {
        if ($userId === null) {
            return false;
        }

        $user = $this->lockOwners[$userId] ??= User::query()->withoutGlobalScopes()->find($userId);
        if (! $user instanceof User) {
            return false;
        }

        $closures = app(MonthLockProbe::class);
        foreach ($localDays as $day) {
            if ($day !== null && $closures->isPeriodLockedForUser($user, $day)) {
                return true;
            }
        }

        return false;
    }

    protected function organizationDay(Organization $organization, \DateTimeInterface $moment): CarbonImmutable {
        return CarbonImmutable::instance($moment)->setTimezone(Tz::ofOrganization($organization));
    }

    /** Kalendertag eines gebuchten Eintrags: Beginn in Ortszeit, bei reinen Dauer-Einträgen das Datum. */
    protected function entryDay(Organization $organization, TimeEntry $entry): ?CarbonImmutable {
        if ($entry->started_at !== null) {
            return $this->organizationDay($organization, $entry->started_at);
        }

        return $this->entryDate($entry);
    }

    /** Gebuchter Tag (`date`): im Altbestand kann er vom Tag des Beginns abweichen, der Monatsabschluss zählt nach ihm. */
    protected function entryDate(TimeEntry $entry): ?CarbonImmutable {
        return $entry->date !== null ? CarbonImmutable::parse($entry->date->toDateString()) : null;
    }

    /**
     * Hält einen wegen der Monatssperre nicht übernommenen Fremdstand fest.
     * Ein unveränderter Fall bleibt, wie er ist — ein zur Kenntnis genommener
     * geht erst mit neuem Fremdstand wieder auf.
     *
     * @param  array<string, mixed>  $remote
     */
    protected function recordLockedMonthCase(
        Organization $organization,
        string $reason,
        string $externalType,
        string $externalId,
        ?TimeEntry $timeEntry,
        array $remote,
        ?\DateTimeInterface $occurredAt = null,
    ): void {
        $key = [
            'organization_id' => $organization->id,
            'plugin_id' => $this->pluginId(),
            'dedupe_key' => $this->pluginId() . IntegrationInboxItem::DEDUPE_LOCKED_MONTH . $externalId,
        ];
        $snapshot = [
            'reason' => $reason,
            'resolution' => IntegrationInboxItem::RESOLUTION_ACKNOWLEDGE_ONLY,
            'remote' => $remote,
            'local' => $timeEntry === null ? [] : [
                'date' => $timeEntry->date?->toDateString(),
                'started_at' => $timeEntry->started_at?->toIso8601String(),
                'ended_at' => $timeEntry->ended_at?->toIso8601String(),
                'minutes' => $timeEntry->minutes,
                'description' => $timeEntry->description,
            ],
        ];

        $existing = IntegrationInboxItem::query()->withoutGlobalScopes()->where($key)->first();
        if ($existing !== null && $existing->remote_snapshot == $snapshot) {
            return;
        }

        IntegrationInboxItem::query()->withoutGlobalScopes()->updateOrCreate($key, [
            'source' => $this->pluginId(),
            'target_type' => MorphMap::alias(TimeEntry::class),
            'external_type' => $externalType,
            'external_id' => $externalId,
            'case_type' => IntegrationInboxItem::CASE_CONFLICT,
            'referenceable_type' => $timeEntry?->getMorphClass(),
            'referenceable_id' => $timeEntry?->getKey(),
            'status' => IntegrationInboxStatus::Open,
            'remote_snapshot' => $snapshot,
            'occurred_at' => $occurredAt,
        ]);
    }

    /** Der Fremdstand ist inzwischen übernommen (Monat wieder offen): der offene Fall ist erledigt. */
    protected function closeLockedMonthCase(Organization $organization, string $externalId, IntegrationInboxStatus $status, ?TimeEntry $timeEntry): void {
        IntegrationInboxItem::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('plugin_id', $this->pluginId())
            ->where('dedupe_key', $this->pluginId() . IntegrationInboxItem::DEDUPE_LOCKED_MONTH . $externalId)
            ->where('status', IntegrationInboxStatus::Open)
            ->get()
            ->each(static fn (IntegrationInboxItem $item): bool => $item->update([
                'status' => $status,
                'resolved_to_type' => $timeEntry?->getMorphClass(),
                'resolved_to_id' => $timeEntry?->getKey(),
                'resolved_by' => Auth::id(),
                'resolved_at' => now(),
            ]));
    }
}
