{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _text_placeholders.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Aufklappbare Liste der Platzhalter (Feature 186). Variable: $placeholders (Name → Bezeichnung). --}}
<details class="text-sm">
    <summary class="cursor-pointer text-muted">{{ __('textblocks.help.placeholders') }}</summary>
    <ul class="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-2">
        @foreach ($placeholders as $name => $label)
            <li><code>&#123;&#123;{{ $name }}&#125;&#125;</code> – {{ $label }}</li>
        @endforeach
    </ul>
</details>
