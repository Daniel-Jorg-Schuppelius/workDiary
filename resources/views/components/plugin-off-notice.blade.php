{{--
  Created on   : Thu Dec 03 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : plugin-off-notice.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Hinweis auf der Seite einer Anbindung, deren Plugin die Organisation abgeschaltet hat (MVP-1956):
  die Verbindung selbst bleibt „aktiv“, holt und sendet aber nichts.
--}}
@props(['plugin'])
@php
    $organizationId = \App\Support\OrganizationContext::currentId();
    $switchedOff = $organizationId !== null && \App\Plugins\Support\PluginTenantGate::switchedOff($plugin, $organizationId);
@endphp
@if ($switchedOff)
    <div role="alert" {{ $attributes->merge(['class' => 'alert alert-warning text-sm']) }}>
        <x-icon name="power_off" />
        <span class="min-w-0 flex-1">{{ __('plugins.switched_off.hint', ['plugin' => app(\App\Plugins\PluginManager::class)->find($plugin)?->name() ?? $plugin]) }}</span>
        @if (auth()->user()?->isAdmin())
            <x-button :href="route('admin.plugins.edit', $plugin)" data-entry-modal-trigger tone="ghost" size="xs" icon="tune">{{ __('plugins.switched_off.action') }}</x-button>
        @endif
    </div>
@endif
