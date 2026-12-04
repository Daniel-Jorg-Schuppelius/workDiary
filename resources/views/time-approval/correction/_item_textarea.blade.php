{{--
  Created on   : Thu Dec 03 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _item_textarea.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Textfeld einer Korrekturposition (Alpine correctionItems). Erwartet: $field, $label, $maxlength --}}
<div class="fieldset">
    <label :for="fieldName(i, '{{ $field }}')" class="fieldset-label">{{ $label }}</label>
    <textarea :id="fieldName(i, '{{ $field }}')" :name="fieldName(i, '{{ $field }}')" x-model="it.{{ $field }}" rows="2"
              :aria-describedby="errorId(i, '{{ $field }}')"
              @isset($maxlength) maxlength="{{ $maxlength }}" @endisset
              class="textarea textarea-sm textarea-bordered w-full"></textarea>
    @include('time-approval.correction._item_error', ['field' => $field])
</div>
