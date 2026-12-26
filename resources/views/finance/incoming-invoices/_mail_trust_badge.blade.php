{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _mail_trust_badge.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Zeichen des Echtheitsurteils (Feature 214, MVP-2096) in Liste, Zahlungsvorschlag und Zahllauf; Gründe im Titel. Erwartet: $incoming. --}}
@if ($incoming !== null && $incoming->mail_trust_level !== null)
    @php
        $trustBadgeReasons = implode(', ', array_map(
            static fn (string $key): string => \App\Enums\Mail\MailTrustReason::tryFrom($key)?->label() ?? __('mail_trust.unknown_reason'),
            array_values(array_filter((array) $incoming->mail_trust_reasons, 'is_string')),
        ));
        $trustBadgeReleased = $incoming->mail_trust_level === \App\Enums\Mail\MailTrustLevel::Red
            && ! \App\Services\Invoicing\Mail\IncomingInvoiceMailTrust::holds($incoming);
    @endphp
    <x-status-badge :tone="$incoming->mail_trust_level->tone()" :icon="$incoming->mail_trust_level->icon()" size="xs" outline
                    :title="$trustBadgeReasons !== '' ? $trustBadgeReasons : null"
                    data-mail-trust-badge="{{ $incoming->mail_trust_level->value }}">{{ $trustBadgeReleased ? __('mail_trust.invoice.badge_released') : __('mail_trust.level', ['level' => $incoming->mail_trust_level->label()]) }}</x-status-badge>
@endif
