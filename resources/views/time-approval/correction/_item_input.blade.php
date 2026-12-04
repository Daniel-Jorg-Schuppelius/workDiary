{{--
  Created on   : Thu Dec 03 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _item_input.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Eingabefeld einer Korrekturposition (Alpine correctionItems). Erwartet: $field, $type, $label; optional $min, $max --}}
<div class="fieldset">
    <label :for="fieldName(i, '{{ $field }}')" class="fieldset-label">{{ $label }}</label>
    <input type="{{ $type }}" :id="fieldName(i, '{{ $field }}')" :name="fieldName(i, '{{ $field }}')" x-model="it.{{ $field }}"
           :aria-describedby="errorId(i, '{{ $field }}')"
           @isset($min) min="{{ $min }}" @endisset @isset($max) max="{{ $max }}" @endisset
           class="input input-sm input-bordered w-full">
    @include('time-approval.correction._item_error', ['field' => $field])
</div>
