{{--
  Created on   : Thu May 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('access.title.hub'))
@section('nav-title', __('access.title.hub'))

@section('content')
<x-index-page :subtitle="$organization ? __('Rollen, Gruppen, Mitglieder und Berechtigungen für :org verwalten.', ['org' => $organization->name]) : __('Zugriffssteuerung & Berechtigungen.')">
    @can(\App\Enums\User\Permission::AccessAuditView->value)
        <x-slot:actions>
            <x-icon-btn icon="manage_history" size="sm" :href="route('admin.access.audit')" show-label>{{ __('access.audit.link') }}</x-icon-btn>
        </x-slot:actions>
    @endcan

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-kpi-tile :label="__('access.kpi.roles')" :value="$rolesCount" tone="primary" :href="route('admin.access.roles.index')" />
        <x-kpi-tile :label="__('access.kpi.groups')" :value="$groupsCount" :href="route('admin.access.groups.index')" />
        <x-kpi-tile :label="__('access.kpi.members')" :value="$membersCount" :href="route('admin.access.members.index')" />
        <x-kpi-tile :label="__('access.kpi.permissions')" :value="$permissionsCount" :href="route('admin.access.permissions.index')" />
    </div>

    <div role="status" class="alert">
        <x-icon name="info" />
        <span>{{ __('access.hint.hub') }}</span>
    </div>
</x-index-page>
@endsection
