{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _document_summary.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kurzfassung eines DMS-Dokuments (Feature 025, MVP-2076). Sehen darf sie, wer das Dokument sieht; erzeugen nur
     mit nutzbarer KI-Fähigkeit. Veraltet (neue Version oder Fassung) bleibt sie mit Hinweis stehen. Variablen: $document. --}}
@php
    $dsCanCreate = app(\App\Services\Ai\Contracts\SuggestionView::class)->capabilityUsable(\App\Services\Ai\Suggestions\DocumentSummaryService::CAPABILITY)
        && $document->currentVersion !== null
        && ! $document->isExcludedFromAi();
    $dsSummary = \App\Models\Ai\DocumentSummary::query()
        ->where('document_id', $document->id)
        ->with(['instructionVersion.instruction', 'creator:id,name'])
        ->first();
    $dsStale = $dsSummary !== null ? app(\App\Services\Ai\Suggestions\DocumentSummaryService::class)->staleReasons($dsSummary, $document) : [];
@endphp

@if ($dsSummary !== null || $dsCanCreate)
    <x-card id="document-summary" :title="__('ai_instructions.summary.title')" icon="summarize">
        @if ($dsCanCreate)
            <x-slot:actions>
                <x-action-form :action="route('ai.assist.summary.document', $document)" class="flex items-center gap-2">
                    <x-ai-instruction-select :capability="\App\Enums\Ai\AiInstructionCapability::Summary" />
                    <x-icon-btn icon="auto_awesome" tone="info" size="sm" type="submit" show-label
                                :title="__('ai_instructions.summary.hint')">{{ $dsSummary === null ? __('ai_instructions.summary.create') : __('ai_instructions.summary.regenerate') }}</x-icon-btn>
                </x-action-form>
            </x-slot:actions>
        @endif

        @if ($dsSummary === null)
            <x-empty-state compact icon="summarize" :title="__('ai_instructions.summary.empty')" />
        @else
            @if ($dsStale !== [])
                <div class="alert alert-warning mb-3 text-sm" role="status" data-document-summary-stale="{{ implode(' ', $dsStale) }}">
                    <x-icon name="update" />
                    <span>
                        @foreach ($dsStale as $dsReason)
                            {{ __('ai_instructions.summary.stale.' . $dsReason) }}
                        @endforeach
                    </span>
                </div>
            @endif
            <p class="whitespace-pre-line text-sm" data-document-summary>{{ $dsSummary->summary }}</p>
            <p class="mt-2 text-xs text-muted">
                {{ __('ai_instructions.summary.meta', ['date' => $dsSummary->updated_at?->fdatetime() ?? '—', 'name' => $dsSummary->creator?->name ?? '—']) }}
                · {{ $dsSummary->instructionVersion !== null ? __('ai_instructions.used', ['label' => $dsSummary->instructionVersion->label()]) : __('ai_instructions.builtin') }}
            </p>
        @endif
    </x-card>
@endif
