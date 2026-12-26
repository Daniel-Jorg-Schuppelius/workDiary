{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _mail_trust.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Echtheitsurteil der Herkunfts-Mail (Feature 214, MVP-2096): Stufe mit Gründen; Rot hält die Zahlung bis zur Freigabe dieser Fassung
     durch zwei Personen (MVP-2098) oder bis zur telefonischen Prüfung der Bankverbindung (MVP-2099). Erwartet: $incoming. --}}
@if ($incoming->mail_trust_level !== null)
    @php
        $trustService = \App\Services\Invoicing\Mail\IncomingInvoiceMailTrust::class;
        $trustViewer = auth()->user();
        $trustHeld = $trustService::holds($incoming);
        $trustReleased = $incoming->mail_trust_level === \App\Enums\Mail\MailTrustLevel::Red && ! $trustHeld;
        $trustFirst = $trustService::firstReleaser($incoming);
        $trustFirstIsViewer = $trustFirst !== null && $trustViewer !== null && $trustFirst === (int) $trustViewer->id;
        $trustCanRelease = $trustHeld && ! $incoming->isClosed() && $trustViewer instanceof \App\Models\Platform\User
            && \Illuminate\Support\Facades\Gate::allows(\App\Enums\User\Permission::FinancePaymentRelease->value)
            && (! $trustFirstIsViewer || app(\App\Services\Approval\SelfApproval::class)->soleDecider($trustViewer, \App\Enums\User\Permission::FinancePaymentRelease));
        $trustCanVerify = ! $incoming->isClosed() && $trustService::ibanVerifiable($incoming)
            && \Illuminate\Support\Facades\Gate::allows(\App\Enums\User\Permission::MailBankDetailsVerify->value);
        $trustEvents = \App\Models\Mail\MailTrustEvent::query()
            ->where('incoming_einvoice_id', $incoming->id)
            ->whereIn('event', [
                \App\Models\Mail\MailTrustEvent::VERDICT_INHERITED,
                \App\Models\Mail\MailTrustEvent::INVOICE_FIRST_RELEASED,
                \App\Models\Mail\MailTrustEvent::IBAN_VERIFIED,
                \App\Models\Mail\MailTrustEvent::INVOICE_RELEASED,
            ])
            ->with('actor')->orderBy('occurred_at')->orderBy('id')->get();
        $trustLastRelease = (array) ($trustEvents->where('event', \App\Models\Mail\MailTrustEvent::INVOICE_RELEASED)->last()?->payload ?? []);
        $trustInherited = $trustEvents->contains('event', \App\Models\Mail\MailTrustEvent::VERDICT_INHERITED);
    @endphp
    <x-card :title="__('mail_trust.invoice.title')" :icon="$incoming->mail_trust_level->icon()" data-incoming-mail-trust="{{ $incoming->mail_trust_level->value }}">
        <x-mail-trust :verdict="new \App\Services\Mail\Dto\MailTrustVerdict($incoming->mail_trust_level, array_values(array_filter((array) $incoming->mail_trust_reasons, 'is_string')))" />
        <x-detail-grid class="mt-2">
            <x-detail-grid.row :label="__('mail_trust.invoice.checked_at')">{{ $incoming->mail_trust_checked_at?->orgTz()->isoFormat('L LT') ?? '—' }}</x-detail-grid.row>
            @if ($trustFirst !== null)
                <x-detail-grid.row :label="__('mail_trust.invoice.first_released_at')">
                    {{ $incoming->mail_trust_first_released_at?->orgTz()->isoFormat('L LT') ?? '—' }}
                    @if ($incoming->mailTrustFirstReleasedUser !== null)
                        <span class="text-xs text-muted">· {{ $incoming->mailTrustFirstReleasedUser->name }}</span>
                    @endif
                </x-detail-grid.row>
            @endif
            @if ($trustReleased)
                <x-detail-grid.row :label="__('mail_trust.invoice.released_at')">
                    {{ $incoming->mail_trust_released_at?->orgTz()->isoFormat('L LT') ?? '—' }}
                    @if ($incoming->mailTrustReleasedUser !== null)
                        <span class="text-xs text-muted">· {{ $incoming->mailTrustReleasedUser->name }}</span>
                    @endif
                </x-detail-grid.row>
            @endif
        </x-detail-grid>
        @if ($trustInherited)
            <p class="mt-2 text-xs text-muted" data-mail-trust-inherited>{{ __('mail_trust.invoice.inherited_hint') }}</p>
        @endif
        @if ($trustHeld)
            <div role="alert" class="alert alert-error mt-2 text-sm">
                <x-icon name="gpp_bad" />
                {{ __('mail_trust.invoice.held') }}
            </div>
            @if ($trustFirst !== null)
                <p class="mt-2 text-sm" data-mail-trust-awaiting-second>{{ $trustFirstIsViewer ? __('mail_trust.invoice.awaiting_second_self') : __('mail_trust.invoice.awaiting_second', ['name' => $incoming->mailTrustFirstReleasedUser->name ?? '—']) }}</p>
            @endif
            @if ($trustCanVerify)
                <form method="POST" action="{{ route('finance.incoming-invoices.mail-trust.verify-iban', $incoming) }}" class="mt-2 space-y-2" data-mail-trust-verify-iban>
                    @csrf
                    <input type="hidden" name="version" value="{{ $trustService::version($incoming) }}">
                    <p class="text-sm">{{ __('mail_trust.invoice.verify_hint', ['last4' => substr((string) \CommonToolkit\Helper\Data\BankHelper::normalizeIBAN((string) $incoming->creditor_iban), -4)]) }}</p>
                    <div class="flex justify-end">
                        <x-button type="submit" tone="outline" size="sm" icon="phone_callback" data-confirm-dialog
                                  data-confirm-message="{{ __('mail_trust.invoice.verify_confirm') }}">{{ __('mail_trust.invoice.verify_action') }}</x-button>
                    </div>
                </form>
            @endif
            @if ($trustCanRelease)
                <form method="POST" action="{{ route('finance.incoming-invoices.mail-trust.release', $incoming) }}" class="mt-2 space-y-2">
                    @csrf
                    <input type="hidden" name="version" value="{{ $trustService::version($incoming) }}">
                    <x-textarea-field name="note" :label="__('mail_trust.invoice.note')" :hint="__('mail_trust.invoice.note_hint')" required />
                    <div class="flex justify-end">
                        <x-button type="submit" tone="error" size="sm" icon="lock_open" data-confirm-dialog
                                  data-confirm-message="{{ __('mail_trust.invoice.release_confirm') }}">{{ $trustFirst !== null && ! $trustFirstIsViewer ? __('mail_trust.invoice.release_action_second') : __('mail_trust.invoice.release_action') }}</x-button>
                    </div>
                </form>
            @endif
        @elseif ($incoming->mail_trust_level === \App\Enums\Mail\MailTrustLevel::Yellow)
            <div role="status" class="alert alert-warning mt-2 text-sm">
                <x-icon name="gpp_maybe" />
                {{ __('mail_trust.invoice.yellow_hint') }}
            </div>
        @elseif ($trustReleased)
            <p class="mt-2 text-xs text-muted">{{ __('mail_trust.invoice.released_hint') }}</p>
            @if (($trustLastRelease['via'] ?? null) === $trustService::VIA_IBAN_VERIFIED)
                <p class="mt-1 text-xs text-muted" data-mail-trust-via-iban>{{ __('mail_trust.invoice.iban_verified_hint') }}</p>
            @elseif (($trustLastRelease['sole_releaser'] ?? false) === true)
                <p class="mt-1 text-xs text-muted" data-mail-trust-sole>{{ __('mail_trust.invoice.sole_hint') }}</p>
            @endif
        @endif
        @if ($trustEvents->isNotEmpty())
            <x-journal class="mt-2" :entries="$trustEvents" icon="lock_open" />
        @endif
    </x-card>
@endif
