{{--
  Created on   : Thu Jul 16 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', $domain->displayName() . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', $domain->displayName())

@section('content')
@php
    // Vollersatz geht vom zuletzt gelesenen Stand der Zone aus, nie von einer leeren Liste.
    $replaceZone = $domain->dnsZones->first(fn ($zone) => mb_strtolower($zone->zone) === mb_strtolower($domain->external_domain));
    $replaceRecords = $replaceZone?->records ?? collect();
    $replaceKept = $replaceZone?->unparsed_records ?? [];
    $replaceable = $replaceRecords->isNotEmpty() || $replaceKept !== [];
@endphp
<x-page-shell>
    <x-entity-header :title="$domain->displayName()" :back-route="route('domains.index')" :back-label="__('domain.title.index')">
        <x-slot:badges>
            <x-status-badge :tone="$domain->sync_status->badge()">{{ $domain->sync_status->label() }}</x-status-badge>
        </x-slot:badges>
        <x-slot:meta>{{ $domain->connection->name }} · {{ $domain->external_user }}@if ($domain->displayName() !== $domain->external_domain) · <span class="font-mono">{{ $domain->external_domain }}</span>@endif</x-slot:meta>
        <x-slot:actions>
            <x-action-form :action="route('domains.refresh', $domain)">
                <x-icon-btn icon="sync" size="sm" type="submit" show-label>{{ __('domain.action.refresh') }}</x-icon-btn>
            </x-action-form>
        </x-slot:actions>
    </x-entity-header>

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- Übersicht --}}
        <x-card :title="__('domain.section.overview')" class="lg:col-span-2">
            <x-detail-grid>
                <x-detail-grid.row :label="__('domain.field.registrar')" :value="$domain->registrar ?? '—'" />
                <x-detail-grid.row :label="__('domain.field.status')" :value="$domain->status !== null ? \App\Support\Trans::or('values.' . $domain->status, $domain->status) : '—'" />
                <x-detail-grid.row :label="__('domain.field.expiration')" class="tabular-nums" :value="$domain->expiration_at?->fdate() ?? '—'" />
                <x-detail-grid.row :label="__('domain.field.renewal_mode')" :value="$domain->renewal_mode?->label() ?? '—'" />
                <x-detail-grid.row :label="__('domain.field.transferlock')" :value="$domain->transferlock ? __('domain.yes') : __('domain.no')" />
                {{-- Live-Vertrag 2026-10-29: Registrierung, Bezahlt-bis, nächste Aktion, Laufzeit, Nameserver, Kontakte, DNSSEC, Whois-Privacy. --}}
                <x-detail-grid.row :label="__('domain.field.registration')" class="tabular-nums" :value="$domain->registration_at?->fdate() ?? '—'" />
                <x-detail-grid.row :label="__('domain.field.paid_until')" class="tabular-nums" :value="$domain->paid_until_at?->fdate() ?? '—'" />
                <x-detail-grid.row :label="__('domain.field.next_action')" :value="$domain->next_action !== null ? $domain->next_action . ($domain->next_action_at !== null ? ' · ' . $domain->next_action_at->fdate() : '') : '—'" />
                <x-detail-grid.row :label="__('domain.field.renewal_period')" :value="$domain->renewal_period !== null ? trans_choice('domain.field.years', $domain->renewal_period, ['count' => $domain->renewal_period]) : '—'" />
                @php $details = $domain->details ?? []; @endphp
                <x-detail-grid.row :label="__('domain.field.nameservers')" class="font-mono text-xs" :value="! empty($details['nameservers']) ? implode(', ', (array) $details['nameservers']) : '—'" />
                <x-detail-grid.row :label="__('domain.field.owner_contact')" class="font-mono text-xs" :value="$domain->owner_handle ?? '—'" />
                <x-detail-grid.row :label="__('domain.field.admin_contact')" class="font-mono text-xs" :value="$details['admin_contact'] ?? '—'" />
                <x-detail-grid.row :label="__('domain.field.tech_contact')" class="font-mono text-xs" :value="$details['tech_contact'] ?? '—'" />
                <x-detail-grid.row :label="__('domain.field.billing_contact')" class="font-mono text-xs" :value="$details['billing_contact'] ?? '—'" />
                <x-detail-grid.row :label="__('domain.field.dnssec')" :value="isset($details['dnssec']) ? (\CommonToolkit\Helper\Data\StringHelper::parseBool((string) $details['dnssec']) === true ? __('domain.yes') : __('domain.no')) : '—'" />
                <x-detail-grid.row :label="__('domain.field.whois_privacy')" :value="isset($details['whois_privacy']) ? (\CommonToolkit\Helper\Data\StringHelper::parseBool((string) $details['whois_privacy']) === true ? __('domain.yes') : __('domain.no')) : '—'" />
                <x-detail-grid.row :label="__('domain.field.provider_updated')" class="tabular-nums" :value="$domain->provider_updated_at?->orgTz()->fdate() ?? '—'" />
                <x-detail-grid.row :label="__('domain.field.renewal_price')"
                                   :value="$domain->renewal_price !== null ? \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $domain->renewal_price, 2, withThousandsSeparator: true) . ' ' . ($domain->renewal_currency?->value ?? '') : '—'" />
                <x-detail-grid.row :label="__('domain.field.sync')">
                    <x-status-badge :tone="$domain->sync_status->badge()">{{ $domain->sync_status->label() }}</x-status-badge>
                    <span class="text-xs text-muted">{{ $domain->synced_at?->diffForHumans() }}</span>
                </x-detail-grid.row>
            </x-detail-grid>
        </x-card>

        {{-- Kunden-/Endkunden-Zuordnung + Eigenbestand --}}
        <x-card :title="__('domain.field.customer')">
            @if ($domain->is_own_holding)
                <p class="text-sm">{{ __('domain.mapping.own_holding') }}</p>
            @else
                <p class="text-sm">
                    {{ $domain->customer?->name ?? __('domain.mapping.none') }}
                    @if ($domain->foreignCustomer !== null)
                        <span class="text-muted">· {{ __('domain.mapping.foreign_customer') }}: {{ $domain->foreignCustomer->name }}</span>
                    @endif
                </p>
            @endif
            @if ($can['assign'])
                {{-- Match-Vorschläge (nachvollziehbare Merkmale, nie automatisch bestätigt) --}}
                @if ($suggestions !== [])
                    <div class="mt-2 flex flex-wrap gap-1">
                        @foreach ($suggestions as $suggestion)
                            <x-action-form :action="route('domains.customer', $domain)">
                                <input type="hidden" name="customer" value="{{ $suggestion['customer']->sqid }}">
                                <x-button type="submit" tone="outline" size="xs">
                                    {{ $suggestion['customer']->name }}
                                    <span class="text-muted">({{ __('domain.mapping.reason_' . $suggestion['reason']) }})</span>
                                </x-button>
                            </x-action-form>
                        @endforeach
                    </div>
                @endif
                @unless ($domain->is_own_holding)
                    <x-action-form :action="route('domains.customer', $domain)" class="mt-2">
                        <div class="space-y-2"
                             x-data="foreignCustomerPicker(@js($foreignByCustomer), @js($domain->customer?->sqid ?? ''), @js($domain->foreignCustomer?->sqid ?? ''))">
                            <select name="customer" x-model="customer" class="select select-sm select-bordered w-full" aria-label="{{ __('domain.field.customer') }}">
                                <option value="">{{ __('domain.mapping.none') }}</option>
                                @foreach ($customers as $mappableCustomer)
                                    <option value="{{ $mappableCustomer->sqid }}">{{ $mappableCustomer->name }}</option>
                                @endforeach
                            </select>
                            <select name="foreign_customer" x-model="foreign" x-show="hasOptions()" x-cloak
                                    class="select select-sm select-bordered w-full" aria-label="{{ __('domain.mapping.foreign_customer') }}">
                                <option value="">{{ __('domain.mapping.no_foreign_customer') }}</option>
                                <template x-for="fc in options()" :key="fc.sqid">
                                    <option :value="fc.sqid" x-text="fc.name"></option>
                                </template>
                            </select>
                            <div class="flex justify-end">
                                <x-icon-btn icon="save" size="sm" type="submit" show-label>{{ __('domain.action.save') }}</x-icon-btn>
                            </div>
                        </div>
                    </x-action-form>
                @endunless
                {{-- Eigenbestand-Umschalter (schließt Kundenzuordnung aus) --}}
                <x-action-form :action="route('domains.customer', $domain)" class="mt-2">
                    <input type="hidden" name="own" value="{{ $domain->is_own_holding ? '0' : '1' }}">
                    <x-button type="submit" tone="ghost" size="xs">
                        {{ $domain->is_own_holding ? __('domain.mapping.own_clear') : __('domain.mapping.own_mark') }}
                    </x-button>
                </x-action-form>
            @endif
        </x-card>
    </div>

    {{-- DNS --}}
    <x-card :title="__('domain.section.dns')">
        <x-slot:actions>
            @if ($can['dns'])
                <x-action-form :action="route('domains.dns.read', $domain)">
                    <x-icon-btn icon="download" size="xs" type="submit" show-label>{{ __('domain.action.dns_read') }}</x-icon-btn>
                </x-action-form>
                <x-icon-btn icon="add" tone="primary" size="xs" data-open-dialog="domain-dns-add" show-label>{{ __('domain.action.dns_add') }}</x-icon-btn>
                @if ($replaceable)
                    <x-icon-btn icon="published_with_changes" tone="warning" size="xs" data-open-dialog="domain-dns-replace" show-label>{{ __('domain.action.dns_replace') }}</x-icon-btn>
                @endif
            @endif
        </x-slot:actions>
        @forelse ($domain->dnsZones as $zone)
            <div class="text-xs font-mono text-base-content/70 mt-2 mb-1">{{ $zone->zone }}</div>
            <x-table size="xs" :zebra="false" bare :caption="__('domain.section.dns') . ' — ' . $zone->zone">
                <x-slot:head>
                    <tr>
                        <x-table.th>{{ __('domain.dns.type') }}</x-table.th>
                        <x-table.th>{{ __('domain.dns.name') }}</x-table.th>
                        <x-table.th>TTL</x-table.th>
                        <x-table.th>{{ __('domain.dns.content') }}</x-table.th>
                        @if ($can['dns'])<x-table.th class="text-right"></x-table.th>@endif
                    </tr>
                </x-slot:head>
                @foreach ($zone->records as $record)
                    <tr>
                        <td>{{ $record->type->value }}</td>
                        <td class="font-mono">{{ $record->name }}</td>
                        <td class="tabular-nums">{{ $record->ttl }}</td>
                        <td class="font-mono">{{ $record->content }}</td>
                        @if ($can['dns'])
                            <td class="text-right">
                                {{-- Löschen je Eintrag (MVP-798, Befund C1-06): nur mit Namen —
                                     die Validierung verlangt ihn, sonst liefe der Knopf ins Leere. --}}
                                @if (trim((string) $record->name) !== '')
                                    <x-action-form :action="route('domains.dns.modify', $domain)"
                                                   :confirm="__('domain.action.dns_delete_confirm', ['type' => $record->type->value, 'name' => $record->name])"
                                                   :confirm-label="__('domain.action.dns_delete')" confirm-icon="delete" confirm-tone="error">
                                        <input type="hidden" name="delete[0][type]" value="{{ $record->type->value }}">
                                        <input type="hidden" name="delete[0][name]" value="{{ $record->name }}">
                                        <input type="hidden" name="delete[0][ttl]" value="{{ $record->ttl }}">
                                        <input type="hidden" name="delete[0][priority]" value="{{ $record->priority }}">
                                        <input type="hidden" name="delete[0][content]" value="{{ $record->content }}">
                                        <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :title="__('domain.action.dns_delete')" />
                                    </x-action-form>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </x-table>
        @empty
            <x-empty-state compact icon="dns" :title="__('domain.dns.empty')" />
        @endforelse

    </x-card>

    {{-- Eintrag hinzufügen (MVP-798, Befund C1-06). --}}
    @if ($can['dns'])
        <x-modal id="domain-dns-add" :embedded="false" tone="primary" icon="dns"
            :eyebrow="$domain->displayName()" :title="__('domain.action.dns_add')"
            :action="route('domains.dns.modify', $domain)"
            :submit-label="__('domain.action.dns_add')">
            <x-form-group :legend="__('domain.section.dns')" icon="dns" tone="primary" cols="2">
                <x-select-field name="add[0][type]" id="domain-dns-add-type" :label="__('domain.dns.type')" required>
                    @foreach (\App\Enums\Domain\DomainDnsRecordType::cases() as $recordType)
                        <option value="{{ $recordType->value }}">{{ $recordType->value }}</option>
                    @endforeach
                </x-select-field>
                <x-input-field name="add[0][name]" id="domain-dns-add-name" :label="__('domain.dns.name')" required maxlength="255" />
                <x-input-field name="add[0][ttl]" id="domain-dns-add-ttl" type="number" min="60" label="TTL" />
                <x-input-field name="add[0][priority]" id="domain-dns-add-priority" type="number" min="0" :label="__('domain.dns.priority')" />
                <x-input-field name="add[0][content]" id="domain-dns-add-content" :label="__('domain.dns.content')" required maxlength="4000" span="2" />
            </x-form-group>
        </x-modal>

        {{-- Zone ersetzen (Entscheidung 2026-10-05): nur mit gelesener Zone, vorbelegt mit ihrem
             Stand und mit Rückfrage. Einträge, die das Formular nicht bearbeiten kann, sendet der
             Dienst unverändert mit — sonst löschte der Vollersatz sie beim Anbieter. --}}
        @if ($replaceable)
            <x-modal id="domain-dns-replace" :embedded="false" size="wide" tone="warning" icon="published_with_changes"
                :eyebrow="$domain->displayName()" :title="__('domain.action.dns_replace')"
                :action="route('domains.dns.replace', $domain)"
                :submit-label="__('domain.action.dns_replace')" submit-class="btn-warning"
                :form-data="[
                    'data-confirm-dialog' => '',
                    'data-confirm-message' => __('domain.action.dns_replace_confirm', ['domain' => $domain->displayName()]),
                    'data-confirm-label' => __('domain.action.dns_replace'),
                    'data-confirm-icon' => 'warning',
                    'data-confirm-tone' => 'error',
                ]">
                <div role="alert" class="alert alert-warning text-sm">
                    <x-icon name="warning" />
                    <span>
                        {{ __('domain.dns.replace_hint') }}
                        @if ($replaceZone?->synced_at !== null)
                            {{ __('domain.dns.replace_state', ['date' => $replaceZone->synced_at->fdatetime()]) }}
                        @endif
                    </span>
                </div>
                @if ($replaceKept !== [])
                    <div role="status" class="alert alert-info text-sm">
                        <x-icon name="info" />
                        <div>
                            <p>{{ __('domain.dns.replace_kept', ['count' => count($replaceKept)]) }}</p>
                            <ul class="mt-1 font-mono text-xs">
                                @foreach ($replaceKept as $line)
                                    <li class="break-all">{{ $line }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif
                <x-table size="xs" :zebra="false" bare :caption="__('domain.action.dns_replace')">
                    <x-slot:head>
                        <tr>
                            <x-table.th>{{ __('domain.dns.type') }}</x-table.th>
                            <x-table.th>{{ __('domain.dns.name') }}</x-table.th>
                            <x-table.th>TTL</x-table.th>
                            <x-table.th>{{ __('domain.dns.priority') }}</x-table.th>
                            <x-table.th>{{ __('domain.dns.content') }}</x-table.th>
                        </tr>
                    </x-slot:head>
                    {{-- Drei Leerzeilen für neue Einträge; ohne Namen verwirft sie der Server. --}}
                    @foreach ([...$replaceRecords, null, null, null] as $row => $record)
                        <tr>
                            <td>
                                <select name="records[{{ $row }}][type]" class="select select-xs select-bordered"
                                        aria-label="{{ __('domain.dns.row_field', ['field' => __('domain.dns.type'), 'row' => $row + 1]) }}">
                                    @foreach (\App\Enums\Domain\DomainDnsRecordType::cases() as $recordType)
                                        <option value="{{ $recordType->value }}" @selected($record?->type === $recordType)>{{ $recordType->value }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <input type="text" name="records[{{ $row }}][name]" value="{{ $record?->name }}" maxlength="255"
                                       class="input input-xs input-bordered w-full font-mono"
                                       aria-label="{{ __('domain.dns.row_field', ['field' => __('domain.dns.name'), 'row' => $row + 1]) }}">
                            </td>
                            <td>
                                <input type="number" name="records[{{ $row }}][ttl]" value="{{ $record?->ttl }}" min="0"
                                       class="input input-xs input-bordered w-24 tabular-nums"
                                       aria-label="{{ __('domain.dns.row_field', ['field' => 'TTL', 'row' => $row + 1]) }}">
                            </td>
                            <td>
                                <input type="number" name="records[{{ $row }}][priority]" value="{{ $record?->priority }}" min="0"
                                       class="input input-xs input-bordered w-20 tabular-nums"
                                       aria-label="{{ __('domain.dns.row_field', ['field' => __('domain.dns.priority'), 'row' => $row + 1]) }}">
                            </td>
                            <td>
                                <input type="text" name="records[{{ $row }}][content]" value="{{ $record?->content }}" maxlength="4000"
                                       class="input input-xs input-bordered w-full font-mono"
                                       aria-label="{{ __('domain.dns.row_field', ['field' => __('domain.dns.content'), 'row' => $row + 1]) }}">
                            </td>
                        </tr>
                    @endforeach
                </x-table>
            </x-modal>
        @endif
    @endif

    {{-- Rechnungen (Blocked-State / capability-gegatet) --}}
    <x-card :title="__('domain.section.invoices')">
        @unless ($invoicesAvailable)
            <div role="note" class="alert bg-info/10 border-info/30 text-sm text-base-content"><span>{{ $invoiceBlockedReason }}</span></div>
        @else
            <p class="text-sm text-muted">{{ __('domain.invoices.available') }}</p>
        @endunless
    </x-card>

    {{-- Timeline: Provider-Commands --}}
    <x-card :title="__('domain.section.timeline')" padding="p-0">
        <x-table size="sm" bare :caption="__('domain.section.timeline')">
            <x-slot:head>
                <tr>
                    <x-table.th>{{ __('domain.command.name') }}</x-table.th>
                    <x-table.th>{{ __('domain.command.status') }}</x-table.th>
                    <x-table.th>{{ __('domain.command.when') }}</x-table.th>
                    <th></th>
                </tr>
            </x-slot:head>
            @forelse ($commands as $command)
                <tr>
                    <td class="font-mono text-xs">{{ $command->command }}</td>
                    <td>
                        <x-status-badge :tone="$command->status->badge()">{{ $command->status->label() }}</x-status-badge>
                        {{-- Abgleich unklarer Befehle (MVP-1614): Hinweis des Sync-Laufs oder des manuellen Abschlusses. --}}
                        @if ($command->reconciliationText() !== null)
                            <p class="mt-1 text-xs text-muted">{{ $command->reconciliationText() }}</p>
                        @elseif ($command->status === \App\Enums\Domain\DomainProviderCommandStatus::Unknown)
                            <p class="mt-1 text-xs text-muted">{{ __('domain.flash.command_unknown') }}</p>
                        @endif
                    </td>
                    <td class="text-xs text-muted">{{ $command->created_at?->diffForHumans() }}</td>
                    <td class="text-right">
                        @if ($can['dangerous'] && $command->status->needsReconciliation())
                            <x-icon-btn icon="fact_check" tone="warning" size="xs" data-entry-modal-trigger
                                        :href="route('domains.commands.resolve.edit', $command)" :label="__('domain.command.resolve_title')" />
                        @endif
                        @if ($can['dangerous'] && $command->status === \App\Enums\Domain\DomainProviderCommandStatus::Draft)
                            <x-action-form :action="route('domains.commands.approve', $command)">
                                <x-icon-btn icon="how_to_reg" tone="warning" size="xs" type="submit" :title="__('domain.action.approve')" />
                            </x-action-form>
                            <x-action-form :action="route('domains.commands.reject', $command)">
                                <x-icon-btn icon="cancel" tone="error" size="xs" type="submit" :title="__('domain.action.reject')" />
                            </x-action-form>
                        @endif
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="4" :title="__('domain.command.empty')" compact />
            @endforelse
        </x-table>
    </x-card>

    {{-- Aktionen --}}
    @if ($can['renewal'] || $can['transfer'] || $can['dangerous'])
        <x-card :title="__('domain.section.actions')" class="space-y-3">
            @if ($can['renewal'])
                <x-action-form :action="route('domains.renewal-mode', $domain)" class="flex flex-wrap items-end gap-2">
                    <select name="renewal_mode" class="select select-sm select-bordered" aria-label="{{ __('domain.field.renewal_mode') }}">
                        @foreach (\App\Enums\Domain\DomainRenewalMode::cases() as $m)
                            <option value="{{ $m->value }}" @selected($domain->renewal_mode === $m)>{{ $m->label() }}</option>
                        @endforeach
                    </select>
                    <x-icon-btn icon="autorenew" size="sm" type="submit" show-label>{{ __('domain.action.set_renewal_mode') }}</x-icon-btn>
                </x-action-form>

                {{-- Manuelle Verlängerung löst beim Anbieter Kosten aus — deshalb mit Rückfrage. --}}
                <x-action-form :action="route('domains.renew', $domain)" class="flex flex-wrap items-end gap-2"
                               :confirm="__('domain.action.renew_confirm', ['domain' => $domain->displayName()])"
                               confirm-icon="event_repeat" confirm-tone="warning" :confirm-label="__('domain.action.renew')">
                    <x-input-field name="period" id="domain-renew-period" type="number" min="1" max="10" required
                                   :label="__('domain.field.period')" :value="old('period', 1)" class="input-sm" />
                    <x-icon-btn icon="event_repeat" size="sm" type="submit" show-label>{{ __('domain.action.renew') }}</x-icon-btn>
                </x-action-form>
            @endif

            @if ($can['transfer'])
                {{-- Eingehender Transfer (MVP-798, Befund C1-06): Der Endpunkt
                     war gebaut, es fehlte das Eingabefeld für den Auth-Code. --}}
                <x-action-form :action="route('domains.transfer-in', $domain)" class="flex flex-wrap items-end gap-2">
                    <x-input-field name="auth_code" :label="__('domain.field.auth_code')"
                                   maxlength="190" required class="input-sm" />
                    <x-icon-btn icon="swap_horiz" size="sm" type="submit" show-label>{{ __('domain.action.transfer_in') }}</x-icon-btn>
                </x-action-form>

                <x-action-form :action="route('domains.transfer-lock', $domain)" class="flex items-end gap-2">
                    <input type="hidden" name="locked" value="{{ $domain->transferlock ? 0 : 1 }}">
                    <x-icon-btn icon="{{ $domain->transferlock ? 'lock_open' : 'lock' }}" size="sm" type="submit" show-label>
                        {{ $domain->transferlock ? __('domain.action.unlock_transfer') : __('domain.action.lock_transfer') }}
                    </x-icon-btn>
                </x-action-form>
            @endif

            @if ($can['dangerous'])
                <x-action-form :action="route('domains.dangerous', $domain)" class="flex flex-wrap items-end gap-2 border-t border-base-200 pt-3"
                               :confirm="__('domain.action.dangerous_confirm')" confirm-tone="error">
                    <select name="action" class="select select-sm select-bordered" aria-label="{{ __('domain.action.request_dangerous') }}">
                        <option value="delete">{{ __('domain.dangerous.delete') }}</option>
                        <option value="push">{{ __('domain.dangerous.push') }}</option>
                        <option value="trade">{{ __('domain.dangerous.trade') }}</option>
                        <option value="transfer_out">{{ __('domain.dangerous.transfer_out') }}</option>
                        <option value="assign">{{ __('domain.dangerous.assign') }}</option>
                    </select>
                    <input type="text" name="target_user" class="input input-sm input-bordered w-40" placeholder="{{ __('domain.dangerous.target_user') }}" aria-label="{{ __('domain.dangerous.target_user') }}">
                    <input type="text" name="confirmation" class="input input-sm input-bordered w-56" placeholder="{{ __('domain.dangerous.retype', ['domain' => $domain->external_domain]) }}" aria-label="{{ __('domain.dangerous.retype', ['domain' => $domain->external_domain]) }}" required>
                    <x-icon-btn icon="warning" tone="error" size="sm" type="submit" show-label>{{ __('domain.action.request_dangerous') }}</x-icon-btn>
                    <p class="w-full text-xs text-muted">{{ __('domain.dangerous.hint') }}</p>
                </x-action-form>
            @endif
        </x-card>
    @endif
</x-page-shell>
@endsection
