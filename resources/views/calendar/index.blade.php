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
<x-index-page overflow="clip" :subtitle="__('Bereitschaft, Notdienst und Auftragsbucheinträge im Überblick.')">
    <x-tab-nav :items="[
        ['route' => 'calendar.index', 'params' => ['view' => 'month'], 'active' => $view === 'month', 'icon' => 'calendar_view_month', 'label' => __('Monat')],
        ['route' => 'calendar.index', 'params' => ['view' => 'week'], 'active' => $view === 'week', 'icon' => 'calendar_view_week', 'label' => __('Woche')],
        ['route' => 'calendar.index', 'params' => ['view' => 'day'], 'active' => $view === 'day', 'icon' => 'calendar_view_day', 'label' => __('calendar.view.day')],
        ['route' => 'calendar.index', 'params' => ['view' => 'list'], 'active' => $view === 'list', 'icon' => 'view_agenda', 'label' => __('Liste')],
    ]" />

    @include('calendar._legend', ['modules' => true, 'hours' => in_array($view, ['week', 'day'], true)])

    <x-period-tabs :periods="$periods" route="calendar.index" :params="['view' => $view]" />

    <x-card padding="p-0" class="wd-calendar relative flex-1 overflow-hidden">
        <div id="calendar" class="absolute inset-0"
             data-events-url="{{ route('calendar.events') }}"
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
