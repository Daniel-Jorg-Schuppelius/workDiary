{{--
  Created on   : Thu Jul 16 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', __('ai.title.connections') . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', __('ai.title.connections'))

@section('content')
<x-index-page :subtitle="__('ai.title.connections_subtitle')">
    <x-slot:actions>
        @if ($canApprove ?? false)
            <x-icon-btn icon="shield_lock" size="sm"
                        data-entry-modal-trigger
                        :href="route('admin.ai.privacy.edit')"
                        show-label>{{ __('ai.privacy.title') }}</x-icon-btn>
        @endif
        @if ($canManage ?? false)
            <x-icon-btn icon="add" tone="primary" size="sm"
                        data-entry-modal-trigger
                        :href="route('admin.ai.create')"
                        show-label>{{ __('ai.connect.title') }}</x-icon-btn>
        @endif
    </x-slot:actions>

    @include('admin.ai._tabs')

    {{-- Monatsverbrauch (Budget-Transparenz, MVP-399) --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <x-kpi-tile :label="__('ai.field.usage_llm')"
                    :value="\CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((int) ($usage['llm']->used_units ?? 0), 0, withThousandsSeparator: true)"
                    tone="info" :hint="__('ai.field.usage_period', ['period' => \App\Support\Tz::today()->format('m/Y')])" :href="route('admin.ai.usage')" />
        <x-kpi-tile :label="__('ai.field.usage_translation')"
                    :value="\CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((int) ($usage['translation']->used_units ?? 0), 0, withThousandsSeparator: true)"
                    tone="info" :hint="__('ai.field.usage_period', ['period' => \App\Support\Tz::today()->format('m/Y')])" :href="route('admin.ai.usage')" />
    </div>

    {{-- Provider-Verbindungen; Datenschutz-Stand je Verbindung (MVP-1671/1672) --}}
    <x-card :title="__('ai.section.connections')" padding="p-0"
            :subtitle="__($requireApproval ? 'ai.privacy.summary.required' : 'ai.privacy.summary.optional') . ' ' . __($maskLocal ? 'ai.privacy.summary.mask_all' : 'ai.privacy.summary.mask_cloud')">
        <x-table bare :caption="__('ai.section.connections')">
            <x-slot:head>
                <tr>
                    <x-table.th>{{ __('ai.field.name') }}</x-table.th>
                    <x-table.th>{{ __('ai.field.family') }}</x-table.th>
                    <x-table.th>{{ __('ai.field.locality') }}</x-table.th>
                    <x-table.th>{{ __('ai.field.status') }}</x-table.th>
                    <x-table.th>{{ __('ai.privacy.column') }}</x-table.th>
                    <x-table.th>{{ __('ai.field.model') }}</x-table.th>
                    <th></th>
                </tr>
            </x-slot:head>
            @forelse ($connections as $connection)
                @php
                    $approvalState = $approvals[$connection->id]['state'];
                    $approvalExpires = $approvals[$connection->id]['expires_at'];
                @endphp
                <tr>
                    <td>
                        <div class="font-medium">{{ $connection->name }}</div>
                        <div class="text-xs text-muted font-mono">{{ $connection->provider->label() }}</div>
                    </td>
                    <td>{{ $connection->family->label() }}</td>
                    <td>
                        <x-status-badge :tone="$connection->is_local ? 'success' : 'warning'" size="sm">
                            {{ $connection->is_local ? __('ai.field.local') : __('ai.field.cloud') }}
                        </x-status-badge>
                    </td>
                    <td>
                        <x-status-badge :tone="$connection->status->badge()" size="sm">{{ $connection->status->label() }}</x-status-badge>
                        @if ($connection->hasConnectionError())
                            <x-status-badge tone="error" size="sm" :title="$connection->last_error">{{ __('ai.health.attention') }}</x-status-badge>
                        @endif
                        @if ($connection->preflight_at === null)
                            <x-status-badge tone="warning" size="sm">{{ __('ai.health.preflight_open') }}</x-status-badge>
                        @endif
                    </td>
                    <td>
                        <x-status-badge :tone="$approvalState->badge()" size="sm"
                                        :title="$approvalExpires !== null ? __('ai.privacy.approval.expires', ['date' => $approvalExpires->orgTz()->isoFormat('L')]) : null">{{ $approvalState->label() }}</x-status-badge>
                        @if ($requireApproval && ! $approvalState->isApproved() && $connection->status !== \App\Enums\Ai\AiConnectionStatus::Blocked)
                            <div class="text-xs text-warning">{{ __('ai.privacy.not_used') }}</div>
                        @endif
                    </td>
                    <td class="font-mono text-xs">{{ $connection->model ?? '—' }}</td>
                    <td class="text-right whitespace-nowrap">
                        @if ($canApprove ?? false)
                            <x-icon-btn icon="verified_user" size="xs" data-entry-modal-trigger
                                        :href="route('admin.ai.approval.edit', $connection)" :title="__('ai.privacy.approval.action')" />
                        @endif
                        @if ($canManage ?? false)
                            <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger
                                        :href="route('admin.ai.edit', $connection)" :title="__('ai.action.edit_connection')" />
                            <x-action-form :action="route('admin.ai.test', $connection)">
                                <x-icon-btn icon="wifi_tethering" size="xs" type="submit" :title="__('ai.action.test')" />
                            </x-action-form>
                            @if ($connection->status === \App\Enums\Ai\AiConnectionStatus::Blocked)
                                <x-action-form :action="route('admin.ai.unblock', $connection)">
                                    <x-icon-btn icon="lock_open" size="xs" type="submit" :title="__('ai.action.unblock')" />
                                </x-action-form>
                            @else
                                <x-action-form :action="route('admin.ai.block', $connection)">
                                    <x-icon-btn icon="lock" size="xs" type="submit" :title="__('ai.action.block')" />
                                </x-action-form>
                            @endif
                            <x-action-form :action="route('admin.ai.destroy', $connection)" method="DELETE"
                                           :confirm="__('ai.action.delete_confirm')" confirm-tone="error">
                                <x-icon-btn icon="link_off" tone="error" size="xs" type="submit" :title="__('ai.action.delete')" />
                            </x-action-form>
                        @endif
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="7" :title="__('ai.empty.connections')" compact />
            @endforelse
        </x-table>
    </x-card>

    {{-- Capability-Matrix: Opt-in, Routing, Datenfluss (Feature 016/025) --}}
    <x-card :title="__('ai.section.capabilities')" :subtitle="__('ai.section.capabilities_subtitle')" padding="p-0">
        <x-table bare :caption="__('ai.section.capabilities')">
            <x-slot:head>
                <tr>
                    <x-table.th>{{ __('ai.field.capability') }}</x-table.th>
                    <x-table.th>{{ __('ai.field.verb') }}</x-table.th>
                    <x-table.th>{{ __('ai.field.sensitivity') }}</x-table.th>
                    <x-table.th>{{ __('ai.field.enabled') }}</x-table.th>
                    <x-table.th>{{ __('ai.field.default') }}</x-table.th>
                    <x-table.th>{{ __('ai.field.user_choice') }}</x-table.th>
                    <th></th>
                </tr>
            </x-slot:head>
            @forelse ($capabilities as $capability)
                @php
                    $setting = $settings[$capability->key] ?? null;
                    $defaultName = $setting?->default_connection_id !== null
                        ? $connections->firstWhere('id', $setting->default_connection_id)?->name
                        : null;
                @endphp
                <tr>
                    <td>
                        <div class="font-medium">{{ $capability->label() }}</div>
                        <div class="text-xs text-muted font-mono">{{ $capability->key }}</div>
                    </td>
                    <td>{{ $capability->verb->label() }}</td>
                    <td><x-status-badge tone="ghost" size="sm" outline>{{ $capability->sensitivity->label() }}</x-status-badge></td>
                    <td>
                        <x-status-badge :tone="($setting?->enabled ?? false) ? 'success' : 'neutral'" size="sm">
                            {{ ($setting?->enabled ?? false) ? __('ai.field.enabled_yes') : __('ai.field.enabled_no') }}
                        </x-status-badge>
                    </td>
                    <td class="text-xs">{{ $defaultName ?? '—' }}</td>
                    <td>{{ ($setting?->allow_user_choice ?? false) ? __('ai.field.enabled_yes') : __('ai.field.enabled_no') }}</td>
                    <td class="text-right whitespace-nowrap">
                        <x-icon-btn icon="visibility" size="xs" data-entry-modal-trigger
                                    :href="route('admin.ai.capability.preview', ['capability' => $capability->key])"
                                    :title="__('ai.action.preview')" />
                        @if ($canManage ?? false)
                            <x-icon-btn icon="tune" size="xs" data-entry-modal-trigger
                                        :href="route('admin.ai.capability.edit', ['capability' => $capability->key])"
                                        :title="__('ai.action.edit')" />
                        @endif
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="7" :title="__('ai.empty.capabilities')" compact />
            @endforelse
        </x-table>
    </x-card>
</x-index-page>
@endsection
