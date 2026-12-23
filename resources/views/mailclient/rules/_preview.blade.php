{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _preview.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Probelauf einer Regel (MVP-2089): Treffer unter den jüngsten Nachrichten des Posteingangs, ohne Wirkung.
     Variablen: $account, $rule, $matches (MailMessage), $scanned. --}}
<x-modal
    :title="__('mailclient_rules.preview.title', ['name' => $rule->name])"
    :eyebrow="$account->name"
    icon="preview"
    tone="primary"
    hide-footer
>
    <div role="note" class="alert alert-info alert-soft" data-mail-rule-preview="{{ $matches->count() }}">
        <x-icon name="info" />
        <span>{{ __('mailclient_rules.preview.hint', ['count' => $scanned]) }}</span>
    </div>

    @if ($matches->isEmpty())
        <x-empty-state compact icon="search_off" :title="__('mailclient_rules.preview.empty')" />
    @else
        <p class="text-sm">{{ __('mailclient_rules.preview.found', ['count' => $matches->count()]) }}</p>
        <ul class="flex flex-col divide-y divide-base-300">
            @foreach ($matches as $match)
                <li class="flex flex-col py-2" data-mail-rule-match="{{ $match->sqid }}">
                    <a class="link link-hover font-medium" href="{{ route('mailclient.messages.show', $match) }}">{{ $match->subject ?? __('mailclient.mailbox.no_subject') }}</a>
                    <span class="text-muted text-xs">
                        {{ $match->from_name ?? $match->from_address ?? '—' }}
                        @if ($match->received_at !== null)
                            · {{ $match->received_at->orgTz()->fdatetime() }}
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
</x-modal>
