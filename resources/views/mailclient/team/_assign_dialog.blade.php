{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _assign_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Zuständigkeit setzen oder lösen (MVP-2043). `expected` trägt den gezeigten Stand: hat jemand anderes
     inzwischen zugewiesen, lehnt der Dienst ab statt still zu überschreiben. Variablen: $message, $handling, $assignees. --}}
@php
    /** @var \App\Models\MailClient\MailMessage $message */
    /** @var \App\Models\MailClient\MailMessageHandling|null $handling */
    $currentSqid = $handling?->assignee?->sqid ?? '';
    $selected = (string) old('assignee', $currentSqid);
@endphp
<x-modal
    :title="__('mailclient_team.assign.title')"
    :eyebrow="$message->account?->name"
    icon="assignment_ind"
    tone="primary"
    :action="route('mailclient.messages.handling.assign', $message)"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('mailclient_team.assign.submit')"
>
    <input type="hidden" name="expected" value="{{ old('expected', $currentSqid) }}">
    <x-form-group :legend="__('mailclient_team.assign.group')" :description="__('mailclient_team.assign.hint')" icon="person" tone="primary">
        <x-select-field name="assignee" :label="__('mailclient_team.field.assignee')">
            <option value="">{{ __('mailclient_team.nobody') }}</option>
            @foreach ($assignees as $candidate)
                <option value="{{ $candidate->sqid }}" @selected($selected === $candidate->sqid)>{{ $candidate->name }}</option>
            @endforeach
        </x-select-field>
    </x-form-group>
</x-modal>
