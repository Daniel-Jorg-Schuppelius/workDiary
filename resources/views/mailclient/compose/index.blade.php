{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Eigene Entwürfe über alle bearbeitbaren Postfächer (Feature 209, MVP-2040). Variablen: $drafts (Seite), $canCompose.
     Offene Arbeit: die Liste zeigt alle Entwürfe unabhängig vom Zeitraum. --}}

@extends('layouts.app')

@section('title', __('mailclient_compose.title'))
@section('nav-title', __('mailclient_compose.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('mailclient_compose.subtitle')" back-route="mailclient.index" :back-label="__('mailclient_compose.back')">
    <x-slot:actions>
        @if ($canCompose)
            <x-icon-btn icon="edit_square" tone="primary" size="sm" placement="bar" data-entry-modal-trigger
                        :href="route('mailclient.drafts.create')" show-label>{{ __('mailclient_compose.action.compose') }}</x-icon-btn>
        @endif
        <x-icon-btn icon="article" size="sm" placement="menu" :href="route('mailclient.templates.index')" show-label>{{ __('mailclient_templates.title') }}</x-icon-btn>
    </x-slot:actions>

    <x-table scroll="flex" :pinRows="true" :caption="__('mailclient_compose.title')">
        <x-slot:head>
            <tr>
                <th>{{ __('mailclient_compose.column.subject') }}</th>
                <th class="max-md:hidden">{{ __('mailclient_compose.column.recipients') }}</th>
                <th class="max-md:hidden">{{ __('mailclient_compose.column.account') }}</th>
                <th>{{ __('mailclient_compose.column.mode') }}</th>
                <th class="text-right">{{ __('mailclient_compose.column.saved') }}</th>
                <th class="w-px text-right"><span class="sr-only">{{ __('mailclient_compose.column.attachments') }}</span></th>
                <th class="w-px"></th>
            </tr>
        </x-slot:head>
        @forelse ($drafts as $draft)
            @php
                /** @var \App\Models\MailClient\MailDraft $draft */
                $subject = $draft->subject ?? __('mailclient_compose.no_subject');
                $recipients = \App\Services\MailClient\Compose\MailAddressList::format($draft->to_addresses);
            @endphp
            <tr class="hover" data-mail-draft="{{ $draft->sqid }}">
                <td class="min-w-0">
                    <a data-entry-modal-trigger href="{{ route('mailclient.drafts.edit', $draft) }}"
                       class="link link-hover block max-w-xl truncate rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">{{ $subject }}</a>
                </td>
                <td class="max-md:hidden">
                    <span class="block max-w-64 truncate @if ($recipients === '') text-muted @endif">{{ $recipients !== '' ? $recipients : __('mailclient_compose.no_recipients') }}</span>
                </td>
                <td class="max-md:hidden">{{ $draft->account?->name }}</td>
                <td class="whitespace-nowrap">{{ $draft->mode->label() }}</td>
                <td class="whitespace-nowrap text-right">{{ $draft->saved_at?->orgTz()->fdatetime() ?? '—' }}</td>
                <td class="text-right">
                    @if ($draft->attachments_count > 0)
                        <span title="{{ __('mailclient_compose.column.attachments') }}" class="whitespace-nowrap text-muted"><x-icon name="attach_file" />{{ $draft->attachments_count }}</span>
                    @endif
                </td>
                <td class="text-right whitespace-nowrap">
                    <div class="flex items-center justify-end gap-1">
                        <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('mailclient.drafts.edit', $draft)" :label="__('mailclient_compose.action.edit')" />
                        <x-action-form :action="route('mailclient.drafts.destroy', $draft)" method="DELETE"
                                       :confirm="__('mailclient_compose.confirm.delete')" confirm-icon="delete" confirm-tone="error"
                                       :confirm-label="__('mailclient_compose.action.delete')">
                            <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :label="__('mailclient_compose.action.delete')" />
                        </x-action-form>
                    </div>
                </td>
            </tr>
        @empty
            <x-table.empty icon="drafts" :colspan="7" :title="__('mailclient_compose.empty.title')" :message="__('mailclient_compose.empty.message')" compact />
        @endforelse
    </x-table>

    <x-pagination :paginator="$drafts" standing />
</x-index-page>
@endsection
