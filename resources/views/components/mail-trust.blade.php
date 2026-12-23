{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : mail-trust.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Echtheits-Urteil einer eingegangenen Mail (Feature 214): Stufe und Gründe.
  Mit :item (Inbox-Fall) zusätzlich gesperrte Anhänge mit Freigabe und
  genannte Bankverbindungen mit Prüfvermerk — je nach Recht.
--}}
@props([
    'verdict' => null,
    'item' => null,
])

@php
    $snapshot = $item !== null ? (array) ($item->remote_snapshot ?? []) : [];
    $verdict ??= \App\Services\Mail\Dto\MailTrustVerdict::fromSnapshot($snapshot);
    $attachmentNames = [];
    foreach ((array) ($snapshot['attachments'] ?? []) as $meta) {
        if (is_array($meta)) {
            $attachmentNames[(string) ($meta['index'] ?? '')] = \App\Services\Mail\Trust\MailAttachmentCheck::visibleName((string) ($meta['original_name'] ?? ''));
        }
    }
    $stillBlocked = $item !== null ? \App\Services\Mail\MailAttachmentStore::blockedKeys($snapshot) : [];
    $canRelease = $item !== null && $item->isOpen() && \Illuminate\Support\Facades\Gate::allows(\App\Enums\User\Permission::MailAttachmentsRelease->value);
    $canVerify = $item !== null && \Illuminate\Support\Facades\Gate::allows(\App\Enums\User\Permission::MailBankDetailsVerify->value);
    $ibans = array_values(array_filter((array) ($snapshot[\App\Services\Mail\Trust\MailTrustInspector::IBANS_KEY] ?? []), 'is_array'));
@endphp

@if ($verdict !== null)
    <div {{ $attributes->merge(['class' => 'space-y-1 text-sm']) }} data-mail-trust="{{ $verdict->level->value }}">
        <div class="flex flex-wrap items-center gap-1">
            <x-status-badge :tone="$verdict->level->tone()" :icon="$verdict->level->icon()">{{ __('mail_trust.level', ['level' => $verdict->level->label()]) }}</x-status-badge>
            @foreach ($verdict->reasons as $reasonKey)
                @php $reason = \App\Enums\Mail\MailTrustReason::tryFrom($reasonKey); @endphp
                <x-status-badge :tone="($reason?->level() ?? \App\Enums\Mail\MailTrustLevel::Red)->tone()" size="xs" outline>{{ $reason?->label() ?? __('mail_trust.unknown_reason') }}</x-status-badge>
            @endforeach
        </div>

        @foreach ($verdict->blockedAttachments as $key)
            <div class="flex flex-wrap items-center gap-2">
                <x-icon :name="in_array($key, $stillBlocked, true) ? 'block' : 'lock_open'" class="text-muted" />
                <span class="break-all">{{ $attachmentNames[$key] ?? __('mail_trust.attachment_unknown') }}</span>
                @if (in_array($key, $stillBlocked, true))
                    <x-status-badge tone="error" size="xs">{{ __('mail_trust.attachment_blocked') }}</x-status-badge>
                    @if ($canRelease)
                        <form method="POST" action="{{ route('admin.mail.inbox.release-attachment') }}">
                            @csrf
                            <input type="hidden" name="item" value="{{ $item->sqid }}">
                            <input type="hidden" name="attachment" value="{{ $key }}">
                            <x-button type="submit" tone="outline" size="xs" data-confirm-dialog
                                      data-confirm-message="{{ __('mail_trust.release_confirm') }}">{{ __('mail_trust.release_action') }}</x-button>
                        </form>
                    @endif
                @else
                    <x-status-badge tone="warning" size="xs">{{ __('mail_trust.attachment_released') }}</x-status-badge>
                @endif
            </div>
        @endforeach

        @foreach ($ibans as $iban)
            @php
                $state = (string) ($iban['state'] ?? '');
                $stateTone = match ($state) {
                    'changed', 'own_domain' => 'error',
                    'first' => 'warning',
                    default => 'success',
                };
            @endphp
            @continue(! in_array($state, ['first', 'changed', 'own_domain', 'known'], true))
            <div class="flex flex-wrap items-center gap-2">
                <x-icon name="account_balance" class="text-muted" />
                <span class="tabular-nums">{{ __('mail_trust.iban_tail', ['last4' => (string) ($iban['last4'] ?? '')]) }}</span>
                <x-status-badge :tone="$stateTone" size="xs">{{ __('mail_trust.iban_state.' . $state) }}</x-status-badge>
                @if ($canVerify && in_array($state, ['first', 'changed'], true))
                    <form method="POST" action="{{ route('admin.mail.inbox.verify-bank-details') }}">
                        @csrf
                        <input type="hidden" name="item" value="{{ $item->sqid }}">
                        <input type="hidden" name="fingerprint" value="{{ (string) ($iban['fingerprint'] ?? '') }}">
                        <x-button type="submit" tone="outline" size="xs" data-confirm-dialog
                                  data-confirm-message="{{ __('mail_trust.verify_confirm') }}">{{ __('mail_trust.verify_action') }}</x-button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
@endif
