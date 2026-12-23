{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Mailvorlagen (Feature 209, MVP-2090). Variablen: $templates (Seite der gemeinsamen und eigenen), $attachmentCounts (id → Anzahl),
     $editable (id → true, darf bearbeiten), $canShare (darf gemeinsame Vorlagen pflegen). Stammdaten ohne Zeitraum. --}}

@extends('layouts.app')

@section('title', __('mailclient_templates.title'))
@section('nav-title', __('mailclient_templates.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('mailclient_templates.subtitle')" back-route="mailclient.drafts.index" :back-label="__('mailclient_templates.back')">
    <x-slot:actions>
        <x-icon-btn icon="note_add" tone="primary" size="sm" placement="bar" show-label data-entry-modal-trigger
                    :href="route('mailclient.templates.create')">{{ __('mailclient_templates.action.create') }}</x-icon-btn>
    </x-slot:actions>

    <x-table scroll="flex" :pinRows="true" :caption="__('mailclient_templates.title')">
        <x-slot:head>
            <tr>
                <x-table.th>{{ __('mailclient_templates.column.name') }}</x-table.th>
                <x-table.th>{{ __('mailclient_templates.column.kind') }}</x-table.th>
                <x-table.th align="right">{{ __('mailclient_templates.column.attachments') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('mailclient_templates.column.actions') }}</span></x-table.th>
            </tr>
        </x-slot:head>
        @forelse ($templates as $template)
            @php
                /** @var \App\Models\Invoicing\TextBlock $template */
                $canEdit = isset($editable[$template->id]);
            @endphp
            <tr class="hover" data-mail-template="{{ $template->sqid }}">
                <td class="min-w-0">
                    @if ($canEdit)
                        <a data-entry-modal-trigger href="{{ route('mailclient.templates.edit', ['template' => $template->sqid]) }}"
                           class="link link-hover block max-w-xl truncate">{{ $template->name }}</a>
                    @else
                        <span class="block max-w-xl truncate">{{ $template->name }}</span>
                    @endif
                    @unless ($template->is_active)
                        <span class="block text-xs text-muted">{{ __('mailclient_templates.inactive') }}</span>
                    @endunless
                </td>
                <td class="whitespace-nowrap">
                    <span class="inline-flex items-center gap-1">
                        <x-icon :name="$template->isPersonal() ? 'person' : 'groups'" class="text-muted" />
                        {{ __('mailclient_templates.kind.' . ($template->isPersonal() ? 'personal' : 'shared')) }}
                    </span>
                </td>
                <td class="text-right tabular-nums">{{ $attachmentCounts[$template->id] ?? 0 }}</td>
                <td class="text-right whitespace-nowrap">
                    @if ($canEdit)
                        <div class="flex items-center justify-end gap-1">
                            <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('mailclient.templates.edit', ['template' => $template->sqid])"
                                        :label="__('mailclient_templates.action.edit', ['name' => $template->name])" />
                            <x-action-form :action="route('mailclient.templates.destroy', ['template' => $template->sqid])" method="DELETE"
                                           :confirm="__('mailclient_templates.confirm.delete', ['name' => $template->name])" confirm-icon="delete" confirm-tone="error"
                                           :confirm-label="__('mailclient_templates.action.delete_short')">
                                <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :label="__('mailclient_templates.action.delete', ['name' => $template->name])" />
                            </x-action-form>
                        </div>
                    @endif
                </td>
            </tr>
        @empty
            <x-table.empty icon="article" :colspan="4" :title="__('mailclient_templates.empty.title')"
                           :message="__($canShare ? 'mailclient_templates.empty.message_share' : 'mailclient_templates.empty.message')" />
        @endforelse
    </x-table>

    <x-pagination :paginator="$templates" standing />
</x-index-page>
@endsection
