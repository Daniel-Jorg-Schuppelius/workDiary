{{--
 * Created on   : Sun May 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : index.blade.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('Kalender'))
@section('nav-title', __('Kalender'))
@include('partials.page-fill')

@push('scripts')
    @vite('resources/js/calendar.js')
@endpush

@section('content')
<x-index-page overflow="clip" :subtitle="__('calendar_sharing.page.subtitle')">
    <x-slot:actions>
        @if ($canCreate)
            <x-icon-btn icon="add" tone="primary" size="sm" placement="bar" show-label data-entry-modal-trigger
                        :href="route('calendar.appointments.create')">{{ __('calendar_sharing.action.new_appointment') }}</x-icon-btn>
        @endif
        <x-icon-btn icon="share" size="sm" placement="menu" show-label :href="route('calendar.shares.index')">{{ __('calendar_sharing.action.shares') }}</x-icon-btn>
    </x-slot:actions>

    {{-- Arbeitsplatz-Leiste des Mailclients (Feature 209, MVP-2083); leer ohne eigenes Postfach. --}}
    <x-mailclient.workspace-tabs />
    <x-tab-nav :items="[
        ['route' => 'calendar.index', 'params' => ['view' => 'month', ...$layerParam], 'active' => $view === 'month', 'icon' => 'calendar_view_month', 'label' => __('Monat')],
        ['route' => 'calendar.index', 'params' => ['view' => 'week', ...$layerParam], 'active' => $view === 'week', 'icon' => 'calendar_view_week', 'label' => __('Woche')],
        ['route' => 'calendar.index', 'params' => ['view' => 'day', ...$layerParam], 'active' => $view === 'day', 'icon' => 'calendar_view_day', 'label' => __('calendar.view.day')],
        ['route' => 'calendar.index', 'params' => ['view' => 'list', ...$layerParam], 'active' => $view === 'list', 'icon' => 'view_agenda', 'label' => __('Liste')],
    ]" />

    {{-- Ebenen (MVP-2084): eigene Termine, Dienste, Fristen und freigegebene Kalender ein- und ausblenden. --}}
    <nav class="flex shrink-0 flex-wrap items-center gap-2 text-xs" aria-label="{{ __('calendar_sharing.layer.label') }}" data-calendar-layers>
        <span class="text-base-content/70">{{ __('calendar_sharing.layer.label') }}</span>
        @foreach ($layers as $layer)
            <a href="{{ \App\Services\UI\DateRangeContext::keep($layer['href']) }}"
               @class(['badge whitespace-nowrap', 'badge-primary' => $layer['active'], 'badge-outline' => ! $layer['active']])
               aria-pressed="{{ $layer['active'] ? 'true' : 'false' }}" data-calendar-layer="{{ $layer['key'] }}">
                <x-icon :name="$layer['shared'] ? 'group' : ($layer['active'] ? 'check' : 'add')" class="text-sm" />
                {{ $layer['label'] }}
            </a>
        @endforeach
    </nav>

    @include('calendar._legend', ['modules' => true, 'hours' => in_array($view, ['week', 'day'], true)])

    <x-period-tabs :periods="$periods" route="calendar.index" :params="['view' => $view, ...$layerParam]" />

    <x-card padding="p-0" class="wd-calendar relative flex-1 overflow-hidden">
        <div id="calendar" class="absolute inset-0"
             data-events-url="{{ route('calendar.events', $layerParam) }}"
             data-locale="{{ app()->getLocale() }}"
             data-timezone="{{ \App\Support\Tz::current() }}"
             data-view="{{ $view }}"
             data-start="{{ $periods['active']['start'] }}"
             data-end="{{ $periods['active']['end'] }}"
             data-holidays='@json($holidayNames)'
             data-work-hours='@json($workHours)'
             data-empty-label="{{ __('calendar.empty') }}"></div>
    </x-card>
</x-index-page>
@endsection
