{{--
  Created on   : Thu May 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : calendar.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', __('Veranstaltungs-Kalender'))
@section('nav-title', __('Veranstaltungs-Kalender'))
{{-- Volle Viewport-Höhe wie Schichtplan: Wrapper bekommt fixe Höhe, Main
     ist Flex-Container — damit das Kalender-Grid die restliche Höhe nutzt. --}}
@include('partials.page-fill')

@section('content')
    <x-index-page overflow="clip" :subtitle="__('Veranstaltungen und Termine planen und verwalten.')">
        <x-slot:actions>
            @can('create', App\Models\Calendar\Event::class)
                <x-icon-btn icon="add" tone="primary" size="sm" data-entry-modal-trigger :href="route('events.create').'?dialog=1'" show-label>
                    {{ __('Neue Veranstaltung') }}
                </x-icon-btn>
            @endcan
        </x-slot:actions>
        <x-tab-nav :items="[
            ['route' => 'events.index', 'routeIs' => 'events.index', 'icon' => 'list', 'label' => __('Liste')],
            ['route' => 'events.calendar', 'routeIs' => 'events.calendar', 'icon' => 'calendar_month', 'label' => __('Kalender')],
        ]" />

        <x-period-tabs :periods="$periods" route="events.calendar" />

        <x-month-calendar
            :month="$monthStart"
            :items-by-day="$eventsByDay"
            :holidays="$holidays"
            item-view="events.partials._calendar_cell"
            full-height />
    </x-index-page>
@endsection
