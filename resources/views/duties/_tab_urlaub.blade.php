{{--
  Created on   : Tue May 12 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _tab_urlaub.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Urlaub: Tabelle --}}
@php
    use App\Enums\Vacation\VacationStatus;

    $p = array_merge($filters ?? [], ['tab' => 'urlaub']);
    // Vertretung aus genehmigtem Urlaub (Feature 202): eigener Urlaub immer, fremder mit Leitungsrecht.
    $wdToday = \App\Support\Tz::today()->startOfDay();
    $wdForOthers = auth()->user()?->can('manage', \App\Models\Delegation\WorkDelegation::class) ?? false;
@endphp
<x-table scroll="flex" :pinRows="true" :zebra="true" size="sm"
         table-sort="server"
         :route="route('duties.index')"
         :current-sort="$sort ?? null"
         :current-dir="$dir ?? 'desc'"
         :sort-params="$p">
        <x-slot:head>
            <tr class="bg-base-200">
                @if ($seesTeamVacations)
                    <x-table.th sort="mitarbeiter">{{ __('Mitarbeiter') }}</x-table.th>
                @endif
                <x-table.th sort="von" default>{{ __('Zeitraum') }}</x-table.th>
                <th>{{ __('Tage') }}</th>
                <x-table.th sort="typ">{{ __('Typ') }}</x-table.th>
                <x-table.th sort="status">{{ __('Status') }}</x-table.th>
                <th class="max-w-xs">{{ __('Notiz') }}</th>
                <th class="w-px"></th>
            </tr>
        </x-slot:head>
            @forelse ($vacations as $v)
                @php $days = $v->workingDays($holidayService); @endphp
                <tr class="hover">
                    @if ($seesTeamVacations)
                        <td class="font-medium">{{ $v->user?->name ?? '—' }}</td>
                    @endif
                    <td class="whitespace-nowrap">
                        {{ $v->start_date->fdate() }}
                        @if ($v->start_date->ne($v->end_date))
                            – {{ $v->end_date->fdate() }}
                        @endif
                    </td>
                    <td class="tabular-nums">{{ $days }}</td>
                    <td>
                        <x-status-badge tone="ghost" size="sm">{{ $v->typeLabel() }}</x-status-badge>
                    </td>
                    <td>
                        <x-status-badge size="sm" :tone="$v->statusTone()">{{ $v->statusLabel() }}</x-status-badge>
                        @if ($v->isPartiallyApproved())
                            <span class="tooltip tooltip-right" data-tip="{{ __('vacation.partially_approved.hint') }}">
                                <x-status-badge size="sm" tone="info">{{ __('vacation.partially_approved.label') }}</x-status-badge>
                            </span>
                        @endif
                        @if ($v->reject_reason)
                            <span class="tooltip tooltip-right" data-tip="{{ $v->reject_reason }}">
                                <x-icon name="info" class="text-error" />
                            </span>
                        @endif
                        @if ($v->status === VacationStatus::Revision && $v->revision_note)
                            {{-- Hinweis der Rückgabe zur Korrektur (MVP-1554). --}}
                            <span class="tooltip tooltip-right" data-tip="{{ $v->revision_note }}">
                                <x-icon name="info" class="text-info" />
                            </span>
                        @endif
                        @php $vBalance = ($vacationBalances ?? [])[$v->user_id . '-' . $v->start_date->year] ?? null; @endphp
                        @if ($vBalance !== null && $vBalance->hasEntitlement)
                            {{-- MVP-413: Genehmiger sieht den Rest des Antragstellers; Warnung bei Überbuchung. --}}
                            @if ($vBalance->remainingAfterPendingDays() < 0)
                                <span class="tooltip tooltip-right" data-tip="{{ __('Offene Anträge übersteigen den Restanspruch.') }}">
                                    <x-status-badge size="sm" tone="error">{{ __('Rest :days', ['days' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($vBalance->remainingDays(), 1, withThousandsSeparator: true)]) }}</x-status-badge>
                                </span>
                            @else
                                <x-status-badge size="sm" tone="ghost">{{ __('Rest :days', ['days' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($vBalance->remainingDays(), 1, withThousandsSeparator: true)]) }}</x-status-badge>
                            @endif
                        @endif
                    </td>
                    <td class="max-w-xs truncate text-muted text-xs">{{ $v->note }}</td>
                    <td class="text-right">
                        <div class="flex items-center justify-end gap-1">
                            @can('decide', $v)
                                @if ($v->status === VacationStatus::Pending)
                                    <x-action-form :action="route('vacations.approve', $v)" method="PATCH">
                                        <x-icon-btn icon="check" tone="success" type="submit" :label="__('Genehmigen')" />
                                    </x-action-form>
                                    <x-icon-btn icon="close" tone="error"
                                                data-entry-modal-trigger
                                                :href="route('vacations.reject-form', $v) . '?dialog=1'"
                                                :label="__('Ablehnen')" />
                                @endif
                            @endcan

                            @if ($v->status === VacationStatus::Approved && $v->end_date->greaterThanOrEqualTo($wdToday) && ((int) $v->user_id === (int) auth()->id() || $wdForOthers))
                                <x-icon-btn icon="supervisor_account" tone="info"
                                            data-entry-modal-trigger
                                            :href="route('delegations.create', ['vacation' => $v->sqid, 'dialog' => 1])"
                                            :label="__('delegation.from_absence')" />
                            @endif

                            @can('requestRevision', $v)
                                <x-icon-btn icon="undo" tone="info"
                                            data-entry-modal-trigger
                                            :href="route('vacations.revision-form', $v) . '?dialog=1'"
                                            :label="__('vacation.revision.action')" />
                            @endcan

                            @can('update', $v)
                                <x-icon-btn icon="edit"
                                            data-entry-modal-trigger
                                            :href="route('vacations.edit', $v) . '?dialog=1'"
                                            :label="__('Bearbeiten')" />
                            @endcan

                            @can('cancel', $v)
                                <x-action-form :action="route('vacations.cancel', $v)" method="PATCH"
                                      :confirm="__('Urlaubsantrag wirklich stornieren?')"
                                      :confirm-label="__('Stornieren')">
                                    <x-icon-btn icon="block" tone="warning" type="submit" :label="__('Stornieren')" />
                                </x-action-form>
                            @endcan

                            @can('delete', $v)
                                <x-action-form :action="route('vacations.destroy', $v)" method="DELETE"
                                      :confirm="__('Urlaubsantrag wirklich löschen?')"
                                      :confirm-label="__('Löschen')">
                                    <x-icon-btn icon="delete" tone="error" type="submit" :label="__('Löschen')" />
                                </x-action-form>
                            @endcan
                        </div>
                    </td>
                </tr>
            @empty
                <x-table.empty icon="beach_access" :colspan="$seesTeamVacations ? 7 : 6" :title="__('Keine Einträge gefunden')" compact />
            @endforelse
</x-table>
@if ($vacations->hasPages())
    @include('duties._pagination', ['paginator' => $vacations])
@endif
