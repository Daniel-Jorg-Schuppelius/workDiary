{{--
  Created on   : Sun Dec 13 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _tabs.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Bereichsreiter der Leitstelle; Filter und ein Zeitraum aus der Adresse wandern mit. --}}
@php
    $dispatchQuery = request()->only(['from', 'to', 'user', 'status', 'priority']);
    $dispatchGroup = request()->query('group') === 'employee' ? 'employee' : 'status';
@endphp
<x-tab-nav class="shrink-0" :items="[
    ['route' => 'dispatch.board', 'params' => [...$dispatchQuery, 'group' => 'status'],
     'active' => request()->routeIs('dispatch.board') && $dispatchGroup === 'status', 'icon' => 'view_column', 'label' => __('Nach Status')],
    ['route' => 'dispatch.board', 'params' => [...$dispatchQuery, 'group' => 'employee'],
     'active' => request()->routeIs('dispatch.board') && $dispatchGroup === 'employee', 'icon' => 'groups', 'label' => __('Nach Mitarbeiter')],
    ['route' => 'dispatch.calendar', 'routeIs' => 'dispatch.calendar', 'params' => $dispatchQuery, 'icon' => 'calendar_month', 'label' => __('Kalender')],
    ['route' => 'dispatch.map', 'routeIs' => 'dispatch.map', 'params' => $dispatchQuery, 'icon' => 'map', 'label' => __('Karte')],
    ['divider' => true],
    ['route' => 'dispatch.day-plan', 'routeIs' => 'dispatch.day-plan', 'icon' => 'auto_awesome', 'label' => __('Tagesvorschlag'),
     'when' => auth()->user()?->can(\App\Enums\User\Permission::DispatchManage->value) ?? false],
    ['route' => 'dispatch.suggestions', 'routeIs' => 'dispatch.suggestions', 'icon' => 'auto_fix_high', 'label' => __('Leerzeit-Vorschläge')],
]" />
