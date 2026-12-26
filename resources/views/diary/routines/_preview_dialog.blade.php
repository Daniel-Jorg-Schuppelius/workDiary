{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _preview_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Wer ist betroffen?“ (Feature 210): Kunden und Zuständige am nächsten Termin. Variablen: $routine, $date, $period, $rows, $description. --}}
@php
    /**
     * @var \App\Models\Project\RecurrenceRule $routine
     * @var \Carbon\CarbonImmutable|null $date
     * @var string|null $period
     * @var list<array{customer: \App\Models\Customer\Customer, assignee: string|null, exists: bool}> $rows
     * @var string|null $description
     */
    $canRun = $routine->is_active && $date !== null;
@endphp
<x-modal
    :title="__('order_routines.preview.title')"
    :eyebrow="$routine->name"
    icon="group_search"
    tone="info"
    :action="$canRun ? route('diary.routines.run', $routine) : null"
    :submit-label="__('order_routines.actions.run')"
>
    @if ($description !== null)
        <p class="text-sm font-medium">{{ $description }}</p>
    @endif

    @if (! $routine->is_active)
        <div role="note" class="alert alert-warning alert-soft mt-2 text-sm">{{ __('order_routines.preview.inactive') }}</div>
    @endif

    @if ($date === null)
        <x-empty-state icon="event_busy" :title="__('order_routines.preview.none', ['days' => 366 * max(1, (int) $routine->interval)])" />
    @else
        <p class="text-sm text-muted mt-2">{{ __('order_routines.preview.next', ['date' => $date->fdate(), 'period' => $period]) }}</p>

        @if (! $routine->hasCustomerSelection())
            <p class="text-sm mt-2">{{ __('order_routines.preview.single') }}</p>
        @elseif ($rows === [])
            <x-empty-state icon="person_off" :title="__('order_routines.preview.empty')" />
        @else
            <p class="text-sm mt-2">{{ trans_choice('order_routines.preview.count', count($rows), ['count' => count($rows)]) }}</p>
            <div class="mt-2 max-h-96 overflow-y-auto">
                <x-table :bare="true">
                    <x-slot:head>
                        <tr>
                            <th>{{ __('order_routines.preview.customer') }}</th>
                            <th>{{ __('order_routines.preview.assignee') }}</th>
                            <th>{{ __('order_routines.preview.state') }}</th>
                        </tr>
                    </x-slot:head>
                        @foreach ($rows as $row)
                            <tr>
                                <td>{{ $row['customer']->name }}</td>
                                <td>{{ $row['assignee'] ?? __('order_routines.assignee_stack') }}</td>
                                <td>
                                    @if ($row['exists'])
                                        <x-status-badge tone="ghost" size="sm">{{ __('order_routines.preview.exists') }}</x-status-badge>
                                    @else
                                        <x-status-badge tone="info" size="sm">{{ __('order_routines.preview.new') }}</x-status-badge>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                </x-table>
            </div>
        @endif
    @endif
</x-modal>
