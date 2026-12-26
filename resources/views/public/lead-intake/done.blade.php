{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : done.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Aufnahmebogen abgeschlossen (Feature 219, MVP-2075). Erwartet: $company --}}
<x-public-page :title="__('web_inquiry.link.done.title')" referrer="no-referrer" main="mx-auto flex max-w-xl flex-col gap-4 p-4">
    <x-card class="flex flex-col gap-2">
        <h1 class="card-title">{{ __('web_inquiry.link.done.title') }}</h1>
        <p class="text-sm">{{ __('web_inquiry.link.done.text', ['company' => $company]) }}</p>
    </x-card>
</x-public-page>
