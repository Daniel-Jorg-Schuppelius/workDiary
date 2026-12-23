{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _area_choice.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Empfänger nach Bereich (Feature 217): ein Wechsel lädt den Dialog mit Adresse und Anrede neu.
     Erwartet: $areas (selected, choices), $areaUrl (fn (string $key): string). Ohne Bereiche nichts. --}}
@if (count($areas['choices']) > 1)
    <div class="mb-3">
        <p class="mb-1 text-sm font-medium">{{ __('contact_areas.field.area') }}</p>
        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('contact_areas.field.area') }}">
            @foreach ($areas['choices'] as $choice)
                <x-button size="xs" :tone="$choice['key'] === $areas['selected'] ? 'primary' : 'ghost'" :href="$areaUrl($choice['key'])"
                          data-entry-modal-trigger :aria-current="$choice['key'] === $areas['selected'] ? 'true' : null"
                          :title="$choice['to'] !== '' ? $choice['to'] : __('contact_areas.cockpit.none')">{{ $choice['label'] }}</x-button>
            @endforeach
        </div>
        <p class="mt-1 text-xs text-muted">{{ __('contact_areas.help.area') }}</p>
    </div>
@endif
