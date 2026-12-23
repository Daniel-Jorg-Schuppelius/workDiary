{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Prüfseite einer Änderungsmeldung (Feature 218, MVP-2071). Erwartet: $change, $customer, $rows, $currentRows, $drifted,
     $canDecide, $ownConfirmation, $knownPhones, $withheldPhones, $recentContact, $areaRecipients, $accountingLeads, $steps. --}}
@extends('layouts.app')

@section('title', $change->kind->label() . ' — ' . $customer->name)
@section('nav-title', __('portal_changes.title'))

@section('content')
@php
    use App\Enums\Customer\{PortalChangeKind, PortalChangeRequestStatus};
    $open = $change->status->isOpen();
    $isBank = $change->kind === PortalChangeKind::BankAccount;
    $secondStep = $change->status === PortalChangeRequestStatus::Confirmed;
@endphp
<x-page-shell>
    <x-slot:toolbar>
        <x-page-toolbar back-route="customer-change-requests.index" :back-label="__('portal_changes.action.back')">
            <x-slot:title>{{ $change->kind->label() }} — {{ $customer->name }}</x-slot:title>
            <x-slot:badges>
                <x-status-badge size="sm" outline :tone="$change->status->tone()">{{ $change->status->label() }}</x-status-badge>
                @if ($change->phone_verified_at !== null)
                    <x-status-badge size="sm" outline tone="success">{{ __('portal_changes.review.phone_verified_badge') }}</x-status-badge>
                @endif
            </x-slot:badges>
            <x-slot:actions>
                @if ($canDecide)
                    <x-button placement="bar" type="button" tone="primary" icon="check" data-open-dialog="change-approve-dialog">{{ $isBank && ! $secondStep ? __('portal_changes.action.confirm_first') : __('portal_changes.action.adopt') }}</x-button>
                    <x-button placement="bar" type="button" tone="ghost" icon="block" data-open-dialog="change-reject-dialog">{{ __('portal_changes.action.reject') }}</x-button>
                @endif
            </x-slot:actions>
        </x-page-toolbar>
    </x-slot:toolbar>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            @if ($drifted)
                <div role="alert" class="alert alert-warning text-sm">{{ __('portal_changes.review.drift_notice') }}</div>
            @endif
            @if ($ownConfirmation && $open)
                <div role="status" class="alert alert-info text-sm">{{ __('portal_changes.review.own_confirmation') }}</div>
            @endif
            @foreach ($areaRecipients as $recipient)
                <div role="alert" class="alert alert-warning text-sm">{{ __('portal_changes.review.area_recipients', $recipient) }}</div>
            @endforeach

            <x-card :title="__('portal_changes.review.values')" icon="compare_arrows" padding="p-0">
                <x-table bare>
                    <x-slot:head>
                        <tr>
                            <x-table.th>{{ __('portal_changes.field.field') }}</x-table.th>
                            <x-table.th>{{ __('portal_changes.field.before') }}</x-table.th>
                            <x-table.th>{{ __('portal_changes.field.after') }}</x-table.th>
                        </tr>
                    </x-slot:head>
                    @foreach ($rows as $row)
                        <tr @class(['font-semibold' => $row['changed']])>
                            <td class="text-muted">{{ $row['label'] }}</td>
                            <td class="whitespace-pre-line break-words">{{ $row['before'] !== '' ? $row['before'] : '—' }}</td>
                            <td class="whitespace-pre-line break-words">{{ $row['after'] !== '' ? $row['after'] : '—' }}</td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>

            @if ($currentRows !== [])
                <x-card :title="__('portal_changes.review.current')" icon="history" padding="p-0">
                    <x-table bare>
                        <x-slot:head>
                            <tr>
                                <x-table.th>{{ __('portal_changes.field.field') }}</x-table.th>
                                <x-table.th>{{ __('portal_changes.field.today') }}</x-table.th>
                            </tr>
                        </x-slot:head>
                        @foreach ($currentRows as $row)
                            <tr>
                                <td class="text-muted">{{ $row['label'] }}</td>
                                <td class="whitespace-pre-line break-words">{{ $row['after'] !== '' ? $row['after'] : '—' }}</td>
                            </tr>
                        @endforeach
                    </x-table>
                </x-card>
            @endif

            @if ($change->note !== null)
                <x-card :title="__('portal_changes.review.customer_note')" icon="notes">
                    <p class="whitespace-pre-line text-sm">{{ $change->note }}</p>
                </x-card>
            @endif
        </div>

        <div class="space-y-4">
            <x-card :title="__('portal_changes.review.facts')" icon="info">
                <x-detail-grid>
                    <x-detail-grid.row :label="__('portal_changes.field.customer')">@can('view', $customer)<a class="link" href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>@else{{ $customer->name }}@endcan</x-detail-grid.row>
                    <x-detail-grid.row :label="__('portal_changes.field.submitted_by')" :value="$change->portalUser?->name ?? '—'" />
                    <x-detail-grid.row :label="__('portal_changes.field.submitted_at')" :value="$change->created_at?->fdatetime()" />
                    @if ($change->confirmed_at !== null)
                        <x-detail-grid.row :label="__('portal_changes.field.confirmed_by')">{{ $change->confirmer?->name ?? '—' }} · {{ $change->confirmed_at->fdatetime() }}</x-detail-grid.row>
                    @endif
                    @if ($change->closed_at !== null)
                        <x-detail-grid.row :label="__('portal_changes.field.closed')">{{ $change->decider?->name ?? __('portal_changes.review.by_customer') }} · {{ $change->closed_at->fdatetime() }}</x-detail-grid.row>
                    @endif
                    <x-detail-grid.row :label="__('portal_changes.field.reason')" :value="$change->decision_reason" class="whitespace-pre-line" />
                    @if ($change->is_drift_acknowledged)
                        <x-detail-grid.row :label="__('portal_changes.field.drift')" :value="__('portal_changes.review.drift_acknowledged')" />
                    @endif
                </x-detail-grid>
                @if ($accountingLeads && $open)
                    <p class="mt-3 text-xs text-muted">{{ __('portal_changes.review.accounting_leads') }}</p>
                @endif
            </x-card>

            @if ($isBank)
                <x-card :title="__('portal_changes.review.phone_title')" icon="call">
                    <p class="text-sm">{{ __('portal_changes.review.phone_hint') }}</p>
                    @if ($knownPhones !== [])
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach ($knownPhones as $phone)
                                <li><span class="text-muted">{{ $phone['label'] }}:</span> <a class="link" href="tel:{{ $phone['number'] }}">{{ $phone['number'] }}</a></li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-2 text-sm text-warning">{{ __('portal_changes.review.no_known_phone') }}</p>
                    @endif
                    @if ($withheldPhones > 0)
                        <p class="mt-2 text-sm text-muted">{{ __('portal_changes.review.phones_withheld', ['count' => $withheldPhones]) }}</p>
                    @endif
                    @if ($recentContact !== null)
                        <div role="alert" class="alert alert-warning mt-3 text-sm">{{ __('portal_changes.review.recent_contact', ['date' => $recentContact->closed_at?->orgTz()->fdate()]) }}</div>
                    @endif
                    @if ($change->phone_verified_at !== null)
                        <p class="mt-3 text-sm text-success">{{ __('portal_changes.review.phone_verified_by', ['name' => $change->phoneVerifier?->name ?? '—', 'date' => $change->phone_verified_at->fdatetime()]) }}</p>
                    @elseif ($open)
                        @can(\App\Enums\User\Permission::PortalChangesDecide->value)
                            <form method="POST" action="{{ route('customer-change-requests.verify-phone', $change) }}" class="mt-3">
                                @csrf
                                <x-button type="submit" tone="outline" size="sm" icon="phone_callback">{{ __('portal_changes.action.verify_phone') }}</x-button>
                            </form>
                            <p class="mt-1 text-xs text-muted">{{ __('portal_changes.review.phone_verify_effect') }}</p>
                        @endcan
                    @endif
                </x-card>
            @endif

            @if ($steps->isNotEmpty())
                <x-card :title="__('portal_changes.review.steps')" icon="fact_check">
                    <ol class="space-y-1 text-sm">
                        @foreach ($steps as $step)
                            <li>
                                {{ __('portal_changes.review.step_line', ['step' => $step->step, 'decision' => __('portal_changes.decision.' . $step->decision), 'name' => $step->decidedBy?->name ?? '—']) }}
                                <span class="text-xs text-muted">· {{ $step->decided_at?->fdatetime() }}</span>
                            </li>
                        @endforeach
                    </ol>
                </x-card>
            @endif
        </div>
    </div>
