{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Mailvorlage anlegen oder ändern (MVP-2090). Variablen: $template (null = neu), $html (bereinigter Text), $attachments,
     $placeholders ({{name}} → Bezeichnung), $canShare, $maxAttachment, $maxAttachments.
     Der Text wird beim Speichern bereinigt; Platzhalter setzt das Einfügen in den Entwurf ein. --}}
@php
    /** @var \App\Models\Invoicing\TextBlock|null $template */
    $shared = (bool) old('is_shared', $template !== null && ! $template->isPersonal());
@endphp
<x-modal
    :title="__('mailclient_templates.dialog.' . ($template === null ? 'create_title' : 'edit_title'))"
    icon="article"
    tone="primary"
    size="wide"
    :action="$template === null ? route('mailclient.templates.store') : route('mailclient.templates.update', ['template' => $template->sqid])"
    :method="$template === null ? 'POST' : 'PUT'"
    enctype="multipart/form-data"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('mailclient_templates.dialog.submit')"
>
    <x-form-group :legend="__('mailclient_templates.dialog.group')" icon="article" tone="primary">
        <x-input-field name="name" id="mail-template-name" :label="__('mailclient_templates.field.name')" :value="old('name', $template?->name)"
                       required maxlength="{{ \App\Services\MailClient\Compose\Templates\MailTemplates::MAX_NAME_LENGTH }}" />
        <x-rich-text-editor name="body_html" id="mail-template-body" :label="__('mailclient_templates.field.body')" :value="old('body_html', $html)"
                            :insertions="$placeholders" :hint="__('mailclient_templates.dialog.placeholder_hint')" />
        @if ($template === null || $template->isPersonal())
            @if ($canShare)
                <x-checkbox-field name="is_shared" value="1" :checked="$shared" :label="__('mailclient_templates.field.is_shared')"
                                  :hint="__('mailclient_templates.dialog.shared_hint')" />
            @endif
        @else
            <p class="text-xs text-muted">{{ __('mailclient_templates.dialog.shared_fixed') }}</p>
        @endif
    </x-form-group>

    <x-form-group :legend="__('mailclient_templates.dialog.group_attachments')" icon="attach_file" tone="primary"
                  :description="__('mailclient_templates.dialog.attachments_hint', ['max' => $maxAttachment, 'count' => $maxAttachments])">
        @if ($attachments->isNotEmpty())
            <ul class="space-y-1">
                @foreach ($attachments as $attachment)
                    <li class="flex items-center gap-2 text-sm" data-mail-template-attachment>
                        <x-icon name="attach_file" class="text-muted" />
                        <a class="link link-hover min-w-0 truncate" href="{{ route('mailclient.templates.attachments.download', ['template' => $template->sqid, 'attachment' => $attachment]) }}">{{ $attachment->filename }}</a>
                        <span class="whitespace-nowrap text-xs text-muted">{{ \CommonToolkit\Helper\Data\NumberHelper::formatBytes((int) $attachment->size_bytes, 1) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-input-field name="attachments[]" id="mail-template-files" type="file" :label="__('mailclient_templates.dialog.attachments_add')" error="attachments"
                       multiple class="file-input-sm" />
    </x-form-group>

    @if ($attachments->isNotEmpty())
        <x-slot:footerExtra>
            <details class="text-sm">
                <summary class="cursor-pointer">{{ __('mailclient_templates.dialog.remove_attachments') }}</summary>
                <ul class="mt-1 space-y-1">
                    @foreach ($attachments as $attachment)
                        <li>
                            <x-action-form :action="route('mailclient.templates.attachments.destroy', ['template' => $template->sqid, 'attachment' => $attachment])" method="DELETE"
                                           :confirm="__('mailclient_templates.confirm.remove_attachment', ['name' => $attachment->filename])" confirm-icon="delete" confirm-tone="error"
                                           :confirm-label="__('mailclient_templates.action.remove_attachment_short')">
                                <x-icon-btn icon="delete" tone="error" size="xs" type="submit" show-label>{{ $attachment->filename }}</x-icon-btn>
                            </x-action-form>
                        </li>
                    @endforeach
                </ul>
            </details>
        </x-slot:footerExtra>
    @endif
</x-modal>
