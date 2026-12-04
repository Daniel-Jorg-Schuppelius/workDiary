{{--
  Created on   : Thu Dec 03 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _item_error.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Fehler eines Felds einer Korrekturposition (Alpine correctionItems). Erwartet: $field --}}
<p :id="errorId(i, '{{ $field }}')" class="text-error text-sm" x-show="errorFor(i, '{{ $field }}')" x-text="errorFor(i, '{{ $field }}')" x-cloak></p>
