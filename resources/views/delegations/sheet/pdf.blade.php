{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : pdf.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Übergabezettel als PDF (Feature 202, MVP-2056). Variablen: $delegation, $scope, $sections, $notes — wie die Seite. --}}
@extends('reports.pdf.layout')

@section('pdf-title', __('handover.title') . ' – ' . ($delegation->represented?->name ?? '—'))
@section('pdf-heading', __('handover.title'))

@section('pdf-meta')
    {{ __('handover.subtitle', [
        'represented' => $delegation->represented?->name ?? '—',
        'deputy' => $delegation->deputy?->name ?? '—',
        'period' => $delegation->valid_from->fdate() . ' – ' . ($delegation->valid_until?->fdate() ?? __('handover.open_end', ['date' => $scope->until->fdate()])),
    ]) }}
@endsection

@section('pdf-table')
    @foreach ($sections as $section)
        <h2>{{ $section['label'] }} ({{ count($section['rows']) }})</h2>
        @if ($section['rows'] === [])
            <p class="small">{{ __('handover.empty_section') }}</p>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th>{{ __('handover.column.subject') }}</th>
                        <th>{{ __('handover.column.status') }}</th>
                        <th>{{ __('handover.column.context') }}</th>
                        <th>{{ __('handover.column.due') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($section['rows'] as $row)
                        @php($hsNote = $row->subject !== null ? ($notes[\App\Services\Delegation\Handover\HandoverSheet::noteKey($row->subject)] ?? null) : null)
                        <tr>
                            <td>
                                <strong>{{ $row->title }}</strong>
                                @if ($row->detail !== null)<br><span class="small">{{ $row->detail }}</span>@endif
                                @if ($hsNote !== null)<br><span>{{ __('handover.note.label') }}: {{ $hsNote->note }}</span>@endif
                            </td>
                            <td>{{ $row->statusLabel ?? '–' }}</td>
                            <td>{{ $row->context ?? '–' }}</td>
                            <td>{{ $row->due?->fdate() ?? '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if ($section['hidden'] > 0)
            <p class="small">{{ trans_choice('handover.hidden', $section['hidden'], ['count' => $section['hidden']]) }}</p>
        @endif
    @endforeach
@endsection