</x-page-shell>

@if ($canDecide)
    <x-modal id="change-approve-dialog" :embedded="false" tone="success" icon="check"
        :eyebrow="$change->kind->label()" :title="$isBank && ! $secondStep ? __('portal_changes.action.confirm_first') : __('portal_changes.action.adopt')"
        :action="route('customer-change-requests.decide', $change)" method="POST" :submit-label="__('portal_changes.action.confirm')" submit-class="btn-success">
        <input type="hidden" name="decision" value="approved">
        <p class="text-sm">{{ $isBank && ! $secondStep ? __('portal_changes.review.approve_first_text') : __('portal_changes.review.approve_text') }}</p>
        @if ($drifted)
            <div role="alert" class="alert alert-warning mt-3 text-sm">{{ __('portal_changes.review.drift_notice') }}</div>
            <x-checkbox-field name="acknowledge_drift" id="change-acknowledge-drift" value="1" :label="__('portal_changes.review.drift_ack_label')" class="mt-2" />
        @endif
    </x-modal>
    <x-modal id="change-reject-dialog" :embedded="false" tone="error" icon="block"
        :eyebrow="$change->kind->label()" :title="__('portal_changes.action.reject')"
        :action="route('customer-change-requests.decide', $change)" method="POST" :submit-label="__('portal_changes.action.reject')" submit-class="btn-error">
        <input type="hidden" name="decision" value="rejected">
        <x-textarea-field name="reason" id="change-reject-reason" :label="__('validation.attributes.reason')" rows="3" maxlength="2000" required :hint="__('portal_changes.review.reason_hint')" />
    </x-modal>
@endif
@endsection
