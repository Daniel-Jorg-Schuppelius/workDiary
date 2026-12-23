{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _preview.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Vorschau eines Anhangs wie bei abgelegten Mail-Dateien: Bilder direkt, PDF im iframe (die
     Seiten-CSP sperrt object/embed). Der Link liefert nur aus, wenn der Inhalt PDF oder Bild ist.
     Erwartet: $message, $attachment. --}}
@php
    $previewUrl = \App\Http\Controllers\MailClient\MailAttachmentDownloadController::url($attachment, true);
@endphp

<x-card as="section" id="vorschau" :title="__('mailclient_reading.attachments.preview_heading', ['name' => $attachment->filename])" icon="preview" padding="p-0" data-mail-preview-frame>
    <x-slot:actions>
        <x-icon-btn icon="close" size="sm" :href="route('mailclient.messages.show', $message)" :label="__('mailclient_reading.attachments.preview_close')" />
    </x-slot:actions>
    @if (str_starts_with((string) $attachment->mime, 'image/'))
        <div class="max-h-[75vh] overflow-auto bg-base-200">
            <img src="{{ $previewUrl }}" alt="{{ $attachment->filename }}" class="mx-auto max-w-full">
        </div>
    @else
        <iframe src="{{ $previewUrl }}#view=FitH&navpanes=0" class="block h-[75vh] w-full rounded-b-box bg-white"
                title="{{ $attachment->filename }}" referrerpolicy="no-referrer"></iframe>
    @endif
</x-card>
