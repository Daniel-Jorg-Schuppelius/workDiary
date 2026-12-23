{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : import_preview.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Vorschau des Kontaktimports (MVP-2086): Befund je Zeile, Entscheidung bei
  Dubletten. Die Zeilen reisen im Formular mit; die Übernahme prüft alles neu
  und überspringt, was sich seit der Vorschau geändert hat.
  Variablen: $preview, $payload (JSON der Zeilen), $summary (Befund → Anzahl)
--}}
@php
    use App\Services\Contacts\AddressBook\Transfer\AddressBookImport;
    $tones = [
        AddressBookImport::NEW => 'success',
        AddressBookImport::DUPLICATE_PERSONAL => 'warning',
        AddressBookImport::DUPLICATE_SHARED => 'info',
        AddressBookImport::DUPLICATE_FILE => 'ghost',
        AddressBookImport::INVALID => 'error',
    ];
@endphp

@extends('layouts.app')

@section('title', __('address_book.import.preview_title'))
@section('nav-title', __('address_book.title'))

@section('content')
    <x-index-page :subtitle="__('address_book.import.preview_intro')" :back="route('address-book.index')" :back-label="__('address_book.title')">
        <x-slot:actions>
            <x-button type="submit" form="address-book-import" tone="primary" size="sm" icon="check" placement="bar">{{ __('address_book.import.confirm') }}</x-button>
        </x-slot:actions>

        <div class="flex flex-wrap gap-2">
            @foreach ($tones as $status => $tone)
                @if (($summary[$status] ?? 0) > 0)
                    <x-status-badge :tone="$tone">{{ __('address_book.import.status.' . $status) }}: {{ $summary[$status] }}</x-status-badge>
                @endif
            @endforeach
        </div>

        <form id="address-book-import" method="POST" action="{{ route('address-book.import.store') }}">
            @csrf
            <input type="hidden" name="rows" value="{{ $payload }}">
            <x-card :title="__('address_book.import.rows_title')" icon="table_rows" padding="p-0">
                <x-table bare>
                    <x-slot:head>
                        <tr>
                            <th>{{ __('address_book.import.line') }}</th>
                            <th>{{ __('address_book.field.name') }}</th>
                            <th>{{ __('address_book.field.email') }}</th>
                            <th>{{ __('address_book.import.finding') }}</th>
                            <th>{{ __('address_book.import.decision') }}</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($preview as $index => $row)
                        @php
                            $name = trim(implode(' ', array_filter([$row['data']['contact_first_name'], $row['data']['contact_last_name']]))) ?: ($row['data']['contact_name'] ?? $row['data']['company']);
                            $choices = AddressBookImport::DECISIONS[$row['status']] ?? [];
                        @endphp
                        <tr>
                            <td class="tabular-nums">{{ $index + 1 }}</td>
                            <td>
                                <span class="font-medium">{{ $name ?: '—' }}</span>
                                @if ($row['data']['company'] && $row['data']['company'] !== $name)
                                    <span class="block text-xs text-muted">{{ $row['data']['company'] }}</span>
                                @endif
                            </td>
                            <td class="text-base-content/70">{{ $row['data']['email'] }}</td>
                            <td>
                                <x-status-badge :tone="$tones[$row['status']]">{{ __('address_book.import.status.' . $row['status']) }}</x-status-badge>
                                @if ($row['match'])
                                    <span class="block text-xs text-muted">{{ $row['match']['name'] }}</span>
                                @endif
                                @foreach ($row['errors'] as $error)
                                    <span class="block text-xs text-error">{{ $error }}</span>
                                @endforeach
                            </td>
                            <td>
                                @if ($choices !== [])
                                    <label for="decision-{{ $index }}" class="sr-only">{{ __('address_book.import.decision') }}</label>
                                    <select id="decision-{{ $index }}" name="decisions[{{ $index }}]" class="select select-sm select-bordered">
                                        @foreach ($choices as $choice)
                                            <option value="{{ $choice }}">{{ __('address_book.import.decisions.' . $choice) }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($row['status'] === AddressBookImport::NEW)
                                    <span class="text-sm">{{ __('address_book.import.decisions.create') }}</span>
                                @else
                                    <span class="text-sm text-muted">{{ __('address_book.import.decisions.skip') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        </form>
    </x-index-page>
@endsection
