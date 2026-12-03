{{--
  Created on   : Wed Jun 10 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _panel.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Kommunikations-Panel (MVP-012). Erwartet: $notable (Model), $notableKind (Schlüssel der NOTABLE_MAP im CommunicationNoteController)
--}}
@php
    /** @var \App\Models\Platform\User $panelUser */
    $panelUser = \Illuminate\Support\Facades\Auth::user();
    $canViewAny = \Illuminate\Support\Facades\Gate::allows('viewAny', \App\Models\Communication\CommunicationNote::class);
@endphp

@if ($canViewAny)
@php
    /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Communication\CommunicationNote> $notes */
    $notes = $notable->communicationNotes()
        ->visibleTo($panelUser)
        ->with(['creator', 'participants', 'nextActionUser'])
        ->get();
    /* Vollaudit 2026-07 (N11): Lesen vertraulicher fremder Notizen im Panel
       serverseitig auditieren (1× je Note+Viewer+Tag, Log-Flut vermieden). */
    app(\App\Services\Communication\CommunicationNoteService::class)->recordConfidentialViews($notes, $panelUser);
    $openFollowUps = $notes->filter->hasOpenFollowUp()->sortBy('next_action_due_at');
    $canCreate = \Illuminate\Support\Facades\Gate::allows('create', \App\Models\Communication\CommunicationNote::class);
    $canPublish = \Illuminate\Support\Facades\Gate::allows('publishToCustomer', \App\Models\Communication\CommunicationNote::class);
    $canManageConfidential = \Illuminate\Support\Facades\Gate::allows('manageConfidential', \App\Models\Communication\CommunicationNote::class);
    // Notizen mit eingegangener Mail dahinter bieten „Antworten“ (zwei Abfragen statt einer je Notiz).
    $mailNoteIds = \App\Models\Communication\CommunicationNote::idsWithInboundMail($notes);
    // Notiz strukturieren (Feature 148, MVP-732): Chips je Feld, nie Auto-Apply.
    $aiView = app(\App\Services\Ai\Contracts\SuggestionView::class);
    $aiStructureUsable = $aiView->capabilityUsable(\App\Services\Ai\Suggestions\CommunicationNoteSuggestionService::CAPABILITY);
    $aiStructure = $aiStructureUsable
        ? $aiView->openSuggestionsFor((new \App\Models\Communication\CommunicationNote)->getMorphClass(), $notes, \App\Services\Ai\Suggestions\CommunicationNoteSuggestionService::CAPABILITY)
        : collect();
@endphp

