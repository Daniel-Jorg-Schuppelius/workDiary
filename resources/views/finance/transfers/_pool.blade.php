{{--
  Created on   : Thu Dec 31 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _pool.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Übergabe-Vorrat (MVP-2123): je Kunde und Kanal, was noch zu übergeben ist,
  mit Sammelanlage der Entwürfe. Zeilen mit offenem Entwurf oder gesperrtem
  Ziel sind nicht wählbar.
--}}
@php
    /** @var array{rows: list<array<string, mixed>>, outside: int, all: bool, period: array{from: string|null, to: string|null}} $pool */
    $poolQuery = array_filter(['view' => 'pool', 'customer' => $filters['customer'], 'channel' => $filters['channel'] !== 'all' ? $filters['channel'] : null, 'target' => $filters['target'] !== 'all' ? $filters['target'] : null]);
    $hasSelectable = collect($pool['rows'])->contains(fn (array $row): bool => $row['selectable']);
@endphp

@if ($pool['outside'] > 0)
    {{-- Offene-Posten-Schutz wie in „Offene Zeiten“: nichts außerhalb des Zeitraums lautlos ausblenden. --}}
    <div role="alert" class="alert alert-warning text-sm">
        <x-icon name="event_busy" />
        <span>{{ trans_choice('finance.pool.outside_range', $pool['outside'], ['count' => $pool['outside']]) }}</span>
        <a href="{{ route('finance.transfers.index', array_merge($poolQuery, ['all' => 1])) }}" class="link whitespace-nowrap">
            {{ __('finance.pool.outside_range_show_all') }}
        </a>
    </div>
@endif

@if ($resaleDraftable)
    <div role="status" class="alert text-sm">
        <x-icon name="subscriptions" />
        <span>{{ __('finance.pool.resale_hint') }}</span>
        <x-icon-btn icon="receipt_long" tone="ghost" size="sm" data-entry-modal-trigger
                    :href="route('finance.resale.periods.draft.create')" show-label>{{ __('resale.draft.action') }}</x-icon-btn>
    </div>
@endif

<form method="POST" action="{{ route('finance.transfers.bulk-store') }}" data-bulk-form class="min-h-0 flex-1 flex flex-col gap-3">
    @csrf
    <input type="hidden" name="from" value="{{ $pool['period']['from'] }}">
    <input type="hidden" name="to" value="{{ $pool['period']['to'] }}">

    <x-bulk-toolbar :label="__('finance.pool.selected')" icon="outbox">
        <x-slot:actions>
            <x-button type="submit" tone="primary" size="sm" icon="outbox">{{ __('finance.pool.action.create_drafts') }}</x-button>
        </x-slot:actions>
    </x-bulk-toolbar>
    @error('ids')<p class="text-error text-xs">{{ $message }}</p>@enderror

    <x-table scroll="flex">
        <x-slot:head>
            <tr>
                <th class="w-8">
                    @if ($hasSelectable)
                        <input type="checkbox" class="checkbox checkbox-sm" data-bulk-select-all aria-label="{{ __('finance.pool.select_all') }}">
                    @endif
                </th>
                <th>{{ __('finance.field.customer') }}</th>
                <th>{{ __('finance.field.channel') }}</th>
                <th>{{ __('finance.field.target') }}</th>
                <th class="text-right">{{ __('finance.pool.column.count') }}</th>
                <th class="text-right">{{ __('finance.field.total_quantity') }}</th>
                <th class="text-right">{{ __('finance.field.total_amount') }}</th>
                <th>{{ __('finance.pool.column.oldest') }}</th>
                <th>{{ __('finance.field.status') }}</th>
                <th></th>
            </tr>
        </x-slot:head>
        @forelse ($pool['rows'] as $row)
            <tr class="hover">
                <td>
                    @if ($row['selectable'])
                        <input type="checkbox" class="checkbox checkbox-sm" data-bulk-checkbox name="ids[]" value="{{ $row['key'] }}"
                               aria-label="{{ __('finance.pool.select_row', ['customer' => $row['customer']->name, 'channel' => $row['channel']->label()]) }}">
                    @endif
                </td>
                <td class="font-medium">
                    <a class="link link-hover" href="{{ route('customers.show', $row['customer']) }}">{{ $row['customer']->name }}</a>
                </td>
                <td><x-status-badge :tone="$row['channel']->tone()" outline>{{ $row['channel']->label() }}</x-status-badge></td>
                <td><x-status-badge :tone="$row['target']->tone()" outline>{{ $row['target']->label() }}</x-status-badge></td>
                <td class="text-right tabular-nums">{{ $row['count'] }}</td>
                <td class="text-right tabular-nums">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($row['quantity'], 2, withThousandsSeparator: true) }}</td>
                <td class="text-right tabular-nums">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($row['amount'], 2, withThousandsSeparator: true) }}</td>
                <td class="whitespace-nowrap text-base-content/70">{{ $row['oldest']?->fdate() ?? '—' }}</td>
                <td>
                    @if ($row['draft'] !== null)
                        <x-status-badge tone="info">{{ __('finance.pool.badge.draft_exists') }}</x-status-badge>
                    @elseif ($row['blocked'] !== null)
                        <x-status-badge tone="warning" :title="$row['blocked']">{{ __('finance.pool.badge.blocked') }}</x-status-badge>
                    @else
                        <x-status-badge tone="success" outline>{{ __('finance.pool.badge.ready') }}</x-status-badge>
                    @endif
                </td>
                <td class="text-right">
                    <div class="flex justify-end gap-1">
                        @if ($row['draft'] !== null)
                            <x-icon-btn icon="visibility" tone="outline" size="xs"
                                        :href="route('finance.transfers.show', $row['draft'])"
                                        :label="__('finance.pool.action.open_draft')" />
                        @elseif ($row['selectable'])
                            <x-icon-btn icon="outbox" tone="outline" size="xs" data-entry-modal-trigger
                                        :href="route('finance.transfers.create', array_filter(['customer' => $row['customer']->sqid, 'channel' => $row['channel']->value, 'from' => $pool['period']['from'], 'to' => $pool['period']['to']]))"
                                        :label="__('finance.action.create_draft')" />
                        @endif
                        @if ($row['channel'] === \App\Enums\Finance\TransferChannel::Time && (auth()->user()?->isAdmin() || auth()->user()?->can('timeEntry.viewAny')))
                            <x-icon-btn icon="pending_actions" tone="outline" size="xs"
                                        :href="route('finance.open-times.index', array_filter(['customer' => $row['customer']->sqid, 'all' => $pool['all'] ? 1 : null]))"
                                        :label="__('finance.pool.action.open_times')" />
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <x-table.empty :colspan="10"
                           :title="__('finance.pool.empty_title')"
                           :message="$hasActiveFilters ? __('finance.pool.empty_filtered') : __('finance.pool.empty_message')" />
        @endforelse
    </x-table>
</form>
