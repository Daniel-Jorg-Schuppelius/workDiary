{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : return.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- „Während Sie weg waren“ (Feature 202, MVP-2056). Variablen: $delegation, $since (Beginn der Vertretung, UTC),
     $subjects (Vorgänge mit title, url, context, status_label, status_tone, groups). --}}

@extends('layouts.app')

@section('title', __('handover.return.title'))
@section('nav-title', __('handover.return.title'))

@section('content')
<x-index-page :subtitle="__('handover.return.subtitle', ['deputy' => $delegation->deputy?->name ?? '—', 'date' => \App\Support\CarbonFmt::fdate(\App\Support\CarbonFmt::orgTz($since))])"
              back-route="work-queue.index" :back-label="__('work-queue.title')">
    <p class="text-sm text-muted">{{ __('handover.return.intro') }}</p>

    @if ($subjects === [])
        <x-empty-state framed icon="beach_access" :title="__('handover.return.empty')" />
    @else
        <div class="flex flex-col gap-4" data-return-summary>
            @foreach ($subjects as $subject)
                <x-card as="section" data-return-subject>
                    <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="text-base font-semibold">
                            <a href="{{ $subject['url'] }}" class="link link-hover">{{ $subject['title'] }}</a>
                            <x-status-badge size="sm" :tone="$subject['status_tone']" class="ml-1 align-middle">{{ $subject['status_label'] }}</x-status-badge>
                        </h2>
                        @if ($subject['context'] !== null)
                            <span class="text-sm text-muted">{{ $subject['context'] }}</span>
                        @endif
                    </div>
                    @foreach ($subject['groups'] as $group)
                        <details class="rounded-box border border-base-300 mt-2" data-since-visit-group="{{ $group->key }}" @if (! $group->collapsed()) open @endif>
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
                </x-card>
            @endforeach
            <p class="text-xs text-muted">{{ __('since_visit.own_hidden') }}</p>
        </div>
    @endif
</x-index-page>
@endsection
