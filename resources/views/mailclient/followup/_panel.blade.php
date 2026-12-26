{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _panel.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Nachverfolgung an der Nachricht (MVP-2087): verknüpfte Aufgaben, Wiedervorlagen und Termine, soweit die Person sie
     sehen darf, mit Erledigen über die Wege der Zielmodule. Eine markierte Mail ohne Nachverfolgung bietet sie an, legt
     aber nichts von selbst an. Ohne beides bleibt die Karte weg. Variable: $message. --}}
@php
    /** @var \App\Models\MailClient\MailMessage $message */
    $followViewer = auth()->user();
    $followLinks = $followViewer instanceof \App\Models\Platform\User
        ? app(\App\Services\MailClient\FollowUp\MailFollowUpService::class)->linked($followViewer, $message)
        : collect();
    $followCreate = [];
    if ($followViewer instanceof \App\Models\Platform\User && ($followLinks->isNotEmpty() || $message->is_flagged)) {
        foreach (app(\App\Services\MailClient\Workspace\MailWorkspace::class)->sections($followViewer, $message) as $followSection) {
            foreach ($followSection['create'] as $followCreateEntry) {
                if (in_array($followCreateEntry['key'], ['mail_task', 'mail_note'], true)) {
                    $followCreate[] = $followCreateEntry;
                }
            }
        }
    }
@endphp
@if ($followLinks->isNotEmpty() || ($message->is_flagged && $followCreate !== []))
    <x-card as="section" :title="__('mailclient_followup.panel.title')" icon="checklist" :count="$followLinks->count() ?: null" data-mail-followup-panel>
        @if ($followLinks->isEmpty())
            <p class="text-sm text-muted" data-mail-followup-flagged>{{ __('mailclient_followup.panel.flagged_without') }}</p>
        @else
            <ul class="divide-y divide-base-300 text-sm">
                @foreach ($followLinks as $followLink)
                    @php($followItem = $followLink->linkable)
                    @if ($followItem instanceof \App\Models\Project\Task)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-mail-followup-task="{{ $followItem->sqid }}">
                            <div class="min-w-0">
                                <p class="{{ $followItem->status === \App\Enums\Task\TaskStatus::Done ? 'line-through text-muted' : '' }}">
                                    <x-icon name="task_alt" class="text-muted" /> {{ $followItem->title }}
                                </p>
                                <p class="text-xs text-muted">{{ implode(' · ', array_filter([
                                    $followItem->project?->name,
                                    $followItem->due_date !== null ? __('mailclient_followup.panel.due', ['date' => $followItem->due_date->fdate()]) : null,
                                    $followItem->assignee?->name,
                                    $followItem->status->label(),
                                ])) }}</p>
                            </div>
                            <div class="flex items-center gap-1">
                                @if ($followItem->project !== null && \App\Support\EntityUrl::for($followItem->project) !== null)
                                    <x-icon-btn icon="open_in_new" size="sm" :href="\App\Support\EntityUrl::for($followItem->project)" :label="__('mailclient_followup.panel.open_project')" />
                                @endif
                                @if ($followItem->status !== \App\Enums\Task\TaskStatus::Done && $followItem->project !== null)
                                    @can('update', $followItem)
                                        <x-action-form :action="route('projects.tasks.complete', [$followItem->project, $followItem])" method="PATCH">
                                            <x-icon-btn type="submit" icon="done" tone="success" size="sm" show-label data-mail-followup-complete>{{ __('mailclient_followup.panel.complete') }}</x-icon-btn>
                                        </x-action-form>
                                    @endcan
                                @endif
                            </div>
                        </li>
                    @elseif ($followItem instanceof \App\Models\Communication\CommunicationNote)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-mail-followup-note="{{ $followItem->sqid }}">
                            <div class="min-w-0">
                                <p class="{{ $followItem->hasOpenFollowUp() ? '' : 'line-through text-muted' }}">
                                    <x-icon name="event_upcoming" class="text-muted" /> {{ $followItem->next_action ?? $followItem->subject }}
                                </p>
                                <p class="text-xs text-muted">{{ implode(' · ', array_filter([
                                    $followItem->isPrivate() ? $followItem->visibility->label() : $followItem->notableKindLabel(),
                                    $followItem->next_action_due_at !== null ? __('mailclient_followup.panel.due', ['date' => $followItem->next_action_due_at->orgTz()->fdatetime()]) : null,
                                    $followItem->hasOpenFollowUp() ? null : __('communication.badge.followup_done'),
                                ])) }}</p>
                            </div>
                            <div class="flex items-center gap-1">
                                <x-icon-btn icon="visibility" size="sm" data-entry-modal-trigger :href="route('communication-notes.show', $followItem)" :label="__('communication.action.show')" />
                                @if ($followItem->hasOpenFollowUp())
                                    @can('completeFollowup', $followItem)
                                        <x-action-form :action="route('communication-notes.followup-complete', $followItem)">
                                            <x-icon-btn type="submit" icon="done" tone="success" size="sm" show-label data-mail-followup-complete>{{ __('mailclient_followup.panel.complete') }}</x-icon-btn>
                                        </x-action-form>
                                    @endcan
                                @endif
                            </div>
                        </li>
                    @else
                        @php($followUrl = \App\Support\EntityUrl::for($followItem))
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-mail-followup-other>
                            <p class="min-w-0">
                                <span class="text-muted">{{ __('entity-types.' . class_basename($followItem)) }}:</span>
                                {{ $followItem->getAttribute('title') ?? $followItem->getAttribute('name') ?? '—' }}
                            </p>
                            @if ($followUrl !== null)
                                <x-icon-btn icon="open_in_new" size="sm" :href="$followUrl" :label="__('mailclient_followup.panel.open')" />
                            @endif
                        </li>
                    @endif
                @endforeach
            </ul>
        @endif
        @if ($followCreate !== [])
            <div class="mt-2 flex flex-wrap justify-end gap-2">
                @foreach ($followCreate as $followCreateEntry)
                    <x-icon-btn icon="add" tone="primary" size="sm" :href="$followCreateEntry['href']" data-entry-modal-trigger
                                data-mail-followup-create="{{ $followCreateEntry['key'] }}" show-label>{{ $followCreateEntry['label'] }}</x-icon-btn>
                @endforeach
            </div>
        @endif
    </x-card>
@endif
