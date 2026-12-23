{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Bereiche der Ansprechpartner und Schalter Geburtstage (Feature 217, MVP-2066/2067). --}}
@extends('layouts.app')
@section('title', __('contact_areas.title') . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', __('contact_areas.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('contact_areas.subtitle')">
    <x-slot:actions>
        <x-icon-btn icon="add" tone="primary" size="sm" data-entry-modal-trigger
                    :href="route('admin.contact-areas.create')" show-label>{{ __('contact_areas.action.new') }}</x-icon-btn>
    </x-slot:actions>

    <div class="alert bg-info/10 border-info/30 text-sm text-base-content" role="note">
        <x-icon name="contacts" />
        <span>{{ __('contact_areas.notice') }}</span>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 rounded-box border border-base-300 p-3 text-sm">
        <div class="min-w-0">
            <p class="font-medium">{{ __('contact_areas.birthdays.title') }}:
                {{ $birthdays ? __('contact_areas.birthdays.on') : __('contact_areas.birthdays.off') }}</p>
            <p class="text-xs text-muted">{{ __('contact_areas.birthdays.purpose') }}</p>
        </div>
        @if ($birthdays)
            <x-action-form :action="route('admin.contact-areas.birthdays')" :confirm="__('contact_areas.birthdays.confirm_off')"
                           confirm-icon="cake" confirm-tone="error" :confirm-label="__('contact_areas.birthdays.switch_off')">
                <input type="hidden" name="enabled" value="0">
                <x-icon-btn icon="toggle_on" size="sm" type="submit" show-label>{{ __('contact_areas.birthdays.switch_off') }}</x-icon-btn>
            </x-action-form>
        @else
            <x-action-form :action="route('admin.contact-areas.birthdays')">
                <input type="hidden" name="enabled" value="1">
                <x-icon-btn icon="toggle_off" size="sm" type="submit" show-label>{{ __('contact_areas.birthdays.switch_on') }}</x-icon-btn>
            </x-action-form>
        @endif
    </div>

    <x-table scroll="flex" :pinRows="true" :caption="__('contact_areas.title')">
        <x-slot:head>
            <tr>
                <x-table.th>{{ __('contact_areas.field.label') }}</x-table.th>
                <x-table.th>{{ __('contact_areas.field.key') }}</x-table.th>
                <x-table.th>{{ __('contact_areas.field.sort_order') }}</x-table.th>
                <x-table.th>{{ __('contact_areas.field.is_active') }}</x-table.th>
                <th></th>
            </tr>
        </x-slot:head>
        @forelse ($areas as $area)
            <tr class="{{ $area->is_active ? '' : 'opacity-50' }}">
                <td>{{ $area->label }}</td>
                <td class="font-mono text-xs">{{ $area->key }}</td>
                <td>{{ $area->sort_order }}</td>
                <td>{{ $area->is_active ? __('Ja') : __('Nein') }}</td>
                <td class="text-right whitespace-nowrap">
                    <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger
                                :href="route('admin.contact-areas.edit', $area)" :title="__('contact_areas.action.edit')" />
                    <x-action-form :action="route('admin.contact-areas.toggle', $area)">
                        <x-icon-btn :icon="$area->is_active ? 'toggle_on' : 'toggle_off'" size="xs" type="submit"
                                    :title="$area->is_active ? __('contact_areas.action.deactivate') : __('contact_areas.action.activate')" />
                    </x-action-form>
                </td>
            </tr>
        @empty
            <x-table.empty icon="contacts" :colspan="5" :title="__('contact_areas.empty')" :message="__('contact_areas.empty_hint')" compact />
        @endforelse
    </x-table>
</x-index-page>
@endsection
