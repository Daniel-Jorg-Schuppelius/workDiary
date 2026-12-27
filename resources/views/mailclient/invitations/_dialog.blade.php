{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Antwort auf eine Einladung (MVP-2085): was im Kalender geschieht, eigene Überschneidungen und das Postfach für die
     Antwort an den Organisator. Variablen: $message, $response, $invitation, $assessment, $block, $accounts,
     $defaultAccount, $own, $clientKey. --}}
@php
    /** @var \App\Enums\MailClient\MailInvitationResponse $response */
    /** @var \App\Services\MailClient\Invitations\Dto\InvitationAssessment $assessment */
    $state = $assessment->state;
    $linked = $assessment->link()?->event_id !== null;
    $instance = $assessment->invitation->recurrenceId !== null;
    $effect = match (true) {
        $block !== null => 'none',
        ! $response->keepsEvent() => $linked || $assessment->seriesLink?->event_id !== null ? 'remove' : 'none',
        ! $linked && ! ($instance && $assessment->seriesLink?->event_id !== null) => 'create',
        $state === \App\Services\MailClient\Invitations\InvitationState::Update => 'update',
        default => 'answer',
    };
@endphp
<x-modal
    :title="__('mailclient_invitations.dialog.title.' . $response->value)"
    :eyebrow="$invitation->summary !== '' ? $invitation->summary : __('mailclient_invitations.untitled')"
    icon="event"
    :tone="$response === \App\Enums\MailClient\MailInvitationResponse::Declined ? 'error' : 'primary'"
    :action="route('mailclient.messages.invitation.store', ['message' => $message, 'response' => $response->value])"
    method="POST"
    :form-data="['data-entry-form' => '', 'data-mail-invitation-form' => $response->value]"
    :submit-label="__('mailclient_invitations.dialog.submit.' . $response->value)"
>
    <input type="hidden" name="idempotency_key" value="{{ $clientKey }}">

    <p class="text-sm" data-mail-invitation-effect="{{ $effect }}">
        {{ $block !== null ? __('mailclient_invitations.panel.block.' . $block) : __('mailclient_invitations.dialog.effect.' . $effect) }}
        @if ($instance && $block === null)
            {{ __('mailclient_invitations.dialog.effect.instance') }}
        @endif
    </p>

    @if (in_array($effect, ['create', 'update'], true) && $invitation->isIncomplete())
        @include('mailclient.invitations._incomplete', ['invitation' => $invitation])
    @endif

    @if ($own->isNotEmpty())
        <div role="note" class="alert alert-warning alert-soft" data-mail-invitation-own-conflicts="{{ $own->count() }}">
            <x-icon name="event_busy" />
            <div>
                <p>{{ __('mailclient_invitations.dialog.own_conflicts') }}</p>
                <ul class="text-xs">
                    @foreach ($own as $ownEvent)
                        <li>{{ \App\Support\CarbonFmt::fdatetime($ownEvent->started_at) }} · {{ $ownEvent->title }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <x-form-group :legend="__('mailclient_invitations.dialog.reply')" icon="reply" tone="ghost" cols="2">
        @if ($accounts->isEmpty())
            <p class="text-sm text-muted md:col-span-2" data-mail-invitation-no-accounts>{{ __('mailclient_invitations.dialog.no_accounts') }}</p>
        @else
            <p class="text-sm text-muted md:col-span-2">{{ __('mailclient_invitations.dialog.reply_hint', ['address' => $assessment->replyTo()]) }}</p>
            <x-checkbox-field name="send_reply" span="2" :toggle="false" :checked="true" :label="__('mailclient_invitations.field.send_reply')" :hint="__('mailclient_invitations.hint.send_reply')" />
            <x-select-field name="reply_account" span="2" :label="__('mailclient_invitations.field.reply_account')" :hint="__('mailclient_invitations.hint.reply_account')">
                @foreach ($accounts as $account)
                    <option value="{{ $account->sqid }}" @selected($defaultAccount !== null && (int) $account->id === (int) $defaultAccount->id)>{{ $account->name }} · {{ $account->email_address }}</option>
                @endforeach
            </x-select-field>
        @endif
    </x-form-group>
</x-modal>
