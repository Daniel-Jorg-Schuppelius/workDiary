{{--
  Created on   : Tue May 12 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _overview_tab.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Tab: Übersicht — erwartet: $project, $milestones, $taskStats, $totalMinutes, $nextMilestone, $entries --}}
@php
    $openTasks     = (int) ($taskStats->get(\App\Enums\Task\TaskStatus::Open->value) ?? 0);
    $inProgTasks   = (int) ($taskStats->get(\App\Enums\Task\TaskStatus::InProgress->value) ?? 0);
    $doneTasks     = (int) ($taskStats->get(\App\Enums\Task\TaskStatus::Done->value) ?? 0);
    $totalTasks    = $openTasks + $inProgTasks + $doneTasks;
    $totalHours    = \App\Support\Formats::duration($totalMinutes, 'clock');
@endphp

<div class="flex flex-col gap-4">
    {{-- KPI-Kacheln --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {{-- Kacheln führen auf den Reiter mit den Zeilen dahinter (ux-pattern-katalog §4). --}}
        <x-kpi-tile :label="__('Offene Aufgaben')"
                    :value="$openTasks + $inProgTasks"
                    tone="primary" :href="route('projects.show', [$project, 'tab' => 'tasks'])" />
        <x-kpi-tile :label="__('Gesamtstunden')"
                    :value="$totalHours"
                    :hint="$seesAllTimes ? null : __('nur eigene Zeiten')"
                    format="text" :href="route('projects.show', [$project, 'tab' => 'time'])" />
        <x-kpi-tile :label="__('Erledigte Aufgaben')"
                    :value="$doneTasks"
                    tone="success" :href="route('projects.show', [$project, 'tab' => 'tasks', 'status' => \App\Enums\Task\TaskStatus::Done->value])" />
        <x-kpi-tile :label="__('Nächster Milestone')"
                    :value="$nextMilestone ? \CommonToolkit\Helper\Data\StringHelper::truncate($nextMilestone->title, 28) : __('—')"
                    :hint="$nextMilestone?->due_date?->fdate() ?: ($nextMilestone ? __('kein Datum') : null)"
                    format="text" :href="$nextMilestone ? '#project-milestones' : null" />
    </div>

    {{-- Wirtschaftlichkeit im Kopfzeitraum (Feature 182): dieselben Zahlen wie die
         Auswertung, ein Klick führt dorthin; nur mit deren Recht. --}}
    @if (($economics ?? null) !== null)
        @php
            $eur = fn (float $v): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($v, 2, withThousandsSeparator: true) . ' €';
        @endphp
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-kpi-tile :label="__('Umsatz')" :value="$eur($economics['revenue'])" format="text" :hint="$rangeLabel" :href="$economicsUrl" />
            <x-kpi-tile :label="__('Kosten')" :value="$eur($economics['cost'])" format="text" :hint="$rangeLabel" :href="$economicsUrl" />
            <x-kpi-tile :label="__('Deckungsbeitrag')" :value="$eur($economics['contribution'])" format="text"
                        :tone="$economics['contribution'] < 0 ? 'error' : 'success'"
                        :hint="__('Marge :value', ['value' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($economics['margin'], 1) . ' %'])"
                        :href="$economicsUrl" />
            @if ($economics['planBudget'] !== null)
                <x-kpi-tile :label="__('cockpit.project.budget')" :value="$eur($economics['actualCost'])" format="text"
                            :tone="$economics['actualCost'] > $economics['planBudget'] ? 'error' : 'neutral'"
                            :hint="__('cockpit.project.budget_of', ['budget' => $eur($economics['planBudget'])])"
                            :href="$economicsUrl" />
            @endif
        </div>
    @endif

    {{-- Milestones --}}
    @if ($milestones->isNotEmpty())
        <x-card padding="p-0" id="project-milestones" class="scroll-mt-24">
            <header class="flex items-center justify-between gap-3 border-b border-base-300 px-4 py-3">
                <span class="font-['Space_Grotesk'] text-sm font-semibold">{{ __('Milestones') }}</span>
                @can('create', \App\Models\Project\Milestone::class)
                    <x-icon-btn icon="add"
                                data-entry-modal-trigger
                                :href="route('projects.milestones.create', $project)"
                                show-label>{{ __('Milestone') }}</x-icon-btn>
                @endcan
            </header>
            <ul class="divide-y divide-base-300">
            @foreach ($milestones as $milestone)
                @php
                    $mTotal = $milestone->tasks->count();
                    $mDone  = $milestone->tasks->where('status', \App\Enums\Task\TaskStatus::Done)->count();
                    $pct    = $mTotal > 0 ? round($mDone / $mTotal * 100) : 0;
                @endphp
                <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                    <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-xs
                                 {{ $milestone->is_completed ? 'bg-success/20 text-success' : 'bg-base-300 text-muted' }}">
                        {{ $milestone->is_completed ? '✓' : '○' }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-medium {{ $milestone->is_completed ? 'line-through text-muted' : '' }}">
                                {{ $milestone->title }}
                            </span>
                            @if ($milestone->due_date)
                                <span class="text-xs text-muted">{{ $milestone->due_date->fdate() }}</span>
                            @endif
                        </div>
                        @if ($mTotal > 0)
                            <div class="mt-1.5 flex items-center gap-2">
                                <progress class="progress progress-primary h-1.5 flex-1" value="{{ $pct }}" max="100"></progress>
                                <span class="shrink-0 text-xs text-muted">{{ $mDone }}/{{ $mTotal }}</span>
                            </div>
                        @endif
                    </div>
                    <div class="flex gap-1">
                        @can('update', $milestone)
                            <x-button :href="route('projects.milestones.edit', [$project, $milestone])"
                               data-entry-modal-trigger tone="ghost" size="xs">{{ __('Edit') }}</x-button>
                        @endcan
                        @can('delete', $milestone)
                            <x-action-form :action="route('projects.milestones.destroy', [$project, $milestone])" method="DELETE"
                                  :confirm="__('Aufgaben bleiben erhalten, werden aber vom Milestone getrennt.')"
                                  :confirm-label="__('Löschen')"
                                  data-confirm-title="{{ __('Milestone löschen') }}">
                                <x-button tone="ghost" size="xs" class="text-error">{{ __('Del') }}</x-button>
                            </x-action-form>
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>
        </x-card>
    @else
        <x-card>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span class="text-sm text-muted">{{ __('Noch keine Milestones angelegt.') }}</span>
                @can('create', \App\Models\Project\Milestone::class)
                    <x-icon-btn icon="add"
                                data-entry-modal-trigger
                                :href="route('projects.milestones.create', $project)"
                                show-label>{{ __('Milestone') }}</x-icon-btn>
                @endcan
            </div>
        </x-card>
    @endif

    {{-- Letzte Aufträge --}}
    <x-card padding="p-0">
        <header class="flex items-center justify-between gap-3 border-b border-base-300 px-4 py-3">
            <span class="font-['Space_Grotesk'] text-sm font-semibold">{{ __('Letzte Aufträge') }}</span>
            <a href="{{ route('diary.index', ['project' => \App\Support\Sqid::encode(\App\Models\Project\Project::class, $project->id)]) }}"
               class="text-xs text-primary hover:underline">{{ __('Alle in der Arbeitsliste') }}</a>
        </header>
        @if ($entries->isEmpty())
            <div class="p-4">
                <x-empty-state compact
                               :title="__('Keine Aufträge auf dieses Projekt gebucht')"
                               :message="__('Sobald Aufträge das Projekt als Initialprojekt setzen oder Stunden hier gebucht werden, erscheinen sie hier.')" />
            </div>
        @else
            <ul class="divide-y divide-base-300">
                @foreach ($entries->take(5) as $entry)
                    @php
                        $dateLabel = match ($entry->mode) {
                            \App\Enums\Diary\Mode::Deadline => $entry->due_date?->fdate(),
                            \App\Enums\Diary\Mode::Window => $entry->window_start_date?->fdate(),
                            \App\Enums\Diary\Mode::Backlog => __('Backlog'),
                            default => $entry->start_at?->fdatetime(),
                        };
                    @endphp
                    <li class="px-4 py-3">
                        <x-order-link :entry="$entry" as="div" data-entry-modal-trigger class="block">
                            <div class="flex flex-wrap items-center gap-2 text-xs text-muted">
                                @if ($dateLabel)
                                    <span>{{ $dateLabel }}</span>
                                    <span>·</span>
                                @endif
                                <span>{{ $entry->user->name ?? '—' }}</span>
                                @if ($entry->mode && $entry->mode !== \App\Enums\Diary\Mode::Fixed)
                                    <x-status-badge size="xs" outline>{{ $entry->modeLabel() }}</x-status-badge>
                                @endif
                            </div>
                            <div class="line-clamp-2 text-sm">{{ \CommonToolkit\Helper\Data\StringHelper::truncate($entry->content, 150) }}</div>
                        </x-order-link>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>

    {{-- Panels der Module (Feature 182): Gewährleistung, Bürgschaften — Recht und Modul prüft jedes Panel. --}}
    <x-cockpit-panels :subject="$project" />

    @include('communication-notes._panel', ['notable' => $project, 'notableKind' => 'project'])

    @include('documents._panel', ['documentable' => $project, 'documentableKind' => 'project'])

    {{-- Ideenlandkarten mit Projektbezug (Feature 054, MVP-109): Sichtbarkeit
         wird NIE vererbt — gelistet wird nur, was der Betrachter laut
         IdeaMapPolicy ohnehin sehen darf (visibleTo). --}}
    @php
        $projectIdeaMaps = (app(\App\Services\Licensing\FeatureFlagResolver::class)->isEnabled('module.ideas')
                && auth()->user()?->can(\App\Enums\User\Permission::IdeasViewAny->value))
            ? \App\Models\Ideas\IdeaMap::query()
                ->visibleTo(auth()->user())
                ->where('project_id', $project->id)
                ->whereNull('archived_at')
                ->latest('updated_at')
                ->limit(10)
                ->get(['id', 'title', 'updated_at'])
            : collect();
    @endphp
    @if ($projectIdeaMaps->isNotEmpty())
        <x-card>
            <h2 class="font-semibold mb-2">{{ __('ideas.title.index') }}</h2>
            <ul class="space-y-1">
                @foreach ($projectIdeaMaps as $ideaMap)
                    <li>
                        <a href="{{ route('ideas.show', $ideaMap) }}" class="link text-sm">{{ $ideaMap->title }}</a>
                        <span class="text-xs opacity-60">{{ $ideaMap->updated_at?->orgTz()->fdate() }}</span>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    @include('chat._subject_panel', ['subjectType' => 'project', 'subject' => $project])

    {{-- Änderungsverlauf: Audit und Journal des Projekts (Feature 183). --}}
    <x-activity-feed :subject="$project" />

    {{-- Rückverweise (MVP-811): Wissensartikel und Ideenknoten, die auf das Projekt zeigen. --}}
    <x-content-references :subject="$project" />
</div>
