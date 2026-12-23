{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : approvals.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Freigaben (Feature 218, MVP-2073): genau die vorgelegte Fassung mit Prüfsumme; freigeben oder fragen. Erwartet: $approvals. --}}
@extends('customer.layout')

@section('content')
    <x-page-toolbar :title="__('portal_flow.approvals.title')" :subtitle="__('portal_flow.approvals.subtitle')" class="mb-4" />

    @error('approval')<div role="alert" class="alert alert-error mb-4 text-sm">{{ $message }}</div>@enderror

    <div class="space-y-3">
        @forelse ($approvals as $approval)
            <x-card>
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <a class="link link-hover inline-flex items-center gap-1 font-medium" href="{{ route('customer.approvals.file', $approval) }}">
                        <x-icon name="description" class="text-base" />{{ $approval->file_name }}
                    </a>
                    <x-status-badge size="xs" :tone="$approval->status->tone()">{{ $approval->status->label() }}</x-status-badge>
                    <span class="ms-auto text-xs text-muted">{{ $approval->created_at?->fdatetime() }}</span>
                </div>
                <x-detail-grid>
                    <x-detail-grid.row :label="__('portal_flow.approvals.order')" :value="$approval->diaryEntry?->title ?: '—'" />
                    <x-detail-grid.row :label="__('portal_flow.approvals.version')" :value="(string) $approval->version_no" />
                    <x-detail-grid.row :label="__('portal_flow.approvals.checksum')" :value="$approval->sha256" class="font-mono break-all" />
                    <x-detail-grid.row :label="__('portal_flow.approvals.note')" :value="$approval->note" class="whitespace-pre-line" />
                    <x-detail-grid.row :label="__('portal_flow.approvals.your_question')" :value="$approval->question" class="whitespace-pre-line" />
                    @if ($approval->decided_at)
                        <x-detail-grid.row :label="__('portal_flow.approvals.decided')">{{ $approval->decided_at->fdatetime() }} · {{ $approval->decider?->name }}</x-detail-grid.row>
                    @endif
                </x-detail-grid>

                @if ($approval->isPending())
                    <div class="mt-3 grid gap-3 md:grid-cols-2">
                        <form method="POST" action="{{ route('customer.approvals.approve', $approval) }}" class="space-y-2">
                            @csrf
                            <x-checkbox-field name="confirm" id="confirm-{{ $approval->sqid }}" value="1" :label="__('portal_flow.approvals.confirm', ['version' => $approval->version_no])" required :with-hidden="false" />
                            <x-button type="submit" tone="primary" size="sm" icon="task_alt"><span>{{ __('portal_flow.approvals.approve') }}</span></x-button>
                        </form>
                        @if ($approval->status === \App\Enums\Diary\DocumentApprovalStatus::Open)
                            <form method="POST" action="{{ route('customer.approvals.ask', $approval) }}" class="space-y-2">
                                @csrf
                                <x-textarea-field name="question" id="question-{{ $approval->sqid }}" :label="__('portal_flow.approvals.question')" rows="2" maxlength="2000" required />
                                <x-button type="submit" tone="ghost" size="sm" icon="help"><span>{{ __('portal_flow.approvals.ask') }}</span></x-button>
                            </form>
                        @endif
                    </div>
                @endif
            </x-card>
        @empty
            <x-empty-state framed icon="task_alt" :title="__('portal_flow.approvals.empty')" :message="__('portal_flow.approvals.empty_hint')" />
        @endforelse
    </div>

    <x-pagination :paginator="$approvals" standing />
@endsection
