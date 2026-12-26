{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _message.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Bearbeitung im Team unter der Kopfkarte (MVP-2043): zuständig, Stand, letzte Antwort. Nur im gemeinsamen Postfach;
     ändern nur mit Recht „Bearbeiten“. Variable: $message (Konto geladen). --}}
@inject('mailHandlings', \App\Services\MailClient\Team\MailMessageHandlings::class)
@php
    /** @var \App\Models\MailClient\MailMessage $message */
    $teamAccount = $message->account;
    $handling = $teamAccount !== null && ! $teamAccount->isPersonal() ? $mailHandlings->for($message)?->loadMissing(['assignee:id,name', 'assigner:id,name', 'lastReplier:id,name', 'handler:id,name']) : null;
    $status = $handling?->handling_status ?? \App\Enums\MailClient\MailHandlingStatus::Open;
    $canEdit = $teamAccount !== null && ! $teamAccount->isPersonal() && \Illuminate\Support\Facades\Gate::allows('update', $message);
    $meId = (int) auth()->id();
    $assigneeId = $handling?->assigned_user_id !== null ? (int) $handling->assigned_user_id : null;
    $assigneeSqid = $handling?->assignee?->sqid ?? '';
@endphp
@if ($teamAccount !== null && ! $teamAccount->isPersonal())
    <x-card as="section" :title="__('mailclient_team.panel.title')" icon="groups" data-mail-handling>
        @if ($canEdit)
            <x-slot:actions>
                @if ($assigneeId !== $meId)
                    <x-action-form :action="route('mailclient.messages.handling.assign', $message)">
                        <input type="hidden" name="assignee" value="{{ auth()->user()?->sqid }}">
                        <input type="hidden" name="expected" value="{{ $assigneeSqid }}">
                        <x-icon-btn icon="front_hand" size="sm" type="submit" show-label>{{ __('mailclient_team.panel.action.take') }}</x-icon-btn>
                    </x-action-form>
                @endif
                <x-icon-btn icon="assignment_ind" size="sm" show-label data-entry-modal-trigger
                            :href="route('mailclient.messages.handling.edit', $message)">{{ __('mailclient_team.panel.action.assign') }}</x-icon-btn>
                <x-action-form :action="route('mailclient.messages.handling.status', $message)">
                    @if ($status === \App\Enums\MailClient\MailHandlingStatus::Done)
                        <input type="hidden" name="status" value="{{ \App\Enums\MailClient\MailHandlingStatus::Open->value }}">
                        <x-icon-btn icon="undo" size="sm" type="submit" show-label>{{ __('mailclient_team.panel.action.reopen') }}</x-icon-btn>
                    @else
                        <input type="hidden" name="status" value="{{ \App\Enums\MailClient\MailHandlingStatus::Done->value }}">
                        <x-icon-btn icon="task_alt" tone="success" size="sm" type="submit" show-label>{{ __('mailclient_team.panel.action.done') }}</x-icon-btn>
                    @endif
                </x-action-form>
            </x-slot:actions>
        @endif

        <x-detail-grid>
            <x-detail-grid.row :label="__('mailclient_team.panel.assignee')" data-mail-handling-assignee>
                @if ($handling?->assignee !== null)
                    {{ $handling->assignee->name }}
                    @if ($handling->assigned_at !== null)
                        <span class="text-xs text-muted">· {{ __('mailclient_team.panel.assigned_by', [
                            'name' => $handling->assigner?->name ?? __('mailclient_team.someone'),
                            'at' => $handling->assigned_at->orgTz()->fdatetime(),
                        ]) }}</span>
                    @endif
                @else
                    <span class="text-muted">{{ __('mailclient_team.nobody') }}</span>
                @endif
            </x-detail-grid.row>
            <x-detail-grid.row :label="__('mailclient_team.panel.status')" data-mail-handling-status>
                <x-status-badge :tone="$status->tone()" size="sm">{{ $status->label() }}</x-status-badge>
                @if ($status === \App\Enums\MailClient\MailHandlingStatus::Done && $handling?->handled_at !== null)
                    <span class="text-xs text-muted">· {{ __('mailclient_team.panel.done_by', [
                        'name' => $handling->handler?->name ?? __('mailclient_team.someone'),
                        'at' => $handling->handled_at->orgTz()->fdatetime(),
                    ]) }}</span>
                @endif
            </x-detail-grid.row>
            <x-detail-grid.row :label="__('mailclient_team.panel.last_reply')" data-mail-handling-reply>
                @if ($handling?->last_reply_at !== null)
                    {{ __('mailclient_team.panel.last_reply_value', [
                        'name' => $handling->lastReplier?->name ?? __('mailclient_team.someone'),
                        'at' => $handling->last_reply_at->orgTz()->fdatetime(),
                    ]) }}
                @endif
            </x-detail-grid.row>
        </x-detail-grid>
    </x-card>
@endif
