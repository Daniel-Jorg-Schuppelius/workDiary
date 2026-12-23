{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _present_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Zur Freigabe vorlegen“ (Feature 218, MVP-2073). Erwartet: $diary, $documents, $portal, $draft. --}}
<x-modal
    :title="__('portal_flow.approvals.dialog.title')"
    :eyebrow="$diary->title ?: __('Auftrag')"
    icon="task_alt"
    tone="primary"
    :action="route('diary.approvals.store', $diary)"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('portal_flow.approvals.dialog.submit')">
    <p class="mb-3 text-sm text-base-content/70">{{ __('portal_flow.approvals.dialog.hint') }}</p>

    @if ($documents->isEmpty())
        <x-empty-state compact icon="description" :message="__('portal_flow.approvals.dialog.no_documents')" />
    @else
        <x-form-group :legend="__('portal_flow.approvals.dialog.document')" icon="description" tone="primary" cols="1">
            <x-select-field name="document" :label="__('portal_flow.approvals.dialog.document')" required>
                @foreach ($documents as $document)
                    <option value="{{ $document->sqid }}" @selected(old('document') === $document->sqid)>
                        {{ $document->title }} · {{ $document->currentVersion?->original_name }} · {{ __('portal_flow.approvals.panel.version', ['version' => $document->currentVersion?->version_no]) }}
                    </option>
                @endforeach
            </x-select-field>
            <x-textarea-field name="note" :label="__('portal_flow.approvals.dialog.note')" rows="2" maxlength="2000" :value="old('note')" :hint="__('portal_flow.approvals.dialog.note_hint')" />
        </x-form-group>

        <x-form-group :legend="__('portal_flow.approvals.dialog.channel')" icon="alt_route" tone="primary" cols="1">
            <x-select-field name="channel" :label="__('portal_flow.approvals.dialog.channel')" required
                            :hint="$portal ? __('portal_flow.approvals.dialog.channel_hint') : __('portal_flow.approvals.dialog.portal_off')">
                @if ($portal)
                    <option value="portal" @selected(old('channel', 'portal') === 'portal')>{{ \App\Enums\Diary\DocumentApprovalChannel::Portal->label() }}</option>
                @endif
                <option value="mail" @selected(old('channel', $portal ? 'portal' : 'mail') === 'mail')>{{ \App\Enums\Diary\DocumentApprovalChannel::Mail->label() }}</option>
            </x-select-field>
            <x-input-field name="to" type="email" :label="__('portal_flow.approvals.dialog.to')" :value="old('to', $draft['to'])" :hint="__('portal_flow.approvals.dialog.mail_hint')" />
            <x-input-field name="subject" :label="__('portal_flow.approvals.dialog.subject')" maxlength="255" :value="old('subject', $draft['subject'])" />
            <x-textarea-field name="body" :label="__('portal_flow.approvals.dialog.body')" rows="6" maxlength="20000" :value="old('body', $draft['body'])" />
        </x-form-group>
    @endif
    @error('approval')<p class="text-sm text-error">{{ $message }}</p>@enderror
</x-modal>
