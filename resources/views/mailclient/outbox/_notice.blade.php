{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _notice.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Hinweis im Postfach (MVP-2041): eigene Versandaufträge, die noch unterwegs sind oder eine Entscheidung brauchen.
     Der Postausgang gilt je Person über alle Postfächer; $account bestimmt nur, wo der Hinweis steht. --}}
@inject('mailDispatches', 'App\Services\MailClient\Send\MailDispatchService')
@php
    $outboxUser = auth()->user();
    $outboxCounts = $outboxUser instanceof \App\Models\Platform\User ? $mailDispatches->openCounts($outboxUser) : ['attention' => 0, 'pending' => 0];
@endphp
@if ($outboxCounts['attention'] > 0 || $outboxCounts['pending'] > 0)
    <div role="status" @class(['alert alert-soft flex flex-wrap items-center gap-2 py-2 text-sm', 'alert-warning' => $outboxCounts['attention'] > 0, 'alert-info' => $outboxCounts['attention'] === 0])
         data-mail-outbox-notice>
        <x-icon :name="$outboxCounts['attention'] > 0 ? 'warning' : 'outbox'" />
        <span>
            @if ($outboxCounts['attention'] > 0)
                {{ trans_choice('mailclient_send.notice.attention', $outboxCounts['attention'], ['count' => $outboxCounts['attention']]) }}
            @endif
            @if ($outboxCounts['pending'] > 0)
                {{ trans_choice('mailclient_send.notice.pending', $outboxCounts['pending'], ['count' => $outboxCounts['pending']]) }}
            @endif
        </span>
        <a class="link link-hover ms-auto" href="{{ route('mailclient.outbox.index') }}">{{ __('mailclient_send.notice.open') }}</a>
    </div>
@endif
