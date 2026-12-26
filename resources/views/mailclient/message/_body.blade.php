{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _body.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Text einer Nachricht (MVP-2039). Erwartet: $message, $reading (MailReading), $textOnly.
     Fremdes HTML erscheint nur im iframe mit leerem sandbox (keine Skripte, keine Formulare,
     fremder Ursprung) über einen signierten Link mit eigener CSP, nie in der Seite. --}}
@php
    $body = $reading->body;
    $framed = $body !== null && $reading->hasHtml() && ! $textOnly;
@endphp

<x-card as="section" :title="__('mailclient_reading.body.heading')" icon="notes" :padding="$framed ? 'p-0' : 'p-4'" data-mail-body>
    @if ($reading->hasHtml())
        <x-slot:actions>
            @if ($textOnly)
                <x-icon-btn icon="html" size="sm" show-label :href="route('mailclient.messages.show', $message)">{{ __('mailclient_reading.body.show_html') }}</x-icon-btn>
            @else
                <x-icon-btn icon="subject" size="sm" show-label :href="route('mailclient.messages.show', [$message, 'ansicht' => 'text'])">{{ __('mailclient_reading.body.show_text') }}</x-icon-btn>
            @endif
        </x-slot:actions>
    @endif

    @if ($reading->failure !== null)
        <div class="alert alert-warning text-sm" role="alert" data-mail-body-failure="{{ $reading->failure }}">
            <x-icon name="warning" />
            <span>{{ __('mailclient_reading.body.unavailable') }} {{ $reading->failureText() }}</span>
        </div>
        @if ($message->remote_deleted_at !== null)
            <p class="mt-2 text-xs text-muted">{{ __('mailclient_reading.body.gone') }}</p>
        @endif
        @if (filled($message->snippet))
            <p class="mt-3 whitespace-pre-line break-words text-sm" data-mail-snippet>{{ $message->snippet }}</p>
            <p class="mt-2 text-xs text-muted">{{ __('mailclient.message.preview_hint') }}</p>
        @else
            <x-empty-state compact icon="notes" :title="__('mailclient.message.no_preview')" />
        @endif
    @elseif ($framed)
        <p class="px-4 pt-3 text-xs text-muted">{{ __('mailclient_reading.body.html_hint') }}</p>
        {{-- sandbox="" ohne allow-*: keine Skripte, keine Formulare, keine Pop-ups, fremder Ursprung. --}}
        <iframe sandbox="" src="{{ \App\Http\Controllers\MailClient\MailMessageBodyController::url($message) }}"
                class="mt-3 block h-[70vh] w-full rounded-b-box border-t border-base-300 bg-white"
                title="{{ __('mailclient_reading.body.frame_title') }}" referrerpolicy="no-referrer" data-mail-frame></iframe>
    @else
        @if ($body?->is_html_omitted)
            <p class="mb-2 text-xs text-muted">{{ __('mailclient_reading.body.html_omitted') }}</p>
        @endif
        @if (filled($body?->body_text))
            <div class="max-h-[70vh] overflow-auto whitespace-pre-wrap break-words rounded-box border border-base-300 bg-base-200/40 p-3 text-sm" data-mail-text>{{ $body->body_text }}</div>
            @if ($body->is_text_truncated)
                <p class="mt-1 text-xs text-muted">{{ __('mailclient_reading.body.text_truncated') }}</p>
            @endif
        @else
            <x-empty-state compact icon="notes" :title="__('mailclient_reading.body.empty')" />
        @endif
    @endif
</x-card>
