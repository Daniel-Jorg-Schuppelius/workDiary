{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _list_cell.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Zelle „Zuständig“ (MVP-2043), nur im gemeinsamen Postfach. Variablen: $message (Bearbeitung vorgeladen, MailboxController), $account. Keine Abfrage je Zeile. --}}
@if (isset($account) && ! $account->isPersonal())
@php
    $handling = $message->relationLoaded('handling') ? $message->getRelation('handling') : null;
    $assignee = $handling?->relationLoaded('assignee') ? $handling->getRelation('assignee') : null;
@endphp
<td class="whitespace-nowrap max-lg:hidden" data-mail-handling-cell>
    @if ($handling === null || ($assignee === null && $handling->handling_status === \App\Enums\MailClient\MailHandlingStatus::Open))
        <span class="text-muted" aria-hidden="true">—</span>
    @else
        <span class="flex items-center gap-2 font-normal">
            @if ($assignee !== null)
                <span class="block max-w-40 truncate" title="{{ $assignee->name }}">{{ $assignee->name }}</span>
            @endif
            @if ($handling->handling_status === \App\Enums\MailClient\MailHandlingStatus::Done)
                <x-status-badge :tone="$handling->handling_status->tone()" size="xs">{{ $handling->handling_status->label() }}</x-status-badge>
            @endif
        </span>
    @endif
</td>
@endif
