{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Verfassen und Entwurf (Feature 209, MVP-2040). Variablen: siehe MailDraftController::dialog().
     Absender ist immer das Postfach; mail-compose.js speichert im Hintergrund und hält die Version nach.
     MVP-2090: formatierter Text, Vorlagen, Priorität, Lesebestätigung, später senden und Rückgängig. Wartet ein
     Versandauftrag ($waiting), bleibt der Entwurf gesperrt, bis er abgebrochen ist. --}}
@php
    /** @var \App\Models\MailClient\MailDraft $draft */
    /** @var \App\Models\MailClient\MailAccount $account */
    $isEdit = $draft->exists;
    $mode = $draft->mode;
    $title = $isEdit ? __('mailclient_compose.dialog.title_edit') : __('mailclient_compose.dialog.title_' . $mode->value);
    $address = $account->email_address !== '' ? $account->email_address : (string) $account->graph_mailbox_address;
    $sender = $account->display_name ? $account->display_name . ' <' . $address . '>' : $address;
    $selectable = $accounts !== null && $accounts->count() > 1;
    // Versand (MVP-2041): ein Schlüssel je geöffnetem Dialog, damit ein zweiter Klick denselben Auftrag findet.
    $composeFormId = 'mail-compose-' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8));
    $canSend = app(\App\Services\MailClient\MailAccountAccess::class)->allows($user, $account, \App\Enums\MailClient\MailRight::Send);
    /** @var \App\Models\MailClient\MailDispatch|null $waiting */
    $waitingPlanned = $waiting?->scheduled_at !== null && $waiting->scheduled_at->greaterThan(now()->addSeconds(\App\Services\MailClient\Send\MailDispatchService::UNDO_SECONDS));
@endphp
<x-modal
    :title="$title"
    :eyebrow="$isEdit ? $mode->label() : $account->name"
    icon="edit_square"
    tone="primary"
    size="wide"
    :action="$action"
    :method="$isEdit ? 'PUT' : 'POST'"
    :form-id="$composeFormId"
    enctype="multipart/form-data"
    autocomplete="off"
    :form-data="[
        'data-entry-form' => '',
        'data-mail-compose' => '',
        'data-edit-url' => $isEdit ? route('mailclient.drafts.edit', $draft) : '',
        'data-text-saving' => __('mailclient_compose.status.saving'),
        'data-text-failed' => __('mailclient_compose.status.failed'),
        'data-text-invalid' => __('mailclient_compose.status.invalid', ['error' => ':error']),
        'data-send-url' => $isEdit ? route('mailclient.drafts.send', ['draft' => $draft->sqid]) : '',
        'data-send-url-template' => route('mailclient.drafts.send', ['draft' => '__draft__']),
        'data-text-sending' => __('mailclient_send.dialog.sending'),
        'data-text-send-failed' => __('mailclient_send.dialog.failed'),
        'data-draft' => $isEdit ? $draft->sqid : '',
        'data-template-url-template' => route('mailclient.drafts.template', ['draft' => '__draft__']),
        'data-text-template-applied' => __('mailclient_compose.status.template_applied'),
        'data-text-undo' => __('mailclient_send.undo.countdown', ['seconds' => ':seconds']),
        'data-text-cancel-failed' => __('mailclient_send.undo.failed'),
        'data-mail-compose-locked' => $waiting !== null ? '1' : '',
    ]"
    :submit-label="__('mailclient_compose.dialog.save')"
