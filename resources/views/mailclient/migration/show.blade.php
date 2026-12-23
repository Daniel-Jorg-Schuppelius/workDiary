{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Ein Umstiegslauf (MVP-2091): Vorschau mit Auswahl vor dem Start, danach Stand je Eintrag.
     Unvollständiges bleibt sichtbar (gescheitert, nicht übernehmbar). Variablen: $run, $items (Seite), $counts (Stand → Anzahl),
     $state (Filter oder null), $stale (läuft ohne Fortschritt), $blocker (Code oder null). --}}

@extends('layouts.app')

@section('title', __('mailclient_migration.title'))
@section('nav-title', __('mailclient_migration.title'))
@include('partials.page-fill')

@php
    use App\Enums\MailClient\{MailMigrationDirection, MailMigrationItemState, MailMigrationKind, MailMigrationStatus};

    /** @var \App\Models\MailClient\MailMigrationRun $run */
    $status = $run->status;
    $prepared = $status === MailMigrationStatus::Prepared;
    $export = $run->direction === MailMigrationDirection::Export;
    $subtitle = $run->direction->label() . ' · ' . $run->kind->label()
        . ($run->account !== null ? ' · ' . $run->account->name . ($run->folder !== null ? ' / ' . $run->folder->path : '') : '');
    $selectable = $prepared && ($counts['pending'] ?? 0) > 0;
@endphp

