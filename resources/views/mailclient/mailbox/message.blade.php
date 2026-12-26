{{--
  Created on   : Thu Dec 17 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : message.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Eine Nachricht: Kopf aus dem Zwischenspeicher (MVP-2038), Text, Anhänge, Vorschau und
     zusammengehörige Nachrichten (MVP-2039). Variablen: $message, $reading (MailReading),
     $textOnly, $previewAttachment (MailAttachment|null), $trust (Urteil des Mail-Eingangs oder null, MVP-2102). --}}

@extends('layouts.app')

@php
    $subject = $message->subject ?? __('mailclient.mailbox.no_subject');
    $folderLabel = $message->folder->role === \App\Enums\MailClient\MailFolderRole::Custom ? $message->folder->name : $message->folder->role->label();
    $format = static fn (?array $addresses): string => implode(', ', array_map(
        static fn (array $a): string => filled($a['name'] ?? null) ? $a['name'] . ' <' . $a['address'] . '>' : (string) ($a['address'] ?? ''),
        $addresses ?? [],
    ));
    $rows = array_filter([
        'from' => $message->from_address !== null ? trim(($message->from_name !== null ? $message->from_name . ' ' : '') . '<' . $message->from_address . '>') : null,
        'to' => $format($message->to_addresses),
        'cc' => $format($message->cc_addresses),
        'bcc' => $format($message->bcc_addresses),
        'reply_to' => $format($message->reply_to_addresses),
        'date' => $message->received_at?->orgTz()->fdatetime(),
        'sent' => $message->sent_at !== null && ($message->received_at === null || ! $message->sent_at->equalTo($message->received_at)) ? $message->sent_at->orgTz()->fdatetime() : null,
    ], static fn (?string $value): bool => $value !== null && $value !== '');
@endphp

@section('title', $subject)
@section('nav-title', __('mailclient.title'))

@section('content')
<x-page-shell>
    <x-slot:toolbar>
        <x-page-toolbar back-route="mailclient.index" :back-label="__('mailclient.message.back')" :subtitle="$message->account->name . ' · ' . $folderLabel">
            <x-slot:title>{{ $subject }}</x-slot:title>
            <x-slot:badges>
                @unless ($message->is_read)
                    <x-status-badge tone="info" size="sm">{{ __('mailclient.mailbox.state.unread') }}</x-status-badge>
                @endunless
                @if ($message->is_flagged)
                    <x-status-badge tone="error" size="sm" outline>{{ __('mailclient.mailbox.state.flagged') }}</x-status-badge>
                @endif
                @if ($message->has_attachments)
                    <x-status-badge tone="ghost" size="sm" outline>{{ __('mailclient.mailbox.state.attachment') }}</x-status-badge>
                @endif
            </x-slot:badges>
            @php($messageActions = array_filter(['mailclient.compose._message', 'mailclient.actions._message', 'mailclient.filing._message', 'mailclient.workspace._message', 'mailclient.organize._message', 'mailclient.rules._message'], static fn (string $partial): bool => view()->exists($partial)))
            @if ($messageActions !== [])
                <x-slot:actions>
                    @foreach ($messageActions as $partial)
                        @include($partial, ['message' => $message])
                    @endforeach
                </x-slot:actions>
            @endif
        </x-page-toolbar>
    </x-slot:toolbar>

    <x-card as="section" :title="__('mailclient.message.header')" icon="mail" data-mail-header>
        <x-detail-grid>
            @foreach ($rows as $key => $value)
                <x-detail-grid.row :label="__('mailclient.message.' . $key)" :value="$value" class="min-w-0 break-words" />
            @endforeach
        </x-detail-grid>
    </x-card>

    {{-- Phase 209: A — Echtheitsurteil des Mail-Eingangs zur selben Mail (Feature 214, MVP-2102), ohne Aktionen. --}}
    @if (($trust ?? null) !== null)
        <x-card as="section" :title="__('mail_trust.mailclient.title')" :icon="$trust['verdict']->level->icon()" data-mail-client-trust="{{ $trust['verdict']->level->value }}">
            <x-mail-trust :verdict="$trust['verdict']" />
            <p class="mt-2 text-xs text-muted">{{ __('mail_trust.mailclient.hint') }}</p>
            @if ($trust['url'] !== null)
                <div class="mt-2 flex justify-end">
                    <x-button :href="$trust['url']" tone="ghost" size="sm" icon="open_in_new">{{ __('mail_trust.mailclient.open') }}</x-button>
                </div>
            @endif
        </x-card>
    @endif

    @includeIf('mailclient.team._message', ['message' => $message])
    @includeIf('mailclient.invitations._panel', ['message' => $message])
    @includeIf('mailclient.filing._panel', ['message' => $message])
    @includeIf('mailclient.followup._panel', ['message' => $message])
    @includeIf('mailclient.organize._panel', ['message' => $message])

    @if ($previewAttachment !== null)
        @include('mailclient.message._preview', ['message' => $message, 'attachment' => $previewAttachment])
    @endif

    @include('mailclient.message._body', ['message' => $message, 'reading' => $reading, 'textOnly' => $textOnly])
    @include('mailclient.message._attachments', ['message' => $message, 'reading' => $reading])
    @include('mailclient.message._thread', ['reading' => $reading])
</x-page-shell>
@endsection
