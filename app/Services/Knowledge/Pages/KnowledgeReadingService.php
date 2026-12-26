<?php
/*
 * Created on   : Thu Nov 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeReadingService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Knowledge\Pages;

use App\Enums\Knowledge\{KnowledgeAudienceKind, KnowledgePageStatus};
use App\Models\Knowledge\{KnowledgePage, KnowledgePageAssignment, KnowledgePageRead, KnowledgePageVersion};
use App\Models\Platform\{Organization, User};
use App\Support\Tz;
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pflichtlektüre mit Lesebestätigung je Fassung (Feature 191, MVP-1666).
 *
 * Bestätigt wird immer die freigegebene Fassung, und zwar nur, solange die
 * Seite gilt. Eine neu freigegebene Fassung verlangt eine neue Bestätigung —
 * wie die Kenntnisnahme in der Personalakte. Wer eine Seite lesen muss, ergibt
 * sich aus den Zuordnungen (alle, Rolle, Team, Person) und dem Leserecht des
 * Bereichs; ehemalige und Portal-Konten fallen heraus.
 *
 * Frist (MVP-2077): Eine Zuordnung mit `due_days` verlangt die Bestätigung
 * binnen so vieler Tage nach der Zuweisung bzw. nach der Freigabe der
 * aktuellen Fassung — es zählt der spätere Ortstag. Gilt eine Seite über
 * mehrere Zuordnungen mit Frist, gilt die früheste. Überfällig ist eine
 * Lektüre erst, wenn der Fälligkeitstag vorbei ist ({@see Tz::isDayOver()}).
 */
final class KnowledgeReadingService {
    public function __construct(private readonly KnowledgePageAccess $access) {}

    /** `$dueDays` null lässt die Frist einer bestehenden Zuordnung stehen. */
    public function assign(KnowledgePage $page, User $actor, KnowledgeAudienceKind $kind, ?string $roleName, ?int $teamId, ?int $userId, bool $onboarding, ?int $dueDays = null): KnowledgePageAssignment {
        $attributes = [
            'knowledge_page_id' => $page->id,
            'kind' => $kind->value,
            'role_name' => $kind === KnowledgeAudienceKind::Role ? $roleName : null,
            'team_id' => $kind === KnowledgeAudienceKind::Team ? $teamId : null,
            'user_id' => $kind === KnowledgeAudienceKind::User ? $userId : null,
        ];
        $existing = KnowledgePageAssignment::query()->where($attributes)->first();
        if ($existing instanceof KnowledgePageAssignment) {
            $changes = ['is_onboarding' => $onboarding || $existing->is_onboarding];
            if ($dueDays !== null && $dueDays !== $existing->due_days) {
                $changes['due_days'] = $dueDays;
                $page->audit('knowledge_page.due_changed', ['kind' => $kind->value, 'role' => $attributes['role_name'], 'team_id' => $attributes['team_id'], 'user_id' => $attributes['user_id'], 'due_days' => $dueDays]);
            }
            $existing->forceFill($changes)->save();

            return $existing;
        }
        $assignment = KnowledgePageAssignment::query()->create([
            ...$attributes,
            'organization_id' => $page->organization_id,
            'is_onboarding' => $onboarding,
            'due_days' => $dueDays,
            'created_by' => $actor->id,
        ]);
        $page->audit('knowledge_page.assigned', ['kind' => $kind->value, 'role' => $attributes['role_name'], 'team_id' => $attributes['team_id'], 'user_id' => $attributes['user_id'], 'onboarding' => $onboarding, 'due_days' => $dueDays]);

        return $assignment;
    }

    public function unassign(KnowledgePageAssignment $assignment): void {
        $page = $assignment->page;
        $assignment->delete();
        $page?->audit('knowledge_page.unassigned', ['kind' => $assignment->kind->value, 'role' => $assignment->role_name, 'team_id' => $assignment->team_id, 'user_id' => $assignment->user_id]);
    }

