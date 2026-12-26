{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _attachment.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Ein Anhang im Verfassen-Dialog (MVP-2040). Variable: $item (MailDraftController::attachmentPayload()); null = Vorlage für mail-compose.js.
     Anhänge der Ausgangsnachricht haben keinen Download, sie liegen beim Anbieter. --}}
@php
    $item ??= null;
    $download = $item['download_url'] ?? null;
    $name = $item['name'] ?? '';
@endphp
<x-card as="li" padding="px-3 py-1.5" class="flex items-center gap-2 text-sm" data-mail-compose-attachment>
    <x-icon name="attach_file" class="shrink-0 text-muted" />
    <a class="link link-hover min-w-0 flex-1 truncate" href="{{ $download ?? '#' }}" data-attachment-link @if ($download === null) hidden @endif>{{ $name }}</a>
    <span class="min-w-0 flex-1 truncate" data-attachment-name @if ($download !== null) hidden @endif>{{ $name }}</span>
    <x-status-badge size="sm" class="whitespace-nowrap" data-attachment-source :hidden="! ($item['from_source'] ?? false)">{{ __('mailclient_compose.dialog.from_source') }}</x-status-badge>
    <span class="whitespace-nowrap text-xs text-muted" data-attachment-size>{{ $item['size'] ?? '' }}</span>
    <x-icon-btn icon="close" size="xs" data-mail-compose-remove :data-url="$item['delete_url'] ?? ''"
                :data-label="__('mailclient_compose.dialog.remove_attachment', ['name' => ':name'])"
                :label="__('mailclient_compose.dialog.remove_attachment', ['name' => $name])" />
</x-card>
