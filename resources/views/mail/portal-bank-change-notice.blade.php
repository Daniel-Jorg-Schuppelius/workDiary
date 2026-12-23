{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : portal-bank-change-notice.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@component('mail::message')
# {{ __('portal_changes.bank_changed_mail.heading') }}

{{ __('portal_changes.bank_changed_mail.greeting') }}

{{ __('portal_changes.bank_changed_mail.body', ['org' => $org, 'date' => $date]) }}

{{ __('portal_changes.bank_changed_mail.iban', ['last4' => $last4]) }}

{{ __('portal_changes.bank_changed_mail.not_you', ['org' => $org]) }}
@if ($phone !== '')

{{ __('portal_changes.bank_changed_mail.phone', ['phone' => $phone]) }}
@endif
@if ($email !== '')

{{ __('portal_changes.bank_changed_mail.email', ['email' => $email]) }}
@endif

{{ __('portal_changes.bank_changed_mail.why') }}
@endcomponent
