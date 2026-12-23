{{--
  Created on   : Thu Aug 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Kundenrundschreiben (Feature 119, MVP-608): Preisanpassung, Wartungsfenster,
  Notdienstzeiten — Geschäftsmitteilungen mit Nachweis je Empfänger.
--}}

@extends('layouts.app')

@section('title', __('circular.title'))
@section('nav-title', __('circular.title'))

@include('partials.page-fill')

@section('content')
    <x-index-page overflow="clip" :subtitle="__('circular.subtitle')">
        <x-slot:actions>
            <x-icon-btn icon="add" tone="primary" size="sm"
                        data-entry-modal-trigger
                        :href="route('circulars.create')"
                        show-label>{{ __('circular.action.create') }}</x-icon-btn>
        </x-slot:actions>

        {{-- Vorlagen (MVP-1285): als Entwurf übernehmen, Anhänge inklusive. --}}
        @if ($templates->isNotEmpty())
            <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
                <span class="text-base-content/70">{{ __('circular.template.heading') }}:</span>
                @foreach ($templates as $template)
                    <span class="inline-flex items-center gap-1">
                        <a href="{{ route('circulars.show', $template) }}" class="link link-hover">{{ $template->subject }}</a>
                        <x-icon-btn icon="content_copy" tone="ghost" size="xs" data-entry-modal-trigger
                                    :href="route('circulars.create', ['template' => $template->sqid])" :label="__('circular.template.use')" />
                    </span>
                @endforeach
            </div>
        @endif

        {{-- Benannte Verteiler (MVP-2068): Zahl = heutige Empfänger; ein Rundschreiben übernimmt den Kreis beim Anlegen. --}}
        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
            <span class="text-base-content/70">{{ __('circular.list.heading') }}:</span>
            @forelse ($lists as $row)
                <span class="inline-flex items-center gap-1">
                    <span class="font-medium">{{ $row['list']->name }}</span>
                    <span class="text-xs text-muted">{{ __('circular.list.count', ['count' => $row['count']]) }}@if ($row['list']->contact_area_key !== null) · {{ $areaLabels[$row['list']->contact_area_key] ?? $row['list']->contact_area_key }}@endif</span>
                    <x-icon-btn icon="edit" tone="ghost" size="xs" data-entry-modal-trigger
                                :href="route('circulars.lists.edit', $row['list'])" :label="__('circular.list.edit')" />
                    <x-action-form :action="route('circulars.lists.destroy', $row['list'])" method="DELETE"
                                   :confirm="__('circular.list.delete_confirm')" confirm-tone="error">
                        <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :label="__('circular.list.delete')" />
                    </x-action-form>
                </span>
            @empty
                <span class="text-muted">{{ __('circular.list.empty') }}</span>
            @endforelse
            <x-icon-btn icon="playlist_add" tone="ghost" size="xs" data-entry-modal-trigger
                        :href="route('circulars.lists.create')" show-label>{{ __('circular.list.new') }}</x-icon-btn>
        </div>

        <x-table scroll="flex" :pin-rows="true" :zebra="true" table-sort="client">
            <x-slot:head>
                <tr>
                    <x-table.th sort type="string">{{ __('circular.column.subject') }}</x-table.th>
                    <x-table.th sort type="string">{{ __('circular.column.status') }}</x-table.th>
                    <x-table.th sort type="number" align="right">{{ __('circular.column.recipients') }}</x-table.th>
                    <x-table.th sort type="number" align="right">{{ __('circular.column.skipped') }}</x-table.th>
                    <x-table.th sort type="date">{{ __('circular.column.sent_at') }}</x-table.th>
                    <th class="text-right"></th>
                </tr>
            </x-slot:head>
            @forelse ($circulars as $circular)
                <tr class="hover">
                    <td class="font-medium">
                        {{ $circular->subject }}
                        @if ($circular->is_mandatory)
                            <x-status-badge tone="warning" outline>{{ __('circular.mandatory_short') }}</x-status-badge>
                        @endif
                    </td>
                    <td>{{ $circular->status->label() }}</td>
                    <td class="text-right tabular-nums">{{ $circular->sent_count }}</td>
                    <td class="text-right tabular-nums">{{ $circular->skipped_count }}</td>
                    <td class="whitespace-nowrap">{{ optional($circular->sent_at)->fdatetime() ?? '—' }}</td>
                    <td class="text-right">
                        <div class="flex justify-end gap-1">
                            <x-icon-btn icon="visibility" size="xs" tone="ghost"
                                        :href="route('circulars.show', $circular)"
                                        :label="__('circular.action.show')" />
                        </div>
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="6" icon="campaign" :title="__('circular.empty')" compact />
            @endforelse
        </x-table>

        <x-pagination :paginator="$circulars" standing />
    </x-index-page>
@endsection
