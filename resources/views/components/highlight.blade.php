{{--
  Created on   : Thu Dec 03 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : highlight.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Text mit markierten Suchtreffern. Geteilt wird der Rohtext und jedes Stück einzeln maskiert — im maskierten Text fände
  „amp“ auch das „&“.
--}}
@props(['text', 'needle' => ''])
@php
    $text = (string) $text;
    $parts = trim((string) $needle) === '' ? [$text] : (preg_split('/(' . preg_quote(trim((string) $needle), '/') . ')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text]);
    $marked = implode('', array_map(static fn (string $part, int $i): string => $i % 2 === 1 ? '<mark class="bg-warning/40 px-0.5 rounded">' . e($part) . '</mark>' : e($part), $parts, array_keys($parts)));
@endphp
{{ new \Illuminate\Support\HtmlString($marked) }}
