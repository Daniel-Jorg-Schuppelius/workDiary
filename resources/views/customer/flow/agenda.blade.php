{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : agenda.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Was steht an“ (Feature 218, MVP-2072). Erwartet: $deadlines, $appointments, $documents, $approvals, $shows. --}}
@extends('customer.layout')

@section('content')
    <x-page-toolbar :title="__('portal_flow.agenda.title')" :subtitle="__('portal_flow.agenda.subtitle')" class="mb-4" />

    @php($empty = $deadlines === [] && $appointments->isEmpty() && $documents->isEmpty() && $approvals->isEmpty())

    @if ($empty)
        <x-empty-state framed icon="event_available" :title="__('portal_flow.agenda.empty')" :message="__('portal_flow.agenda.empty_hint')" />
    @else
        <div class="grid gap-4 lg:grid-cols-2">
            @if ($approvals->isNotEmpty())
                <x-card :title="__('portal_flow.agenda.approvals')">
                    <ul class="divide-y divide-base-200 text-sm">
                        @foreach ($approvals as $approval)
                            <li class="flex flex-wrap items-center gap-2 py-2">
                                <span class="font-medium">{{ $approval->file_name }}</span>
                                <x-status-badge size="xs" :tone="$approval->status->tone()">{{ $approval->status->label() }}</x-status-badge>
                                <a class="link link-primary ms-auto text-xs" href="{{ route('customer.approvals.index') }}">{{ __('portal_flow.agenda.open') }}</a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            @if ($documents->isNotEmpty())
                <x-card :title="__('portal_flow.agenda.documents')">
                    <ul class="divide-y divide-base-200 text-sm">
                        @foreach ($documents as $position)
                            <li class="flex flex-wrap items-center gap-2 py-2">
                                <span class="font-medium">{{ $position->title }}</span>
                                <span class="text-xs text-muted">{{ $position->diaryEntry?->title }}</span>
                                <a class="link link-primary ms-auto text-xs" href="{{ route('customer.checklist.index') }}">{{ __('portal_flow.agenda.upload') }}</a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            @if ($deadlines !== [])
                <x-card :title="__('portal_flow.agenda.deadlines')">
                    <ul class="divide-y divide-base-200 text-sm">
                        @foreach ($deadlines as $deadline)
                            <li class="flex flex-wrap items-center gap-2 py-2">
                                <span class="whitespace-nowrap font-mono text-xs">{{ $deadline['due_on']->fdate() }}</span>
                                <span class="font-medium">{{ $deadline['label'] }}</span>
                                <span class="text-xs text-muted">{{ $deadline['period'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            @if ($appointments->isNotEmpty())
                <x-card :title="__('portal_flow.agenda.appointments')">
                    <ul class="divide-y divide-base-200 text-sm">
                        @foreach ($appointments as $appointment)
                            <li class="flex flex-wrap items-center gap-2 py-2">
                                <span class="whitespace-nowrap font-mono text-xs">{{ $appointment->start_at?->fdatetime() }}</span>
                                <span class="font-medium">{{ $appointment->service_label ?: __('portal_flow.agenda.appointment') }}</span>
                                @if ($appointment->location)<span class="text-xs text-muted">{{ $appointment->location }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>
    @endif
@endsection
