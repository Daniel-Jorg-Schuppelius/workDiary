{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : sources.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Fachquellen des Wissens-Radars (Feature 191, MVP-2078): RSS-/Atom-Feeds
  mit Herausgeber und Schlagworten, letzter Abruf und Fehlerstand.
  Variablen: $sources (Paginator, mit open_hits_count).
--}}
@extends('layouts.app')

@section('title', __('knowledge_pages.radar.sources_title'))
@section('nav-title', __('knowledge_pages.radar.sources_title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('knowledge_pages.radar.sources_subtitle')">
    <x-slot:actions>
        <x-icon-btn icon="add" tone="primary" size="sm" data-entry-modal-trigger show-label
                    :href="route('knowledge.sources.create')">{{ __('knowledge_pages.radar.source_create') }}</x-icon-btn>
    </x-slot:actions>

    <div class="alert bg-info/10 border-info/30 text-sm text-base-content" role="note">
        <x-icon name="radar" />
        <span>{{ __('knowledge_pages.radar.sources_notice') }}</span>
    </div>

    <x-table scroll="flex" :pinRows="true" :caption="__('knowledge_pages.radar.sources_title')">
        <x-slot:head>
            <tr>
                <x-table.th>{{ __('knowledge_pages.radar.publisher') }}</x-table.th>
                <x-table.th>{{ __('knowledge_pages.radar.feed_url') }}</x-table.th>
                <x-table.th>{{ __('knowledge_pages.radar.keywords') }}</x-table.th>
                <x-table.th>{{ __('knowledge_pages.radar.last_fetch') }}</x-table.th>
                <x-table.th class="text-right">{{ __('knowledge_pages.radar.open_hits') }}</x-table.th>
                <th class="w-px"></th>
            </tr>
        </x-slot:head>
        @forelse ($sources as $source)
            <tr class="hover {{ $source->is_active ? '' : 'opacity-60' }}">
                <td class="font-medium">
                    {{ $source->publisher }}
                    @unless ($source->is_active)
                        <x-status-badge tone="ghost" size="xs">{{ __('knowledge_pages.radar.inactive') }}</x-status-badge>
                    @endunless
                </td>
                <td class="max-w-xs truncate text-xs"><x-external-link :url="$source->feed_url" /></td>
                <td class="text-xs">{{ $source->keywordList() === [] ? __('knowledge_pages.radar.all_items') : implode(', ', $source->keywordList()) }}</td>
                <td class="text-xs">
                    @if ($source->last_error !== null)
                        <x-status-badge tone="error" size="xs" icon="error">{{ \App\Services\Knowledge\Radar\KnowledgeRadarService::errorLabel($source->last_error) }}</x-status-badge>
                    @elseif ($source->last_success_at !== null)
                        {{ $source->last_success_at->orgTz()->fdatetime() }}
                    @else
                        —
                    @endif
                </td>
                <td class="text-right tabular-nums">{{ $source->open_hits_count }}</td>
                <td class="text-right whitespace-nowrap">
                    <div class="flex justify-end gap-1">
                        <x-action-form :action="route('knowledge.sources.fetch', $source)">
                            <x-icon-btn icon="sync" tone="outline" size="xs" type="submit" :label="__('knowledge_pages.radar.fetch_now')" />
                        </x-action-form>
                        <x-icon-btn icon="edit" tone="outline" size="xs" data-entry-modal-trigger :href="route('knowledge.sources.edit', $source)" :label="__('knowledge_pages.radar.source_edit')" />
                        <x-action-form :action="route('knowledge.sources.destroy', $source)" method="DELETE"
                                       :confirm="__('knowledge_pages.radar.confirm_delete')" confirm-icon="delete" confirm-tone="error"
                                       :confirm-label="__('knowledge_pages.radar.source_delete')">
                            <x-icon-btn icon="delete" tone="outline" size="xs" type="submit" :label="__('knowledge_pages.radar.source_delete')" />
                        </x-action-form>
                    </div>
                </td>
            </tr>
        @empty
            <x-table.empty icon="rss_feed" :colspan="6" :title="__('knowledge_pages.radar.sources_empty')" :message="__('knowledge_pages.radar.sources_empty_hint')" compact />
        @endforelse
    </x-table>
    <x-pagination :paginator="$sources" standing />
</x-index-page>
@endsection
