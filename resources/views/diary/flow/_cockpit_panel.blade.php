{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _cockpit_panel.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Unterlagen am Kunden-Cockpit (Feature 211). Erwartet: $customer, $rows (WaitingForCustomer::rows), $count, $sheet. --}}
<x-card as="section" id="cockpit-waiting-orders" :title="__('order_flow.cockpit.title')" icon="hourglass_top" :count="$count" padding="p-0">
    @if ($rows->isEmpty())
        <p class="px-4 py-2 text-sm text-muted">{{ __('order_flow.cockpit.nothing_waiting') }}</p>
    @else
        <ul class="divide-y divide-base-300">
            @foreach ($rows as $row)
                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm">
                    <div class="min-w-0">
                        <x-order-link :entry="$row['entry']" link-class="link link-hover font-medium">{{ $row['entry']->title ?: '#' . $row['entry']->id }}</x-order-link>
                        <div class="truncate text-xs text-muted">{{ $row['missing'] !== [] ? implode(', ', $row['missing']) : '—' }}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($row['days'] !== null)
                            <span class="text-xs tabular-nums text-muted">{{ trans_choice('order_flow.waiting.days', $row['days'], ['count' => $row['days']]) }}</span>
                        @endif
                        @if ($row['answered'])
                            <x-status-badge size="xs" tone="success">{{ __('order_flow.waiting.answered') }}</x-status-badge>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($count > $rows->count())
            <p class="border-t border-base-300 px-4 py-2 text-xs text-muted">{{ __('cockpit.more', ['count' => $count - $rows->count()]) }}</p>
        @endif
    @endif
    <div class="flex flex-wrap justify-end gap-2 border-t border-base-300 px-4 py-2">
        @if ($count > 0)
            <x-icon-btn icon="list" size="xs" tone="outline" show-label :href="route('diary.waiting', ['customer' => $customer->sqid])">{{ __('order_flow.waiting.title') }}</x-icon-btn>
        @endif
        <x-icon-btn icon="checklist" size="xs" tone="outline" show-label :href="route('diary.document-checklists.index', ['customer' => $customer->sqid])">{{ trans_choice('order_flow.cockpit.sheet', $sheet, ['count' => $sheet]) }}</x-icon-btn>
    </div>
</x-card>
