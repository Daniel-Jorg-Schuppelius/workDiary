{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _send_notice.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Hinweis vor dem Senden (MVP-2043): was sich seit dem Öffnen geändert hat. Der Versand geht erst weiter, wenn
     der Haken mit dem Fingerabdruck dieses Stands zurückkommt (MailSendCheck::mayProceed). Variable: $check. --}}
@php
    /** @var \App\Services\MailClient\Team\Dto\MailSendCheck $check */
@endphp
@if ($check->requiresConfirmation())
    <div role="alert" class="alert alert-warning alert-soft flex-col items-start gap-2" data-mail-send-notice>
        <div class="flex items-center gap-2 font-medium">
            <x-icon name="warning" />
            <span>{{ __('mailclient_team.send_notice.title') }}</span>
        </div>
        <ul class="list-disc ps-6 text-sm">
            @foreach ($check->conflicts as $conflict)
                <li data-mail-send-conflict="{{ $conflict->kind->value }}">{{ $conflict->text() }}</li>
            @endforeach
        </ul>
        <x-checkbox-field :name="\App\Services\MailClient\Team\Dto\MailSendCheck::ACK_FIELD" :value="$check->fingerprint()"
                          :label="__('mailclient_team.send_notice.confirm')" :with-hidden="false" :toggle="false" tone="warning" required />
    </div>
@endif
