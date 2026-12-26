{{--
  Created on   : Thu Dec 17 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _form_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Postfach anlegen/bearbeiten (Feature 209, MVP-2035). Art und Anbieter stehen fest. Variablen: $account, $providerLabel, $available (Anbieter für die Organisation eingeschaltet),
     $server (Server- und Anmeldefelder statt Anmeldung beim Anbieter), $passwordRequired, $canAllowPrivateNetwork, $encryptions, $syncDays.
     Das Passwort steht nie im Formular; leer gelassen bleibt das gespeicherte. --}}
@php
    /** @var \App\Models\MailClient\MailAccount $account */
    $isEdit = $account->exists;
    $shared = $account->kind === \App\Enums\MailClient\MailAccountKind::Shared;
    $reconnect = $isEdit && $account->status === \App\Enums\MailClient\MailAccountStatus::Disconnected;
    $title = $isEdit ? __('mailclient_accounts.dialog.title_edit') : __('mailclient_accounts.dialog.title_' . $account->kind->value);
@endphp
<x-modal
    :title="$title"
    :eyebrow="$providerLabel ?? __('mailclient_accounts.provider_unavailable')"
    icon="mail"
    tone="primary"
    :action="$isEdit ? route('mailclient.accounts.update', $account) : route('mailclient.accounts.store')"
    :method="$isEdit ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']"
    autocomplete="off"
    :submit-label="__('mailclient_accounts.action.save')"
    :hide-footer="! $available"
>
    @unless ($isEdit)
        <input type="hidden" name="kind" value="{{ $account->kind->value }}">
        <input type="hidden" name="provider" value="{{ $account->provider }}">
    @endunless

    @if (! $available)
        <div role="alert" class="alert alert-warning alert-soft">
            <x-icon name="warning" />
            <span>{{ __('mailclient_accounts.dialog.provider_unavailable') }}</span>
        </div>
    @else
        @if ($reconnect)
            <div role="note" class="alert alert-info alert-soft">
                <x-icon name="link" />
                <span>{{ __('mailclient_accounts.dialog.reconnect_hint') }}</span>
            </div>
        @elseif ($shared && ! $isEdit)
            <div role="note" class="alert alert-info alert-soft">
                <x-icon name="group" />
                <span>{{ __('mailclient_accounts.dialog.shared_hint') }}</span>
            </div>
        @endif

        <x-form-group :legend="__('mailclient_accounts.dialog.group_mailbox')" icon="mail" tone="primary" cols="2"
                      :description="$server ? __('mailclient_accounts.dialog.sender_hint') : null">
            <x-input-field name="name" :label="__('mailclient_accounts.field.name')" :value="old('name', $account->name)" required maxlength="120" span="2" />
            @if ($server)
                <x-input-field name="email_address" type="email" :label="__('mailclient_accounts.field.email_address')"
                               :value="old('email_address', $account->email_address)" placeholder="name@example.com" required maxlength="320" />
                <x-input-field name="display_name" :label="__('mailclient_accounts.field.display_name')"
                               :value="old('display_name', $account->display_name)" maxlength="255" />
            @elseif ($shared)
                <x-input-field name="email_address" type="email" :label="__('mailclient_accounts.field.shared_address')"
                               :value="old('email_address', $account->email_address)" placeholder="team@example.com" required maxlength="320" span="2" />
            @endif
        </x-form-group>

        @if ($server)
            <x-form-group :legend="__('mailclient_accounts.dialog.group_login')" icon="key" tone="primary" cols="2"
                          :description="__('mailclient_accounts.dialog.login_password_hint')">
                <x-input-field name="username" :label="__('mailclient_accounts.field.username')" :value="old('username', $account->username)"
                               autocomplete="off" required maxlength="255" />
                <x-input-field name="password" type="password" :label="__('mailclient_accounts.field.password')" autocomplete="new-password" maxlength="1000"
                               :required="$passwordRequired" :hint="$passwordRequired ? null : __('mailclient_accounts.field.password_keep')" />
            </x-form-group>

            <x-form-group :legend="__('mailclient_accounts.dialog.group_imap')" icon="move_to_inbox" tone="primary" cols="3">
                <x-input-field name="imap_host" :label="__('mailclient_accounts.field.host')" :value="old('imap_host', $account->imap_host)"
                               placeholder="imap.example.com" required maxlength="255" />
                <x-input-field name="imap_port" type="number" :label="__('mailclient_accounts.field.port')"
                               :value="old('imap_port', $account->imap_port)" min="1" max="65535" required />
                <x-select-field name="imap_encryption" :label="__('mailclient_accounts.field.encryption')" required>
                    @foreach ($encryptions as $encryption)
                        <option value="{{ $encryption }}" @selected(old('imap_encryption', $account->imap_encryption) === $encryption)>{{ __('mailclient_accounts.encryption.' . $encryption) }}</option>
                    @endforeach
                </x-select-field>
            </x-form-group>

            <x-form-group :legend="__('mailclient_accounts.dialog.group_smtp')" icon="outbox" tone="primary" cols="3">
                <x-input-field name="smtp_host" :label="__('mailclient_accounts.field.host')" :value="old('smtp_host', $account->smtp_host)"
                               placeholder="smtp.example.com" required maxlength="255" />
                <x-input-field name="smtp_port" type="number" :label="__('mailclient_accounts.field.port')"
                               :value="old('smtp_port', $account->smtp_port)" min="1" max="65535" required />
                <x-select-field name="smtp_encryption" :label="__('mailclient_accounts.field.encryption')" required>
                    @foreach ($encryptions as $encryption)
                        <option value="{{ $encryption }}" @selected(old('smtp_encryption', $account->smtp_encryption) === $encryption)>{{ __('mailclient_accounts.encryption.' . $encryption) }}</option>
                    @endforeach
                </x-select-field>
            </x-form-group>

            @if ($canAllowPrivateNetwork)
                {{-- Bezeichnung wie im Netzschutz, dessen Meldung auf genau diese Option verweist. --}}
                <x-checkbox-field name="is_private_network_allowed" :label="__('mail.field.private_network')"
                                  :checked="(bool) old('is_private_network_allowed', $account->is_private_network_allowed)"
                                  :hint="__('mailclient_accounts.field.private_network_hint')" />
            @endif
        @else
            <div role="note" class="alert alert-soft">
                <x-icon name="login" />
                <span>{{ __('mailclient_accounts.dialog.login_provider_hint') }}</span>
            </div>
        @endif

        <x-form-group :legend="__('mailclient_accounts.dialog.group_sync')" icon="history" tone="primary">
            <x-select-field name="initial_sync_days" :label="__('mailclient_accounts.field.initial_sync_days')"
                            :hint="__('mailclient_accounts.field.initial_sync_days_hint')" required>
                @foreach ($syncDays as $days)
                    <option value="{{ $days }}" @selected((int) old('initial_sync_days', $account->initial_sync_days ?: \App\Http\Requests\MailClient\SaveMailAccountRequest::DEFAULT_SYNC_DAYS) === $days)>{{ __('mailclient_accounts.field.sync_days', ['days' => $days]) }}</option>
                @endforeach
            </x-select-field>
        </x-form-group>
    @endif

    <x-validation-errors />
</x-modal>
