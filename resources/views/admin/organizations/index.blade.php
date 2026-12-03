{{--
  Created on   : Tue May 12 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('Organisationen'))
@section('nav-title', __('Organisationen'))
@include('partials.page-fill')

@section('content')
@php
    /** @var \App\Services\Org\OrganizationLifecycleService $orgLifecycle */
    $orgLifecycle = app(\App\Services\Org\OrganizationLifecycleService::class);
    $cooldownHours = $orgLifecycle->cooldownHours();
@endphp
<x-index-page overflow="clip" :subtitle="__('Mandanten der Plattform verwalten und konfigurieren.')">
    <x-slot:actions>
        @if (auth()->user()?->isGlobalAdmin())
            <x-icon-btn icon="monitoring" size="sm" :href="route('admin.organizations.usage')" show-label>{{ __('platform_usage.title') }}</x-icon-btn>
        @endif
        @if ($demoCount > 0)
            <x-icon-btn :icon="$showDemo ? 'visibility_off' : 'visibility'" size="sm" show-label
                        :href="route('admin.organizations.index', array_filter(['show_demo' => $showDemo ? null : 1, 'sort' => request('sort'), 'dir' => request('dir')]))">
                {{ $showDemo ? __('Demo-Organisationen ausblenden') : __('Demo-Organisationen einblenden (:count)', ['count' => $demoCount]) }}
            </x-icon-btn>
        @endif
        {{-- freshDemoOrg (MVP-349): neue Demo-Org aus Musterbranche (Plattform-Admin). --}}
        <x-icon-btn icon="science" size="sm"
                    data-entry-modal-trigger
                    :href="route('admin.demo.fresh-org.create')"
                    show-label>{{ __('Demo-Organisation anlegen') }}</x-icon-btn>
        <x-icon-btn icon="add" tone="primary" size="sm"
                    data-entry-modal-trigger
                    :href="route('admin.organizations.create')"
                    show-label>{{ __('Organisation anlegen') }}</x-icon-btn>
    </x-slot:actions>

    <x-table scroll="flex" :pinRows="true" table-sort="server"
             :route="route('admin.organizations.index')"
             :sort-params="$showDemo ? ['show_demo' => 1] : []"
             :current-sort="$sort ?? null"
             :current-dir="$dir ?? 'asc'">
        <x-slot:head>
            <tr>
                <x-table.th sort="name" default>{{ __('Name') }}</x-table.th>
                <th>{{ __('Slug') }}</th>
                <x-table.th sort="plan">{{ __('Plan') }}</x-table.th>
                <x-table.th sort="users" align="center">{{ __('Benutzer') }}</x-table.th>
                <x-table.th sort="is_active" align="center">{{ __('Aktiv') }}</x-table.th>
                <th>{{ __('Erstellt') }}</th>
                <th></th>
            </tr>
        </x-slot:head>
            @forelse ($organizations as $org)
                @php
                    $canPurge = $orgLifecycle->isPurgeAllowed($org);
                    $deactivatedAt = $org->deactivated_at;
                @endphp
                <tr>
                    <td class="font-medium">
                        {{ $org->name }}
                        @if ($org->is_demo)
                            <x-status-badge tone="warning" size="sm">{{ __('Demo') }}</x-status-badge>
                        @endif
                        @if (! $org->is_active && $deactivatedAt)
                            <div class="text-xs text-muted">
                                {{ __('Deaktiviert am :date', ['date' => $deactivatedAt->fdatetime()]) }}
                            </div>
                        @endif
                        {{-- Notaus der Organisation (Feature 205, MVP-1657) --}}
                        @if (isset($lockdowns[$org->id]))
                            <x-status-badge tone="error" size="sm">{{ __('login_policy.badge.locked') }}</x-status-badge>
                        @endif
                    </td>
                    <td class="font-mono text-sm text-muted">{{ $org->slug }}</td>
                    <td>
                        <x-status-badge size="sm" :tone="$org->plan === 'enterprise' ? 'primary' : ($org->plan === 'pro' ? 'secondary' : 'ghost')">
                            {{ \App\Models\Platform\Organization::planLabel($org->plan) }}
                        </x-status-badge>
                    </td>
                    <td class="text-center">{{ $org->users_count }}</td>
                    <td class="text-center">
                        @if ($org->is_active)
                            <x-status-badge tone="success" size="sm">{{ __('Ja') }}</x-status-badge>
                        @else
                            <x-status-badge tone="error" size="sm">{{ __('Nein') }}</x-status-badge>
                        @endif
                    </td>
                    <td class="text-sm text-muted">{{ $org->created_at?->orgTz()->toDateString() }}</td>
                    <td class="text-right">
                        <div class="flex justify-end gap-1">
                            <x-icon-btn icon="edit"
                                        data-entry-modal-trigger
                                        :href="route('admin.organizations.edit', $org)"
                                        :label="__('Bearbeiten')" />

                            @if (isset($lockdowns[$org->id]) && auth()->user()?->isGlobalAdmin())
                                <x-action-form :action="route('admin.organizations.lockdown.destroy', $org)" method="DELETE"
                                               :confirm="__('login_policy.lockdown.confirm_platform_lift', ['name' => $org->name])"
                                               confirm-icon="lock_open" confirm-tone="warning"
                                               :confirm-label="__('login_policy.action.lift')">
                                    <x-icon-btn icon="lock_open" tone="warning" type="submit" :label="__('login_policy.action.lift')" />
                                </x-action-form>
                            @endif

                            {{-- Daten-Export (DSGVO Art. 20): liefert ZIP --}}
                            <x-action-form :action="route('admin.organizations.export', $org)">
                                <x-icon-btn icon="download" type="submit"
                                            :label="__('Daten exportieren (ZIP)')" />
                            </x-action-form>

                            @if ($org->is_active)
                                {{-- Deaktivieren (reversibel) --}}
                                @php $deactivateConfirm = __('Organisation ":name" deaktivieren? Sie verschwindet aus dem Org-Switcher und kann nicht mehr als aktiver Kontext gewählt werden, bis sie reaktiviert wird.', ['name' => $org->name]); @endphp
                                <x-action-form :action="route('admin.organizations.deactivate', $org)"
                                      :confirm="$deactivateConfirm"
                                      :confirm-label="__('Deaktivieren')">
                                    <x-icon-btn icon="block" tone="warning" type="submit" :label="__('Deaktivieren')" />
                                </x-action-form>
                            @else
                                {{-- Reaktivieren --}}
                                <x-action-form :action="route('admin.organizations.reactivate', $org)">
                                    <x-icon-btn icon="check_circle" tone="success" type="submit" :label="__('Reaktivieren')" />
                                </x-action-form>

                                {{-- Endgültig löschen (Purge) — nur nach Cooldown --}}
                                @if ($canPurge)
                                    <x-icon-btn icon="delete_forever" tone="error" size="sm" :label="__('Endgültig löschen')"
                                            data-open-dialog="purge-modal-{{ $org->id }}" />

                                    {{-- Gemeinsamer Dialog-Wrapper statt rohem <dialog> (Vollaudit 2026-07, N57). --}}
                                    <x-modal :id="'purge-modal-' . $org->id" :embedded="false" tone="error" icon="delete_forever"
                                        :title="__('Organisation endgültig löschen')"
                                        :action="route('admin.organizations.purge', $org)" method="DELETE"
                                        :submit-label="__('Endgültig löschen')" submit-class="btn-error">
                                        <div class="space-y-2 text-sm">
                                            <p>
                                                {{ __('Sie sind im Begriff, die Organisation ":name" und ALLE zugehörigen Datensätze und Dateien unwiderruflich zu löschen.', ['name' => $org->name]) }}
                                            </p>
                                            <p class="text-warning">
                                                {{ __('Diese Aktion kann nicht rückgängig gemacht werden. Erzeugen Sie vorher einen Daten-Export, falls der Kunde die Daten mitnehmen möchte.') }}
                                            </p>
                                            <p>
                                                {{ __('Zur Bestätigung geben Sie bitte den Slug der Organisation ein:') }}
                                                <code class="bg-base-200 px-1.5 py-0.5 rounded text-xs">{{ $org->slug }}</code>
                                            </p>
                                        </div>
                                        <input aria-label="{{ __('Kennung zur Bestätigung eingeben') }}" type="text"
                                               name="confirm_slug"
                                               class="input input-bordered mt-3 w-full font-mono"
                                               autocomplete="off"
                                               required
                                               placeholder="{{ $org->slug }}">
                                    </x-modal>
                                @else
                                    <span class="text-xs text-muted self-center"
                                          title="{{ __('Endgültiges Löschen erst :h Stunden nach Deaktivierung möglich.', ['h' => $cooldownHours]) }}">
                                        <x-icon name="hourglass_top" class="text-muted" />
                                    </span>
                                @endif
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <x-table.empty icon="apartment" :colspan="7" :title="__('Keine Organisationen vorhanden')" compact />
            @endforelse
    </x-table>

    <x-pagination :paginator="$organizations" standing />
</x-index-page>
@endsection
