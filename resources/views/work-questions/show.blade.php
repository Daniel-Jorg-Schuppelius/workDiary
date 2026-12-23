{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Frage an eine Person (Feature 179, MVP-2057). Variablen: $question, $subject, $subjectUrl, $answers. --}}

@extends('layouts.app')

@section('title', __('work_questions.title'))
@section('nav-title', __('work_questions.title'))

@section('content')
<x-index-page :subtitle="__('work_questions.show.subtitle', ['asker' => $question->asker?->name ?? '—', 'addressee' => $question->addressee?->name ?? '—'])"
              back-route="work-queue.index" :back-label="__('work-queue.title')">
    <x-slot:actions>
        @can('answer', $question)
            <x-icon-btn icon="forward" size="sm"
                        data-entry-modal-trigger
                        :href="route('work-questions.forward.create', $question) . '?dialog=1'"
                        show-label>{{ __('work_questions.action.forward') }}</x-icon-btn>
        @endcan
        @can('withdraw', $question)
            <x-action-form :action="route('work-questions.withdraw', $question)"
                           :confirm="__('work_questions.action.withdraw_confirm')"
                           :confirm-label="__('work_questions.action.withdraw')">
                <x-icon-btn icon="undo" tone="warning" size="sm" type="submit" show-label>{{ __('work_questions.action.withdraw') }}</x-icon-btn>
            </x-action-form>
        @endcan
    </x-slot:actions>

    <div class="grid gap-4 lg:grid-cols-3">
        <x-card class="lg:col-span-2 flex flex-col gap-3">
            <div class="flex items-start justify-between gap-3">
                <h3 class="card-title text-base">{{ __('work_questions.field.question') }}</h3>
                <x-status-badge size="sm" :tone="$question->status->tone()">{{ $question->status->label() }}</x-status-badge>
            </div>
            <p class="whitespace-pre-line break-words" data-question-text>{{ $question->question }}</p>

            <x-detail-grid layout="cells" :cols="2" small-labels>
                <x-detail-grid.row :label="__('work_questions.field.subject')">
                    @if ($subjectUrl !== null)
                        <a href="{{ $subjectUrl }}" class="link link-primary">{{ \App\Services\WorkQueue\Questions\WorkQuestionService::subjectTitle($subject) }}</a>
                    @else
                        {{ \App\Services\WorkQueue\Questions\WorkQuestionService::subjectTitle($subject) }}
                    @endif
                </x-detail-grid.row>
                <x-detail-grid.row :label="__('work_questions.field.asked_at')">{{ $question->created_at?->orgTz()->fdatetime() ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('work_questions.field.asker')">{{ $question->asker?->name ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('work_questions.field.addressee')">{{ $question->addressee?->name ?? '—' }}</x-detail-grid.row>
                @if ($question->isSnoozed(now()))
                    <x-detail-grid.row :label="__('work_questions.field.snoozed_until')">{{ $question->snoozed_until?->orgTz()->fdatetime() }}</x-detail-grid.row>
                @endif
            </x-detail-grid>

            @if ($question->answer_kind !== null)
                <div class="rounded-box border border-base-200 p-3" data-question-answer>
                    <div class="flex items-center gap-2 font-medium">
                        <x-icon :name="$question->answer_kind->icon()" /> {{ $question->answer_kind->label() }}
                        <span class="text-xs font-normal text-muted">· {{ $question->answerer?->name ?? '—' }} · {{ $question->answered_at?->orgTz()->fdatetime() }}</span>
                    </div>
                    @if ($question->answer)
                        <p class="mt-1 whitespace-pre-line break-words">{{ $question->answer }}</p>
                    @endif
                </div>
            @endif
        </x-card>

        <div class="flex flex-col gap-4">
            @can('answer', $question)
                <x-card class="flex flex-col gap-3" data-question-actions>
                    <h3 class="card-title text-base">{{ __('work_questions.show.answer_title') }}</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach ([\App\Enums\WorkQueue\WorkQuestionAnswer::Yes, \App\Enums\WorkQueue\WorkQuestionAnswer::No] as $kind)
                            <x-action-form :action="route('work-questions.answer', $question)">
                                <input type="hidden" name="answer_kind" value="{{ $kind->value }}">
                                <x-icon-btn :icon="$kind->icon()" size="sm" tone="primary" type="submit" show-label>{{ $kind->label() }}</x-icon-btn>
                            </x-action-form>
                        @endforeach
                        <x-action-form :action="route('work-questions.snooze', $question)">
                            <x-icon-btn icon="snooze" size="sm" type="submit" show-label>{{ __('work_questions.action.snooze') }}</x-icon-btn>
                        </x-action-form>
                    </div>
                    <form method="POST" action="{{ route('work-questions.answer', $question) }}" class="space-y-2" data-entry-form>
                        @csrf
                        <input type="hidden" name="answer_kind" value="{{ \App\Enums\WorkQueue\WorkQuestionAnswer::Note->value }}">
                        <x-textarea-field name="answer" id="wq-answer" :label="__('work_questions.field.note')" rows="3" required :value="old('answer')" />
                        <x-button type="submit" size="sm" icon="sticky_note_2">{{ __('work_questions.action.answer_note') }}</x-button>
                    </form>
                    <x-validation-errors />
                </x-card>
            @endcan

            <x-card class="flex flex-col gap-2">
                <h3 class="card-title text-base">{{ __('work_questions.show.history') }}</h3>
                <x-journal :entries="$question->journal" newest-first />
            </x-card>
        </div>
    </div>
</x-index-page>
@endsection