    /**
     * Wer die Seite lesen muss — nur interne, aktive Mitglieder mit Leserecht
     * auf den Bereich.
     *
     * @return Collection<int, User>
     */
    public function requiredReaders(KnowledgePage $page): Collection {
        $assignments = $page->relationLoaded('assignments') ? $page->assignments : $page->assignments()->get();
        if ($assignments->isEmpty()) {
            return new Collection();
        }
        $organizationId = (int) $page->organization_id;
        $query = $this->members($organizationId);
        if (! $assignments->contains(static fn (KnowledgePageAssignment $a): bool => $a->kind === KnowledgeAudienceKind::All)) {
            $roles = array_values(array_map('strval', $assignments->where('kind', KnowledgeAudienceKind::Role)->pluck('role_name')->filter()->all()));
            $teams = $assignments->where('kind', KnowledgeAudienceKind::Team)->pluck('team_id')->filter()->values()->all();
            $users = $assignments->where('kind', KnowledgeAudienceKind::User)->pluck('user_id')->filter()->values()->all();
            $query->where(function (Builder $match) use ($roles, $teams, $users, $organizationId): void {
                $match->whereIn('users.id', $users === [] ? [0] : $users);
                if ($teams !== []) {
                    $match->orWhereHas('teams', static fn (Builder $team) => $team->whereIn('teams.id', $teams));
                }
                if ($roles !== []) {
                    $match->orWhereIn('users.id', $this->userIdsWithRoles($roles, $organizationId));
                }
            });
        }

        return $query->orderBy('name')->get()
            ->filter(fn (User $user): bool => $this->access->canReadSpace($user, (int) $page->knowledge_space_id))
            ->values();
    }

    /** Gilt die Seite für diese Person als Pflichtlektüre? */
    public function isRequiredFor(KnowledgePage $page, User $user): bool {
        return ! $user->isCustomer()
            && array_key_exists((int) $page->id, $this->assignedPages($user))
            && $this->access->canReadSpace($user, (int) $page->knowledge_space_id);
    }

    public function hasConfirmedCurrent(KnowledgePage $page, User $user): bool {
        return $page->approved_version !== null && KnowledgePageRead::query()
            ->where('knowledge_page_id', $page->id)
            ->where('version', $page->approved_version)
            ->where('user_id', $user->id)
            ->exists();
    }

    /** Lesebestätigung der freigegebenen Fassung. */
    public function confirm(KnowledgePage $page, User $user): KnowledgePageRead {
        if ($page->approved_version === null || $page->status !== KnowledgePageStatus::Valid) {
            throw ValidationException::withMessages(['page' => (string) __('knowledge_pages.reading.error.not_valid')]);
        }
        $version = KnowledgePageVersion::query()
            ->where('knowledge_page_id', $page->id)
            ->where('version', $page->approved_version)
            ->firstOrFail();

        return DB::transaction(static function () use ($page, $user, $version): KnowledgePageRead {
            $read = KnowledgePageRead::query()->firstOrCreate(
                ['knowledge_page_id' => $page->id, 'version' => $version->version, 'user_id' => $user->id],
                ['organization_id' => $page->organization_id, 'knowledge_page_version_id' => $version->id, 'confirmed_at' => CarbonImmutable::now()],
            );

            return $read;
        });
    }

    /**
     * Offene Pflichtlektüre einer Person: gültige Seiten, deren freigegebene
     * Fassung sie noch nicht bestätigt hat — Einarbeitung zuerst.
     *
     * @return list<array{page: KnowledgePage, onboarding: bool, confirmed_version: int|null, due_on: CarbonImmutable|null, overdue: bool}>
     */
    public function openFor(User $user): array {
        $assigned = $this->assignedPages($user);
        if ($assigned === []) {
            return [];
        }
        $rows = array_map(static fn (array $row): bool => $row['onboarding'], $assigned);
        $organization = $this->organizationOf($user);
        $pages = $this->access->scope(KnowledgePage::query(), $user)
            ->whereKey(array_keys($rows))
            ->where('status', KnowledgePageStatus::Valid->value)
            ->whereNotNull('approved_version')
            ->with(['space:id,title'])
            ->orderBy('title')
            ->get();
        $confirmed = KnowledgePageRead::query()
            ->where('user_id', $user->id)
            ->whereIn('knowledge_page_id', $pages->modelKeys())
            ->get(['knowledge_page_id', 'version'])
            ->groupBy('knowledge_page_id')
            ->map(static fn ($reads): int => (int) $reads->max('version'));

        $open = [];
        foreach ($pages as $page) {
            $last = $confirmed->get($page->id);
            if ($last !== null && $last >= (int) $page->approved_version) {
                continue;
            }
            $dueOn = $this->earliestDue($page, $assigned[$page->id]['assignments'], $organization);
            $open[] = [
                'page' => $page,
                'onboarding' => $rows[$page->id],
                'confirmed_version' => $last,
                'due_on' => $dueOn,
                'overdue' => Tz::isDayOver($dueOn, $organization),
            ];
        }
        usort($open, static fn (array $a, array $b): int => [$b['overdue'], $b['onboarding'], $a['page']->title] <=> [$a['overdue'], $a['onboarding'], $b['page']->title]);

        return $open;
    }

