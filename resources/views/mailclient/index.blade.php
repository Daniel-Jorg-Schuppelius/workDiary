{{--
  Created on   : Thu Dec 17 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Postfachseite (Feature 209, MVP-2038; Ansichten über mehrere Ordner, Kategorien, Favoriten und Suchordner
     MVP-2088). Variablen: siehe MailboxController::index(). --}}

@extends('layouts.app')

@section('title', __('mailclient.title'))
@section('nav-title', __('mailclient.title'))
@include('partials.page-fill')

@php
    /** @var \App\Services\MailClient\Organize\MailListScope $scope */
    $accountsUrl = route('mailclient.accounts.index');
    $listParams = $scope->location();
    $allScope = \App\Services\MailClient\Organize\MailListScope::ALL;
    // Haken der Folge-MVPs (Phase 207): Spalten erscheinen erst, wenn ihre Teilansicht existiert.
    // Auswahlaktionen gelten je Ordner, die Zuständigkeit je Postfach.
    $bulkActions = view()->exists('mailclient.actions._list') && ! $scope->spansFolders();
    $teamColumn = view()->exists('mailclient.team._list_cell') && ! $scope->allAccounts;
    $columns = 5 + ($bulkActions ? 1 : 0) + ($teamColumn ? 1 : 0);
    $subtitle = match (true) {
        $scope->allAccounts => __('mailclient_organize.scope.all_accounts'),
        $account !== null => $account->name . ' · ' . $account->email_address,
        default => __('mailclient.subtitle'),
    };
@endphp

