<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarShareController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Calendar;

use App\Enums\Calendar\CalendarShareLevel;
use App\Http\Controllers\Controller;
use App\Models\Calendar\CalendarShare;
use App\Models\Platform\User;
use App\Support\Sqid;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Collection;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Freigaben des eigenen Kalenders an einzelne Personen (Feature 209,
 * MVP-2084). Nur die Person selbst gibt frei, ändert und entzieht — auch ein
 * Admin verwaltet keine fremden Freigaben. Ein Entzug wirkt mit der nächsten
 * Abfrage, es gibt keinen Zwischenspeicher.
 */
class CalendarShareController extends Controller {
    public function index(): View {
        $user = $this->authUser();

        // Erteilte zuerst, darin die neueste oben; erhaltene folgen.
        return view('calendar.shares.index', [
            'shares' => CalendarShare::query()
                ->where(fn (Builder $q) => $q->where('owner_user_id', $user->id)->orWhere('grantee_user_id', $user->id))
                ->with(['owner:id,name,deactivated_at', 'grantee:id,name,deactivated_at'])
                ->orderByRaw('CASE WHEN owner_user_id = ? THEN 0 ELSE 1 END', [$user->id])
                ->orderByDesc('id')
                ->paginate(30)->withQueryString(),
            'me' => $user,
        ]);
    }

    public function create(): View {
        return view('calendar.shares._dialog', ['share' => null, 'candidates' => $this->candidates($this->authUser())]);
    }

    public function store(Request $request): RedirectResponse {
        $user = $this->authUser();
        $data = $request->validate([
            'grantee' => ['required', 'string', 'max:64'],
            'level' => ['required', Rule::enum(CalendarShareLevel::class)],
        ], [], $this->attributes());
        $granteeId = Sqid::decode(User::class, (string) $data['grantee']);
        $grantee = $granteeId !== null ? $this->candidates($user)->firstWhere('id', $granteeId) : null;
        if (! $grantee instanceof User) {
            throw ValidationException::withMessages(['grantee' => __('calendar_sharing.error.grantee')]);
        }

        CalendarShare::query()->create([
            'owner_user_id' => $user->id,
            'grantee_user_id' => $grantee->id,
            'level' => $data['level'],
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return redirect()->toList('calendar.shares.index')->with('success', __('calendar_sharing.flash.shared', ['name' => $grantee->name]));
    }

    public function edit(CalendarShare $share): View {
        $this->authorizeOwner($share);

        return view('calendar.shares._dialog', ['share' => $share->loadMissing('grantee'), 'candidates' => null]);
    }

    public function update(Request $request, CalendarShare $share): RedirectResponse {
        $this->authorizeOwner($share);
        $data = $request->validate(['level' => ['required', Rule::enum(CalendarShareLevel::class)]], [], $this->attributes());

        $share->update(['level' => $data['level'], 'updated_by' => $this->authUser()->id]);

        return redirect()->toList('calendar.shares.index')
            ->with('success', __('calendar_sharing.flash.share_updated', ['name' => (string) $share->grantee?->name]));
    }

    public function destroy(CalendarShare $share): RedirectResponse {
        $this->authorizeOwner($share);
        $name = (string) $share->grantee?->name;
        $share->delete();

        return redirect()->toList('calendar.shares.index')->with('success', __('calendar_sharing.flash.revoked', ['name' => $name]));
    }

    /**
     * Personen der eigenen Organisation ohne Freigabe; keine Kundenkonten, keine deaktivierten.
     *
     * @return Collection<int, User>
     */
    private function candidates(User $user): Collection {
        return User::query()->forOrganization((int) $user->organization_id)
            ->whereKeyNot($user->id)
            ->whereNull('users.deactivated_at')
            ->whereNull('users.customer_id')
            ->whereNotIn('users.id', CalendarShare::query()->where('owner_user_id', $user->id)->select('grantee_user_id'))
            ->orderBy('users.name')
            ->get();
    }

    private function authorizeOwner(CalendarShare $share): void {
        abort_unless((int) $share->owner_user_id === (int) $this->authUser()->id, 404);
    }

    /** @return array<string, string> */
    private function attributes(): array {
        return [
            'grantee' => (string) __('calendar_sharing.field.grantee'),
            'level' => (string) __('calendar_sharing.field.level'),
        ];
    }
}
