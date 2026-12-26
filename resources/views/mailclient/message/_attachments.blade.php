{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _attachments.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Anhangsliste (MVP-2039). Erwartet: $message, $reading. Inhalte kommen erst beim Klick über
     signierte, kurzlebige Links; der Typ ist die letzte Endung, nie die Angabe im Namen davor. --}}
@php
    $downloadCtl = \App\Http\Controllers\MailClient\MailAttachmentDownloadController::class;
@endphp

@if ($reading->attachments->isNotEmpty())
    <x-card as="section" :title="__('mailclient_reading.attachments.heading')" icon="attach_file" :count="$reading->attachments->count()" data-mail-attachments>
        <ul class="divide-y divide-base-300 text-sm">
            @foreach ($reading->attachments as $attachment)
                @php($facts = \App\Services\MailClient\Reading\MailReader::describe($attachment))
                <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-mail-attachment="{{ $attachment->sqid }}">
                    <div class="flex min-w-0 items-center gap-3">
                        <x-icon :name="str_starts_with((string) $attachment->mime, 'image/') ? 'image' : 'attach_file'" class="text-xl text-muted" />
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="break-all">{{ $attachment->filename }}</span>
                                <x-status-badge :tone="$facts['misleading'] ? 'warning' : 'ghost'" size="sm" outline>{{ $facts['type'] !== '' ? __('mailclient_reading.attachments.type', ['type' => $facts['type']]) : __('mailclient_reading.attachments.no_type') }}</x-status-badge>
                            </p>
                            <p class="text-xs text-muted">
                                {{ $attachment->size_bytes !== null ? \CommonToolkit\Helper\Data\NumberHelper::formatBytes((int) $attachment->size_bytes, 1) : __('mailclient_reading.attachments.size_unknown') }}@if ($attachment->is_inline) · {{ __('mailclient_reading.attachments.inline') }}@endif
                            </p>
                            @if ($facts['misleading'])
                                <p class="flex items-center gap-1 text-xs text-warning" data-mail-attachment-misleading><x-icon name="warning" class="text-sm" />{{ __('mailclient_reading.attachments.misleading', ['type' => $facts['type']]) }}</p>
                            @endif
                            @if ($facts['unchecked'])
                                <p class="flex items-center gap-1 text-xs text-warning"><x-icon name="gpp_maybe" class="text-sm" />{{ __('mailclient_reading.attachments.unchecked') }}</p>
                            @endif
                            @if ($facts['too_large'])
                                <p class="flex items-center gap-1 text-xs text-muted" data-mail-attachment-too-large><x-icon name="block" class="text-sm" />{{ __('mailclient_reading.attachments.too_large', ['max' => \CommonToolkit\Helper\Data\NumberHelper::formatBytes(\App\Services\MailClient\Reading\MailReader::MAX_ATTACHMENT_BYTES, 0)]) }}</p>
                            @endif
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-1">
                        @if ($facts['previewable'])
                            <x-icon-btn icon="preview" size="sm" show-label
                                        :href="route('mailclient.messages.show', [$message, 'vorschau' => $attachment->sqid]) . '#vorschau'">{{ __('mailclient_reading.attachments.open') }}</x-icon-btn>
                        @endif
                        @unless ($facts['too_large'])
                            <x-icon-btn icon="download" size="sm" show-label :href="$downloadCtl::url($attachment)">{{ __('mailclient_reading.attachments.download') }}</x-icon-btn>
                        @endunless
                    </div>
                </li>
            @endforeach
        </ul>
    </x-card>
@endif
