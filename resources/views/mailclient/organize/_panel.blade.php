{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _panel.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kategorien der Nachricht unter der Kopfkarte (MVP-2088); ohne Kategorie bleibt die Zeile weg. Variable: $message. --}}
@php
    /** @var \App\Models\MailClient\MailMessage $message */
    $organizeViewer = auth()->user();
    $messageCategories = $organizeViewer instanceof \App\Models\Platform\User
        ? (app(\App\Services\MailClient\Organize\MailCategories::class)->forMessages($organizeViewer, [$message])[(int) $message->id] ?? [])
        : [];
@endphp
@if ($messageCategories !== [])
    <div class="flex flex-wrap items-center gap-2 px-1 text-sm" data-mail-categories>
        <span class="text-muted">{{ __('mailclient_organize.panel.title') }}:</span>
        @foreach ($messageCategories as $category)
            @include('mailclient.organize._badge', ['category' => $category])
        @endforeach
        @can('update', $message)
            <a class="link link-hover text-xs" data-entry-modal-trigger href="{{ route('mailclient.messages.categories.edit', $message) }}">{{ __('mailclient_organize.panel.change') }}</a>
        @endcan
    </div>
@endif
