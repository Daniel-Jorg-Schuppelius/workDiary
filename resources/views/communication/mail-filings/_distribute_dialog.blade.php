{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _distribute_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Anhänge verteilen (Feature 215, MVP-2063). Erwartet: $subject, $parts (list<MailPart>), $targets, $types, $action, $dialogUrl. --}}
@php($groups = collect($targets)->groupBy('group'))
<x-modal
    :title="__('mail_filing.distribute.title')"
    :eyebrow="$subject !== '' ? $subject : __('mail.inbox.no_subject')"
    icon="call_split"
    tone="primary"
    size="wide"
    :action="$action"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('mail_filing.distribute.submit')">
    <input type="hidden" name="_dialog_url" value="{{ $dialogUrl }}?dialog=1">
    <p class="text-sm text-muted">{{ __('mail_filing.distribute.intro') }}</p>
    @if ($parts === [])
        <x-empty-state icon="attach_file_off" :title="__('mail_filing.distribute.empty_title')" :message="__('mail_filing.distribute.empty_message')" />
    @else
        @if ($targets === [])
            <p class="text-sm text-warning">{{ __('mail_filing.distribute.no_targets') }}</p>
        @endif
        <x-table size="sm">
            <x-slot:head>
                <tr>
                    <th>{{ __('mail_filing.distribute.column.file') }}</th>
                    <th>{{ __('mail_filing.distribute.column.target') }}</th>
                    <th>{{ __('mail_filing.distribute.column.type') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($parts as $part)
                <tr>
                    <td class="max-w-xs">
                        <div class="truncate font-medium" title="{{ $part->name }}">{{ $part->name }}</div>
                        @if ($part->archiveName !== null)
                            <div class="truncate text-xs text-muted">{{ __('mail_filing.distribute.in_archive', ['archive' => $part->archiveName]) }}</div>
                        @endif
                        @if ($part->blocked)
                            <x-status-badge tone="error" class="whitespace-nowrap">{{ __('mail_filing.distribute.blocked') }}</x-status-badge>
                        @elseif ($part->refusal !== null)
                            <x-status-badge tone="warning" class="whitespace-nowrap">{{ __('mail_filing.distribute.refusal.' . $part->refusal) }}</x-status-badge>
                        @endif
                    </td>
                    @if ($part->distributable() && $targets !== [])
                        <td>
                            <select name="assignments[{{ $part->key }}][target]" class="select select-sm select-bordered w-full"
                                    aria-label="{{ __('mail_filing.distribute.column.target') }}: {{ $part->name }}">
                                <option value="">{{ __('mail_filing.distribute.skip') }}</option>
                                @foreach ($groups as $group => $options)
                                    <optgroup label="{{ $group }}">
                                        @foreach ($options as $option)
                                            <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <select name="assignments[{{ $part->key }}][type]" class="select select-sm select-bordered w-full"
                                    aria-label="{{ __('mail_filing.distribute.column.type') }}: {{ $part->name }}">
                                {{-- Leer: Art wie beim Mail-Eingang erkennen (E-Rechnung → Rechnung, sonst Sonstiges). --}}
                                <option value="" selected>{{ __('mail_filing.distribute.type_auto') }}</option>
                                @foreach ($types as $type)
                                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                                @endforeach
                            </select>
                        </td>
                    @else
                        <td colspan="2" class="text-sm text-muted">{{ __('mail_filing.distribute.not_distributable') }}</td>
                    @endif
                </tr>
            @endforeach
        </x-table>
    @endif
</x-modal>