@section('content')
<x-index-page overflow="clip" :subtitle="$subtitle">
    <x-slot:actions>
        @if ($homeAccount !== null)
            @includeIf('mailclient.compose._toolbar', ['account' => $homeAccount, 'accounts' => $accounts])
        @endif
        @if ($account !== null && $account->status->allowsSync())
            <x-action-form :action="route('mailclient.sync', $account)">
                <x-icon-btn icon="sync" size="sm" type="submit" placement="bar" show-label>{{ __('mailclient.mailbox.action.sync') }}</x-icon-btn>
            </x-action-form>
        @endif
        @if ($account !== null && $folder !== null)
            <x-action-form :action="route('mailclient.favorites.toggle')">
                <input type="hidden" name="account" value="{{ $account->sqid }}">
                <input type="hidden" name="folder" value="{{ $folder->sqid }}">
                <x-icon-btn :icon="$folderFavorite !== null ? 'star' : 'star_border'" size="sm" type="submit" placement="menu" show-label data-mail-favorite-toggle="folder">{{ __('mailclient_organize.action.' . ($folderFavorite !== null ? 'unfavorite_folder' : 'favorite_folder')) }}</x-icon-btn>
            </x-action-form>
        @endif
        @if ($account !== null && ! $scope->allAccounts)
            <x-action-form :action="route('mailclient.favorites.toggle')">
                <input type="hidden" name="account" value="{{ $account->sqid }}">
                <x-icon-btn :icon="$accountFavorite !== null ? 'star' : 'star_border'" size="sm" type="submit" placement="menu" show-label data-mail-favorite-toggle="account">{{ __('mailclient_organize.action.' . ($accountFavorite !== null ? 'unfavorite_account' : 'favorite_account')) }}</x-icon-btn>
            </x-action-form>
            <x-icon-btn icon="label" size="sm" placement="menu" :href="route('mailclient.accounts.categories.index', $account)" show-label>{{ __('mailclient_organize.action.manage') }}</x-icon-btn>
            @includeIf('mailclient.rules._toolbar', ['account' => $account])
        @endif
        @if ($homeAccount !== null && ($hasActiveFilters || $scope->spansFolders()))
            <x-icon-btn icon="saved_search" size="sm" placement="menu" show-label data-entry-modal-trigger
                        :href="route('filter-presets.create', ['scope' => \App\Services\MailClient\Organize\MailShortcuts::PRESET_SCOPE, 'query' => \Illuminate\Support\Arr::except(request()->query(), ['page', 'preset'])])">{{ __('mailclient_organize.action.save_search') }}</x-icon-btn>
        @endif
        @if ($filters['q'] !== null)
            <x-icon-btn icon="travel_explore" size="sm" placement="menu" :href="route('search.index', ['q' => $filters['q']])" show-label>{{ __('mailclient_organize.action.search_everywhere') }}</x-icon-btn>
        @endif
        <x-icon-btn icon="manage_accounts" size="sm" placement="menu" :href="$accountsUrl" show-label>{{ __('mailclient.mailbox.action.accounts') }}</x-icon-btn>
        <x-icon-btn icon="move_up" size="sm" placement="menu" :href="route('mailclient.migration.index')" show-label>{{ __('mailclient_migration.title') }}</x-icon-btn>
    </x-slot:actions>

    @includeIf('mailclient.workspace._tabs', ['account' => $homeAccount])

    @if ($homeAccount === null)
        <x-empty-state framed icon="mail" :title="__('mailclient.empty_title')" :message="__('mailclient.empty_text')">
            <x-slot:action>
                <x-icon-btn icon="add_link" tone="primary" size="sm" :href="$accountsUrl" show-label>{{ __('mailclient.mailbox.action.connect') }}</x-icon-btn>
            </x-slot:action>
        </x-empty-state>
    @else
        <x-filter-bar :action="route('mailclient.index')" :reset="$hasActiveFilters ? route('mailclient.index', $listParams) : null">
            @if ($accounts->count() > 1)
                <x-filter-field :label="__('mailclient.mailbox.filter.account')" for="mail-account" class="min-w-48">
                    <select id="mail-account" name="account" class="select select-sm select-bordered w-full" data-autosubmit>
                        <option value="{{ $allScope }}" @selected($scope->allAccounts)>{{ __('mailclient_organize.scope.all_accounts') }}{{ $unreadTotal > 0 ? ' (' . $unreadTotal . ')' : '' }}</option>
                        @foreach ($accounts as $option)
                            <option value="{{ $option->sqid }}" @selected($option->is($account))>{{ $option->name }}{{ ($unreadByAccount[$option->id] ?? 0) > 0 ? ' (' . $unreadByAccount[$option->id] . ')' : '' }}</option>
                        @endforeach
                    </select>
                </x-filter-field>
            @endif
            @if ($folders->isNotEmpty())
                <x-filter-field :label="__('mailclient.mailbox.filter.folder')" for="mail-folder" class="min-w-48">
                    <select id="mail-folder" name="folder" class="select select-sm select-bordered w-full" data-autosubmit>
                        <option value="{{ $allScope }}" @selected($scope->allFolders)>{{ __('mailclient_organize.scope.all_folders') }}{{ ($unreadByAccount[$account->id] ?? 0) > 0 ? ' (' . $unreadByAccount[$account->id] . ')' : '' }}</option>
                        @foreach ($folders as $option)
                            <option value="{{ $option->sqid }}" @selected($option->is($folder)) @disabled(! $option->is_selectable)>{{ str_repeat("\u{00A0}\u{00A0}", $depths[$option->id] ?? 0) }}{{ $option->role === \App\Enums\MailClient\MailFolderRole::Custom ? $option->name : $option->role->label() }}{{ ($unreadByFolder[$option->id] ?? 0) > 0 ? ' (' . $unreadByFolder[$option->id] . ')' : '' }}</option>
                        @endforeach
                    </select>
                </x-filter-field>
            @endif
            @if ($categoryOptions->isNotEmpty())
                <x-filter-field :label="__('mailclient_organize.filter.category')" for="mail-category" class="min-w-40">
                    <select id="mail-category" name="category" class="select select-sm select-bordered w-full" data-autosubmit>
                        <option value="">{{ __('mailclient_organize.filter.any_category') }}</option>
                        @foreach ($categoryOptions as $option)
                            <option value="{{ $option->sqid }}" @selected($filters['category'] === $option->sqid)>{{ $option->name }}{{ $scope->allAccounts && $option->account !== null ? ' · ' . $option->account->name : '' }}</option>
                        @endforeach
                    </select>
                </x-filter-field>
            @endif
            <x-filter-field :label="__('mailclient.mailbox.filter.search')" for="mail-q" class="min-w-60 flex-1">
                <input id="mail-q" type="search" name="q" value="{{ $filters['q'] }}" maxlength="120"
                       class="input input-sm input-bordered w-full"
                       placeholder="{{ __('mailclient.mailbox.filter.search_placeholder') }}">
            </x-filter-field>
            <x-filter-toggle name="unread" :label="__('mailclient.mailbox.filter.unread')" :checked="$filters['unread']" />
            <x-filter-toggle name="flagged" :label="__('mailclient.mailbox.filter.flagged')" :checked="$filters['flagged']" />
        </x-filter-bar>

        @include('mailclient.organize._shortcuts')
        @include('mailclient.mailbox._state')
        @includeIf('mailclient.outbox._notice', ['account' => $homeAccount])
        @if ($account !== null)
            @includeIf('mailclient.compose._open_drafts', ['account' => $account])
        @endif

        <div data-bulk-form class="contents">
        @if ($bulkActions)
            @include('mailclient.actions._list', ['account' => $account, 'folder' => $folder, 'folders' => $folders])
        @endif
        <x-table scroll="flex" :pinRows="true" table-sort="server" :caption="__('mailclient.title')"
                 :route="route('mailclient.index')" :current-sort="$sort" :current-dir="$dir"
                 :sort-params="request()->except(['sort', 'dir', 'page'])">
            <x-slot:head>
                <tr>
                    @if ($bulkActions)
                        <th class="w-8"><input type="checkbox" class="checkbox checkbox-sm" data-bulk-select-all aria-label="{{ __('mailclient.mailbox.select_all') }}"></th>
                    @endif
                    <x-table.th class="w-16"><span class="sr-only">{{ __('mailclient.mailbox.column.state') }}</span></x-table.th>
                    <x-table.th sort="from" class="max-md:hidden">{{ __('mailclient.mailbox.column.from') }}</x-table.th>
                    <x-table.th sort="subject">{{ __('mailclient.mailbox.column.subject') }}</x-table.th>
                    @if ($teamColumn)
                        @include('mailclient.team._list_head')
                    @endif
                    <x-table.th sort="received" default align="right" class="max-md:hidden">{{ __('mailclient.mailbox.column.received') }}</x-table.th>
                    <x-table.th class="w-10" align="right"><span class="sr-only">{{ __('mailclient.mailbox.column.attachment') }}</span></x-table.th>
                </tr>
            </x-slot:head>
            @forelse ($messages as $message)
                @php
                    $subject = $message->subject ?? __('mailclient.mailbox.no_subject');
                    $sender = $message->from_name ?? $message->from_address ?? __('mailclient.mailbox.unknown_sender');
                    $received = $message->received_at?->orgTz()->fdatetime();
                @endphp
                <tr @class(['hover', 'font-semibold' => ! $message->is_read]) data-mail-message="{{ $message->sqid }}">
                    @if ($bulkActions)
                        <td><input type="checkbox" class="checkbox checkbox-sm" data-bulk-checkbox name="ids[]" value="{{ $message->sqid }}" aria-label="{{ __('mailclient.mailbox.select', ['subject' => $subject]) }}"></td>
                    @endif
                    <td class="whitespace-nowrap">
                        @unless ($message->is_read)
                            <span title="{{ __('mailclient.mailbox.state.unread') }}"><x-icon name="mark_email_unread" class="text-primary" /><span class="sr-only">{{ __('mailclient.mailbox.state.unread') }}</span></span>
                        @endunless
                        @if ($message->is_flagged)
                            <span title="{{ __('mailclient.mailbox.state.flagged') }}"><x-icon name="flag" filled class="text-error" /><span class="sr-only">{{ __('mailclient.mailbox.state.flagged') }}</span></span>
                        @endif
                    </td>
                    <td class="max-md:hidden">
                        <span class="block max-w-56 truncate" title="{{ $message->from_address }}">{{ $sender }}</span>
                    </td>
                    <td class="min-w-0">
                        <span class="block truncate text-xs font-normal text-muted md:hidden">{{ $sender }}@if ($received) · {{ $received }}@endif</span>
                        <a href="{{ route('mailclient.messages.show', $message) }}"
                           class="link link-hover block max-w-xl truncate rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                           aria-label="{{ __('mailclient.mailbox.action.open', ['subject' => $subject]) }}">{{ $subject }}</a>
                        @include('mailclient.organize._row', [
                            'message' => $message,
                            'scope' => $scope,
                            'rowCategories' => $categoriesByMessage[$message->id] ?? [],
                            'rowLinked' => $linkedByMessage[$message->id] ?? [],
                        ])
                    </td>
                    @if ($teamColumn)
                        @include('mailclient.team._list_cell', ['message' => $message, 'account' => $account])
                    @endif
                    <td class="whitespace-nowrap text-right max-md:hidden">{{ $received ?? '—' }}</td>
                    <td class="text-right">
                        @if ($message->has_attachments)
                            <span title="{{ __('mailclient.mailbox.state.attachment') }}"><x-icon name="attach_file" class="text-muted" /><span class="sr-only">{{ __('mailclient.mailbox.state.attachment') }}</span></span>
                        @endif
                    </td>
                </tr>
            @empty
                @if ($folder === null && ! $scope->spansFolders())
                    <x-table.empty icon="folder_off" :colspan="$columns" :title="__('mailclient.mailbox.empty.' . ($account?->last_synced_at === null ? 'syncing_title' : 'no_folders_title'))"
                                   :message="__('mailclient.mailbox.empty.' . ($account?->last_synced_at === null ? 'syncing_text' : 'no_folders_text'))" />
                @elseif ($filters['q'] !== null || $filters['category'] !== null)
                    <x-table.empty icon="search_off" :colspan="$columns" :title="__('mailclient.mailbox.empty.search_title')" :message="__('mailclient.mailbox.empty.search_text')" />
                @elseif ($account !== null && $account->last_synced_at === null && $syncedFrom === null)
                    <x-table.empty icon="hourglass_top" :colspan="$columns" :title="__('mailclient.mailbox.empty.syncing_title')" :message="__('mailclient.mailbox.empty.syncing_text')" />
                @else
                    <x-table.empty icon="inbox" :colspan="$columns" :title="__('mailclient.mailbox.empty.title')" :message="__('mailclient.mailbox.empty.text')" />
                @endif
            @endforelse
        </x-table>
        </div>

        <x-pagination :paginator="$messages" standing />
    @endif
</x-index-page>
@endsection
