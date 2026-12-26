{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Nachverfolgung aus einer Mail (MVP-2087): Aufgabe im Projekt oder private Wiedervorlage. Nichts ist aus der Mail
     vorbelegt; Betreff und Text gehen nur mit Haken mit. Variablen: $message, $kind, $projects, $users, $canFlag, $links. --}}
@php
    /** @var \App\Models\MailClient\MailMessage $message */
    $isTask = $kind === \App\Services\MailClient\FollowUp\MailFollowUpService::KIND_TASK;
    $viewer = auth()->user();
    $tz = \App\Support\Tz::current();
@endphp
<x-modal
    :title="__('mailclient_followup.dialog.title.' . $kind)"
    :eyebrow="$message->account?->name"
    :icon="$isTask ? 'add_task' : 'notification_add'"
    tone="primary"
    size="lg"
    :action="route('mailclient.messages.followup.store', ['message' => $message, 'kind' => $kind])"
    method="POST"
    :form-data="['data-entry-form' => '', 'data-mail-followup-form' => $kind]"
    :submit-label="__('mailclient_followup.dialog.submit.' . $kind)"
>
    <p class="text-sm text-muted">{{ __('mailclient_followup.dialog.intro.' . $kind) }}</p>

    @if ($links->isNotEmpty())
        <div role="note" class="alert alert-info alert-soft" data-mail-followup-existing>
            <x-icon name="link" />
            <span>{{ trans_choice('mailclient_followup.dialog.existing', $links->count(), ['count' => $links->count()]) }}</span>
        </div>
    @endif

    <x-form-group :legend="__('mailclient_followup.dialog.what')" :icon="$isTask ? 'task_alt' : 'event_upcoming'" tone="primary" cols="2">
        <x-input-field name="title" span="2" maxlength="180" :label="__('mailclient_followup.field.title.' . $kind)" :hint="__('mailclient_followup.hint.title')" />
        @if ($isTask)
            <x-project-select :projects="$projects" name="project_id" span="2" required searchable :label="__('mailclient_followup.field.project')" :hint="__('mailclient_followup.hint.project')" />
            <x-input-field name="due_date" type="date" required :label="__('mailclient_followup.field.due_date')" :value="\App\Support\Tz::today()->toDateString()" />
            <x-select-field name="priority" required :label="__('mailclient_followup.field.priority')">
                @foreach (\App\Enums\Task\TaskPriority::cases() as $priority)
                    <option value="{{ $priority->value }}" @selected($priority === \App\Enums\Task\TaskPriority::Medium)>{{ $priority->label() }}</option>
                @endforeach
            </x-select-field>
            <x-select-field name="assigned_user_id" span="2" required :label="__('mailclient_followup.field.assignee')" :hint="__('mailclient_followup.hint.assignee')">
                @foreach ($users as $user)
                    <option value="{{ $user->sqid }}" @selected((int) $user->id === (int) $viewer?->getAuthIdentifier())>{{ $user->name }}</option>
                @endforeach
            </x-select-field>
        @else
            <x-input-field name="next_action_due_at" type="datetime-local" required :label="__('mailclient_followup.field.next_action_due_at')"
                           :value="now($tz)->addDay()->setTime(9, 0)->format('Y-m-d\TH:i')" />
            <x-textarea-field name="note" span="2" rows="3" maxlength="8000" :label="__('mailclient_followup.field.note')" :hint="__('mailclient_followup.hint.note')" />
        @endif
    </x-form-group>

    <x-form-group :legend="__('mailclient_followup.dialog.release')" :description="__('mailclient_followup.dialog.release_hint.' . $kind)" icon="content_copy" tone="ghost" cols="2">
        <x-checkbox-field name="take_subject" span="2" :toggle="false" :label="__('mailclient_followup.field.take_subject')" />
        <x-checkbox-field name="take_text" span="2" :toggle="false" :label="__('mailclient_followup.field.take_text')" :hint="__('mailclient_followup.hint.take_text.' . $kind)" />
    </x-form-group>

    @if ($canFlag)
        <x-checkbox-field name="flag" :toggle="false" :label="__('mailclient_followup.field.flag')" :hint="__('mailclient_followup.hint.flag')" />
    @endif
</x-modal>
