{{--
  Created on   : Sun May 03 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _show_body.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Diary Detail-Body (für Seite + Dialog). Erwartet: $diary, $legacyEntry (nullable), $isDialog (bool, optional) --}}
<?php $isDialog = $isDialog ?? false; ?>

<article>
    {{-- Im Dialog tragen Modal-Header (Status/Autor) + Footer (Aktionen) diese Zeile. --}}
    @unless ($isDialog)
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div class="flex flex-wrap items-center gap-3">
            <x-status-badge :tone="$diary->status->tone()">{{ $diary->statusLabel() }}</x-status-badge>
            @php($dispatchStatus = app(\App\Services\Dispatch\DispatchStatusResolver::class)->resolve($diary))
            <x-status-badge :tone="$dispatchStatus->tone()" outline>{{ __('dispatch.badge_prefix') }}: {{ $dispatchStatus->label() }}</x-status-badge>
            <span class="text-sm text-base-content/70">{{ optional($diary->user)->name ?? '—' }}</span>
            @if ($diary->is_archived)
                <x-status-badge tone="neutral">{{ __('Archiviert') }}{{ $diary->archived_at ? ' · ' . $diary->archived_at->orgTz()->fdate() : '' }}</x-status-badge>
            @endif
            @if ($diary->legacy_id)
                <x-status-badge tone="warning" outline>
                    Legacy #{{ $diary->legacy_id }}
                </x-status-badge>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            @include('diary._show_actions')
        </div>
    </div>
    @endunless

    {{-- Im Dialog: Autor + Archiviert-/Legacy-Hinweis kompakt (Status/Titel stehen im Header). --}}
    @if ($isDialog)
        <div class="mb-4 flex flex-wrap items-center gap-2 text-sm text-base-content/70">
            <span class="inline-flex items-center gap-1"><x-icon name="person" size="1rem" /> {{ optional($diary->user)->name ?? '—' }}</span>
            @if ($diary->is_archived)
                <x-status-badge tone="neutral">{{ __('Archiviert') }}{{ $diary->archived_at ? ' · ' . $diary->archived_at->orgTz()->fdate() : '' }}</x-status-badge>
            @endif
            @if ($diary->legacy_id)
                <x-status-badge tone="warning" outline>Legacy #{{ $diary->legacy_id }}</x-status-badge>
            @endif
        </div>
    @endif

    @include('diary._lifecycle_panel', ['isDialog' => $isDialog])

    {{-- Phase 206: Unterlagen/Parken (Features 210/211) — Startklar, Anforderungsliste, Parken; nur auf der Seite. --}}
    @unless ($isDialog)
        @include('diary.flow._panel', ['diary' => $diary])
    @endunless

    {{-- Phase 206: Feature 218 (MVP-2073) — Dokumente zur Kundenfreigabe; nur auf der Seite. --}}
    @unless ($isDialog)
        @include('diary.approvals._panel', ['diary' => $diary])
    @endunless

    {{-- Merker für die nächste Periode (Feature 201) am Auftrag mit Periode; ohne Reihe kein Markup. --}}
    @if (! $isDialog && $diary->carryForwardPeriod() !== null)
        <div class="mb-6"><x-carry-forward-notes :subject="$diary" /></div>
    @endif

    @php($dataQualityGaps = $dataQualityGaps ?? [])
    @if (! empty($dataQualityGaps))
        @php($hasBlockingGap = collect($dataQualityGaps)->contains('blocking', true))
        <div class="mb-4 alert {{ $hasBlockingGap ? 'alert-warning' : 'alert-info' }} text-sm" role="status">
            <x-icon name="rule" />
            <div>
                <p class="font-semibold">{{ __('classification.dataquality.heading') }}</p>
                <div class="mt-1 flex flex-wrap gap-1.5">
                    @foreach ($dataQualityGaps as $gap)
                        <x-status-badge :tone="$gap['blocking'] ? 'warning' : 'ghost'">
                            {{ __('classification.dataquality.missing', ['domain' => $gap['label']]) }}
                        </x-status-badge>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <h2 class="mb-4 font-['Space_Grotesk'] text-2xl font-bold text-base-content">{{ __('Inhalt') }}</h2>
    <div class="whitespace-pre-wrap leading-relaxed text-base-content">{{ $diary->content }}</div>

    @if ($diary->tags->isNotEmpty())
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach ($diary->tags as $tag)
                <a href="{{ route('diary.index', ['tag' => $tag->sqid]) }}"
                    class="badge badge-outline"
                    @if ($tag->color) style="border-color: {{ $tag->color }}; color: {{ $tag->color }};" @endif>
                    #{{ $tag->displayName() }}
                </a>
            @endforeach
        </div>
    @endif

    @if ($diary->response)
        <div class="mt-6 rounded-box border border-info/30 bg-info/10 p-5">
            <p class="mb-3 text-xs uppercase tracking-[0.2em] text-base-content/65">{{ __('Rückmeldung') }}</p>
            <div class="whitespace-pre-wrap leading-relaxed text-base-content">{{ $diary->response }}</div>
        </div>
    @endif

    <div class="mt-6"><x-custom-fields-card :subject="$diary" /></div>

    <div class="mt-6 grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
        <x-info-tile :label="__('Von')">{{ $diary->start_at?->fdatetime() ?? '—' }}</x-info-tile>
        <x-info-tile :label="__('Bis')">{{ $diary->end_at?->fdatetime() ?? '—' }}</x-info-tile>
        {{-- Vom Auftrag in die Auswertung (MVP-807, Entscheid P2-06): nur wer die
             Analyse sehen darf (Tarif und Recht), bekommt den Link. Inline-Form wie im
             Rest der Datei — ein PHP-Block daneben bringt den Blade-Compiler aus dem Tritt. --}}
        @php($mayOpenReport = static fn (string $route): bool => app(\App\Services\Licensing\FeatureFlagResolver::class)->routeEnabled($route) && app(\App\Services\Navigation\NavGate::class)->mayAccess($route) && \App\Http\Controllers\Reporting\CustomerAnalysisReportController::mayViewTeamReports(auth()->user()))
        @if ($diary->customer)
            <x-info-tile :label="__('Kunde')">
                {{ $diary->customer->name }}@if ($diary->customer->company) — {{ $diary->customer->company }}@endif
                <x-slot:after>
                    @if ($mayOpenReport('reports.customers'))
                        <a href="{{ route('reports.customers', ['customer' => $diary->customer->sqid]) }}" class="link link-hover mt-1 inline-flex items-center gap-1 text-xs">
                            <x-icon name="bar_chart" /> {{ __('Kundenanalyse') }}
                        </a>
                    @endif
                </x-slot:after>
            </x-info-tile>
        @endif
        {{-- Gegenstand des Auftrags (Feature 009; Vollaudit 2026-07, M5). --}}
        @if ($diary->asset)
            <x-info-tile :label="__('Objekt/Asset')">
                <a href="{{ route('assets.show', $diary->asset) }}" class="link link-hover">{{ $diary->asset->name }}</a>
                <x-slot:after>
                    @if ($mayOpenReport('reports.assets'))
                        {{-- Die Produktanalyse kennt keinen Einzel-Asset-Filter: sie zeigt das
                             Asset neben gleichartigen (Kategorie, Hersteller). --}}
                        <a href="{{ route('reports.assets', array_filter(['category_code' => $diary->asset->category_code, 'manufacturer' => $diary->asset->manufacturer])) }}" class="link link-hover mt-1 inline-flex items-center gap-1 text-xs">
                            <x-icon name="inventory_2" /> {{ __('Produktanalyse') }}
                        </a>
                    @endif
                </x-slot:after>
            </x-info-tile>
            @include('assets.components._suggestion_card', ['asset' => $diary->asset])
        @endif
        {{-- Plan/Ist am Auftrag (plan-ist-abgleich.md §4.3, MVP-1552). --}}
        @php($planMinutes = $diary->effectivePlannedMinutes())
        @php($bookedMinutes = $diary->bookedMinutesVisibleTo(auth()->user()))
        @if ($planMinutes !== null || $bookedMinutes > 0)
            <x-info-tile :label="__('diary.plan_actual.label')">
                <span class="tabular-nums">{{ $planMinutes !== null ? \App\Support\Formats::duration($planMinutes, 'clock') : '—' }} / {{ \App\Support\Formats::duration($bookedMinutes, 'clock') }}</span>
                @if ($planMinutes !== null)
                    <span @class(['tabular-nums', 'text-error' => $bookedMinutes > $planMinutes, 'text-muted' => $bookedMinutes <= $planMinutes])>({{ $bookedMinutes >= $planMinutes ? '+' : '−' }}{{ \App\Support\Formats::duration(abs($bookedMinutes - $planMinutes), 'clock') }})</span>
                @else
                    <span class="text-xs text-muted">{{ __('diary.plan_actual.no_plan') }}</span>
                @endif
                @unless (auth()->user()->canViewAllTimeEntries())
                    <x-slot:after><span class="mt-1 block text-xs text-muted">{{ __('diary.plan_actual.own_only') }}</span></x-slot:after>
                @endunless
            </x-info-tile>
        @endif
        <x-info-tile :label="__('Erstellt')">{{ $diary->created_at->fdatetime() }}</x-info-tile>
        <x-info-tile :label="__('Geändert')">{{ $diary->updated_at->diffForHumans() }}</x-info-tile>
    </div>