    /**
     * Einarbeitungsliste der Person: alle Seiten ihrer Pflichtlektüre mit
     * Einarbeitungsvermerk, gelesen oder nicht.
     *
     * @return list<array{page: KnowledgePage, confirmed: bool}>
     */
    public function onboardingFor(User $user): array {
        $ids = array_keys(array_filter($this->assignedPages($user), static fn (array $row): bool => $row['onboarding']));
        if ($ids === []) {
            return [];
        }
        $pages = $this->access->scope(KnowledgePage::query(), $user)
            ->whereKey($ids)
            ->whereNotNull('approved_version')
            ->orderBy('title')
            ->get();
        $reads = KnowledgePageRead::query()->where('user_id', $user->id)->whereIn('knowledge_page_id', $pages->modelKeys())
            ->get(['knowledge_page_id', 'version']);

        return array_values($pages->map(static fn (KnowledgePage $page): array => [
            'page' => $page,
            'confirmed' => $reads->contains(static fn (KnowledgePageRead $read): bool => (int) $read->knowledge_page_id === (int) $page->id && $read->version >= (int) $page->approved_version),
        ])->all());
    }

    /**
     * Übersicht für Verantwortliche: wer welche Fassung bestätigt hat.
     *
     * @return list<array{user: User, version: int|null, confirmed_at: \Illuminate\Support\Carbon|null, current: bool, due_on: CarbonImmutable|null, overdue: bool}>
     */
    public function overview(KnowledgePage $page): array {
        $readers = $this->requiredReaders($page);
        $organization = Organization::query()->find($page->organization_id);
        $dues = $this->dueDates($page, $readers, $organization);
        $latest = KnowledgePageRead::query()
            ->where('knowledge_page_id', $page->id)
            ->whereIn('user_id', $readers->modelKeys())
            ->orderByDesc('version')
            ->get()
            ->unique('user_id')
            ->keyBy('user_id');

        $rows = [];
        foreach ($readers as $reader) {
            $read = $latest->get($reader->id);
            $current = $read !== null && $page->approved_version !== null && $read->version >= $page->approved_version;
            $dueOn = $current ? null : ($dues[(int) $reader->id] ?? null);
            $rows[] = [
                'user' => $reader,
                'version' => $read?->version,
                'confirmed_at' => $read?->confirmed_at,
                'current' => $current,
                'due_on' => $dueOn,
                'overdue' => $this->counts($page) && Tz::isDayOver($dueOn, $organization),
            ];
        }

        return $rows;
    }

    /**
     * Überfällige Pflichtlektüre für Verantwortliche (MVP-2077): je Seite, die
     * die Person verwalten darf (Recht der Übersicht „wer hat welche Fassung
     * bestätigt“), wer die freigegebene Fassung nach Ablauf der Frist noch
     * nicht bestätigt hat — die ältesten Fristen zuerst.
     *
     * @return list<array{page: KnowledgePage, user: User, due_on: CarbonImmutable, version: int|null}>
     */
    public function overdueFor(User $viewer): array {
        $organization = $this->organizationOf($viewer);
        $gate = Gate::forUser($viewer);
        $rows = [];
        foreach ($this->pagesWithDeadline((int) $viewer->organization_id) as $page) {
            if (! $gate->allows('manage', $page)) {
                continue;
            }
            foreach ($this->overdueReaders($page, $organization) as $row) {
                $rows[] = ['page' => $page, ...$row];
            }
        }
        usort($rows, static fn (array $a, array $b): int => [$a['due_on']->toDateString(), $a['page']->title, $a['user']->name] <=> [$b['due_on']->toDateString(), $b['page']->title, $b['user']->name]);

        return $rows;
    }

