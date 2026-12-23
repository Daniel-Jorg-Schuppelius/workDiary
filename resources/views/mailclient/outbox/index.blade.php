{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Postausgang der Person (Feature 209, MVP-2041). Variablen: $dispatches (Seite), $payloads (id → MailDispatchPayload|null).
     Offenes steht immer da, Erledigtes im Zeitraum der Kopfzeile. „Angenommen“ heißt vom Anbieter übernommen, nicht zugestellt.
     Geplante Aufträge (MVP-2090) zeigen ihren Termin und lassen sich bis zur Übergabe abbrechen. --}}

@extends('layouts.app')

@section('title', __('mailclient_send.title'))
@section('nav-title', __('mailclient_send.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('mailclient_send.subtitle')" back-route="mailclient.index" :back-label="__('mailclient_send.back')">
    <x-table scroll="flex" :pinRows="true" :caption="__('mailclient_send.title')">
        <x-slot:head>
            <tr>
                <th>{{ __('mailclient_send.column.status') }}</th>
                <th>{{ __('mailclient_send.column.subject') }}</th>
                <th class="max-md:hidden">{{ __('mailclient_send.column.recipients') }}</th>
                <th class="max-md:hidden">{{ __('mailclient_send.column.account') }}</th>
                <th class="text-right">{{ __('mailclient_send.column.time') }}</th>
                <th class="max-lg:hidden">{{ __('mailclient_send.column.sent_copy') }}</th>
                <th class="w-px"><span class="sr-only">{{ __('mailclient_send.column.actions') }}</span></th>
            </tr>
        </x-slot:head>
        @forelse ($dispatches as $dispatch)
            @php
                /** @var \App\Models\MailClient\MailDispatch $dispatch */
                $payload = $payloads[$dispatch->id] ?? null;
                $subject = $payload !== null && $payload->subject !== '' ? $payload->subject : __('mailclient_send.no_subject');
                $recipients = $payload !== null
                    ? \App\Services\MailClient\Compose\MailAddressList::format(\App\Services\MailClient\Compose\MailAddressList::toStored([...$payload->to, ...$payload->cc, ...$payload->bcc]))
                    : '';
                $status = $dispatch->status;
                $unresolved = $dispatch->resolved_at === null;
                $isUnknown = $status === \App\Enums\MailClient\MailDispatchStatus::Unknown && $unresolved;
                $isRejected = $status === \App\Enums\MailClient\MailDispatchStatus::Rejected && $unresolved;
                $copyFailed = $status === \App\Enums\MailClient\MailDispatchStatus::Accepted
                    && $dispatch->sent_copy_status === \App\Enums\MailClient\MailSentCopyStatus::Failed;
                $hint = match (true) {
                    $isUnknown => __('mailclient_send.hint.unknown'),
                    $dispatch->error_code !== null && $status !== \App\Enums\MailClient\MailDispatchStatus::Accepted => \App\Services\MailClient\MailErrorText::forSend($dispatch->error_code),
                    $copyFailed => \App\Services\MailClient\MailErrorText::forSend($dispatch->sent_copy_error),
                    default => null,
                };
                $isWaiting = $status === \App\Enums\MailClient\MailDispatchStatus::Queued;
                $isPlanned = $isWaiting && $dispatch->scheduled_at !== null && $dispatch->scheduled_at->isFuture();
                $time = $isPlanned ? $dispatch->scheduled_at : ($dispatch->accepted_at ?? $dispatch->updated_at);
            @endphp
            <tr class="hover" data-mail-dispatch="{{ $dispatch->sqid }}" data-mail-dispatch-status="{{ $status->value }}">
                <td class="whitespace-nowrap">
                    <x-status-badge :tone="$status->tone()" :label="__('mailclient_send.status.' . $status->value)" />
                    @if ($dispatch->resolution !== null)
                        <span class="block text-xs text-muted">{{ $dispatch->resolution->label() }}</span>
                    @elseif ($isPlanned)
                        <span class="block text-xs text-muted">{{ __('mailclient_send.planned') }}</span>
                    @endif
                </td>
                <td class="min-w-0">
                    <span class="block max-w-xl truncate">{{ $subject }}</span>
                    @if ($hint !== null)
                        <span class="block max-w-xl text-xs text-muted" data-mail-dispatch-hint>{{ $hint }}</span>
                    @endif
                </td>
                <td class="max-md:hidden">
                    <span class="block max-w-64 truncate">{{ $recipients !== '' ? $recipients : '—' }}</span>
                </td>
                <td class="max-md:hidden">{{ $dispatch->account?->name }}</td>
                <td class="whitespace-nowrap text-right">{{ $time?->orgTz()->fdatetime() ?? '—' }}</td>
                <td class="max-lg:hidden whitespace-nowrap">
                    @if ($status === \App\Enums\MailClient\MailDispatchStatus::Accepted && $dispatch->sent_copy_status !== \App\Enums\MailClient\MailSentCopyStatus::NotNeeded)
                        <x-status-badge size="xs" outline :tone="$dispatch->sent_copy_status->tone()" :label="$dispatch->sent_copy_status->label()" />
                    @endif
                </td>
                <td class="text-right whitespace-nowrap">
                    <div class="flex items-center justify-end gap-1">
                        @if ($isWaiting)
                            <x-action-form :action="route('mailclient.outbox.cancel', $dispatch)"
                                           :confirm="__('mailclient_send.confirm.cancel')" confirm-icon="cancel_schedule_send" confirm-tone="warning"
                                           :confirm-label="__('mailclient_send.action.cancel')">
                                <x-icon-btn icon="cancel_schedule_send" tone="warning" size="xs" type="submit" :label="__('mailclient_send.action.cancel')" />
                            </x-action-form>
                        @endif
                        @if ($isUnknown)
                            <x-action-form :action="route('mailclient.outbox.confirm', $dispatch)">
                                <x-icon-btn icon="mark_email_read" tone="success" size="xs" type="submit" :label="__('mailclient_send.action.confirm')" />
                            </x-action-form>
                            <x-action-form :action="route('mailclient.outbox.resend', $dispatch)"
                                           :confirm="__('mailclient_send.confirm.resend')" confirm-icon="send" confirm-tone="warning"
                                           :confirm-label="__('mailclient_send.action.resend')">
                                <x-icon-btn icon="send" size="xs" type="submit" :label="__('mailclient_send.action.resend')" />
                            </x-action-form>
                        @endif
                        @if ($isRejected && $dispatch->draft !== null)
                            <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('mailclient.drafts.edit', $dispatch->draft)" :label="__('mailclient_send.action.open_draft')" />
                        @endif
                        @if ($isUnknown || $isRejected)
                            <x-action-form :action="route('mailclient.outbox.dismiss', $dispatch)"
                                           :confirm="__($isUnknown ? 'mailclient_send.confirm.dismiss_unknown' : 'mailclient_send.confirm.dismiss')" confirm-icon="done" confirm-tone="warning"
                                           :confirm-label="__('mailclient_send.action.dismiss')">
                                <x-icon-btn icon="done" size="xs" type="submit" :label="__('mailclient_send.action.dismiss')" />
                            </x-action-form>
                        @endif
                        @if ($copyFailed && $dispatch->sent_mime_path !== null)
                            <x-action-form :action="route('mailclient.outbox.copy', $dispatch)">
                                <x-icon-btn icon="drive_file_move" size="xs" type="submit" :label="__('mailclient_send.action.copy')" />
                            </x-action-form>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <x-table.empty icon="outbox" :colspan="7" :title="__('mailclient_send.empty.title')" :message="__('mailclient_send.empty.message')" compact />
        @endforelse
    </x-table>

    <x-pagination :paginator="$dispatches" standing />
</x-index-page>
@endsection
