{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : work-questions.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  <x-work-questions :subject="$diary" /> — Fragen an Personen am Vorgang
  (Feature 179, MVP-2057): Knopf „Frage stellen“, sichtbare Fragen mit Status
  und, für die gefragte Person, Ja/Nein direkt in der Zeile.
--}}
@props(['subject'])

@php
    $wqViewer = auth()->user();
    $wqQuestions = collect();
    $wqCanAsk = false;
    if ($wqViewer instanceof \App\Models\Platform\User && ! $wqViewer->isCustomer()) {
        $wqQuestions = app(\App\Services\WorkQueue\Questions\WorkQuestionService::class)->visibleFor($subject, $wqViewer);
        $wqCanAsk = \Illuminate\Support\Facades\Gate::allows('create', \App\Models\WorkQueue\WorkQuestion::class);
    }
@endphp

@if ($wqCanAsk || $wqQuestions->isNotEmpty())
    <section class="space-y-2" data-work-questions aria-labelledby="work-questions-heading">
        <div class="flex items-center justify-between gap-2">
            <h3 id="work-questions-heading" class="flex items-center gap-1 text-sm font-semibold">
                <x-icon name="contact_support" /> {{ __('work_questions.panel.title') }}
            </h3>
            @if ($wqCanAsk)
                <x-icon-btn icon="add_comment" size="sm"
                            data-entry-modal-trigger
                            :href="route('work-questions.create', ['subject' => \App\Services\WorkQueue\Questions\WorkQuestionService::reference($subject), 'dialog' => 1])"
                            show-label>{{ __('work_questions.panel.ask') }}</x-icon-btn>
            @endif
        </div>

        @if ($wqQuestions->isEmpty())
            <p class="text-sm text-muted">{{ __('work_questions.panel.empty') }}</p>
        @else
            <ul class="divide-y divide-base-200 rounded-box border border-base-200">
                @foreach ($wqQuestions as $wqQuestion)
                    <li class="flex flex-wrap items-start gap-3 px-3 py-2" data-work-question>
                        <x-status-badge size="sm" :tone="$wqQuestion->status->tone()">{{ $wqQuestion->status->label() }}</x-status-badge>
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('work-questions.show', $wqQuestion) }}" class="link link-hover font-medium break-words">{{ \Illuminate\Support\Str::limit($wqQuestion->question, 160) }}</a>
                            <div class="text-xs text-muted">
                                {{ __('work_questions.panel.meta', ['asker' => $wqQuestion->asker?->name ?? '—', 'addressee' => $wqQuestion->addressee?->name ?? '—', 'date' => $wqQuestion->created_at?->orgTz()->fdate() ?? '—']) }}
                            </div>
                            @if ($wqQuestion->answer_kind !== null)
                                <div class="mt-1 text-sm">
                                    <x-icon :name="$wqQuestion->answer_kind->icon()" class="align-middle" />
                                    <span class="font-medium">{{ $wqQuestion->answer_kind->label() }}</span>
                                    @if ($wqQuestion->answer)<span class="break-words"> — {{ $wqQuestion->answer }}</span>@endif
                                    <span class="text-xs text-muted">· {{ $wqQuestion->answerer?->name ?? '—' }}</span>
                                </div>
                            @endif
                        </div>
                        @can('answer', $wqQuestion)
                            <div class="flex shrink-0 items-center gap-1">
                                @foreach ([\App\Enums\WorkQueue\WorkQuestionAnswer::Yes, \App\Enums\WorkQueue\WorkQuestionAnswer::No] as $wqKind)
                                    <x-action-form :action="route('work-questions.answer', $wqQuestion)">
                                        <input type="hidden" name="answer_kind" value="{{ $wqKind->value }}">
                                        <x-icon-btn :icon="$wqKind->icon()" size="sm" type="submit" show-label>{{ $wqKind->label() }}</x-icon-btn>
                                    </x-action-form>
                                @endforeach
                                <x-icon-btn icon="more_horiz" size="sm" :href="route('work-questions.show', $wqQuestion)" :label="__('work_questions.panel.more')" />
                            </div>
                        @endcan
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
