{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : party-briefing.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  <x-party-briefing :party="$customer" /> — vermerkt das Öffnen von Kunde bzw.
  Lieferant und öffnet den Tagesdialog (Feature 213, MVP-2054/2055): beim
  ersten Öffnen am Tag, wenn es Hinweise oder Neues gibt, und solange ein
  Stopp-Hinweis heute unbestätigt ist. Ein Folgedialog der Seite hat Vorrang.
--}}
@props(['party'])

@php
    $pbViewer = auth()->user();
    $pbOpen = false;
    if ($pbViewer instanceof \App\Models\Platform\User && \Illuminate\Support\Facades\Gate::allows('viewParty', [\App\Models\Customer\PartyNotice::class, $party])) {
        $pbFirstToday = app(\App\Services\Timeline\SinceVisit\SubjectVisits::class)->record($party, $pbViewer);
        $pbService = app(\App\Services\Customer\Notices\PartyNotices::class);
        $pbNotices = $pbService->activeFor($party, $pbViewer);
        if ($pbService->unacknowledgedStops($pbNotices, $pbViewer)->isNotEmpty()) {
            $pbOpen = true;
        } elseif ($pbFirstToday) {
            $pbSince = app(\App\Services\Timeline\SinceVisit\SinceLastVisit::class);
            $pbOpen = $pbNotices->isNotEmpty() || ($pbSince->supports($party) && ! $pbSince->report($party, $pbViewer)->isEmpty());
        }
    }
@endphp

@if ($pbOpen && ! is_string(session('open_dialog')))
    <a href="{{ route('party-notices.briefing', \App\Services\Customer\Notices\PartyNotices::partyParams($party)) }}" data-entry-modal-autoopen hidden data-party-briefing-open></a>
@endif
