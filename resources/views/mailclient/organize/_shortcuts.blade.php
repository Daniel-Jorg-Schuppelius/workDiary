{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _shortcuts.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Favoriten und Suchordner der Person über der Postfachliste (MVP-2088). Beides kommt frisch aus dem Controller,
     nur für lesbare Postfächer; die Zahl nennt ungelesene Nachrichten.
     Variablen: $favorites, $searchFolders, $unreadByFolder, $unreadByAccount, $scope. --}}
@if ($favorites !== [] || $searchFolders !== [])
    <nav class="flex flex-wrap items-center gap-1 px-1 text-sm" aria-label="{{ __('mailclient_organize.shortcuts.label') }}" data-mail-shortcuts>
        @foreach ($favorites as $favorite)
            @php
                $favoriteFolder = $favorite['folder'];
                $favoriteAccount = $favorite['account'];
                $favoriteCount = $favoriteFolder !== null ? ($unreadByFolder[$favoriteFolder->id] ?? 0) : ($unreadByAccount[$favoriteAccount->id] ?? 0);
                $favoriteActive = ! $scope->spansFolders() && $favoriteAccount->is($scope->account)
                    && ($favoriteFolder === null || $favoriteFolder->is($scope->folder));
            @endphp
            <x-button size="xs" :tone="$favoriteActive ? 'primary' : 'ghost'" class="whitespace-nowrap"
                      :href="\App\Services\UI\DateRangeContext::keep(route('mailclient.index', array_filter(['account' => $favoriteAccount->sqid, 'folder' => $favoriteFolder?->sqid])))"
                      :aria-current="$favoriteActive ? 'page' : null" data-mail-favorite="{{ $favoriteAccount->sqid }}">
                <span class="inline-flex items-center gap-1">
                    <x-icon name="star" filled class="text-warning" />
                    <span class="max-w-48 truncate">{{ $favoriteFolder !== null ? \App\Services\MailClient\Organize\MailShortcuts::folderLabel($favoriteFolder) . ' · ' . $favoriteAccount->name : $favoriteAccount->name }}</span>
                    @if ($favoriteCount > 0)
                        <x-status-badge size="xs" tone="plain" class="whitespace-nowrap" :title="__('mailclient_organize.shortcuts.unread', ['count' => $favoriteCount])">{{ $favoriteCount }}</x-status-badge>
                    @endif
                </span>
            </x-button>
        @endforeach
        @foreach ($searchFolders as $entry)
            <x-button size="xs" tone="ghost" icon="saved_search" class="whitespace-nowrap"
                      :href="route('mailclient.index') . '?' . http_build_query((array) $entry['preset']->query)"
                      data-mail-search-folder="{{ $entry['preset']->sqid }}">
                <span class="inline-flex items-center gap-1">
                    <span class="max-w-48 truncate">{{ $entry['preset']->name }}</span>
                    @if ($entry['unread'] > 0)
                        <x-status-badge size="xs" tone="plain" class="whitespace-nowrap" :title="__('mailclient_organize.shortcuts.unread', ['count' => $entry['unread']])">{{ $entry['unread'] }}</x-status-badge>
                    @endif
                </span>
            </x-button>
        @endforeach
        @if ($searchFolders !== [])
            <a class="link link-hover ms-1 text-xs text-muted" href="{{ route('filter-presets.index', ['scope' => \App\Services\MailClient\Organize\MailShortcuts::PRESET_SCOPE]) }}">{{ __('mailclient_organize.shortcuts.manage') }}</a>
        @endif
    </nav>
@endif