    /**
     * Wer die freigegebene Fassung bis zum Stichtag nicht bestätigt hat:
     * `$until` null = überfällig (Fälligkeitstag vorbei), sonst fällig bis
     * einschließlich dieses Ortstags (Erinnerung am Fälligkeitstag).
     *
     * @return list<array{user: User, due_on: CarbonImmutable, version: int|null}>
     */
    public function overdueReaders(KnowledgePage $page, ?Organization $organization, ?CarbonImmutable $until = null): array {
        if (! $this->counts($page)) {
            return [];
        }
        $readers = $this->requiredReaders($page);
        $dues = $this->dueDates($page, $readers, $organization);
        if ($dues === []) {
            return [];
        }
        $latest = KnowledgePageRead::query()
            ->where('knowledge_page_id', $page->id)
            ->whereIn('user_id', array_keys($dues))
            ->get(['user_id', 'version'])
            ->groupBy('user_id')
            ->map(static fn ($reads): int => (int) $reads->max('version'));

        $rows = [];
        foreach ($readers as $reader) {
            $dueOn = $dues[(int) $reader->id] ?? null;
            if ($dueOn === null) {
                continue;
            }
            $confirmed = $latest->get($reader->id);
            if ($confirmed !== null && $confirmed >= (int) $page->approved_version) {
                continue;
            }
            $reached = $until === null ? Tz::isDayOver($dueOn, $organization) : $dueOn->toDateString() <= $until->toDateString();
            if ($reached) {
                $rows[] = ['user' => $reader, 'due_on' => $dueOn, 'version' => $confirmed];
            }
        }

        return $rows;
    }

    /**
     * Gültige, freigegebene Seiten der Organisation mit mindestens einer
     * befristeten Zuordnung.
     *
     * @return Collection<int, KnowledgePage>
     */
    public function pagesWithDeadline(int $organizationId): Collection {
        return KnowledgePage::query()->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('organization_id', $organizationId)
            ->where('status', KnowledgePageStatus::Valid->value)
            ->whereNotNull('approved_version')
            ->whereHas('assignments', static fn (Builder $assignment) => $assignment->whereNotNull('due_days'))
            ->with('assignments')
            ->orderBy('title')
            ->get();
    }

    /**
     * Fälligkeitstag je Leser: früheste Frist der Zuordnungen, die ihn treffen.
     *
     * @param  Collection<int, User>  $readers
     * @return array<int, CarbonImmutable>
     */
    public function dueDates(KnowledgePage $page, Collection $readers, ?Organization $organization): array {
        $assignments = ($page->relationLoaded('assignments') ? $page->assignments : $page->assignments()->get())
            ->filter(static fn (KnowledgePageAssignment $assignment): bool => $assignment->due_days !== null);
        if ($assignments->isEmpty() || $readers->isEmpty()) {
            return [];
        }
        $readerIds = array_values(array_map('intval', $readers->modelKeys()));
        $dues = [];
        foreach ($assignments as $assignment) {
            $dueOn = $this->dueFrom($page, $assignment->due_days, $assignment->created_at, $organization);
            if ($dueOn === null) {
                continue;
            }
            foreach (array_intersect($this->coveredUserIds($assignment, $readerIds), $readerIds) as $userId) {
                if (! isset($dues[$userId]) || $dueOn->lt($dues[$userId])) {
                    $dues[$userId] = $dueOn;
                }
            }
        }

        return $dues;
    }

    /**
     * Fälligkeitstag einer Zuordnung: Ortstag der Zuweisung bzw. der Freigabe
     * der aktuellen Fassung — der spätere — plus Frist.
     */
    public function dueFrom(KnowledgePage $page, ?int $dueDays, ?CarbonInterface $assignedAt, ?Organization $organization): ?CarbonImmutable {
        if ($dueDays === null || $page->approved_at === null || $assignedAt === null) {
            return null;
        }
        $assigned = Tz::day($assignedAt, $organization);
        $approved = Tz::day($page->approved_at, $organization);

        return ($assigned->gt($approved) ? $assigned : $approved)->addDays($dueDays);
    }

    /** Nur gültige, freigegebene Seiten haben eine Frist — eine veraltete Seite lässt sich nicht bestätigen. */
    private function counts(KnowledgePage $page): bool {
        return $page->status === KnowledgePageStatus::Valid && $page->approved_version !== null && ! $page->trashed();
    }