</article>

@if (!empty($legacyEntry))
    <x-card as="section" padding="p-6">
        <p class="mb-4 font-['Space_Grotesk'] font-semibold text-base-content">Legacy-Original (tagebuch #{{ $legacyEntry->id }})</p>
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <p class="mb-2 text-xs text-muted">Inhalt (original)</p>
                <p class="text-sm leading-relaxed whitespace-pre-wrap text-base-content/80">{{ \CommonToolkit\Helper\Data\StringHelper::truncate($legacyEntry->inhalt, 400) }}</p>
            </div>
            @if ($legacyEntry->antwort)
                <div>
                    <p class="mb-2 text-xs text-muted">Antwort (original)</p>
                    <p class="text-sm leading-relaxed whitespace-pre-wrap text-base-content/80">{{ \CommonToolkit\Helper\Data\StringHelper::truncate($legacyEntry->antwort, 400) }}</p>
                </div>
            @endif
        </div>
        <p class="mt-4 text-xs text-muted">Autor: {{ optional($legacyEntry->author)->uname ?? '—' }} · gelesen={{ $legacyEntry->gelesen }}</p>
    </x-card>
@endif

<x-card as="section" padding="p-6" id="comments">
    @include('comments._thread', [
        'parent' => $diary,
        'storeRoute' => route('diary.comments.store', $diary),
    ])
</x-card>

@include('communication-notes._panel', ['notable' => $diary, 'notableKind' => 'diary'])

<x-attachments-section id="attachments" :attachments="$diary->attachments" upload-type="diary" :upload-id="$diary->sqid" :can-upload="auth()->user()?->can('create', \App\Models\Attachments\Attachment::class) ?? false" details />

@include('open-issues._panel', ['subject' => $diary, 'subjectKind' => 'diary'])

{{-- Formulare (Feature 032): ausgefüllte Formulare + „Formular ausfüllen" --}}
@include('forms._panel', ['subject' => $diary, 'subjectKind' => 'diary'])

{{-- Verwaltete Dokumente am Auftrag (MVP-818): der Auftrag war bis dahin der
     einzige erlaubte Träger ohne eigenes Panel — auffindbar nur über die Liste. --}}
@include('documents._panel', ['documentable' => $diary, 'documentableKind' => 'diary'])

{{-- VOB/B-Schreiben (Feature 062, MVP-728): Anzeige der Schreiben, deren Anlass dieser Eintrag ist --}}
@include('construction-notices._diary_panel', ['diary' => $diary])

{{-- Wissensbasis (Feature 011): verknüpfte Artikel + Vorschläge zum Auftrag --}}
@include('knowledge._context_card', ['subject' => $diary, 'subjectKind' => 'diary', 'texts' => [(string) $diary->title, (string) $diary->content]])

{{-- Interne Wissensdatenbank (Feature 191): verknüpfte Wissensseiten --}}
@include('knowledge-pages._linked_card', ['subject' => $diary])

{{-- Rückverweise (MVP-811); Wissensverknüpfungen zeigt schon die Wissenskarte. --}}
<x-content-references :subject="$diary" :without-knowledge-links="true" />
