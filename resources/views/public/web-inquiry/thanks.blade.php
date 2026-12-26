{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : thanks.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dankeseite nach dem Absenden (Feature 219, MVP-2074) — auch für erkannte Automaten, damit sie nichts lernen. Erwartet: $form, $company --}}
<x-public-page :title="$form->name . ' · ' . $company" referrer="no-referrer" main="mx-auto flex max-w-2xl flex-col gap-4 p-4">
    <x-card class="flex flex-col gap-1">
        <h1 class="card-title">{{ $form->name }}</h1>
        <p class="text-sm text-muted">{{ $company }}</p>
    </x-card>
    <div role="status" class="alert alert-success">{{ __('web_inquiry.public.thanks') }}</div>
</x-public-page>
