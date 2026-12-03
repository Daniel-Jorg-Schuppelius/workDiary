<?php
/*
 * Created on   : Wed Apr 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LegacyArchiveController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Legacy\Http\Controllers;

use App\Enums\Vacation\VacationStatus;
use App\Http\Controllers\Controller;
use App\Legacy\Http\Concerns\RequiresLegacyAdmin;
use App\Legacy\Models\{LegacyArchiveDiaryEntry, LegacyArchiveNotdienst, LegacyArchiveOnCall, LegacyUser};
use App\Legacy\Services\{LegacyArchiveService, LegacyWeekCalendarService};
use App\Legacy\Support\LegacyClock;
use App\Legacy\Support\{LegacyRoleResolver, LegacyView};
use App\Models\Absence\Vacation;
use App\Models\Platform\User;
use App\Services\Calendar\HolidayService;
use App\Support\Sqid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LegacyArchiveController extends Controller {
    use RequiresLegacyAdmin;

    private const array SORTABLE_DIARY = [
        'mitarbeiter' => 'user',
        'status' => 'gelesen',
        'von' => 'von',
        'bis' => 'bis',
    ];

    private const array SORTABLE_DUTY = [
        'mitarbeiter' => 'user',
        'von' => 'von',
        'bis' => 'bis',
    ];

    private const array SORTABLE_VACATION = [
        'mitarbeiter' => 'user_id',
        'typ' => 'type',
        'status' => 'status',
        'von' => 'start_date',
        'bis' => 'end_date',
    ];

    public function week(Request $request, LegacyWeekCalendarService $calendar, HolidayService $holidays): View {
        $this->ensureAdmin();

        $weekOffset = (int) $request->query('week', 0);
        $weekDate = trim((string) $request->query('week_date', ''));
        ['monday' => $monday, 'sunday' => $sunday, 'weekOffset' => $weekOffset, 'selectedWeek' => $selectedWeek] = $calendar->resolveWindow($weekOffset, $weekDate);

        $users = $this->legacyUsersForSelect();

        $allEntries = LegacyArchiveDiaryEntry::query()
            ->select(['id', 'user', 'von', 'bis', 'inhalt', 'gelesen', 'aktuell'])
            ->where('bis', '>', $monday->copy()->startOfDay())
            ->where('von', '<', $sunday)
            ->get();

        $oncalls = LegacyArchiveOnCall::query()
            ->select(['id', 'user', 'von', 'bis'])
            ->where('von', '<=', $sunday->toDateString())
            ->where('bis', '>=', $monday->toDateString())
            ->get();

        $notdiensts = LegacyArchiveNotdienst::query()
            ->select(['id', 'user', 'von', 'bis'])
            ->where('von', '<=', $sunday->toDateString())
            ->where('bis', '>=', $monday->toDateString())
            ->get();

        [
            'entriesByUserDay' => $entriesByUserDay,
            'oncallByUserDay' => $oncallByUserDay,
            'notdienstByUserDay' => $notdienstByUserDay,
        ] = $calendar->buildWeekMaps($allEntries, $oncalls, $notdiensts);

        return view(LegacyView::pick($request, 'legacy.archive.week', 'legacy.classic.archive.week'), [
            'users' => $users,
            'monday' => $monday,
            'sunday' => $sunday,
            'weekOffset' => $weekOffset,
            'selectedWeek' => $selectedWeek,
            'days' => collect(range(0, 6))->map(fn($i) => $monday->copy()->addDays($i)),
            'hours' => range(7, 20),
            'entriesByUserDay' => $entriesByUserDay,
            'oncallByUserDay' => $oncallByUserDay,
            'notdienstByUserDay' => $notdienstByUserDay,
            'holidays' => $holidays,
        ]);
    }

    public function index(Request $request): View {
        $legacyUserId = LegacyRoleResolver::resolveLegacyUserId(Auth::user());
        $isAdmin = LegacyRoleResolver::canManage(Auth::user());

        $tab = (string) $request->query('tab', 'auftraege');
        if (! in_array($tab, ['auftraege', 'bereitschaft', 'notdienst', 'urlaub'], true)) {
            $tab = 'auftraege';
        }

        /** @var User $currentUser */
        $currentUser = Auth::user();
        // Admin ODER Buchhaltung dürfen alle Einträge / Urlaube sehen.
        $canViewAll = $currentUser->canViewAllLegacyData();
        $vacationIsAdmin = $canViewAll;

        $statusFilter = (string) $request->query('status', 'all');
        $allowedStatus = ['all', '-1', '1', '2', '3'];
        if (! in_array($statusFilter, $allowedStatus, true)) {
            $statusFilter = 'all';
        }

        $diaryQuery = LegacyArchiveDiaryEntry::query()
            ->select(['id', 'user', 'inhalt', 'von', 'bis', 'gelesen'])
            ->with('mitarbeiter:id,uname');
        $onCallQuery = LegacyArchiveOnCall::query()
            ->select(['id', 'user', 'von', 'bis'])
            ->with('mitarbeiter:id,uname');
        $notdienstQuery = LegacyArchiveNotdienst::query()
            ->select(['id', 'user', 'von', 'bis'])
            ->with('mitarbeiter:id,uname');

        // Urlaub-Archiv: abgelehnt, storniert, oder genehmigt+abgelaufen
        $vacationQuery = Vacation::query()
            ->with('user:id,name')
            ->where(function ($q) {
                $q->whereIn('status', [VacationStatus::Rejected->value, VacationStatus::Cancelled->value])
                    ->orWhere(function ($q2) {
                        $q2->where('status', VacationStatus::Approved->value)
                            ->where('end_date', '<', LegacyClock::today()->toDateString());
                    });
            });

        // Sortierung pro aktivem Tab anwenden (sort/dir aus Query).
        $rawSort = (string) $request->query('sort', '');
        $sortDir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $appliedSort = '';
        $appliedDir = $sortDir;

        $applySort = function (Builder $q, array $map, string $defaultColumn, string $defaultDir) use ($rawSort, $sortDir, &$appliedSort, &$appliedDir): void {
            if ($rawSort !== '' && isset($map[$rawSort])) {
                $q->orderBy($map[$rawSort], $sortDir);
                $appliedSort = $rawSort;
                $appliedDir = $sortDir;
            } else {
                $q->orderBy($defaultColumn, $defaultDir === 'asc' ? 'asc' : 'desc');
                // Default-Spalte als Sort-Key zurückführen für die View.
                $appliedSort = (string) (array_search($defaultColumn, $map, true) ?: 'bis');
                $appliedDir = $defaultDir;
            }
        };

        if ($tab === 'auftraege') {
            $applySort($diaryQuery, self::SORTABLE_DIARY, 'bis', 'desc');
            $onCallQuery->orderByDesc('bis');
            $notdienstQuery->orderByDesc('bis');
            $vacationQuery->orderByDesc('end_date');
        } elseif ($tab === 'bereitschaft') {
            $diaryQuery->orderByDesc('bis');
            $applySort($onCallQuery, self::SORTABLE_DUTY, 'bis', 'desc');
            $notdienstQuery->orderByDesc('bis');
            $vacationQuery->orderByDesc('end_date');
        } elseif ($tab === 'notdienst') {
            $diaryQuery->orderByDesc('bis');
            $onCallQuery->orderByDesc('bis');
            $applySort($notdienstQuery, self::SORTABLE_DUTY, 'bis', 'desc');
            $vacationQuery->orderByDesc('end_date');
        } else { // urlaub
            $diaryQuery->orderByDesc('bis');
            $onCallQuery->orderByDesc('bis');
            $notdienstQuery->orderByDesc('bis');
            $applySort($vacationQuery, self::SORTABLE_VACATION, 'end_date', 'desc');
        }

        if (! $vacationIsAdmin) {
            $vacationQuery->where('user_id', $currentUser->id);
        } elseif ($request->boolean('mine')) {
            $vacationQuery->where('user_id', $currentUser->id);
        }
        if ($request->filled('vtype')) {
            $vacationQuery->where('type', $request->vtype);
        }
        if ($request->filled('vstatus')) {
            $vacationQuery->where('status', $request->vstatus);
        }

        $rawFilterUser = $request->query('user');
        $filterUserId = Sqid::decode(LegacyUser::class, $rawFilterUser);
        if ($filterUserId === null && is_numeric($rawFilterUser)) {
            $filterUserId = (int) $rawFilterUser;
        }

        // Ohne Gesamtsicht nur eigene Einträge — ohne Legacy-Konto (ID ≤ 0) also keine (fail-closed).
        if (! $canViewAll) {
            $diaryQuery->where('user', $legacyUserId);
            $onCallQuery->where('user', $legacyUserId);
            $notdienstQuery->where('user', $legacyUserId);
        } elseif ($canViewAll && $filterUserId !== null) {
            $targetUser = $filterUserId;
            $diaryQuery->where('user', $targetUser);
            $onCallQuery->where('user', $targetUser);
            $notdienstQuery->where('user', $targetUser);
        }

        if ($request->filled('from')) {
            $diaryQuery->whereDate('bis', '>=', $request->from);
            $onCallQuery->whereDate('bis', '>=', $request->from);
            $notdienstQuery->whereDate('bis', '>=', $request->from);
            $vacationQuery->whereDate('end_date', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $diaryQuery->whereDate('bis', '<=', $request->to);
            $onCallQuery->whereDate('bis', '<=', $request->to);
            $notdienstQuery->whereDate('bis', '<=', $request->to);
            $vacationQuery->whereDate('end_date', '<=', $request->to);
        }

        if ($tab === 'auftraege' && $statusFilter !== 'all') {
            $diaryQuery->where('gelesen', (int) $statusFilter);
        }

        $counts = [
            'auftraege' => (clone $diaryQuery)->toBase()->getCountForPagination(),
            'bereitschaft' => (clone $onCallQuery)->toBase()->getCountForPagination(),
            'notdienst' => (clone $notdienstQuery)->toBase()->getCountForPagination(),
            'urlaub' => (clone $vacationQuery)->count(),
        ];

        if ($tab === 'urlaub') {
            $tabKpis = [
                'total' => $counts['urlaub'],
                'rejected' => (clone $vacationQuery)->where('status', VacationStatus::Rejected->value)->count(),
                'cancelled' => (clone $vacationQuery)->where('status', VacationStatus::Cancelled->value)->count(),
                'expired' => (clone $vacationQuery)->where('status', VacationStatus::Approved->value)
                    ->where('end_date', '<', LegacyClock::today()->toDateString())->count(),
            ];
        } else {
            // Per-Tab KPIs (vom aktiven Tab abhängig, Filter wirken mit)
            /** @var Builder<LegacyArchiveDiaryEntry> $diaryQuery */
            /** @var Builder<LegacyArchiveOnCall> $onCallQuery */
            /** @var Builder<LegacyArchiveNotdienst> $notdienstQuery */
            $tabKpis = $this->buildTabKpis($tab, $diaryQuery, $onCallQuery, $notdienstQuery);
        }

        return view('legacy.archive.index', [
            'isAdmin' => $isAdmin,
            'canViewAll' => $canViewAll,
            'vacationIsAdmin' => $vacationIsAdmin,
            'legacyUserId' => $legacyUserId,
            'users' => $this->legacyUsersForSelect(),
            'filters' => $request->only('user', 'from', 'to', 'status', 'vtype', 'vstatus'),
            'tab' => $tab,
            'statusFilter' => $statusFilter,
            'sort' => $appliedSort,
            'dir' => $appliedDir,
            'counts' => $counts,
            'tabKpis' => $tabKpis,
            'diaryEntries' => $diaryQuery->paginate(25, ['*'], 'dpage')->withQueryString(),
            'onCallEntries' => $onCallQuery->paginate(25, ['*'], 'opage')->withQueryString(),
            'notdienstEntries' => $notdienstQuery->paginate(25, ['*'], 'npage')->withQueryString(),
            'vacationEntries' => $vacationQuery->paginate(25, ['*'], 'vpage')->withQueryString(),
        ]);
    }

    public function show(Request $request, LegacyArchiveDiaryEntry $entry): View|Response {
        // Dieselbe Grenze wie in der Liste: fortlaufende IDs dürfen nichts Fremdes öffnen (idor-legacy-1/-3).
        abort_unless(self::mayViewEntry((int) $entry->user), 404);
        $entry->load('mitarbeiter:id,uname');

        if ($request->boolean('dialog')) {
            return response(view('legacy.archive._show_dialog', ['entry' => $entry]));
        }

        return view(LegacyView::pick($request, 'legacy.archive.show', 'legacy.classic.archive.show'), ['entry' => $entry]);
    }

    /** „Löschen von Aufträgen" des Altportals; die neue Ansicht archiviert aus der Archivliste. */
    public function prepare(Request $request): View|RedirectResponse {
        $this->ensureAdmin();
        if (! LegacyView::isClassic($request)) {
            return redirect()->toList('legacy.archive.index');
        }

        return view('legacy.classic.archive.prepare', [
            'users' => $this->legacyUsersForSelect(),
            'writeEnabled' => (bool) config('app.legacy_write_enabled'),
        ]);
    }

    /**
     * @param  Builder<LegacyArchiveDiaryEntry>  $diaryQuery
     * @param  Builder<LegacyArchiveOnCall>  $onCallQuery
     * @param  Builder<LegacyArchiveNotdienst>  $notdienstQuery
     * @return array<string, float|int>
     */
    private function buildTabKpis(string $tab, $diaryQuery, $onCallQuery, $notdienstQuery): array {
        if ($tab === 'auftraege') {
            $base = (clone $diaryQuery);

            return [
                'total' => (clone $base)->toBase()->getCountForPagination(),
                'erledigt' => (clone $base)->where('gelesen', -1)->toBase()->getCountForPagination(),
                'offen' => (clone $base)->where('gelesen', 2)->toBase()->getCountForPagination(),
                'alert' => (clone $base)->where('gelesen', 3)->toBase()->getCountForPagination(),
            ];
        }

        $query = $tab === 'bereitschaft' ? $onCallQuery : $notdienstQuery;
        $base = clone $query;

        $durations = (clone $base)->get(['von', 'bis'])->map(function ($row) {
            if (! $row->von || ! $row->bis) {
                return 0;
            }

            return (int) $row->von->copy()->startOfDay()->diffInDays($row->bis->copy()->startOfDay()) + 1;
        });

        return [
            'total' => (clone $base)->toBase()->getCountForPagination(),
            'longest' => (int) ($durations->max() ?? 0),
            'avg' => $durations->count() > 0 ? round((float) ($durations->avg() ?? 0), 1) : 0,
            'users' => (clone $base)->distinct()->count('user'),
        ];
    }

    public function run(Request $request, LegacyArchiveService $service): RedirectResponse {
        $this->ensureAdmin();

        $rawUser = $request->input('user');
        $targetUser = Sqid::decode(LegacyUser::class, $rawUser);
        if ($targetUser === null && is_numeric($rawUser)) {
            $targetUser = (int) $rawUser;
        }
        $request->merge(['user' => $targetUser]);

        // 0 = alles eines Mitarbeiters, nur mit Mitarbeiter (klassische Ansicht wie im Altportal).
        $data = $request->validate([
            'months' => ['required', 'integer', 'in:0,3,6,9,12'],
            'user' => ['nullable', 'required_if:months,0', 'integer', 'min:4', 'exists:legacy.user,id'],
        ]);

        $result = (int) $data['months'] === 0
            ? $service->archiveAllOfUser((int) $data['user'])
            : $service->archiveOlderThanMonths((int) $data['months'], isset($data['user']) ? (int) $data['user'] : null);

        return redirect()->route(LegacyView::isClassic($request) ? 'legacy.archive.prepare' : 'legacy.archive.index')->with(
            'success',
            'Archivierung abgeschlossen: ' . $result['total'] . ' Datensaetze verschoben (Auftraege ' . $result['diary'] . ', Bereitschaft ' . $result['oncall'] . ', Notdienst ' . $result['notdienst'] . ').'
        );
    }

    /** Gesamtsicht (Legacy-Admin, Buchhaltung, Plattform-Betreiber) oder eigener Eintrag. */
    public static function mayViewEntry(int $entryUserId): bool {
        /** @var User $user */
        $user = Auth::user();
        $legacyUserId = LegacyRoleResolver::resolveLegacyUserId($user);

        return $user->canViewAllLegacyData() || ($legacyUserId > 0 && $entryUserId === $legacyUserId);
    }
}
