{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _row.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Zusatz in der Betreffzelle (MVP-2088): Ordner und Postfach über mehrere Ordner, Kategorien und verknüpfte Objekte
     (Fachakte, Nachverfolgung). Alles vorgeladen (MailboxController), keine Abfrage je Zeile.
     Variablen: $message, $scope, $rowCategories, $rowLinked (MailLinkedObjects). --}}
@if ($scope->spansFolders() || $rowCategories !== [] || $rowLinked !== [])
    <span class="mt-0.5 flex min-w-0 flex-wrap items-center gap-1 text-xs font-normal">
        @if ($scope->spansFolders() && $message->relationLoaded('folder') && $message->folder !== null)
            <span class="inline-flex max-w-56 items-center gap-1 truncate text-muted" data-mail-location>
                <x-icon name="folder" class="text-[1em]" />{{ \App\Services\MailClient\Organize\MailShortcuts::folderLabel($message->folder) }}@if ($scope->allAccounts && $message->relationLoaded('account') && $message->account !== null) · {{ $message->account->name }}@endif
            </span>
        @endif
        @foreach ($rowCategories as $category)
            @include('mailclient.organize._badge', ['category' => $category])
        @endforeach
        @foreach (array_slice($rowLinked, 0, 2) as $linked)
            <span class="inline-flex max-w-56 items-center gap-1 truncate text-muted" title="{{ $linked['label'] }}" data-mail-linked>
                <x-icon :name="$linked['icon']" class="text-[1em]" />{{ $linked['label'] }}
            </span>
        @endforeach
        @if (count($rowLinked) > 2)
            <span class="text-muted">{{ __('mailclient_organize.linked.more', ['count' => count($rowLinked) - 2]) }}</span>
        @endif
    </span>
@endif
