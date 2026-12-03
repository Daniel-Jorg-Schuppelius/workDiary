{{--
  Created on   : Sun May 24 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', ($asset->name ?: $asset->asset_no) . ' — ' . __('Asset'))
@section('nav-title', $asset->name ?: $asset->asset_no)

@section('content')
    @php
        $assetClassValue = $asset->asset_class instanceof \BackedEnum ? $asset->asset_class->value : (string) $asset->asset_class;
        $assetStatusValue = $asset->status instanceof \BackedEnum ? $asset->status->value : (string) $asset->status;

        $attentionLevel = (string) ($statusSummary['attention_level'] ?? 'normal');
        $isBlocked = (bool) ($statusSummary['is_blocked'] ?? false);
        $openIssueTotal = (int) ($statusSummary['open_issues']['total'] ?? 0);
        $criticalIssueTotal = (int) ($statusSummary['open_issues']['critical'] ?? 0);
        $defectProtocolTotal = (int) ($statusSummary['defect_protocols']['total'] ?? 0);
        $linkedTotal = $visibleCounts['diary'] + $visibleCounts['protocols'] + $visibleCounts['material'] + $visibleCounts['attachments'];
    @endphp

    <x-page-shell>
        {{-- ── Kopf ──────────────────────────────────────────────────────── --}}
        <x-card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-2">
                    <h2 class="font-['Space_Grotesk'] text-xl font-bold">{{ $asset->name }}</h2>
                    <div class="text-sm text-base-content/70">
                        {{ __('Asset-Nr.') }}: <span class="font-mono">{{ $asset->asset_no }}</span>
                    </div>
                    @if ($asset->customer)
                        <div class="text-sm text-base-content/70">
                            {{ __('Kunde') }}:
                            <a class="link link-hover" href="{{ route('customers.show', $asset->customer) }}">{{ $asset->customer->displayLabel() }}</a>
                            @if ($asset->foreignCustomer)
                                · {{ __('Fremdkunde (Endkunde)') }}: {{ $asset->foreignCustomer->name }}
                            @endif
                        </div>
                    @endif
                    @if ($asset->sla_contract_id !== null && (auth()->user()?->can(\App\Enums\User\Permission::SlaContractView->value) ?? false) && $asset->slaContract !== null)
                        <div class="text-sm text-base-content/70">
                            {{ __('SLA-Vertrag') }}:
                            <a class="link link-hover" href="{{ route('sla-contracts.show', $asset->slaContract) }}">{{ $asset->slaContract->code }} — {{ $asset->slaContract->label }}</a>
                        </div>
                    @endif
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <x-status-badge tone="ghost" outline>{{ $classOptions[$assetClassValue] ?? $assetClassValue }}</x-status-badge>
                        <x-status-badge :tone="$isBlocked ? 'error' : 'ghost'" :outline="! $isBlocked">{{ $statusOptions[$assetStatusValue] ?? $assetStatusValue }}</x-status-badge>
                        <x-status-badge :tone="$lifecycle['phase_tone']">{{ $lifecycle['phase_label'] }}</x-status-badge>
                        <x-status-badge :tone="$asset->health->tone()" outline :title="__('asset.health.hint')">{{ __('asset.health.label') }}: {{ $asset->health->label() }}</x-status-badge>
                        @if ($asset->serial_no)
                            <span class="text-base-content/70">{{ __('Seriennummer') }}: {{ $asset->serial_no }}</span>
                        @endif
                    </div>
                    @if ($asset->decommissioned_on)
                        <div class="text-sm text-base-content/70">
                            {{ __('asset.decommission.since', ['date' => $asset->decommissioned_on->fdate()]) }}@if ($asset->decommission_reason) — {{ $asset->decommission_reason }}@endif
                        </div>
                    @endif
                    @if ($asset->tags->isNotEmpty())
                        <div class="flex flex-wrap gap-1">
                            @foreach ($asset->tags as $tag)
                                <x-status-badge tone="plain" outline
                                      :style="$tag->color ? 'border-color: '.$tag->color.'; color: '.$tag->color.';' : null">#{{ $tag->displayName() }}</x-status-badge>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($canUnblock && $assetStatusValue === \App\Enums\Asset\AssetStatus::Blocked->value)
                        <x-action-form :action="route('assets.unblock', $asset)">
                            <x-icon-btn icon="lock_open" tone="success" size="sm" type="submit" show-label>{{ __('Sperre aufheben') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                    @can('update', $asset)
                        <x-icon-btn icon="edit" size="sm" data-entry-modal-trigger :href="route('assets.edit', $asset)" show-label>{{ __('Bearbeiten') }}</x-icon-btn>
                    @endcan
                    @if ($canTransferOwnership)
                        <x-icon-btn icon="swap_horiz" size="sm" data-entry-modal-trigger :href="route('assets.ownership.form', $asset)" show-label>{{ __('asset.ownership.action') }}</x-icon-btn>
                    @endif
                    @if ($canDecommission)
                        <x-icon-btn icon="power_settings_new" tone="error" size="sm" data-entry-modal-trigger :href="route('assets.decommission.form', $asset)" show-label>{{ __('asset.decommission.action') }}</x-icon-btn>
                    @endif
                    @if ($canRecommission ?? false)
                        <x-icon-btn icon="restart_alt" tone="success" size="sm" data-entry-modal-trigger :href="route('assets.recommission.form', $asset)" show-label>{{ __('asset.recommission.action') }}</x-icon-btn>
                    @endif
                    <x-claim-open-link :params="['asset' => $asset->sqid]" />
                    <x-disposal-open-link :asset="$asset" />
                    <x-sustainability-assess-link :subject="$asset" />
                    @can('delete', $asset)
                        <x-icon-btn icon="merge" size="sm" :href="route('assets.merge.compare', ['source' => $asset->sqid])" show-label>{{ __('Zusammenführen') }}</x-icon-btn>
                    @endcan
                    <x-icon-btn icon="description" size="sm" :href="route('assets.dossier', $asset)" target="_blank" show-label>{{ __('Objektakte') }}</x-icon-btn>
                    <x-icon-btn icon="qr_code_2" size="sm" :href="route('assets.label', $asset)" target="_blank" show-label>{{ __('asset.label.print') }}</x-icon-btn>
                    <x-icon-btn icon="account_tree" size="sm" :href="route('assets.components.index', $asset)" show-label>{{ __('asset.components.title') }}</x-icon-btn>
                    <span data-nfc-scope class="contents">
                        <x-icon-btn icon="nfc" size="sm" class="hidden" type="button" :data-nfc-write="route('assets.show', $asset)" show-label>{{ __('asset.nfc.write') }}</x-icon-btn>
                        <span class="self-center text-xs text-muted" data-nfc-status aria-live="polite"></span>
                    </span>
                    <x-icon-btn icon="arrow_back" size="sm" :href="route('assets.index')" show-label>{{ __('Zurück') }}</x-icon-btn>
                </div>
            </div>

            @if ($isBlocked || $openIssueTotal > 0 || $defectProtocolTotal > 0)
                <div class="alert mt-4 {{ $attentionLevel === 'critical' ? 'alert-error' : 'alert-warning' }}">
                    <x-icon :name="$isBlocked ? 'lock' : 'warning'" />
                    <span class="font-semibold">{{ $isBlocked ? __('Asset gesperrt') : __('Asset unter Beobachtung') }}</span>
                </div>
            @endif

            <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-kpi-tile :label="__('Offene Issues')" :value="$openIssueTotal" :tone="$openIssueTotal > 0 ? 'warning' : 'neutral'" />
                <x-kpi-tile :label="__('Kritisch')" :value="$criticalIssueTotal" :tone="$criticalIssueTotal > 0 ? 'error' : 'neutral'" />
                <x-kpi-tile :label="__('Defektprotokolle')" :value="$defectProtocolTotal" :tone="$defectProtocolTotal > 0 ? 'warning' : 'neutral'" href="#asset-protocols" />
                <x-kpi-tile :label="__('Verknüpfungen sichtbar')" :value="$linkedTotal" tone="neutral" />
            </div>
        </x-card>

        @php
            $room = $asset->room;
            $floor = $room?->floorRelation;
            $building = $floor?->building;
            $site = $building?->site;
            $os = $asset->operatingSystem;
            $installations = $asset->softwareInstallations;
            $canEditAsset = auth()->user()?->can('update', $asset) ?? false;
        @endphp

        <x-custom-fields-card :subject="$asset" />

        {{-- Anschaffung (Feature 069, MVP-1606): Lieferant aus der Investition, Datum und Kosten. --}}
        @if ($asset->acquired_from_supplier_id !== null || $asset->acquired_on !== null || $asset->acquisition_cost !== null)
            <x-card :title="__('asset.acquisition.title')" icon="shopping_cart">
                <x-detail-grid layout="cells" small-labels>
                    <x-detail-grid.row :label="__('asset.acquisition.supplier')">
                        @if ($asset->acquiredFromSupplier === null)
                            —
                        @elseif (auth()->user()?->can('view', $asset->acquiredFromSupplier))
                            <a class="link link-hover" href="{{ route('suppliers.show', $asset->acquiredFromSupplier) }}">{{ $asset->acquiredFromSupplier->name }}</a>
                        @else
                            {{ $asset->acquiredFromSupplier->name }}
                        @endif
                    </x-detail-grid.row>
                    <x-detail-grid.row :label="__('asset.acquisition.date')">{{ $asset->acquired_on?->fdate() ?? '—' }}</x-detail-grid.row>
                    <x-detail-grid.row :label="__('asset.acquisition.cost')">{{ $asset->acquisition_cost !== null ? \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $asset->acquisition_cost, 2, withThousandsSeparator: true) . ' €' : '—' }}</x-detail-grid.row>
                </x-detail-grid>
            </x-card>
        @endif

        {{-- ── Verortung + Betriebssystem (nebeneinander) ──────────────────── --}}
        <div class="grid gap-4 md:grid-cols-2">
            <x-card :title="__('Verortung')" icon="location_on">
                @if ($canEditAsset)
                    <x-slot:actions>
                        <x-icon-btn icon="edit" size="sm" data-entry-modal-trigger :href="route('assets.edit', $asset)" show-label>{{ __('Bearbeiten') }}</x-icon-btn>
                    </x-slot:actions>
                @endif
                @if ($room || $site || $building || $floor)
                    <x-detail-grid layout="cells" small-labels>
                        <x-detail-grid.row :label="__('Standort')">{{ $site?->name ?: '—' }}</x-detail-grid.row>
                        <x-detail-grid.row :label="__('Gebäude')">{{ $building?->name ?: '—' }}</x-detail-grid.row>
                        <x-detail-grid.row :label="__('Etage')">{{ $floor?->label ?: '—' }}</x-detail-grid.row>
                        <x-detail-grid.row :label="__('Raum')">
                            @if ($room)
                                @if ($floor)
                                    <a class="link link-hover" href="{{ route('floors.show', $floor) }}">{{ $room->name }}</a>
                                @else
                                    {{ $room->name }}
                                @endif
                            @else
                                —
                            @endif
                        </x-detail-grid.row>
                    </x-detail-grid>
                @else
                    <x-empty-state compact icon="location_off"
                                   :title="__('Keinem Raum zugeordnet')"
                                   :message="__('Dieses Asset hat noch keine Verortung.')" />
                @endif

                @if (($positions ?? collect())->isNotEmpty())
                    {{-- Gemeldete Positionen (MVP-975), z. B. aus Telematik-Exporten. --}}
                    <div class="mt-4 border-t border-base-200 pt-3">
                        <h3 class="mb-2 flex items-center gap-2 text-sm font-semibold">
                            <x-icon name="my_location" class="text-primary" /> {{ __('Letzte Positionen') }}
                        </h3>
                        <ul class="space-y-1 text-sm">
                            @foreach ($positions as $position)
                                <li class="flex flex-wrap items-center gap-2">
                                    <span class="tabular-nums">{{ $position->recorded_at->fdatetime() }}</span>
                                    <span class="font-mono text-xs text-muted">{{ \CommonToolkit\Helper\Geo\GeoHelper::formatCoordinates((float) $position->lat, (float) $position->lng) }}</span>
                                    @if ($position->deviation_m !== null)
                                        <x-status-badge :tone="$position->deviation_m > 0 ? 'warning' : 'success'" :title="__('Soll-Ort') . ': ' . $position->expected_label">
                                            {{ $position->deviation_m > 0 ? __('Abweichung') . ': ' . $position->deviation_m . ' m' : __('Soll-Ort') }}
                                        </x-status-badge>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($roomRequirements->isNotEmpty() || $room?->cleaningProfile)
                    {{-- Raumbezogene Anforderungen des Standort-Raums (Feature 027). --}}
                    <div class="mt-4 border-t border-base-200 pt-3">
                        <h3 class="mb-2 flex items-center gap-2 text-sm font-semibold">
                            <x-icon name="rule" class="text-warning" /> {{ __('Raumanforderungen') }}
                        </h3>
                        <div class="flex flex-wrap gap-1">
                            @if ($room?->cleaningProfile)
                                <x-status-badge tone="info">{{ __('Reinigung') }}: {{ $room->cleaningProfile->label }}</x-status-badge>
                            @endif
                            @foreach ($roomRequirements as $req)
                                <x-status-badge tone="warning" :title="$req->note ?? ''">
                                    {{ $req->kind->label() }}@if ($req->level): {{ $req->level }}@endif
                                </x-status-badge>
                            @endforeach
                        </div>
                    </div>
                @endif
            </x-card>

            <x-card :title="__('Betriebssystem')" icon="desktop_windows">
                @if ($canEditAsset)
                    <x-slot:actions>
                        <x-icon-btn icon="add" tone="primary" size="sm"
                                    data-entry-modal-trigger
                                    :href="route('assets.software-installations.create', ['asset' => $asset, 'os' => 1])"
                                    show-label>{{ $os ? __('OS ersetzen') : __('OS zuweisen') }}</x-icon-btn>
                    </x-slot:actions>
                @endif
                @if ($os)
                    <x-detail-grid layout="cells" small-labels>
                        <x-detail-grid.row :label="__('Software')" class="font-medium">{{ $os->software?->name }}</x-detail-grid.row>
                        <x-detail-grid.row :label="__('Version')">{{ $os->version ?: '—' }}</x-detail-grid.row>
                        <x-detail-grid.row :label="__('Sitze')">{{ $os->seats ?: '—' }}</x-detail-grid.row>
                        <x-detail-grid.row :label="__('Läuft ab')">{{ $os->expires_on?->isoFormat('L') ?: '—' }}</x-detail-grid.row>
                    </x-detail-grid>
                @else
                    <x-empty-state compact icon="desktop_access_disabled"
                                   :title="__('Kein Betriebssystem')"
                                   :message="__('Kein Betriebssystem hinterlegt.')" />
                @endif
            </x-card>
        </div>

        {!! app(\App\Plugins\PluginManager::class)->renderSlot('asset-show.aside', $asset) !!}

        {{-- ── Installierte Software ────────────────────────────────────────── --}}
        <x-card :title="__('Installierte Software')" icon="apps" :count="$installations->where('is_operating_system', false)->count()">
            @if ($canEditAsset)
                <x-slot:actions>
                    <x-icon-btn icon="add" tone="primary" size="sm"
                                data-entry-modal-trigger
                                :href="route('assets.software-installations.create', $asset)"
                                show-label>{{ __('Software zuweisen') }}</x-icon-btn>
                </x-slot:actions>
            @endif
            @php $apps = $installations->where('is_operating_system', false); @endphp
            @if ($apps->isEmpty())
                <x-empty-state compact icon="apps"
                               :title="__('Keine Software')"
                               :message="__('Noch keine Software hinterlegt.')" />
            @else
                <x-table>
                    <x-slot:head>
                            <tr>
                                <th>{{ __('Name') }}</th>
                                <th>{{ __('Version') }}</th>
                                <th>{{ __('Sitze') }}</th>
                                <th>{{ __('Installiert') }}</th>
                                <th>{{ __('Läuft ab') }}</th>
                                <th></th>
                            </tr>
                    </x-slot:head>
                            @foreach ($apps as $inst)
                                <tr class="hover">
                                    <td class="font-medium">{{ $inst->software?->name }}<div class="text-xs text-muted">{{ $inst->software?->vendor }}</div></td>
                                    <td>{{ $inst->version ?: '—' }}</td>
                                    <td>{{ $inst->seats ?: '—' }}</td>
                                    <td>{{ $inst->installed_on?->isoFormat('L') ?: '—' }}</td>
                                    <td>{{ $inst->expires_on?->isoFormat('L') ?: '—' }}</td>
                                    <td class="text-right">
                                        @if ($canEditAsset)
                                            <x-action-form :action="route('assets.software-installations.destroy', [$asset, $inst])"
                                                  method="DELETE"
                                                  :confirm="__('Diese Software wirklich entfernen?')"
                                                  :confirm-label="__('Entfernen')">
                                                <x-icon-btn icon="delete" tone="error" size="sm" type="submit" />
                                            </x-action-form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                </x-table>
            @endif
        </x-card>

        {{-- ── Wartungspläne ────────────────────────────────────────────────── --}}
        <x-card :title="__('Wartungspläne')" icon="event_repeat" :count="$maintenancePlans->count()">
            @if ($canManageMaintenance)
                <x-slot:actions>
                    <x-icon-btn icon="add" tone="primary" size="sm"
                                data-entry-modal-trigger
                                :href="route('assets.maintenance-plans.create', $asset)"
                                show-label>{{ __('Plan anlegen') }}</x-icon-btn>
                </x-slot:actions>
            @endif

            @if ($maintenancePlans->isEmpty())
                <x-empty-state compact icon="event_repeat"
                               :title="__('Keine Wartungspläne')"
                               :message="__('Noch keine Wartungspläne hinterlegt.')" />
            @else
                <x-table bare :size="null">
                    <x-slot:head>
                            <tr>
                                <th>{{ __('Plan') }}</th>
                                <th>{{ __('Intervall') }}</th>
                                <th>{{ __('Nächste Fälligkeit') }}</th>
                                <th>{{ __('Letzte Ausführung') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th class="text-end">{{ __('Aktionen') }}</th>
                            </tr>
                    </x-slot:head>
                            @foreach ($maintenancePlans as $plan)
                                @php
                                    $kindValue = $plan->interval_kind instanceof \BackedEnum ? $plan->interval_kind->value : (string) $plan->interval_kind;
                                    $isDue = $plan->isDue();
                                @endphp
                                <tr>
                                    <td>
                                        <div class="font-medium">{{ $plan->label }}</div>
                                        <div class="text-xs text-muted font-mono">{{ $plan->code }}</div>
                                        @if ($plan->is_contractual)
                                            <x-status-badge tone="info" size="xs">{{ __('Vertragspflicht') }}</x-status-badge>
                                        @endif
                                    </td>
                                    <td>{{ $plan->interval_value }} {{ $intervalKindOptions[$kindValue] ?? $kindValue }}</td>
                                    <td>
                                        @if ($plan->next_due_on)
                                            <span class="@if ($isDue) text-error font-semibold @endif">
                                                {{ $plan->next_due_on->fdate() }}
                                            </span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>{{ optional($plan->last_run_at)->fdatetime() ?: '—' }}</td>
                                    <td>
                                        @if (! $plan->is_active)
                                            <x-status-badge tone="ghost">{{ __('pausiert') }}</x-status-badge>
                                        @elseif ($isDue)
                                            <x-status-badge tone="error">{{ __('fällig') }}</x-status-badge>
                                        @else
                                            <x-status-badge tone="success">{{ __('aktiv') }}</x-status-badge>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if ($canManageMaintenance)
                                            <div class="join">
                                                <x-icon-btn tone="ghost" size="xs" icon="edit" class="join-item" data-entry-modal-trigger
                                                            :href="route('assets.maintenance-plans.edit', [$asset, $plan])" :label="__('Bearbeiten')" />
                                                <x-action-form :action="route('assets.maintenance-plans.complete', [$asset, $plan])" class="join-item">
                                                    <x-icon-btn type="submit" tone="ghost" size="xs" icon="check" :label="__('Erledigt')" />
                                                </x-action-form>
                                                <x-action-form :action="route('assets.maintenance-plans.toggle', [$asset, $plan])" class="join-item">
                                                    <x-icon-btn type="submit" tone="ghost" size="xs" :icon="$plan->is_active ? 'pause' : 'play_arrow'" :label="$plan->is_active ? __('Pausieren') : __('Reaktivieren')" />
                                                </x-action-form>
                                                <x-action-form :action="route('assets.maintenance-plans.destroy', [$asset, $plan])" class="join-item"
                                                      method="DELETE"
                                                      :confirm="__('Plan wirklich löschen?')"
                                                      :confirm-label="__('Löschen')">
                                                    <x-icon-btn type="submit" tone="error" size="xs" icon="delete" :label="__('Löschen')" />
                                                </x-action-form>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                </x-table>
            @endif
        </x-card>

        {{-- ── Ausgabe / Rückgabe (Feature 009) ─────────────────────────────── --}}
        <x-card :title="__('Ausgabe / Rückgabe')" icon="swap_horiz">
            @if ($canCheckout && ! $isCheckedOut && ! $isDefectBlocked && empty($activeBlocks) && $asset->isInOperation())
                <x-slot:actions>
                    <x-icon-btn icon="logout" tone="primary" size="sm"
                                data-entry-modal-trigger
                                :href="route('assets.checkout.create', $asset)"
                                show-label>{{ __('Ausgeben') }}</x-icon-btn>
                </x-slot:actions>
            @endif

            @if ($isDefectBlocked && ! $isCheckedOut)
                <div role="alert" class="alert alert-warning mb-3">
                    <x-icon name="lock" />
                    <span>{{ __('Gesperrt wegen Defekt — keine Ausgabe möglich.') }}</span>
                </div>
            @endif

            @if (! empty($activeBlocks) && ! $isCheckedOut)
                {{-- Vollaudit 2026-07 (H2/H3): D12-Sperren sichtbar machen. --}}
                <div role="alert" class="alert alert-warning mb-3">
                    <x-icon name="lock" />
                    <span>
                        {{ __('Gesperrt (:reasons) — keine Ausgabe möglich.', ['reasons' => collect($activeBlocks)->pluck('reason_label')->implode(', ')]) }}
                    </span>
                </div>
            @endif

            @if ($currentAssignment)
                @php
                    $overdue = $currentAssignment->isOverdue();
                    $targetName = $currentAssignment->assignedToUser?->name
                        ?? $currentAssignment->assignedToTeam?->name
                        ?? '—';
                @endphp
                <div class="rounded-lg border {{ $overdue ? 'border-error' : 'border-base-300' }} p-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="space-y-1 text-sm">
                            <div class="font-semibold">{{ __('Aktuell ausgegeben an') }}: {{ $targetName }}</div>
                            <div class="text-base-content/70">
                                {{ __('Seit') }}: {{ optional($currentAssignment->checked_out_at)->fdatetime() }}
                                @if ($currentAssignment->expected_return_at)
                                    · {{ __('Erwartete Rückgabe') }}:
                                    <span class="@if ($overdue) text-error font-semibold @endif">{{ $currentAssignment->expected_return_at->fdatetime() }}</span>
                                    @if ($overdue)
                                        <x-status-badge tone="error" size="sm">{{ __('überfällig') }}</x-status-badge>
                                    @endif
                                @endif
                            </div>
                            @if ($currentAssignment->diaryEntry)
                                <div class="text-base-content/70">{{ __('Auftrag') }}:
                                    <x-order-link :entry="$currentAssignment->diaryEntry" link-class="link link-hover">{{ $currentAssignment->diaryEntry->title ?: ('#' . $currentAssignment->diaryEntry->id) }}</x-order-link>
                                </div>
                            @endif
                            @if ($currentAssignment->condition_out)
                                <div class="text-base-content/70">{{ __('Zustand bei Ausgabe') }}: {{ $currentAssignment->condition_out }}</div>
                            @endif
                        </div>
                        @if ($canCheckout)
                            <x-icon-btn icon="login" tone="success" size="sm" data-entry-modal-trigger
                                        :href="route('assets.checkout.return-form', [$asset, $currentAssignment])" show-label>{{ __('Zurücknehmen') }}</x-icon-btn>
                        @endif
                    </div>
                </div>
            @else
                <x-empty-state compact icon="check_circle"
                               :title="__('Verfügbar')"
                               :message="__('Das Asset ist aktuell nicht ausgegeben.')" />
            @endif

            @if ($assignmentHistory->isNotEmpty())
                <x-table class="mt-4">
                    <x-slot:head>
                            <tr>
                                <th>{{ __('Empfänger') }}</th>
                                <th>{{ __('Ausgegeben') }}</th>
                                <th>{{ __('Zurückgegeben') }}</th>
                                <th>{{ __('Zustand bei Ausgabe') }}</th>
                                <th>{{ __('asset.return.condition_in') }}</th>
                            </tr>
                    </x-slot:head>
                            @foreach ($assignmentHistory as $past)
                                <tr>
                                    <td>{{ $past->assignedToUser?->name ?? $past->assignedToTeam?->name ?? '—' }}</td>
                                    <td>{{ optional($past->checked_out_at)->fdatetime() ?: '—' }}</td>
                                    <td>{{ optional($past->returned_at)->fdatetime() ?: '—' }}</td>
                                    <td>{{ $past->condition_out ?: '—' }}</td>
                                    <td>
                                        {{ $past->condition_in ?: '—' }}
                                        @if ($past->return_note)
                                            <div class="text-xs text-muted">{{ $past->return_note }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                </x-table>
            @endif
        </x-card>

        {{-- ── Defekte / Sperren (Feature 009) ──────────────────────────────── --}}
        <x-card :title="__('Defekte / Sperren')" icon="report" :count="$defects->count()">
            @if ($canManageDefects)
                <x-slot:actions>
                    <x-icon-btn icon="add" tone="error" size="sm"
                                data-entry-modal-trigger
                                :href="route('assets.defects.create', $asset)"
                                show-label>{{ __('Defekt melden') }}</x-icon-btn>
                </x-slot:actions>
            @endif

            @if ($defects->isEmpty())
                <x-empty-state compact icon="verified"
                               :title="__('Keine Defekte')"
                               :message="__('Es liegen keine Defektmeldungen vor.')" />
            @else
                <x-table bare :size="null">
                    <x-slot:head>
                            <tr>
                                <th>{{ __('Titel') }}</th>
                                <th>{{ __('Schweregrad') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th>{{ __('Sperrt') }}</th>
                                <th>{{ __('Gemeldet') }}</th>
                                @if ($canManageDefects)
                                    <th class="text-end">{{ __('Aktionen') }}</th>
                                @endif
                            </tr>
                    </x-slot:head>
                            @foreach ($defects as $defect)
                                <tr>
                                    <td>
                                        <div class="font-medium">{{ $defect->title }}</div>
                                        @if ($defect->description)
                                            <div class="text-xs text-muted">{{ \Illuminate\Support\Str::limit($defect->description, 80) }}</div>
                                        @endif
                                        @if ($defect->attachments->isNotEmpty())
                                            <div class="mt-1 flex flex-wrap gap-1">
                                                @foreach ($defect->attachments as $photo)
                                                    <a href="{{ \App\Http\Controllers\Attachments\AttachmentController::downloadUrl($photo) }}" target="_blank" rel="noopener"
                                                       class="badge badge-ghost badge-sm gap-1" title="{{ $photo->original_name }}">
                                                        <x-icon name="image" class="text-sm" />
                                                        {{ \Illuminate\Support\Str::limit($photo->original_name, 16) }}
                                                    </a>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td><x-status-badge :tone="$defect->severity->tone()" size="sm">{{ $defect->severity->label() }}</x-status-badge></td>
                                    <td><x-status-badge :tone="$defect->status->tone()" size="sm">{{ $defect->status->label() }}</x-status-badge></td>
                                    <td>
                                        @if ($defect->isBlocking())
                                            <x-status-badge tone="error" size="sm">{{ __('gesperrt') }}</x-status-badge>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-base-content/70">{{ $defect->reported_at?->orgTz()->fdate() ?: '—' }}</td>
                                    @if ($canManageDefects)
                                        <td class="text-end">
                                            @if ($defect->status->isOpen())
                                                <div class="join">
                                                    @if ($defect->status === \App\Enums\Asset\DefectStatus::Open)
                                                        <x-action-form :action="route('assets.defects.transition', [$asset, $defect])" class="join-item">
                                                            <input type="hidden" name="action" value="inRepair" />
                                                            <x-icon-btn type="submit" tone="ghost" size="xs" icon="build" :label="__('In Reparatur')" />
                                                        </x-action-form>
                                                    @endif
                                                    <x-icon-btn icon="check"
                                                            :href="route('assets.defects.resolve-form', [$asset, $defect, 'action' => 'resolve'])"
                                                            :label="__('Erledigen')" class="text-success join-item" data-entry-modal-trigger />
                                                    <x-icon-btn icon="delete_forever" tone="error"
                                                            :href="route('assets.defects.resolve-form', [$asset, $defect, 'action' => 'writeOff'])"
                                                            :label="__('Ausbuchen')" class="join-item" data-entry-modal-trigger />
                                                </div>
                                            @else
                                                <span class="text-xs text-muted">{{ $defect->resolved_at?->orgTz()->fdate() }}</span>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                </x-table>
            @endif
        </x-card>

        {{-- ── Aufträge ─────────────────────────────────────────────────────── --}}
        <x-card :title="__('Aufträge')" icon="assignment" :count="$visibleCounts['diary']">
            @if ($diaryEntries->isEmpty())
                <x-empty-state compact icon="assignment"
                               :title="__('Keine Aufträge')"
                               :message="__('Keine verknüpften Aufträge sichtbar.')" />
            @else
                <x-table bare :size="null">
                    <x-slot:head>
                            <tr>
                                <th>{{ __('Titel') }}</th>
                                <th>{{ __('Projekt') }}</th>
                                <th>{{ __('Mitarbeiter') }}</th>
                                <th>{{ __('Start') }}</th>
                            </tr>
                    </x-slot:head>
                            @foreach ($diaryEntries as $entry)
                                <tr>
                                    <td>
                                        <x-order-link :entry="$entry" link-class="link link-hover">{{ $entry->title ?: ('#' . $entry->id) }}</x-order-link>
                                    </td>
                                    <td>{{ $entry->project?->name ?: '—' }}</td>
                                    <td>{{ $entry->user?->name ?: '—' }}</td>
                                    <td>{{ optional($entry->start_at)->fdatetime() ?: '—' }}</td>
                                </tr>
                            @endforeach
                </x-table>
            @endif
        </x-card>

        {{-- ── Protokolle ───────────────────────────────────────────────────── --}}
        <x-card :title="__('Protokolle')" icon="description" :count="$visibleCounts['protocols']" id="asset-protocols" class="scroll-mt-24">
            <x-slot:actions>
                @can('create', \App\Models\Protocol\Protocol::class)
                    <x-icon-btn icon="note_add" size="sm" data-entry-modal-trigger :href="route('protocols.create', ['subject_kind' => 'asset', 'subject' => $asset->sqid])" show-label>{{ __('protocol.title.create') }}</x-icon-btn>
                @endcan
            </x-slot:actions>
            @if ($protocols->isEmpty())
                <x-empty-state compact icon="description"
                               :title="__('Keine Protokolle')"
                               :message="__('Keine verknüpften Protokolle sichtbar.')" />
            @else
                <x-table bare :size="null">
                    <x-slot:head>
                            <tr>
                                <th>{{ __('Titel') }}</th>
                                <th>{{ __('Typ') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th>{{ __('Datum') }}</th>
                            </tr>
                    </x-slot:head>
                            @foreach ($protocols as $protocol)
                                <tr>
                                    <td><a class="link link-hover" href="{{ route('protocols.show', $protocol) }}">{{ $protocol->title }}</a></td>
                                    <td>{{ $protocol->type->label() }}</td>
                                    <td>{{ $protocol->status->label() }}</td>
                                    <td>{{ optional($protocol->occurred_at)->fdatetime() ?: '—' }}</td>
                                </tr>
                            @endforeach
                </x-table>
            @endif
        </x-card>

        {{-- ── Materialeinsatz ──────────────────────────────────────────────── --}}
        <x-card :title="__('Materialeinsatz')" icon="inventory_2" :count="$visibleCounts['material']">
            @if ($materialUsages->isEmpty())
                <x-empty-state compact icon="inventory_2"
                               :title="__('Kein Materialeinsatz')"
                               :message="__('Kein verknüpfter Materialeinsatz sichtbar.')" />
            @else
                <x-table bare :size="null">
                    <x-slot:head>
                            <tr>
                                <th>{{ __('Beschreibung') }}</th>
                                <th>{{ __('Menge') }}</th>
                                <th>{{ __('Nettobetrag') }}</th>
                                <th>{{ __('Stundenzettel') }}</th>
                            </tr>
                    </x-slot:head>
                            @foreach ($materialUsages as $usage)
                                <tr>
                                    <td>{{ $usage->description }}</td>
                                    <td>{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($usage->quantity?->getValue()->toFloat() ?? 0.0), 3, withThousandsSeparator: true) }} {{ $usage->unit }}</td>
                                    <td>{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($usage->line_total_net?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} €</td>
                                    <td>
                                        {{ optional($usage->timesheet?->work_date)->fdate() ?: ($usage->timesheet ? ('#' . $usage->timesheet->id) : '—') }}
                                    </td>
                                </tr>
                            @endforeach
                </x-table>
            @endif
        </x-card>

        {{-- ── Timeline + Anhänge (nebeneinander) ───────────────────────────── --}}
        <div class="grid gap-4 md:grid-cols-2">
            <x-card :title="__('Timeline')" icon="timeline" :count="$timelineEntries->count()">
                @if ($timelineEntries->isEmpty())
                    <x-empty-state compact icon="timeline"
                                   :title="__('Keine Timeline-Einträge')"
                                   :message="__('Keine Timeline-Einträge vorhanden.')" />
                @else
                    <ul class="divide-y divide-base-300">
                        @foreach ($timelineEntries as $event)
                            <li class="flex items-start justify-between gap-3 py-3">
                                <div class="space-y-1">
                                    <div class="text-sm font-semibold">{{ $event['title'] }}</div>
                                    @if ($event['detail'] !== '')
                                        <div class="text-sm text-base-content/80">{{ $event['detail'] }}</div>
                                    @endif
                                </div>
                                <span class="shrink-0 text-xs text-muted">{{ $event['occurred_at_formatted'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            <x-card :title="__('Anhänge')" icon="attach_file" :count="$visibleCounts['attachments']">
                @if ($attachments->isEmpty())
                    <x-empty-state compact icon="attach_file"
                                   :title="__('Keine Anhänge')"
                                   :message="__('Keine verknüpften Anhänge sichtbar.')" />
                @else
                    <ul class="divide-y divide-base-300 text-sm">
                        @foreach ($attachments as $attachment)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <a href="{{ \App\Http\Controllers\Attachments\AttachmentController::downloadUrl($attachment) }}" class="link link-hover truncate">{{ $attachment->original_name }}</a>
                                <span class="text-muted">{{ $attachment->humanSize() }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        {{-- Panels der Module (Feature 182). --}}
        <x-cockpit-panels :subject="$asset" />

        @include('documents._panel', ['documentable' => $asset, 'documentableKind' => 'asset'])

        {{-- Vollaudit 2026-07 (M12): Kommunikationsnotizen am Objekt/Asset (Spec §5). --}}
        @include('communication-notes._panel', ['notable' => $asset, 'notableKind' => 'asset'])

        {{-- Wissensbasis (Feature 011): verknüpfte Artikel + Vorschläge zum Asset --}}
        @include('knowledge._context_card', ['subject' => $asset, 'subjectKind' => 'asset', 'texts' => [(string) $asset->name, (string) ($asset->notes ?? '')]])
    </x-page-shell>
@endsection
