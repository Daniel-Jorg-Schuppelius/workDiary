{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : ai-instruction-select.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  <x-ai-instruction-select :capability="AiInstructionCapability::Summary" /> —
  Wahl unter den freigegebenen Anweisungen einer Fähigkeit (MVP-2076), Feld
  `ai_instruction` mit der Sqid; der Standard ist vorgewählt. Bei höchstens
  einer freigegebenen Anweisung bleibt die Komponente leer — dann gilt sie
  bzw. die eingebaute Anweisung ohne Wahl.
--}}
@props(['capability'])

@php
    $aiChoices = app()->bound('currentOrganization')
        ? app(\App\Services\Ai\Instructions\AiInstructionLibrary::class)->approved(app('currentOrganization'), $capability)
        : collect();
@endphp

@if ($aiChoices->count() > 1)
    <select name="ai_instruction" {{ $attributes->class(['select select-bordered select-sm w-auto']) }}
            aria-label="{{ __('ai_instructions.choose') }}" title="{{ __('ai_instructions.choose') }}" data-ai-instruction>
        @foreach ($aiChoices as $aiChoice)
            <option value="{{ $aiChoice->sqid }}" @selected($aiChoice->is_default)>{{ $aiChoice->purpose }}@if ($aiChoice->is_default) ({{ __('ai_instructions.default') }})@endif</option>
        @endforeach
    </select>
@endif
