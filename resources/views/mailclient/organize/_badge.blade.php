{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _badge.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kategorie als Badge (MVP-2088); Anbieterkategorien tragen das Wolkensymbol. Variable: $category. --}}
<x-tag-badge :name="$category->name" :color="$category->color ?? '#e5e7eb'"
             class="max-w-40 gap-1 truncate whitespace-nowrap font-normal"
             title="{{ $category->name }} · {{ $category->kind->label() }}"
             data-mail-category="{{ $category->sqid }}" />
