{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _mail_trust.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Echtheitsurteil der Herkunfts-Mail (Feature 214, MVP-2096): Stufe mit Gründen; Rot hält die Zahlung bis zur Freigabe dieser Fassung. Erwartet: $incoming. --}}
@if ($incoming->mail_trust_level !== null)
    @php
        $trustHeld = \App\Services\Invoicing\Mail\IncomingInvoiceMailTrust::holds($incoming);
        $trustReleased = $incoming->mail_trust_level === \App\Enums\Mail\MailTrustLevel::Red && ! $trustHeld;
        $trustCanRelease = $trustHeld && ! $incoming->isClosed()
            && \Illuminate\Support\Facades\Gate::allows(\App\Enums\User\Permission::FinancePaymentRelease->value);
        $trustReleases = \App\Models\Mail\MailTrustEvent::query()
            ->where('incoming_einvoice_id', $incoming->id)
            ->where('event', \App\Models\Mail\MailTrustEvent::INVOICE_RELEASED)
            ->with('actor')->orderBy('occurred_at')->orderBy('id')->get();
    @endphp
    <x-card :title="__('mail_trust.invoice.title')" :icon="$incoming->mail_trust_level->icon()" data-incoming-mail-trust="{{ $incoming->mail_trust_level->value }}">
        <x-mail-trust :verdict="new \App\Services\Mail\Dto\MailTrustVerdict($incoming->mail_trust_level, array_values(array_filter((array) $incoming->mail_trust_reasons, 'is_string')))" />
        <x-detail-grid class="mt-2">
            <x-detail-grid.row :label="__('mail_trust.invoice.checked_at')">{{ $incoming->mail_trust_checked_at?->orgTz()->isoFormat('L LT') ?? '—' }}</x-detail-grid.row>
            @if ($trustReleased)
                <x-detail-grid.row :label="__('mail_trust.invoice.released_at')">
                    {{ $incoming->mail_trust_released_at?->orgTz()->isoFormat('L LT') ?? '—' }}
                    @if ($incoming->mailTrustReleasedUser !== null)
                        <span class="text-xs text-muted">· {{ $incoming->mailTrustReleasedUser->name }}</span>
                    @endif
                </x-detail-grid.row>
            @endif
        </x-detail-grid>
        @if ($trustHeld)
            <div role="alert" class="alert alert-error mt-2 text-sm">
                <x-icon name="gpp_bad" />
                {{ __('mail_trust.invoice.held') }}
            </div>
            @if ($trustCanRelease)
                <form method="POST" action="{{ route('finance.incoming-invoices.mail-trust.release', $incoming) }}" class="mt-2 space-y-2">
                    @csrf
                    <input type="hidden" name="version" value="{{ \App\Services\Invoicing\Mail\IncomingInvoiceMailTrust::version($incoming) }}">
                    <x-textarea-field name="note" :label="__('mail_trust.invoice.note')" :hint="__('mail_trust.invoice.note_hint')" required />
                    <div class="flex justify-end">
                        <x-button type="submit" tone="error" size="sm" icon="lock_open" data-confirm-dialog
                                  data-confirm-message="{{ __('mail_trust.invoice.release_confirm') }}">{{ __('mail_trust.invoice.release_action') }}</x-button>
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
        @endif
        @if ($trustReleases->isNotEmpty())
            <x-journal class="mt-2" :entries="$trustReleases" icon="lock_open" />
        @endif
    </x-card>
@endif
