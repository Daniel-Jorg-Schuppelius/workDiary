{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _panel.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Neu seit letztem Öffnen“ als Karte an Kunden-Cockpit und Auftrag (Feature 213, MVP-2055). Variablen: $report (SinceVisitReport),
     $subject (Kunde oder Auftrag, optional: dann mit KI-Kurzfassung auf Klick, MVP-2076). --}}
<x-card as="section" id="since-last-visit" :title="__('since_visit.title')" icon="new_releases" :count="$report->total()" data-since-visit-panel>
    @include('since-visit._report', [
        'report' => $report,
        'inDialog' => false,
        'choiceUrl' => static fn (string $choice): string => request()->fullUrlWithQuery(['news_since' => $choice === \App\Services\Timeline\SinceVisit\SinceLastVisit::CHOICE_VISIT ? null : $choice]) . '#since-last-visit',
    ])
    @isset($subject)
        @include('ai._since_visit_summary', ['subject' => $subject, 'report' => $report])
    @endisset
</x-card>
