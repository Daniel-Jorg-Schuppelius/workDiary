{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _requirements.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Pflichtangaben einer Rechnung als PDF oder Bild (Feature 208, MVP-2079): Hinweisliste, sperrt weder Freigabe noch Zahlung. Erwartet: $incoming. --}}
@if (\App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::applies($incoming))
    @php
        $reqCheck = (array) ($incoming->requirements_check ?? []);
        $reqState = is_string($reqCheck['state'] ?? null) ? $reqCheck['state'] : null;
        $reqStale = \App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::isStale($incoming);
        $reqCanCheck = ! $incoming->isClosed() && (auth()->user()?->canManageBilling() ?? false)
            && in_array($reqState, [null, \App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::NO_TEXT, \App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::FAILED], true);
        $reqItems = $reqState === \App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::CHECKED ? array_values(array_filter((array) ($reqCheck['items'] ?? []), 'is_array')) : [];
        $reqTransition = is_array($reqCheck['transition'] ?? null) ? $reqCheck['transition'] : null;
        $reqTone = ['found' => 'success', 'missing' => 'error', 'uncertain' => 'warning'];
        $reqIcon = ['found' => 'check', 'missing' => 'close', 'uncertain' => 'help'];
        $reqMoney = static fn (mixed $amount, mixed $currency): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $amount, 2, withThousandsSeparator: true) . ' ' . (is_string($currency) ? $currency : 'EUR');
        $reqPercent = static fn (mixed $rate): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $rate, 2) . ' %';
        $reqDate = static fn (mixed $date): string => is_string($date) && $date !== '' ? \Illuminate\Support\Carbon::parse($date)->isoFormat('L') : '—';
    @endphp
    <x-card :title="__('invoice_requirements.title')" icon="fact_check" data-incoming-requirements="{{ $reqState ?? 'none' }}">
        <p class="text-xs text-muted">{{ __('invoice_requirements.intro') }}</p>
        @if ($reqState === \App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::CHECKED)
            @if (($reqCheck['scope'] ?? null) === \App\Services\Invoicing\Requirements\InvoiceRequirementsCheck::SCOPE_SMALL_AMOUNT)
                <p class="mt-1 text-sm">{{ __('invoice_requirements.scope.small_amount') }}</p>
            @elseif (is_string($reqCheck['scope_reason'] ?? null))
                <p class="mt-1 text-sm">{{ __('invoice_requirements.scope_reason.' . $reqCheck['scope_reason']) }}</p>
            @endif
            <x-detail-grid class="mt-2">
                @foreach ($reqItems as $reqItem)
                    @php
                        $reqValue = $reqItem['value'] ?? null;
                        $reqFormat = (string) ($reqItem['format'] ?? 'text');
                    @endphp
                    <x-detail-grid.row :label="__('invoice_requirements.item.' . $reqItem['key'])" data-requirement="{{ $reqItem['key'] }}" data-requirement-status="{{ $reqItem['status'] }}">
                        <x-status-badge :tone="$reqTone[$reqItem['status']] ?? 'ghost'" :icon="$reqIcon[$reqItem['status']] ?? null">{{ __('invoice_requirements.status.' . $reqItem['status']) }}</x-status-badge>
                        @if ($reqValue !== null)
                            <span class="ms-1">
                                @switch ($reqFormat)
                                    @case ('date')
                                        {{ $reqDate($reqValue) }}
                                        @break
                                    @case ('period')
                                        {{ $reqDate($reqValue[0] ?? null) }} – {{ $reqDate($reqValue[1] ?? null) }}
                                        @break
                                    @case ('month')
                                        {{ \Illuminate\Support\Carbon::parse($reqValue . '-01')->isoFormat('MMMM YYYY') }}
                                        @break
                                    @case ('amount')
                                        {{ $reqMoney($reqValue['amount'] ?? 0, $reqValue['currency'] ?? null) }}
                                        @break
                                    @case ('tax')
                                        {{ $reqPercent($reqValue['rate'] ?? 0) }}: {{ $reqMoney($reqValue['amount'] ?? 0, $reqValue['currency'] ?? null) }}
                                        @break
                                    @case ('rates')
                                        @foreach ((array) $reqValue as $reqRate)
                                            <span class="block tabular-nums">{{ $reqPercent($reqRate['percent'] ?? 0) }}: {{ $reqMoney($reqRate['net'] ?? 0, $incoming->currency?->value) }} + {{ $reqMoney($reqRate['tax'] ?? 0, $incoming->currency?->value) }}</span>
                                        @endforeach
                                        @break
                                    @case ('percent')
                                        {{ $reqPercent($reqValue) }}
                                        @break
                                    @case ('exemption')
                                        {{ __('invoice_requirements.exemption.' . $reqValue) }}
                                        @break
                                    @case ('lines')
                                        {{ trans_choice('invoice_requirements.lines', (int) $reqValue, ['count' => (int) $reqValue]) }}
                                        @break
                                    @default
                                        {{ is_scalar($reqValue) ? $reqValue : '' }}
                                @endswitch
                            </span>
                        @endif
                        @if (is_string($reqItem['note'] ?? null))
                            <span class="block text-xs text-muted">{{ __('invoice_requirements.note.' . $reqItem['note']) }}</span>
                        @endif
                    </x-detail-grid.row>
                @endforeach
            </x-detail-grid>
            @if ($reqTransition !== null)
                <div role="{{ ($reqTransition['level'] ?? null) === 'warning' ? 'alert' : 'status' }}" class="alert {{ ($reqTransition['level'] ?? null) === 'warning' ? 'alert-warning' : 'alert-info' }} mt-2 text-sm" data-requirements-transition="{{ $reqTransition['level'] ?? '' }}">
                    <x-icon name="{{ ($reqTransition['level'] ?? null) === 'warning' ? 'warning' : 'info' }}" />
                    <span>
                        {{ __('invoice_requirements.transition.' . (($reqTransition['level'] ?? null) === 'warning' ? 'warning' : 'notice'), ['year' => (int) ($reqTransition['year'] ?? 0)]) }}
                        @if (($reqTransition['basis'] ?? null) === 'issue_date')
                            <span class="block text-xs">{{ __('invoice_requirements.transition.basis_issue_date') }}</span>
                        @endif
                    </span>
                </div>
            @endif
        @elseif ($reqState !== null)
            <p class="mt-2 text-sm">{{ __('invoice_requirements.state.' . $reqState) }}</p>
        @else
            <x-empty-state compact icon="fact_check" class="mt-2" :title="__('invoice_requirements.state.none')" />
        @endif
        @if ($reqStale && $reqState !== \App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::PENDING)
            <p class="mt-2 text-xs text-muted">{{ __('invoice_requirements.stale') }}</p>
        @endif
        <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
            @if (is_string($reqCheck['checked_at'] ?? null) && $reqState !== \App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::PENDING)
                <span class="text-xs text-muted">{{ __('invoice_requirements.checked_at', ['date' => \Illuminate\Support\Carbon::parse($reqCheck['checked_at'])->orgTz()->isoFormat('L LT')]) }}</span>
            @endif
            @if ($reqCanCheck)
                <x-action-form :action="route('finance.incoming-invoices.requirements.check', $incoming)">
                    <x-icon-btn icon="fact_check" size="xs" tone="outline" type="submit" show-label>{{ __('invoice_requirements.action') }}</x-icon-btn>
                </x-action-form>
            @endif
        </div>
    </x-card>
@endif
