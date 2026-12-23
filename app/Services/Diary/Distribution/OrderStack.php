<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderStack.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Distribution;

use App\Enums\Diary\{OrderReadiness, Status};
use App\Enums\User\Permission;
use App\Models\Diary\{DiaryEntry, OrderDistributionTeam};
use App\Models\Platform\{Organization, User};
use App\Services\Diary\OrderAssignment;
use App\Settings\SettingsRegistry;
use App\Support\Tz;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Stapel „Zu vergeben“ (Feature 212, MVP-2052/2053): offene Aufträge ohne
 * zuständige Person, die nicht geparkt sind. Reihenfolge: Frist, Startklar,
 * dann seit wann der Auftrag beginnen kann (letzte eingegangene Unterlage,
 * sonst Anlage). Wer nimmt, nimmt den ersten, den er nehmen darf; die Sperre
 * am Auftrag verhindert, dass zwei denselben bekommen.
 *
 * Nicht final: der Gleichzeitigkeitstest schiebt zwischen Kandidatenliste und
 * Sperre einen zweiten Zugriff ein.
 */
class OrderStack {
    public const string SETTING = 'orders.pull_distribution';

    /** Kandidaten je Versuch; wer an allen scheitert (Qualifikation), bekommt „Stapel leer“. */
    private const int CANDIDATES = 50;

    private const string DEADLINE = 'COALESCE(diary_entries.due_date, diary_entries.window_end_date)';

    /** Prüfzustände gehören in die Prüf-Warteschlange, nicht in den Stapel. */
    private const array STACK_STATUSES = [
        Status::Planned,
        Status::Accepted,
        Status::InProgress,
        Status::WaitingCustomer,
        Status::WaitingMaterial,
    ];

    public function __construct(
        private readonly OrderAssignment $assignment,
        private readonly SettingsRegistry $settings,
    ) {}

    public function enabled(Organization $organization): bool {
        return (bool) $this->settings->effective(self::SETTING, $organization)->value;
    }

    /** Stapel offen und die Person darf nehmen. */
    public function availableFor(User $user, Organization $organization): bool {
        return $this->enabled($organization) && $user->can(Permission::OrderDistributionTake->value);
    }

    /**
     * Aufträge im Stapel, die die Person nehmen darf — optional nur ein Team
     * oder eine Eintragsart, sortiert.
     *
     * @return Builder<DiaryEntry>
     */
    public function query(User $user, Organization $organization, ?int $teamId = null, ?int $entryTypeId = null): Builder {
        $query = $this->base($organization);
        $this->restrictToTeamsOf($query, $user, $organization);
        if ($teamId !== null) {
            $query->whereIn('diary_entries.entry_type_id', OrderDistributionTeam::query()
                ->select('entry_type_id')
                ->where('organization_id', $organization->id)
                ->where('team_id', $teamId));
        }
        if ($entryTypeId !== null) {
            $query->where('diary_entries.entry_type_id', $entryTypeId);
        }

        return $this->ordered($query);
    }

    /** @return array{total: int, ready: int} */
    public function counts(User $user, Organization $organization): array {
        $query = $this->base($organization);
        $this->restrictToTeamsOf($query, $user, $organization);

        return [
            'total' => (clone $query)->count(),
            'ready' => (clone $query)->whereRaw(OrderReadiness::orderExpression() . ' = ?', [OrderReadiness::Ready->value])->count(),
        ];
    }

    /**
     * Nimmt den nächsten Auftrag, den die Person nehmen darf, und macht sie
     * zuständig; null, wenn keiner (mehr) frei ist.
     */
    public function takeNext(User $user, Organization $organization, ?int $teamId = null, ?int $entryTypeId = null): ?DiaryEntry {
        if (! $this->availableFor($user, $organization)) {
            return null;
        }
        $today = Tz::today($organization);
        foreach ($this->candidateIds($user, $organization, $teamId, $entryTypeId) as $id) {
            $taken = DB::transaction(function () use ($id, $user, $organization, $today): ?DiaryEntry {
                $entry = DiaryEntry::query()->whereKey($id)->lockForUpdate()->first();
                if (! $entry instanceof DiaryEntry || ! $this->inStack($entry, $organization, $today) || ! $this->teamAllows($user, $entry)) {
                    return null;
                }
                if (! $this->assignment->reassign($entry, $user)) {
                    return null;
                }
                $entry->record('order.taken', [], $user, extra: [
                    'from_status' => $entry->status->slug(),
                    'to_status' => $entry->status->slug(),
                    'actor_kind' => 'user',
                ]);

                return $entry;
            });
            if ($taken instanceof DiaryEntry) {
                return $taken;
            }
        }

        return null;
    }

