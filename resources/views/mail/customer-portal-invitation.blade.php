{{--
  Created on   : Mon Aug 10 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : customer-portal-invitation.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@component('mail::message')
@if ($reset ?? false)
# {{ __('customer_portal.reset.mail_heading') }}
@else
# {{ __('Willkommen im Kundenportal von :org', ['org' => $brandName]) }}
@endif

{{ __('Hallo :name,', ['name' => $portalUser->name]) }}

@if ($reset ?? false)
{{ __('customer_portal.reset.mail_intro', ['org' => $brandName]) }}
@else
{{ __(':org hat für Sie einen Zugang zum Kundenportal eingerichtet. Über den folgenden Link legen Sie Ihr persönliches Passwort fest und melden sich anschließend an.', ['org' => $brandName]) }}
@endif

@component('mail::button', ['url' => $acceptUrl])
{{ __('Passwort festlegen') }}
@endcomponent

@component('mail::panel')
{{ __('Der Link ist einmalig verwendbar und gültig bis :date.', ['date' => $portalUser->portal_invite_expires_at !== null ? \App\Support\Tz::day($portalUser->portal_invite_expires_at, $portalUser->organization)->format('d.m.Y') : '']) }}
@endcomponent

{{ __('Wenn Sie diese Einladung nicht erwartet haben, ignorieren Sie diese E-Mail — es wird kein Zugang ohne Passwortvergabe aktiviert.') }}
@endcomponent
