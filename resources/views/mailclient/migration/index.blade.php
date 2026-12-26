{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Umstieg (Feature 209, MVP-2091): eigene Import- und Exportläufe. Variablen: $runs (Seite), $counts (id → Stand → Anzahl),
     $kinds. Offene Läufe immer, abgeschlossene im Zeitraum der Kopfzeile. --}}

@extends('layouts.app')

@section('title', __('mailclient_migration.title'))
@section('nav-title', __('mailclient_migration.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('mailclient_migration.subtitle')" back-route="mailclient.index" :back-label="__('mailclient_migration.back')">
    <x-slot:actions>
        <x-icon-btn icon="move_to_inbox" size="sm" placement="bar" show-label data-entry-modal-trigger :href="route('mailclient.migration.create', 'mail')">{{ __('mailclient_migration.action.import_mail') }}</x-icon-btn>
        <x-icon-btn icon="unarchive" size="sm" placement="bar" show-label data-entry-modal-trigger :href="route('mailclient.migration.export.create', \App\Services\UI\DateRangeContext::addressParameters(request()))">{{ __('mailclient_migration.action.export_mail') }}</x-icon-btn>
        @foreach ($kinds as $kind)
            @continue($kind === \App\Enums\MailClient\MailMigrationKind::Mail)
            <x-icon-btn icon="upload" size="sm" placement="menu" show-label data-entry-modal-trigger :href="route('mailclient.migration.create', $kind->value)">{{ __('mailclient_migration.action.import_kind', ['kind' => $kind->label()]) }}</x-icon-btn>
        @endforeach
        @if (Route::has('address-book.export'))
            <x-icon-btn icon="contacts" size="sm" placement="menu" show-label :href="route('address-book.export', ['book' => 'personal'])">{{ __('mailclient_migration.action.export_contacts') }}</x-icon-btn>
        @endif
        @if (Route::has('events.ics.personal'))
            <x-icon-btn icon="event" size="sm" placement="menu" show-label :href="route('events.ics.personal')">{{ __('mailclient_migration.action.export_calendar') }}</x-icon-btn>
        @endif
    </x-slot:actions>

    <x-table scroll="flex" :pinRows="true" :caption="__('mailclient_migration.title')">
        <x-slot:head>
            <tr>
                <th>{{ __('mailclient_migration.column.status') }}</th>
                <th>{{ __('mailclient_migration.column.kind') }}</th>
                <th class="max-md:hidden">{{ __('mailclient_migration.column.target') }}</th>
                <th class="text-right">{{ __('mailclient_migration.column.progress') }}</th>
                <th class="text-right max-md:hidden">{{ __('mailclient_migration.column.time') }}</th>
                <th class="w-px"><span class="sr-only">{{ __('mailclient_migration.column.actions') }}</span></th>
            </tr>
        </x-slot:head>
        @forelse ($runs as $run)
            @php
                /** @var \App\Models\MailClient\MailMigrationRun $run */
                $count = $counts[$run->id] ?? [];
                $total = array_sum($count);
                $finished = ($count['done'] ?? 0) + ($count['duplicate'] ?? 0) + ($count['skipped'] ?? 0) + ($count['failed'] ?? 0);
            @endphp
            <tr class="hover" data-mail-migration="{{ $run->sqid }}" data-mail-migration-status="{{ $run->status->value }}">
                <td class="whitespace-nowrap">
                    <x-status-badge :tone="$run->status->tone()" :label="$run->status->label()" />
                    @if ($run->error_code !== null)
                        <span class="block text-xs text-muted">{{ __('mailclient_migration.error.' . $run->error_code) }}</span>
                    @endif
                </td>
                <td>
                    <a class="link link-hover" href="{{ route('mailclient.migration.show', $run) }}">{{ $run->direction->label() }} · {{ $run->kind->label() }}</a>
                    @if (($count['failed'] ?? 0) > 0)
                        <span class="block text-xs text-error">{{ trans_choice('mailclient_migration.show.failed_count', $count['failed'], ['count' => $count['failed']]) }}</span>
                    @endif
                </td>
                <td class="max-md:hidden">
                    @if ($run->account !== null)
                        <span class="block max-w-64 truncate">{{ $run->account->name }}{{ $run->folder !== null ? ' · ' . $run->folder->path : '' }}</span>
                    @else
                        —
                    @endif
                </td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ $finished }} / {{ $total }}</td>
                <td class="whitespace-nowrap text-right max-md:hidden">{{ ($run->finished_at ?? $run->updated_at)?->orgTz()->fdatetime() ?? '—' }}</td>
                <td class="text-right whitespace-nowrap">
                    <div class="flex items-center justify-end gap-1">
                        <x-icon-btn icon="visibility" size="xs" :href="route('mailclient.migration.show', $run)" :label="__('mailclient_migration.action.open')" />
                        <x-action-form :action="route('mailclient.migration.destroy', $run)" method="DELETE"
                                       :confirm="__('mailclient_migration.confirm.discard')" confirm-icon="delete" confirm-tone="error"
                                       :confirm-label="__('mailclient_migration.action.discard')">
                            <x-icon-btn icon="delete" size="xs" tone="error" type="submit" :label="__('mailclient_migration.action.discard')" />
                        </x-action-form>
                    </div>
                </td>
            </tr>
        @empty
            <x-table.empty icon="move_up" :colspan="6" :title="__('mailclient_migration.empty.title')" :message="__('mailclient_migration.empty.message')" compact />
        @endforelse
    </x-table>

    <x-pagination :paginator="$runs" standing />
</x-index-page>
@endsection