    /** Zurück in den Stapel: Zuständigkeit leer, Grund im Journal. */
    public function giveBack(DiaryEntry $entry, User $actor, string $reason): bool {
        return DB::transaction(function () use ($entry, $actor, $reason): bool {
            $locked = DiaryEntry::query()->whereKey($entry->id)->lockForUpdate()->first();
            if (! $locked instanceof DiaryEntry || $locked->assigned_user_id === null || ! in_array($locked->status, self::STACK_STATUSES, true)) {
                return false;
            }
            $previous = (int) $locked->assigned_user_id;
            $locked->forceFill(['assigned_user_id' => null])->save();
            $locked->record('order.returnedToStack', ['reason' => $reason, 'previous_user_id' => $previous], $actor, extra: [
                'from_status' => $locked->status->slug(),
                'to_status' => $locked->status->slug(),
                'actor_kind' => 'user',
            ]);
            $entry->setRawAttributes($locked->getAttributes())->syncOriginal();

            return true;
        });
    }

    /** Darf der Auftrag in den Stapel zurück (offen, nicht in Prüfung, jemand zuständig)? */
    public function canGiveBack(DiaryEntry $entry): bool {
        return $entry->assigned_user_id !== null
            && ! (bool) $entry->is_archived
            && in_array($entry->status, self::STACK_STATUSES, true);
    }

    /**
     * Kandidaten in Stapelreihenfolge; der Test überschreibt das, um einen
     * zweiten Zugriff zwischen Liste und Sperre einzuschieben.
     *
     * @return list<int>
     */
    protected function candidateIds(User $user, Organization $organization, ?int $teamId, ?int $entryTypeId): array {
        return array_values($this->query($user, $organization, $teamId, $entryTypeId)
            ->limit(self::CANDIDATES)
            ->pluck('diary_entries.id')
            ->map(static fn ($id): int => (int) $id)
            ->all());
    }

    /** @return Builder<DiaryEntry> */
    private function base(Organization $organization): Builder {
        return DiaryEntry::query()
            ->where('diary_entries.organization_id', $organization->id)
            ->whereNull('diary_entries.assigned_user_id')
            ->where('diary_entries.is_archived', false)
            ->whereIn('diary_entries.status', array_map(static fn (Status $s): int => $s->value, self::STACK_STATUSES))
            ->withoutParkedAway(Tz::today($organization));
    }

    /**
     * Eintragsarten mit Teamzuordnung nur für Mitglieder dieser Teams; ohne
     * Zuordnung (oder ohne Eintragsart) für alle.
     *
     * @param  Builder<DiaryEntry>  $query
     */
    private function restrictToTeamsOf(Builder $query, User $user, Organization $organization): void {
        $mapped = OrderDistributionTeam::query()->select('entry_type_id')->where('organization_id', $organization->id);
        $mine = OrderDistributionTeam::query()->select('entry_type_id')
            ->where('organization_id', $organization->id)
            ->whereIn('team_id', $this->teamIdsOf($user));
        $query->where(static function (Builder $q) use ($mapped, $mine): void {
            $q->whereNull('diary_entries.entry_type_id')
                ->orWhereNotIn('diary_entries.entry_type_id', $mapped)
                ->orWhereIn('diary_entries.entry_type_id', $mine);
        });
    }

    /**
     * @param  Builder<DiaryEntry>  $query
     * @return Builder<DiaryEntry>
     */
    private function ordered(Builder $query): Builder {
        // Seit wann der Auftrag beginnen kann: letzte eingegangene Unterlage (Feature 211), sonst die Anlage.
        return $query
            ->select('diary_entries.*')
            ->orderByRaw('CASE WHEN ' . self::DEADLINE . ' IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw(self::DEADLINE)
            ->orderByRaw(OrderReadiness::orderExpression())
            ->orderByRaw('COALESCE((SELECT MAX(odr.received_at) FROM order_document_requests odr WHERE odr.diary_entry_id = diary_entries.id), diary_entries.created_at)')
            ->orderBy('diary_entries.id');
    }

    private function inStack(DiaryEntry $entry, Organization $organization, CarbonInterface $today): bool {
        return (int) $entry->organization_id === (int) $organization->id
            && $entry->assigned_user_id === null
            && ! (bool) $entry->is_archived
            && in_array($entry->status, self::STACK_STATUSES, true)
            && ! $entry->isParkedAway($today);
    }

    private function teamAllows(User $user, DiaryEntry $entry): bool {
        if ($entry->entry_type_id === null) {
            return true;
        }
        $teams = OrderDistributionTeam::query()
            ->where('organization_id', $entry->organization_id)
            ->where('entry_type_id', $entry->entry_type_id)
            ->pluck('team_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return $teams === [] || array_intersect($teams, $this->teamIdsOf($user)) !== [];
    }

    /** @return list<int> */
    private function teamIdsOf(User $user): array {
        return array_values($user->teams()->whereNull('teams.archived_at')->pluck('teams.id')->map(static fn ($id): int => (int) $id)->all());
    }
}
