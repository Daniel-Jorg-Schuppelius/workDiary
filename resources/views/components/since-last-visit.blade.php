{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : since-last-visit.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  <x-since-last-visit :subject="$diary" /> — vermerkt das Öffnen eines
  Auftrags und zeigt, was seit dem letzten eigenen Öffnen neu ist (Feature 213,
  MVP-2055). Ohne Neues bleibt der Kasten weg, außer eine Tageszahl ist gewählt.
--}}
@props(['subject'])

@php
    $slViewer = auth()->user();
    $slReport = null;
    if ($slViewer instanceof \App\Models\Platform\User && ! $slViewer->isCustomer() && \Illuminate\Support\Facades\Gate::allows('view', $subject)) {
        app(\App\Services\Timeline\SinceVisit\SubjectVisits::class)->record($subject, $slViewer);
        $slReport = app(\App\Services\Timeline\SinceVisit\SinceLastVisit::class)->report($subject, $slViewer, request()->query('news_since'));
    }
@endphp

@if ($slReport !== null && (! $slReport->isEmpty() || $slReport->choice !== \App\Services\Timeline\SinceVisit\SinceLastVisit::CHOICE_VISIT))
    @include('since-visit._panel', ['report' => $slReport, 'subject' => $subject])
@endif