<x-card as="section" id="communication-notes" :title="__('communication.title.index')" icon="forum" :count="$notes->count()">
    @if ($canCreate)
        <x-slot:actions>
            <x-icon-btn icon="add_comment" tone="primary" size="sm"
                        data-entry-modal-trigger
                        :href="route('communication-notes.create', ['notable_kind' => $notableKind, 'notable_id' => \App\Support\Sqid::encode(get_class($notable), (int) $notable->id)])"
                        show-label>{{ __('communication.action.create') }}</x-icon-btn>
        </x-slot:actions>
    @endif

    @if ($openFollowUps->isNotEmpty())
        <div class="mb-4 rounded-box border border-warning/40 bg-warning/5 p-4">
            <h3 class="mb-2 flex items-center gap-2 text-sm font-semibold text-base-content">
                <x-icon name="pending_actions" class="text-warning" /> {{ __('communication.title.followups') }}
            </h3>
            <ul class="space-y-2">
                @foreach ($openFollowUps as $note)
                    @php
                        $dueOverdue = $note->next_action_due_at && $note->next_action_due_at->isPast();
                    @endphp
                    <li class="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <div class="min-w-0">
                            <a href="#communication-note-{{ $note->id }}" class="font-medium link-hover">{{ $note->next_action }}</a>
                            <span class="text-muted">
                                — {{ $note->subject }}
                                · {{ __('communication.field.next_action_user') }}: {{ optional($note->nextActionUser)->name ?? '—' }}
                            </span>
                        </div>
                        <div class="flex items-center gap-2">
                            @if ($note->next_action_due_at)
                                <x-status-badge :tone="$dueOverdue ? 'error' : 'warning'">{{ $note->next_action_due_at->orgTz()->fdate() }}</x-status-badge>
                            @endif
                            @can('completeFollowup', $note)
                                <form method="POST" action="{{ route('communication-notes.followup-complete', $note) }}">
                                    @csrf
                                    <x-button type="submit" size="xs" tone="success" class="btn-outline">
                                        {{ __('communication.action.complete_followup') }}
                                    </x-button>
                                </form>
                            @endcan
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($notes->isEmpty())
        <x-empty-state compact icon="forum"
                       :title="__('communication.title.index')"
                       :message="__('communication.empty')" />
    @else
        <ul class="space-y-3">
            @foreach ($notes as $note)
                @php
                    $canUpdate = \Illuminate\Support\Facades\Gate::allows('update', $note);
                    $canDelete = \Illuminate\Support\Facades\Gate::allows('delete', $note);
                    $canComplete = \Illuminate\Support\Facades\Gate::allows('completeFollowup', $note);
                    $canReply = in_array((int) $note->id, $mailNoteIds, true) && \Illuminate\Support\Facades\Gate::allows('reply', $note);
                    $isCustomerVisible = $note->visibility === \App\Enums\Communication\CommunicationVisibility::Customer;
                    $publishable = $canPublish
                        && ! $isCustomerVisible
                        && ! $note->confidential
                        && $note->direction !== \App\Enums\Communication\CommunicationDirection::Internal;
                @endphp
                <li id="communication-note-{{ $note->id }}" class="rounded-box border border-base-300 bg-base-200 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="mb-1 flex flex-wrap items-center gap-2">
                                <span class="flex items-center gap-1 text-sm font-medium text-base-content/80"
                                      title="{{ $note->type->label() }}">
                                    <x-icon :name="$note->type->icon()" class="text-muted" /> {{ $note->type->label() }}
                                </span>
                                <x-status-badge :tone="$note->direction->tone()">{{ $note->direction->label() }}</x-status-badge>
                                @if ($note->confidential)
                                    <x-status-badge tone="error">{{ __('communication.badge.confidential') }}</x-status-badge>
                                @else
                                    <x-status-badge :tone="$note->visibility->tone()">{{ $note->visibility->label() }}</x-status-badge>
                                @endif
                                <span class="text-xs text-muted">{{ $note->occurred_at->fdatetime() }}</span>
                            </div>
                            <p class="font-semibold text-base-content">
                                <a href="{{ route('communication-notes.show', $note) }}" data-entry-modal-trigger class="link link-hover">{{ $note->subject }}</a>
                            </p>
                            <p class="mt-1 line-clamp-4 whitespace-pre-wrap text-sm text-base-content/80">{{ $note->excerpt() }}</p>
                            @if ($note->result)
                                <p class="mt-1 text-sm italic text-base-content/70">
                                    {{ __('communication.field.result') }}: {{ $note->result }}
                                </p>
                            @endif
                            @if ($note->next_action)
                                <p class="mt-1 text-xs text-base-content/70">
                                    <x-icon name="pending_actions" class="align-text-bottom text-warning" />
                                    {{ $note->next_action }}
                                    @if ($note->next_action_due_at)
                                        · {{ __('communication.field.next_action_due_at') }}: {{ $note->next_action_due_at->orgTz()->fdate() }}
                                    @endif
                                    @if ($note->nextActionUser)
                                        · {{ optional($note->nextActionUser)->name }}
                                    @endif
                                    @if ($note->next_action_completed_at)
                                        · <span class="text-success">{{ __('communication.badge.followup_done') }} ({{ $note->next_action_completed_at->orgTz()->fdate() }})</span>
                                    @endif
                                </p>
                            @endif
                            <p class="mt-2 text-xs text-muted">
                                {{ __('communication.field.creator') }}: {{ optional($note->creator)->name ?? '—' }}
                                @if ($note->participants->isNotEmpty())
                                    · {{ __('communication.field.participants') }}:
                                    {{ $note->participants->map(fn($p) => $p->name . ($p->role ? ' (' . $p->role . ')' : ''))->implode(', ') }}
                                @endif
                            </p>
                        </div>

                        {{-- Zeilenaktionen nach UX-Katalog: Ghost-Symbole, nur Löschen im Fehlerton. --}}
                        <div class="flex flex-wrap gap-1">
                            <x-icon-btn icon="visibility" size="xs"
                                        data-entry-modal-trigger
                                        :href="route('communication-notes.show', $note)"
                                        :label="__('communication.action.show')" />

                            @if ($canReply)
                                <x-icon-btn icon="reply" size="xs"
                                            data-entry-modal-trigger
                                            :href="route('communication-notes.reply', $note)"
                                            :label="__('communication.reply.action')" show-label />
                            @endif

                            @if ($canUpdate)
                                <x-icon-btn icon="edit" size="xs"
                                            data-entry-modal-trigger
                                            :href="route('communication-notes.edit', $note)"
                                            :label="__('communication.action.edit')" />
                            @endif

                            @if ($canUpdate && $aiStructureUsable && ! $note->confidential && ($aiStructure[$note->id] ?? null) === null)
                                <x-action-form :action="route('ai.assist.communication-note', $note)">
                                    <x-icon-btn icon="auto_awesome" size="xs" type="submit"
                                                :label="__('ai.assist.structure_note')" />
                                </x-action-form>
                            @endif

                            @if ($note->hasOpenFollowUp() && $canComplete)
                                <form method="POST" action="{{ route('communication-notes.followup-complete', $note) }}">
                                    @csrf
                                    <x-icon-btn icon="task_alt" size="xs" type="submit"
                                                :label="__('communication.action.complete_followup')" />
                                </form>
                            @endif

                            @if ($publishable)
                                <x-action-form :action="route('communication-notes.publish', $note)"
                                      data-confirm-title="{{ __('communication.action.publish') }}"
                                      :confirm="__('communication.confirm_publish')"
                                      confirm-icon="public"
                                      confirm-tone="success"
                                      :confirm-label="__('communication.action.publish')">
                                    <x-icon-btn icon="public" size="xs" type="submit"
                                                :label="__('communication.action.publish')" />
                                </x-action-form>
                            @endif

                            @if ($canManageConfidential && ! $isCustomerVisible)
                                <x-action-form :action="route('communication-notes.confidential', $note)">
                                    <input type="hidden" name="confidential" value="{{ $note->confidential ? 0 : 1 }}">
                                    <x-icon-btn :icon="$note->confidential ? 'lock_open' : 'lock'" size="xs" type="submit"
                                                :label="$note->confidential ? __('communication.action.unmark_confidential') : __('communication.action.mark_confidential')" />
                                </x-action-form>
                            @endif

                            @if ($canDelete)
                                <x-action-form :action="route('communication-notes.destroy', $note)" method="DELETE"
                                      data-confirm-title="{{ __('communication.action.delete') }}"
                                      :confirm="__('communication.confirm_delete')"
                                      confirm-icon="delete"
                                      confirm-tone="error"
                                      :confirm-label="__('communication.action.delete')">
                                    <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :label="__('communication.action.delete')" />
                                </x-action-form>
                            @endif
                        </div>
                    </div>

                    @if (($aiStructure[$note->id] ?? null) !== null)
                        @php
                            $aiNoteSuggestion = $aiStructure[$note->id];
                            $aiNoteChips = array_map(
                                static fn (array $e): array => ['field' => $e['field'], 'label' => \CommonToolkit\Helper\Data\StringHelper::truncate($e['value'], 120)],
                                \App\Services\Ai\Suggestions\CommunicationNoteSuggestionService::structuredValues($aiNoteSuggestion),
                            );
                        @endphp
                        @include('ai._field_chips', ['suggestion' => $aiNoteSuggestion, 'chips' => $aiNoteChips])
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-card>
@endif
