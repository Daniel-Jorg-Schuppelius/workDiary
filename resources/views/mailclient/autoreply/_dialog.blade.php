{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Abwesenheitsnotiz ändern (MVP-2089). Aus workDiary nur mit Zeitraum; der Fingerabdruck hält den Stand beim Öffnen fest,
     damit eine Änderung der Urlaubsautomatik oder in Outlook nicht still überschrieben wird.
     Variablen: $account, $current (MailAutoReplySetting|null), $error. --}}
@php
    use App\Enums\MailClient\{MailAutoReplyAudience, MailAutoReplyMode};
    $localInput = static fn (?\Carbon\CarbonImmutable $at): string => $at?->orgTz()->format('Y-m-d\TH:i') ?? '';
    $mode = (string) old('mode', $current !== null && $current->mode !== MailAutoReplyMode::Off ? MailAutoReplyMode::Scheduled->value : MailAutoReplyMode::Off->value);
    $conflict = $errors->has('overwrite');
@endphp
<x-modal
    :title="__('mailclient_rules.autoreply.dialog.title')"
    :eyebrow="$account->name"
    icon="event_busy"
    tone="primary"
    :action="$current !== null ? route('mailclient.accounts.autoreply.update', $account) : null"
    method="PUT"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('mailclient_rules.autoreply.dialog.submit')"
>
    @if ($current === null)
        <p class="text-sm text-error">{{ __('mailclient_rules.autoreply.error.provider', ['error' => $error ?? '']) }}</p>
    @else
        <input type="hidden" name="fingerprint" value="{{ old('fingerprint', $current->fingerprint()) }}">

        <div role="note" class="alert alert-info alert-soft">
            <x-icon name="info" />
            <span>{{ __('mailclient_rules.autoreply.dialog.hint') }}</span>
        </div>

        @if ($current->mode === MailAutoReplyMode::Always)
            <p class="text-sm text-warning">{{ __('mailclient_rules.autoreply.dialog.always_hint') }}</p>
        @endif

        <x-form-group :legend="__('mailclient_rules.autoreply.dialog.group.period')" icon="date_range" tone="primary">
            <x-select-field name="mode" :label="__('mailclient_rules.autoreply.field.mode')" required>
                @foreach ([MailAutoReplyMode::Off, MailAutoReplyMode::Scheduled] as $option)
                    <option value="{{ $option->value }}" @selected($mode === $option->value)>{{ $option->label() }}</option>
                @endforeach
            </x-select-field>
            <x-date-range layout="split" form-control size="" type="datetime-local"
                          from-name="starts_at" to-name="ends_at" from-id="autoreply_starts_at" to-id="autoreply_ends_at"
                          :from-label="__('mailclient_rules.autoreply.field.starts_at')" :to-label="__('mailclient_rules.autoreply.field.ends_at')"
                          :from="old('starts_at', $localInput($current->startsAt))" :to="old('ends_at', $localInput($current->endsAt))"
                          :from-error="$errors->first('starts_at') ?: null" :to-error="$errors->first('ends_at') ?: null" />
            <p class="text-xs text-muted">{{ __('mailclient_rules.autoreply.dialog.period_hint') }}</p>
        </x-form-group>

        <x-form-group :legend="__('mailclient_rules.autoreply.dialog.group.texts')" icon="chat" tone="primary">
            <x-select-field name="audience" :label="__('mailclient_rules.autoreply.field.audience')" required>
                @foreach (MailAutoReplyAudience::cases() as $audience)
                    <option value="{{ $audience->value }}" @selected(old('audience', $current->audience->value) === $audience->value)>{{ $audience->label() }}</option>
                @endforeach
            </x-select-field>
            <x-textarea-field name="internal_text" :rows="4" :label="__('mailclient_rules.autoreply.field.internal_text')"
                              :value="old('internal_text', $current->internalText)" maxlength="{{ \App\Services\MailClient\AutoReply\MailAutoReplies::MAX_TEXT }}" />
            <x-textarea-field name="external_text" :rows="4" :label="__('mailclient_rules.autoreply.field.external_text')"
                              :value="old('external_text', $current->externalText)" maxlength="{{ \App\Services\MailClient\AutoReply\MailAutoReplies::MAX_TEXT }}"
                              :hint="__('mailclient_rules.autoreply.dialog.external_hint')" />
        </x-form-group>

        @if ($conflict)
            <x-checkbox-field name="overwrite" :label="__('mailclient_rules.autoreply.field.overwrite')" :hint="__('mailclient_rules.autoreply.dialog.overwrite_hint')" />
        @endif
    @endif
</x-modal>
