{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _since_visit_summary.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kurzfassung von „Neu seit letztem Öffnen“ auf Klick (MVP-2076); nichts wird gespeichert. Logik: resources/js/ai-summary.js.
     Variablen: $subject (Kunde oder Auftrag), $report (SinceVisitReport). --}}
@php
    $svsUrl = match (true) {
        $subject instanceof \App\Models\Customer\Customer => route('ai.assist.summary.since-visit.customer', $subject),
        $subject instanceof \App\Models\Diary\DiaryEntry => route('ai.assist.summary.since-visit.order', $subject),
        default => null,
    };
    $svsUsable = $svsUrl !== null && ! $report->isEmpty()
        && app(\App\Services\Ai\Contracts\SuggestionView::class)->capabilityUsable(\App\Services\Ai\Suggestions\SinceVisitSummaryService::CAPABILITY);
@endphp

@if ($svsUsable)
    <div class="mt-3 space-y-2 border-t border-base-300 pt-3"
         data-ai-summary
         data-url="{{ $svsUrl }}"
         data-choice="{{ $report->choice }}"
         data-text-busy="{{ __('ai_instructions.since_visit.busy') }}"
         data-text-failed="{{ __('ai_instructions.summary.error.failed') }}"
         data-text-builtin="{{ __('ai_instructions.builtin') }}">
        <div class="flex flex-wrap items-center gap-2">
            <x-ai-instruction-select :capability="\App\Enums\Ai\AiInstructionCapability::Summary" />
            <x-button size="sm" tone="outline" icon="auto_awesome" :title="__('ai_instructions.since_visit.hint')" data-ai-summary-trigger>{{ __('ai_instructions.since_visit.action') }}</x-button>
            <span role="status" aria-live="polite" class="text-xs text-muted" data-ai-summary-status></span>
        </div>
        <div class="whitespace-pre-line rounded-box bg-base-200 p-3 text-sm" data-ai-summary-output hidden></div>
        <p class="text-xs text-muted" data-ai-summary-instruction hidden></p>
    </div>
@endif
