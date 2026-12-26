{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Kalenderfreigaben (Feature 209, MVP-2084): erteilte und erhaltene in einer Liste. Variablen: $shares (Paginator), $me. --}}

@extends('layouts.app')

@section('title', __('calendar_sharing.shares.title'))
@section('nav-title', __('calendar_sharing.shares.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('calendar_sharing.shares.subtitle')" back-route="calendar.index" :back-label="__('calendar_sharing.shares.back')">
    <x-slot:actions>
        <x-icon-btn icon="share" tone="primary" size="sm" placement="bar" show-label data-entry-modal-trigger
                    :href="route('calendar.shares.create')">{{ __('calendar_sharing.shares.action.add') }}</x-icon-btn>
    </x-slot:actions>

    <div role="note" class="alert alert-info alert-soft">
        <x-icon name="info" />
        <span>{{ __('calendar_sharing.shares.hint') }}</span>
    </div>

    <x-table scroll="flex" :pinRows="true" :caption="__('calendar_sharing.shares.title')">
        <x-slot:head>
            <tr>
                <x-table.th>{{ __('calendar_sharing.shares.column.person') }}</x-table.th>
                <x-table.th>{{ __('calendar_sharing.shares.column.direction') }}</x-table.th>
                <x-table.th>{{ __('calendar_sharing.shares.column.level') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('calendar_sharing.shares.column.actions') }}</span></x-table.th>
            </tr>
        </x-slot:head>
        @forelse ($shares as $share)
            @php
                /** @var \App\Models\Calendar\CalendarShare $share */
                $mine = (int) $share->owner_user_id === (int) $me->id;
                $other = $mine ? $share->grantee : $share->owner;
                $name = $other?->name ?? '—';
            @endphp
            <tr class="hover" @if ($mine) data-calendar-share="{{ $share->sqid }}" @else data-calendar-received="{{ $share->sqid }}" @endif>
                <td class="font-medium">
                    <span class="flex flex-wrap items-center gap-2">
                        {{ $name }}
                        @if ($other?->isDeactivated())
                            <x-status-badge tone="ghost" size="xs">{{ __('calendar_sharing.shares.badge.deactivated') }}</x-status-badge>
                        @endif
                        @if ($share->valid_until !== null)
                            @if ($share->valid_until->isPast())
                                <x-status-badge tone="ghost" size="xs" outline>{{ __('calendar_sharing.shares.badge.expired') }}</x-status-badge>
                            @else
                                <x-status-badge tone="warning" size="xs" outline>{{ __('calendar_sharing.shares.badge.until', ['date' => $share->valid_until->orgTz()->fdatetime()]) }}</x-status-badge>
                            @endif
                        @endif
                    </span>
                </td>
                <td>
                    <span class="inline-flex items-center gap-1 whitespace-nowrap">
                        <x-icon :name="$mine ? 'north_east' : 'south_west'" class="text-muted" />
                        {{ $mine ? __('calendar_sharing.shares.direction.granted') : __('calendar_sharing.shares.direction.received') }}
                    </span>
                </td>
                <td><x-status-badge tone="info" size="xs" outline>{{ $share->level->label() }}</x-status-badge></td>
                <td class="text-right whitespace-nowrap">
                    <div class="flex items-center justify-end gap-1">
                        @if ($mine)
                            <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('calendar.shares.edit', $share)"
                                        :label="__('calendar_sharing.shares.action.edit', ['name' => $name])" />
                            <x-action-form :action="route('calendar.shares.destroy', $share)" method="DELETE"
                                           :confirm="__('calendar_sharing.shares.confirm.revoke', ['name' => $name])" confirm-icon="block" confirm-tone="error"
                                           :confirm-label="__('calendar_sharing.shares.action.revoke_short')">
                                <x-icon-btn icon="block" tone="error" size="xs" type="submit" :label="__('calendar_sharing.shares.action.revoke', ['name' => $name])" />
                            </x-action-form>
                        @elseif ($other && ! $other->isDeactivated())
                            <x-icon-btn icon="calendar_month" size="xs" :href="route('calendar.index', ['layers' => ['own', \App\Services\Calendar\CalendarEventService::LAYER_SHARED_PREFIX . $other->sqid]])"
                                        :label="__('calendar_sharing.shares.action.open', ['name' => $name])" />
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <x-table.empty :colspan="4" :title="__('calendar_sharing.shares.empty')" compact />
        @endforelse
    </x-table>
    <x-pagination :paginator="$shares" standing />
</x-index-page>
@endsection
