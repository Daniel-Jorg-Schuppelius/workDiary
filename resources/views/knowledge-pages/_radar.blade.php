{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _radar.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Wissens-Radar an der Seite (Feature 191, MVP-2078): offene Treffer aus den
  Fachquellen („Prüfung fällig“), Drei-Quellen-Stand und Änderungsvorschlag.
  Nur für Prüfende. Variablen: $page, $radar (siehe KnowledgePageController::radar()).
--}}
@php $Hit = \App\Enums\Knowledge\KnowledgeSourceHitStatus::class; @endphp
<x-card as="section" id="radar" :title="__('knowledge_pages.radar.title')" icon="radar" :count="$radar['hits']->count()"
        :subtitle="__('knowledge_pages.radar.review_due')">
    <ul class="space-y-2" role="list">
        @foreach ($radar['hits'] as $hit)
            <li class="flex flex-wrap items-start justify-between gap-2 rounded-box border border-base-300 p-2 text-sm" data-radar-hit>
                <div class="min-w-0 space-y-1">
                    <p class="font-medium">
                        @if ($hit->url !== null)
                            <x-external-link :url="$hit->url" :label="$hit->title" />
                        @else
                            {{ $hit->title }}
                        @endif
                    </p>
                    <p class="text-xs text-muted">
                        {{ $hit->publisher }}@if ($hit->published_at !== null) · {{ $hit->published_at->orgTz()->fdate() }}@endif
                        @if ($hit->matched_keywords)
                            · {{ __('knowledge_pages.radar.matched', ['terms' => implode(', ', $hit->matched_keywords)]) }}
                        @endif
                    </p>
                    @if ($hit->summary !== null)
                        <p class="line-clamp-3 text-xs">{{ $hit->summary }}</p>
                    @endif
                </div>
                <div class="flex shrink-0 gap-1">
                    <x-action-form :action="route('knowledge.radar.hits.decide', $hit)">
                        <input type="hidden" name="status" value="{{ $Hit::Done->value }}">
                        <x-icon-btn icon="task_alt" tone="outline" size="xs" type="submit" :label="__('knowledge_pages.radar.done')" />
                    </x-action-form>
                    <x-action-form :action="route('knowledge.radar.hits.decide', $hit)">
                        <input type="hidden" name="status" value="{{ $Hit::Discarded->value }}">
                        <x-icon-btn icon="block" tone="outline" size="xs" type="submit" :label="__('knowledge_pages.radar.discard')" />
                    </x-action-form>
                </div>
            </li>
        @endforeach
    </ul>

    <div class="mt-3 border-t border-base-300 pt-3 text-sm">
        @if ($radar['proposal'] !== null)
            <div class="space-y-2" data-radar-proposal>
                <p class="flex items-center gap-2 font-medium">
                    <x-icon name="edit_note" class="text-primary" />
                    {{ __('knowledge_pages.radar.proposal_title', ['version' => $radar['proposal']->base_version]) }}
                    @if ($radar['proposal']->is_ai_generated)
                        <x-status-badge tone="info" size="xs" icon="auto_awesome">{{ __('knowledge_pages.radar.ai_badge') }}</x-status-badge>
                    @endif
                </p>
                {{-- Markdown über KnowledgeMarkdownRenderer: HTML wird escaped, unsichere Links entfernt. --}}
                <div class="help-article rounded-box bg-base-200 p-3 text-sm">{!! $radar['proposalHtml'] !!}</div>
                <p class="text-xs text-muted">{{ __('knowledge_pages.radar.proposal_hint') }}</p>
                <div class="flex flex-wrap gap-2">
                    @can('update', $page)
                        <x-action-form :action="route('knowledge.radar.proposals.accept', $radar['proposal'])"
                                       :confirm="__('knowledge_pages.radar.confirm_accept')" confirm-icon="edit_note" confirm-tone="primary"
                                       :confirm-label="__('knowledge_pages.radar.accept')">
                            <x-icon-btn icon="edit_note" tone="primary" size="sm" type="submit" show-label>{{ __('knowledge_pages.radar.accept') }}</x-icon-btn>
                        </x-action-form>
                    @endcan
                    <x-action-form :action="route('knowledge.radar.proposals.discard', $radar['proposal'])">
                        <x-icon-btn icon="close" tone="outline" size="sm" type="submit" show-label>{{ __('knowledge_pages.radar.discard_proposal') }}</x-icon-btn>
                    </x-action-form>
                </div>
            </div>
        @elseif ($radar['canPropose'])
            <form method="POST" action="{{ route('knowledge.pages.radar.propose', $page) }}" class="flex flex-wrap items-center gap-2">
                @csrf
                <span class="me-auto">{{ __('knowledge_pages.radar.three_sources_met', ['count' => count($radar['publishers'])]) }}</span>
                <x-icon-btn icon="edit_note" tone="outline" size="sm" type="submit" show-label>{{ __('knowledge_pages.radar.propose') }}</x-icon-btn>
                @if ($radar['aiAllowed'])
                    <x-icon-btn icon="auto_awesome" tone="primary" size="sm" type="submit" name="use_ai" value="1" show-label>{{ __('knowledge_pages.radar.propose_ai') }}</x-icon-btn>
                @endif
            </form>
        @else
            <p class="text-xs text-muted">{{ __('knowledge_pages.radar.three_sources_open', ['count' => count($radar['publishers']), 'min' => $radar['minPublishers']]) }}</p>
        @endif
    </div>
</x-card>
