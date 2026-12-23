<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyNoticeController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Enums\Customer\PartyNoticeLevel;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Customer\PartyNotice;
use App\Services\Customer\Notices\PartyNotices;
use App\Services\Timeline\SinceVisit\SinceLastVisit;
use App\Support\{MorphMap, Sqid, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Hinweise an Kunde und Lieferant (Feature 213, MVP-2054): pflegen im Dialog,
 * „Verstanden“ für Stopp-Hinweise und der Tagesdialog mit Hinweisen und
 * „Neu seit letztem Öffnen“ (MVP-2055). Die Partei kommt als Morph-Alias
 * (`party_type`) und Sqid (`party`).
 */
class PartyNoticeController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly PartyNotices $notices,
        private readonly SinceLastVisit $sinceLastVisit,
    ) {}

    public function create(Request $request): View {
        $party = $this->party($request);
        Gate::authorize('create', [PartyNotice::class, $party]);

        return view('party-notices._form_dialog', ['party' => $party, 'notice' => null, 'acknowledgements' => collect()]);
    }

    public function store(Request $request): RedirectResponse {
        $party = $this->party($request);
        Gate::authorize('create', [PartyNotice::class, $party]);
        $data = $this->validated($request);
        $this->notices->create($party, $data['level'], $data['body'], $data['valid_until'], $this->authUser());

        return back()->with('success', __('party_notice.flash.created'));
    }

    public function edit(PartyNotice $partyNotice): View {
        $this->assertSameOrganization($partyNotice);
        Gate::authorize('update', $partyNotice);

        return view('party-notices._form_dialog', [
            'party' => $partyNotice->party,
            'notice' => $partyNotice,
            'acknowledgements' => $this->notices->acknowledgements($partyNotice),
        ]);
    }

    public function update(Request $request, PartyNotice $partyNotice): RedirectResponse {
        $this->assertSameOrganization($partyNotice);
        Gate::authorize('update', $partyNotice);
        $data = $this->validated($request);
        $this->notices->update($partyNotice, $data['level'], $data['body'], $data['valid_until'], $this->authUser());

        return back()->with('success', __('party_notice.flash.updated'));
    }

    public function destroy(PartyNotice $partyNotice): RedirectResponse {
        $this->assertSameOrganization($partyNotice);
        Gate::authorize('delete', $partyNotice);
        $partyNotice->delete();

        return back()->with('success', __('party_notice.flash.deleted'));
    }

    /** „Verstanden“ für alle heute offenen Stopp-Hinweise der Partei. */
    public function acknowledge(Request $request): RedirectResponse {
        $party = $this->party($request);
        Gate::authorize('viewParty', [PartyNotice::class, $party]);
        $count = $this->notices->acknowledge($party, $this->authUser());

        return $count > 0 ? back()->with('success', __('party_notice.flash.acknowledged')) : back();
    }

    /** Tagesdialog: gültige Hinweise und, beim Kunden, „Neu seit letztem Öffnen“. */
    public function briefing(Request $request): View {
        $party = $this->party($request);
        Gate::authorize('viewParty', [PartyNotice::class, $party]);
        $viewer = $this->authUser();
        $notices = $this->notices->activeFor($party, $viewer);

        return view('party-notices._briefing_dialog', [
            'party' => $party,
            'notices' => $notices,
            'openStops' => $this->notices->unacknowledgedStops($notices, $viewer),
            'acknowledged' => $this->notices->acknowledgedToday($notices, $viewer),
            'report' => $this->sinceLastVisit->supports($party) ? $this->sinceLastVisit->report($party, $viewer, $request->query('news_since')) : null,
        ]);
    }

    /** Abgelaufene Hinweise — nur in der Pflege sichtbar. */
    public function expired(Request $request): View {
        $party = $this->party($request);
        Gate::authorize('create', [PartyNotice::class, $party]);

        return view('party-notices._expired_dialog', ['party' => $party, 'notices' => $this->notices->expiredFor($party)]);
    }

    private function party(Request $request): Model {
        $class = MorphMap::classFor($request->string('party_type')->toString());
        abort_unless($class !== null && in_array($class, PartyNotices::PARTIES, true), 404);
        $party = $class::query()->find(Sqid::decodeOrAbort($class, (string) $request->input('party')));
        abort_unless($party instanceof Model, 404);
        $this->assertSameOrganization($party);

        return $party;
    }

    /** @return array{level: PartyNoticeLevel, body: string, valid_until: CarbonImmutable|null} */
    private function validated(Request $request): array {
        $data = $request->validate([
            'level' => ['required', Rule::enum(PartyNoticeLevel::class)],
            'body' => ['required', 'string', 'max:1000'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:' . Tz::today()->toDateString()],
        ]);

        return [
            'level' => PartyNoticeLevel::from((string) $data['level']),
            'body' => (string) $data['body'],
            'valid_until' => isset($data['valid_until']) && $data['valid_until'] !== '' ? CarbonImmutable::parse((string) $data['valid_until'], 'UTC') : null,
        ];
    }
}
