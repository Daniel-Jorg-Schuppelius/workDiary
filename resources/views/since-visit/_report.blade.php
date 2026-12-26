{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _report.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Neu seit letztem Öffnen“ (Feature 213, MVP-2055): Bezugspunkt, Wahl des Zeitraums und Bereiche; lange Bereiche
     zugeklappt. Variablen: $report (SinceVisitReport), $choiceUrl (Closure: Wahl → Adresse), $inDialog (bool). --}}
@php
    $sinceLabel = match ($report->basis) {
        'visit' => __('since_visit.basis.visit', ['date' => \App\Support\CarbonFmt::fdatetime($report->since)]),
        'order' => __('since_visit.basis.order', ['date' => \App\Support\CarbonFmt::fdate(\App\Support\CarbonFmt::orgTz($report->since))]),
        'days' => __('since_visit.basis.days', ['days' => (int) $report->choice]),
        default => __('since_visit.basis.default', ['days' => 90]),
    };
    $choices = [\App\Services\Timeline\SinceVisit\SinceLastVisit::CHOICE_VISIT => __('since_visit.choice.visit')];
    foreach (\App\Services\Timeline\SinceVisit\SinceLastVisit::CHOICE_DAYS as $days) {
        $choices[(string) $days] = __('since_visit.choice.days', ['days' => $days]);
    }
@endphp

<div class="space-y-3" data-since-visit>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm font-medium" data-since-visit-basis="{{ $report->basis }}">{{ $sinceLabel }}</p>
        <nav class="flex flex-wrap items-center gap-1" aria-label="{{ __('since_visit.choice.label') }}">
            @foreach ($choices as $choice => $label)
                @if ($inDialog)
                    <x-icon-btn size="xs" :tone="$report->choice === (string) $choice ? 'primary' : 'ghost'" data-entry-modal-trigger
                                :href="$choiceUrl((string) $choice)" :aria-current="$report->choice === (string) $choice ? 'true' : null" show-label>{{ $label }}</x-icon-btn>
                @else
                    <x-icon-btn size="xs" :tone="$report->choice === (string) $choice ? 'primary' : 'ghost'"
                                :href="$choiceUrl((string) $choice)" :aria-current="$report->choice === (string) $choice ? 'true' : null" show-label>{{ $label }}</x-icon-btn>
                @endif
            @endforeach
        </nav>
    </div>

    @if ($report->isEmpty())
        <x-empty-state compact icon="new_releases" :title="__('since_visit.empty')" />
    @else
        @foreach ($report->groups as $group)
            <details class="rounded-box border border-base-300" data-since-visit-group="{{ $group->key }}" @if (! $group->collapsed()) open @endif>
                <summary class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm font-medium">
                    <x-icon :name="$group->icon" class="text-muted" />
                    <span>{{ $group->label }}</span>
                    <span class="font-normal text-muted">({{ $group->total }})</span>
                </summary>
                <div class="border-t border-base-300 px-3 py-3">
                    @include('timeline._items', ['items' => $group->items])
                    @if ($group->hiddenCount() > 0)
                        <p class="mt-2 text-xs text-muted">{{ __('since_visit.more', ['count' => $group->hiddenCount()]) }}</p>
                    @endif
                </div>
            </details>
        @endforeach
        <p class="text-xs text-muted">{{ __('since_visit.own_hidden') }}</p>
    @endif
</div>