>
    <input type="hidden" name="version" value="{{ $draft->version }}" data-mail-compose-version @disabled(! $isEdit)>
    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}" data-mail-compose-send-key>
    <input type="hidden" name="{{ \App\Services\MailClient\Team\Dto\MailHandlingSnapshot::FIELD }}" value="{{ $draft->handling_snapshot }}">
    @unless ($isEdit)
        <input type="hidden" name="_method" value="PUT" data-mail-compose-method disabled>
    @endunless

    @if ($waiting !== null)
        <div role="status" class="alert alert-info text-sm" data-mail-compose-waiting>
            <x-icon name="schedule_send" />
            <span class="grow">{{ $waitingPlanned
                ? __('mailclient_send.waiting.planned', ['time' => $waiting->scheduled_at->orgTz()->fdatetime()])
                : __('mailclient_send.waiting.now') }}</span>
            <x-button size="sm" tone="outline" icon="cancel_schedule_send" data-mail-compose-cancel
                      data-url="{{ route('mailclient.outbox.cancel', $waiting) }}">{{ __('mailclient_send.action.cancel') }}</x-button>
        </div>
    @endif

    <div role="status" aria-live="polite" class="alert alert-info text-sm" data-mail-compose-undo hidden>
        <x-icon name="schedule_send" />
        <span class="grow" data-mail-compose-undo-text></span>
        <x-button size="sm" tone="outline" icon="undo" data-mail-compose-undo-cancel>{{ __('mailclient_send.undo.cancel') }}</x-button>
    </div>

    <div role="alert" class="alert alert-warning text-sm" data-mail-compose-conflict hidden>
        <x-icon name="sync_problem" />
        <span class="grow">{{ __('mailclient_compose.conflict.message') }}</span>
        <x-icon-btn icon="refresh" size="sm" tone="plain" data-entry-modal-trigger data-mail-compose-reload
                    :href="$isEdit ? route('mailclient.drafts.edit', $draft) : '#'" show-label>{{ __('mailclient_compose.conflict.reload') }}</x-icon-btn>
    </div>

    <x-form-group :legend="__('mailclient_compose.dialog.group_recipients')" icon="alternate_email" tone="primary" cols="2"
                  :description="__('mailclient_compose.dialog.private_hint')">
        @if ($accounts !== null && ($selectable || $mode === \App\Enums\MailClient\MailDraftMode::New))
            @if ($selectable)
                <x-select-field name="account" id="mail-compose-account" :label="__('mailclient_compose.dialog.account')" required span="2">
                    @foreach ($accounts as $option)
                        <option value="{{ $option->sqid }}" @selected($option->is($account))>{{ $option->name }} · {{ $option->email_address }}</option>
                    @endforeach
                </x-select-field>
            @else
                <input type="hidden" name="account" value="{{ $account->sqid }}">
            @endif
        @endif
        @unless ($selectable)
            <div class="fieldset md:col-span-2">
                <span class="fieldset-label">{{ __('mailclient_compose.dialog.from') }}</span>
                <p class="truncate text-sm" data-mail-compose-from>{{ $sender }}</p>
            </div>
        @endunless
        <x-input-field name="to_addresses" id="mail-compose-to" :label="__('mailclient_compose.dialog.to')" :value="$fields['to_addresses']"
                       maxlength="20000" inputmode="email" autocomplete="off" placeholder="name@example.test" span="2"
                       :hint="__('mailclient_compose.dialog.addresses_hint')"
                       :data-mail-recipients="route('mailclient.recipients.search')" :data-mail-recipients-label="__('address_book.recipients.label')" />
        <x-input-field name="cc_addresses" id="mail-compose-cc" :label="__('mailclient_compose.dialog.cc')" :value="$fields['cc_addresses']"
                       maxlength="20000" inputmode="email" autocomplete="off"
                       :data-mail-recipients="route('mailclient.recipients.search')" :data-mail-recipients-label="__('address_book.recipients.label')" />
        <x-input-field name="bcc_addresses" id="mail-compose-bcc" :label="__('mailclient_compose.dialog.bcc')" :value="$fields['bcc_addresses']"
                       maxlength="20000" inputmode="email" autocomplete="off" :hint="__('mailclient_compose.dialog.bcc_hint')"
                       :data-mail-recipients="route('mailclient.recipients.search')" :data-mail-recipients-label="__('address_book.recipients.label')" />
    </x-form-group>

    <x-form-group :legend="__('mailclient_compose.dialog.group_message')" icon="subject" tone="primary">
        <x-input-field name="subject" id="mail-compose-subject" :label="__('mailclient_compose.dialog.subject')" :value="$draft->subject"
                       maxlength="{{ \App\Services\MailClient\Compose\MailDraftService::MAX_SUBJECT_LENGTH }}" />
        @if ($templates->isNotEmpty())
            <div class="flex flex-wrap items-end gap-2">
                <div class="fieldset grow">
                    <label for="mail-compose-template" class="fieldset-label">{{ __('mailclient_compose.dialog.template') }}</label>
                    <select id="mail-compose-template" class="select select-sm w-full" data-mail-compose-template>
                        <option value="">{{ __('mailclient_compose.dialog.template_none') }}</option>
                        @foreach ($templates as $template)
                            <option value="{{ $template->sqid }}">{{ $template->name }}</option>
                        @endforeach
                    </select>
                </div>
                <x-button size="sm" tone="outline" icon="note_add" data-mail-compose-template-apply>{{ __('mailclient_compose.dialog.template_apply') }}</x-button>
                <x-icon-btn icon="settings" size="sm" :href="route('mailclient.templates.index')" :label="__('mailclient_compose.dialog.template_manage')" />
            </div>
        @endif
        <x-rich-text-editor name="body_html" id="mail-compose-body" :label="__('mailclient_compose.dialog.body')" :value="$bodyHtml" />
        @if ($draft->source_message_id !== null && in_array($mode, [\App\Enums\MailClient\MailDraftMode::Reply, \App\Enums\MailClient\MailDraftMode::ReplyAll], true))
            {{-- Phase 206: Antwortentwurf mit Vorgangsstand (Feature 216, MVP-2064) --}}
            <x-ai-reply-draft :url="route('ai.assist.reply-draft.mail', ['message' => \App\Support\Sqid::encode(\App\Models\MailClient\MailMessage::class, $draft->source_message_id)])" target="#mail-compose-body" />
        @endif
        @if ($appendix !== '')
            <details class="rounded-box border border-base-300 bg-base-200/40 px-3 py-2 text-sm">
                <summary class="cursor-pointer font-medium">{{ __('mailclient_compose.dialog.appendix') }}</summary>
                <p class="mt-1 text-xs text-muted">{{ __('mailclient_compose.dialog.appendix_hint') }}</p>
                <pre class="mt-2 max-h-64 overflow-auto whitespace-pre-wrap break-words font-sans text-sm text-muted">{{ $appendix }}</pre>
            </details>
        @endif
    </x-form-group>

    <x-form-group :legend="__('mailclient_compose.dialog.group_options')" icon="tune" tone="primary" cols="2">
        <x-select-field name="priority" id="mail-compose-priority" :label="__('mailclient_compose.dialog.priority')">
            @foreach (\App\Enums\MailClient\MailPriority::cases() as $priority)
                <option value="{{ $priority->value }}" @selected($draft->priority === $priority)>{{ $priority->label() }}</option>
            @endforeach
        </x-select-field>
        @if ($canSend)
            <x-input-field name="scheduled_at" id="mail-compose-scheduled" type="datetime-local" :label="__('mailclient_compose.dialog.scheduled_at')"
                           :hint="__('mailclient_compose.dialog.scheduled_hint')" />
        @endif
        <x-checkbox-field name="is_read_receipt_requested" id="mail-compose-receipt" :checked="$draft->is_read_receipt_requested" :toggle="false"
                          :label="__('mailclient_compose.dialog.read_receipt')" :hint="__('mailclient_compose.dialog.read_receipt_hint')" span="2" />
    </x-form-group>

    <x-form-group :legend="__('mailclient_compose.dialog.group_attachments')" icon="attach_file" tone="primary"
                  :description="__('mailclient_compose.dialog.attachments_hint', ['max' => $maxAttachment, 'total' => $maxTotal])">
        @if ($sourceAttachments->isNotEmpty())
            <fieldset class="space-y-1" data-mail-compose-source>
                <legend class="fieldset-label">{{ __('mailclient_compose.dialog.source_attachments') }}</legend>
                @foreach ($sourceAttachments as $sourceAttachment)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" class="checkbox checkbox-sm" name="source_attachments[]" value="{{ $sourceAttachment->sqid }}" checked>
                        <span class="min-w-0 truncate">{{ $sourceAttachment->filename }}</span>
                        @if ($sourceAttachment->size_bytes !== null)
                            <span class="whitespace-nowrap text-xs text-muted">{{ \CommonToolkit\Helper\Data\NumberHelper::formatBytes((int) $sourceAttachment->size_bytes, 1) }}</span>
                        @endif
                    </label>
                @endforeach
            </fieldset>
        @endif
        <ul class="space-y-1" data-mail-compose-attachments>
            @foreach ($attachments as $item)
                @include('mailclient.compose._attachment', ['item' => $item])
            @endforeach
        </ul>
        <template data-mail-compose-attachment-template>
            @include('mailclient.compose._attachment', ['item' => null])
        </template>
        <x-input-field name="attachments[]" id="mail-compose-files" type="file" :label="__('mailclient_compose.dialog.attachments_add')" error="attachments"
                       multiple class="file-input-sm" data-mail-compose-files />
    </x-form-group>

    {{-- Hinweis auf Team-Konflikte vor dem Senden; die Bestätigung geht mit dem nächsten Senden mit. --}}
    <div data-mail-compose-send-notice></div>

    <p role="status" aria-live="polite" class="text-xs text-muted" data-mail-compose-status>
        {{ $isEdit && $draft->saved_at !== null ? __('mailclient_compose.status.saved', ['time' => $draft->saved_at->orgTz()->ftime()]) : __('mailclient_compose.status.idle') }}
    </p>

    <x-slot:actions>
        <x-button tone="ghost" size="md" icon="close" data-entry-modal-close>{{ __('Abbrechen') }}</x-button>
        <x-button :tone="$canSend ? 'outline' : 'primary'" size="md" type="submit" icon="save" :form="$composeFormId" :disabled="$waiting !== null">{{ __('mailclient_compose.dialog.save') }}</x-button>
        @if ($canSend)
            <x-button size="md" icon="send" :form="$composeFormId" data-mail-compose-send :disabled="$waiting !== null">{{ __('mailclient_send.dialog.send') }}</x-button>
        @endif
    </x-slot:actions>

    <x-slot:footerExtra>
        <x-action-form :action="$isEdit ? route('mailclient.drafts.destroy', $draft) : ''" method="DELETE" data-mail-compose-delete
                       :hidden="! $isEdit"
                       :confirm="__('mailclient_compose.confirm.delete')" confirm-icon="delete" confirm-tone="error"
                       :confirm-label="__('mailclient_compose.dialog.delete')">
            <x-icon-btn icon="delete" tone="error" size="sm" type="submit" show-label>{{ __('mailclient_compose.dialog.delete') }}</x-icon-btn>
        </x-action-form>
    </x-slot:footerExtra>
</x-modal>