@section('content')
<x-index-page overflow="clip" :subtitle="$subtitle" :badge="$status->label()" :badge-tone="$status->tone()" back-route="mailclient.migration.index" :back-label="__('mailclient_migration.back_to_list')">
    <x-slot:actions>
        @if ($selectable)
            <x-button type="submit" form="mail-migration-select" tone="outline" size="sm" icon="checklist" placement="bar">{{ __('mailclient_migration.action.save_selection') }}</x-button>
        @endif
        @if ($prepared)
            <x-action-form :action="route('mailclient.migration.start', $run)"
                           :confirm="__('mailclient_migration.confirm.start', ['count' => $counts['pending'] ?? 0])" confirm-icon="play_arrow" confirm-tone="primary"
                           :confirm-label="__('mailclient_migration.action.start')">
                <x-icon-btn icon="play_arrow" tone="primary" size="sm" type="submit" placement="bar" show-label>{{ __('mailclient_migration.action.start') }}</x-icon-btn>
            </x-action-form>
        @endif
        @if ($status === MailMigrationStatus::Running)
            <x-action-form :action="route('mailclient.migration.pause', $run)">
                <x-icon-btn icon="pause" size="sm" type="submit" placement="bar" show-label>{{ __('mailclient_migration.action.pause') }}</x-icon-btn>
            </x-action-form>
        @endif
        @if ($status === MailMigrationStatus::Paused || $stale)
            <x-action-form :action="route('mailclient.migration.resume', $run)">
                <x-icon-btn icon="play_arrow" tone="primary" size="sm" type="submit" placement="bar" show-label>{{ __('mailclient_migration.action.resume') }}</x-icon-btn>
            </x-action-form>
        @endif
        @if ($status === MailMigrationStatus::Incomplete)
            <x-action-form :action="route('mailclient.migration.retry', $run)">
                <x-icon-btn icon="replay" size="sm" type="submit" placement="bar" show-label>{{ __('mailclient_migration.action.retry') }}</x-icon-btn>
            </x-action-form>
        @endif
        @if ($export && ($counts['done'] ?? 0) > 0)
            <x-icon-btn icon="download" size="sm" placement="bar" show-label :href="route('mailclient.migration.download', $run)">{{ __('mailclient_migration.action.download') }}</x-icon-btn>
        @endif
        <x-action-form :action="route('mailclient.migration.destroy', $run)" method="DELETE"
                       :confirm="__('mailclient_migration.confirm.discard')" confirm-icon="delete" confirm-tone="error"
                       :confirm-label="__('mailclient_migration.action.discard')">
            <x-icon-btn icon="delete" size="sm" type="submit" placement="danger" show-label>{{ __('mailclient_migration.action.discard') }}</x-icon-btn>
        </x-action-form>
    </x-slot:actions>

    @if ($blocker !== null)
        <div role="alert" class="alert alert-warning alert-soft" data-mail-migration-blocker="{{ $blocker }}">{{ __('mailclient_migration.error.' . $blocker) }}</div>
    @elseif ($run->error_code !== null && $status === MailMigrationStatus::Paused)
        <div role="alert" class="alert alert-warning alert-soft" data-mail-migration-error="{{ $run->error_code }}">{{ __('mailclient_migration.show.paused_because', ['reason' => __('mailclient_migration.error.' . $run->error_code)]) }}</div>
    @elseif ($stale)
        <div role="alert" class="alert alert-warning alert-soft" data-mail-migration-stale>{{ __('mailclient_migration.show.stale') }}</div>
    @elseif ($status === MailMigrationStatus::Running)
        <div role="note" class="alert alert-info alert-soft">{{ __('mailclient_migration.show.running') }}</div>
    @elseif ($prepared)
        <div role="note" class="alert alert-info alert-soft">{{ __('mailclient_migration.show.preview.' . ($run->kind === MailMigrationKind::Mail ? 'mail' : 'other')) }}</div>
    @elseif ($status === MailMigrationStatus::Incomplete)
        <div role="alert" class="alert alert-error alert-soft" data-mail-migration-incomplete>{{ trans_choice('mailclient_migration.show.incomplete', $counts['failed'] ?? 0, ['count' => $counts['failed'] ?? 0]) }}</div>
    @endif
    @if ($prepared && (int) $run->option('elsewhere', 0) > 0 && in_array($run->kind, [MailMigrationKind::Calendar, MailMigrationKind::Tasks], true))
        <div role="note" class="alert alert-info alert-soft" data-mail-migration-elsewhere>{{ trans_choice('mailclient_migration.show.elsewhere.' . $run->kind->value, (int) $run->option('elsewhere'), ['count' => (int) $run->option('elsewhere')]) }}</div>
    @endif

    <div class="grid grid-cols-2 gap-2 md:grid-cols-5">
        @foreach (MailMigrationItemState::cases() as $case)
            <x-kpi-tile :label="$case->label()" :value="$counts[$case->value] ?? 0" :tone="$case->tone() === 'ghost' ? 'neutral' : $case->tone()"
                        :active="$state === $case"
                        :href="route('mailclient.migration.show', [$run, 'state' => $state === $case ? null : $case->value])" />
        @endforeach
    </div>

    @if ($selectable)
        <form method="POST" action="{{ route('mailclient.migration.select', $run) }}" id="mail-migration-select" class="contents">
            @csrf
        </form>
    @endif

    <x-table scroll="flex" :pinRows="true" :caption="__('mailclient_migration.show.items')">
        <x-slot:head>
            <tr>
                @if ($selectable)
                    <th class="w-px"><span class="sr-only">{{ __('mailclient_migration.column.select') }}</span></th>
                @endif
                <th class="w-px text-right">{{ __('mailclient_migration.column.position') }}</th>
                <th>{{ __('mailclient_migration.column.entry') }}</th>
                <th class="max-md:hidden">{{ __('mailclient_migration.column.details') }}</th>
                <th>{{ __('mailclient_migration.column.state') }}</th>
            </tr>
        </x-slot:head>
        @forelse ($items as $item)
            @php
                /** @var \App\Models\MailClient\MailMigrationItem $item */
                $data = $item->payload ?? [];
                [$title, $detail] = match (true) {
                    $run->kind === MailMigrationKind::Mail => [
                        $data['subject'] ?? ($data['name'] ?? __('mailclient_migration.show.no_subject')),
                        implode(' · ', array_filter([$data['from'] ?? null, isset($data['date']) ? \Carbon\CarbonImmutable::parse($data['date'])->orgTz()->fdatetime() : null])),
                    ],
                    $run->kind === MailMigrationKind::Contacts => [
                        (trim(($data['data']['contact_first_name'] ?? '') . ' ' . ($data['data']['contact_last_name'] ?? '')) ?: null) ?? $data['data']['contact_name'] ?? $data['data']['company'] ?? $data['data']['email'] ?? '—',
                        implode(' · ', array_filter([$data['data']['email'] ?? null, $data['data']['company'] ?? null, $data['match'] ?? null])),
                    ],
                    $run->kind === MailMigrationKind::Calendar => [
                        $data['title'] ?? '—',
                        implode(' · ', array_filter([
                            isset($data['start']) ? $data['start'] . (($data['end'] ?? $data['start']) !== $data['start'] ? ' – ' . $data['end'] : '') : null,
                            ! empty($data['all_day']) ? __('mailclient_migration.show.all_day') : null,
                            ! empty($data['rule']) ? __('mailclient_migration.show.series') : null,
                        ])),
                    ],
                    default => [
                        $data['title'] ?? '—',
                        implode(' · ', array_filter([
                            match (true) {
                                isset($data['due_at']) => __('mailclient_migration.show.due', ['date' => \Carbon\CarbonImmutable::parse($data['due_at'])->orgTz()->fdatetime()]),
                                isset($data['due']) => __('mailclient_migration.show.due', ['date' => $data['due']]),
                                default => null,
                            },
                            ! empty($data['completed']) ? __('mailclient_migration.show.completed') : null,
                        ])),
                    ],
                };
                $notes = array_map(static fn (string $code): string => __('mailclient_migration.notice.' . $code), $data['notices'] ?? []);
                $reason = match (true) {
                    $item->error_code !== null => __('mailclient_migration.error.' . $item->error_code),
                    isset($data['duplicate_of']) => __('mailclient_migration.duplicate_of.' . $data['duplicate_of']),
                    default => null,
                };
            @endphp
            <tr class="hover" data-mail-migration-item="{{ $item->position }}" data-mail-migration-item-state="{{ $item->state->value }}">
                @if ($selectable)
                    <td>
                        @if ($item->state === MailMigrationItemState::Pending)
                            <input type="hidden" name="shown[]" value="{{ $item->position }}" form="mail-migration-select">
                            <input type="checkbox" class="checkbox checkbox-sm" name="selected[]" value="{{ $item->position }}" form="mail-migration-select"
                                   @checked($item->is_selected) aria-label="{{ __('mailclient_migration.column.select') }}">
                        @endif
                    </td>
                @endif
                <td class="text-right tabular-nums">{{ $item->position }}</td>
                <td class="min-w-0"><span class="block max-w-xl truncate">{{ $title }}</span></td>
                <td class="max-md:hidden">
                    <span class="block max-w-md truncate text-sm">{{ $detail !== '' ? $detail : '—' }}</span>
                    @foreach ($notes as $note)
                        <span class="block text-xs text-muted">{{ $note }}</span>
                    @endforeach
                </td>
                <td class="whitespace-nowrap">
                    <x-status-badge size="xs" :tone="$item->state->tone()" :label="$item->state->label()" />
                    @if ($reason !== null)
                        <span class="block text-xs {{ $item->state === MailMigrationItemState::Failed ? 'text-error' : 'text-muted' }}" data-mail-migration-reason>{{ $reason }}</span>
                    @endif
                </td>
            </tr>
        @empty
            <x-table.empty icon="inbox" :colspan="$selectable ? 5 : 4" :title="__('mailclient_migration.show.empty')" compact />
        @endforelse
    </x-table>

    <x-pagination :paginator="$items" standing />
</x-index-page>
@endsection
