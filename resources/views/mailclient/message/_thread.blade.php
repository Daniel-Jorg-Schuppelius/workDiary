{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _thread.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Zusammengehörige Nachrichten desselben Postfachs (MVP-2039), älteste zuerst; zugeordnet über
     Gesprächsschlüssel, In-Reply-To und References, nie über den Betreff. Erwartet: $reading. --}}
@if ($reading->thread->isNotEmpty())
    <x-card as="section" :title="__('mailclient_reading.thread.heading')" icon="forum" :count="$reading->thread->count()" data-mail-thread>
        <p class="mb-2 text-xs text-muted">{{ __('mailclient_reading.thread.hint') }}</p>
        <ul class="divide-y divide-base-300 text-sm">
            @foreach ($reading->thread as $related)
                <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-2" data-mail-thread-item="{{ $related->sqid }}">
                    <a href="{{ route('mailclient.messages.show', $related) }}" @class(['link link-hover min-w-0 break-words', 'font-semibold' => ! $related->is_read])>
                        {{ $related->subject ?? __('mailclient.mailbox.no_subject') }}
                    </a>
                    <span class="text-xs text-muted">
                        {{ $related->from_name ?? $related->from_address }}
                        @if ($related->received_at !== null) · {{ $related->received_at->orgTz()->fdatetime() }}@endif
                        · {{ $related->folder->role === \App\Enums\MailClient\MailFolderRole::Custom ? $related->folder->name : $related->folder->role->label() }}
                    </span>
                </li>
            @endforeach
        </ul>
    </x-card>
@endif
