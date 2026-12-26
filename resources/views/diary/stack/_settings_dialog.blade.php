{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _settings_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Schalter und Teams je Eintragsart des Stapels (Feature 212). Variablen: $enabled, $entryTypes, $teams, $assigned (Eintragsart-ID → Team-IDs). --}}
@php
    /**
     * @var bool $enabled
     * @var \Illuminate\Support\Collection<int, \App\Models\Classification\EntryType> $entryTypes
     * @var \Illuminate\Support\Collection<int, \App\Models\Platform\Team> $teams
     * @var array<int, list<int>> $assigned
     */
@endphp
<x-modal
    :title="__('order_stack.settings.title')"
    icon="tune"
    tone="primary"
    :action="route('diary.stack.settings.update')"
    method="PUT"
>
    <div class="fieldset">
        <label class="flex items-center gap-2 cursor-pointer">
            <input type="hidden" name="pull_distribution" value="0">
            <input type="checkbox" name="pull_distribution" value="1" class="toggle toggle-primary" @checked(old('pull_distribution', $enabled))>
            <span class="text-sm font-medium">{{ __('order_stack.settings.enabled') }}</span>
        </label>
        <p class="text-xs text-muted mt-1">{{ __('order_stack.settings.enabled_hint') }}</p>
    </div>

    <x-form-group :legend="__('order_stack.settings.teams')" icon="groups" tone="info" cols="1">
        <p class="text-xs text-muted">{{ __('order_stack.settings.teams_hint') }}</p>
        @if ($teams->isEmpty())
            <p class="text-sm text-muted">{{ __('order_stack.settings.no_teams') }}</p>
        @else
            @foreach ($entryTypes as $type)
                <div class="fieldset">
                    <span class="fieldset-label">{{ $type->label }}</span>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($teams as $team)
                            <label class="cursor-pointer">
                                <input type="checkbox" name="distribution_teams[{{ $type->sqid }}][]" value="{{ $team->sqid }}"
                                       @checked(in_array((int) $team->id, $assigned[(int) $type->id] ?? [], true))
                                       class="peer sr-only">
                                <x-status-badge tone="plain" size="md" outline
                                        class="transition-colors peer-checked:bg-primary peer-checked:border-primary peer-checked:text-primary-content">
                                    {{ $team->name }}
                                </x-status-badge>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        @endif
    </x-form-group>
</x-modal>