    /**
     * @param  list<array{due_days: int|null, created_at: CarbonInterface|null}>  $assignments
     */
    private function earliestDue(KnowledgePage $page, array $assignments, ?Organization $organization): ?CarbonImmutable {
        $earliest = null;
        foreach ($assignments as $row) {
            $dueOn = $this->dueFrom($page, $row['due_days'], $row['created_at'], $organization);
            if ($dueOn !== null && ($earliest === null || $dueOn->lt($earliest))) {
                $earliest = $dueOn;
            }
        }

        return $earliest;
    }

    /**
     * Wen eine Zuordnung trifft — beschränkt auf die übergebenen Leser.
     *
     * @param  list<int>  $readerIds
     * @return list<int>
     */
    private function coveredUserIds(KnowledgePageAssignment $assignment, array $readerIds): array {
        return match ($assignment->kind) {
            KnowledgeAudienceKind::All => $readerIds,
            KnowledgeAudienceKind::User => $assignment->user_id !== null ? [(int) $assignment->user_id] : [],
            KnowledgeAudienceKind::Team => $assignment->team_id === null ? [] : array_values(array_map('intval', User::query()
                ->whereIn('users.id', $readerIds)
                ->whereHas('teams', static fn (Builder $team) => $team->where('teams.id', $assignment->team_id))
                ->pluck('users.id')
                ->all())),
            KnowledgeAudienceKind::Role => $assignment->role_name === null ? [] : $this->userIdsWithRoles([(string) $assignment->role_name], (int) $assignment->organization_id),
        };
    }

    private function organizationOf(User $user): ?Organization {
        return $user->relationLoaded('organization') ? $user->organization : Organization::query()->find($user->organization_id);
    }

    /**
     * Zugeordnete Seiten der Person: Seiten-ID → Einarbeitung ja/nein und die
     * Zuordnungen, die sie treffen (für die Frist).
     *
     * @return array<int, array{onboarding: bool, assignments: list<array{due_days: int|null, created_at: CarbonInterface|null}>}>
     */
    private function assignedPages(User $user): array {
        $roles = $this->access->roleNames($user);
        $teams = $this->access->teamIds($user);
        $assignments = KnowledgePageAssignment::query()
            ->where('organization_id', $user->organization_id)
            ->where(static function (Builder $match) use ($user, $roles, $teams): void {
                $match->where('kind', KnowledgeAudienceKind::All->value)
                    ->orWhere(static fn (Builder $q) => $q->where('kind', KnowledgeAudienceKind::User->value)->where('user_id', $user->id));
                if ($teams !== []) {
                    $match->orWhere(static fn (Builder $q) => $q->where('kind', KnowledgeAudienceKind::Team->value)->whereIn('team_id', $teams));
                }
                if ($roles !== []) {
                    $match->orWhere(static fn (Builder $q) => $q->where('kind', KnowledgeAudienceKind::Role->value)->whereIn('role_name', $roles));
                }
            })
            ->get(['knowledge_page_id', 'is_onboarding', 'due_days', 'created_at']);

        $pages = [];
        foreach ($assignments as $assignment) {
            $id = (int) $assignment->knowledge_page_id;
            $pages[$id] ??= ['onboarding' => false, 'assignments' => []];
            $pages[$id]['onboarding'] = $pages[$id]['onboarding'] || $assignment->is_onboarding;
            $pages[$id]['assignments'][] = ['due_days' => $assignment->due_days, 'created_at' => $assignment->created_at];
        }

        return $pages;
    }

    /** @return Builder<User> interne, aktive Mitglieder der Organisation */
    private function members(int $organizationId): Builder {
        return User::query()->forOrganization($organizationId)
            ->whereNull('customer_id')
            ->whereNull('deactivated_at');
    }

    /**
     * @param  list<string>  $roles
     * @return list<int>
     */
    private function userIdsWithRoles(array $roles, int $organizationId): array {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($organizationId);
        try {
            return array_values(array_map('intval', $this->members($organizationId)
                ->whereHas('roles', static fn (Builder $role) => $role->whereIn('name', $roles))
                ->pluck('users.id')
                ->all()));
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
    }
}
