{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Änderungsmeldungen im Kundenportal (Feature 218, MVP-2071) — erwartet: $kinds, $current, $personRows, $salutations, $requests, $openKinds, $fields --}}
@extends('customer.layout')

@section('content')
    <x-page-toolbar :title="__('portal_changes.portal.title')" :subtitle="__('portal_changes.portal.intro')" class="mb-4" />

    <x-validation-errors class="mb-4" />

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        @foreach ($kinds as $kind)
            @php
                $values = $current[$kind->value];
                $isOpen = in_array($kind->value, $openKinds, true);
                $rows = $fields->rows($kind, $values, $values);
            @endphp
            <x-card as="section" :title="$kind->label()" :icon="$kind->icon()">
                @unless ($isOpen)
                    <x-slot:actions>
                        <x-button type="button" size="sm" tone="primary" data-open-dialog="change-dialog-{{ $kind->value }}">{{ __('portal_changes.portal.report') }}</x-button>
                    </x-slot:actions>
                @endunless
                @if ($isOpen)
                    <p class="mb-2"><x-status-badge tone="info">{{ __('portal_changes.portal.in_review') }}</x-status-badge></p>
                @endif
                <x-detail-grid>
                    @foreach ($rows as $row)
                        <x-detail-grid.row :label="$row['label']" :value="$row['after'] !== '' ? $row['after'] : '—'" class="whitespace-pre-line break-words" />
                    @endforeach
                </x-detail-grid>
            </x-card>
        @endforeach
    </div>

    <x-card :title="__('portal_changes.portal.history')" class="mt-4" padding="p-0">
        <x-table bare>
            <x-slot:head>
                <tr>
                    <x-table.th>{{ __('portal_changes.field.kind') }}</x-table.th>
                    <x-table.th>{{ __('portal_changes.field.submitted_at') }}</x-table.th>
                    <x-table.th>{{ __('portal_changes.field.status') }}</x-table.th>
                    <x-table.th class="text-right">{{ __('portal_changes.field.actions') }}</x-table.th>
                </tr>
            </x-slot:head>
            @forelse ($requests as $request)
                <tr>
                    <td>
                        {{ $request->kind->label() }}
                        @if ($request->iban_last4 !== null)
                            <span class="block text-xs text-muted">{{ __('portal_changes.iban_masked', ['last4' => $request->iban_last4]) }}</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">{{ $request->created_at?->orgTz()->fdate() }}</td>
                    <td>
                        <x-status-badge :tone="$request->status->isOpen() ? 'info' : $request->status->tone()">{{ $request->status->portalLabel() }}</x-status-badge>
                        @if ($request->status === \App\Enums\Customer\PortalChangeRequestStatus::Rejected && $request->decision_reason !== null)
                            <span class="block whitespace-pre-line text-xs text-muted">{{ __('portal_changes.portal.reason', ['reason' => $request->decision_reason]) }}</span>
                        @endif
                    </td>
                    <td class="text-right">
                        @if ($request->status->isOpen())
                            <form method="POST" action="{{ route('customer.changes.withdraw', $request) }}">
                                @csrf
                                <x-button type="submit" tone="ghost" size="xs">{{ __('portal_changes.portal.withdraw') }}</x-button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="4" icon="manage_accounts" :title="__('portal_changes.portal.empty')" compact />
            @endforelse
        </x-table>
    </x-card>

    <x-pagination :paginator="$requests" standing />

    @foreach ($kinds as $kind)
        @unless (in_array($kind->value, $openKinds, true))
            @include('customer.changes._dialog', ['kind' => $kind, 'values' => $current[$kind->value]])
        @endunless
    @endforeach
@endsection
