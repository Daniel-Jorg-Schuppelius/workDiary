{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Regeln und Schnellaktionen eines Postfachs (MVP-2089). Jede Regel trägt, wo sie läuft: in workDiary; daneben die Regeln
     beim Anbieter oder ehrlich „nicht verfügbar“. Variablen: $account, $rules (mit owner), $results (Regel → Läufe),
     $editable/$manageable (IDs), $settingsState, $serverRules (null = nicht gelesen), $serverError, $consentAction. --}}

@extends('layouts.app')

@section('title', __('mailclient_rules.rules.title') . ' · ' . $account->name)
@section('nav-title', __('mailclient_rules.rules.title'))

@section('content')
<x-index-page :subtitle="$account->name . ' · ' . $account->email_address" back-route="mailclient.index" :back-label="__('mailclient_rules.rules.back')">
    <x-slot:actions>
        <x-icon-btn icon="rule" tone="primary" size="sm" placement="bar" show-label data-entry-modal-trigger
                    :href="route('mailclient.accounts.rules.create', [$account, 'kind' => \App\Enums\MailClient\MailRuleKind::Rule->value])">{{ __('mailclient_rules.rules.action.add_rule') }}</x-icon-btn>
        <x-icon-btn icon="bolt" size="sm" placement="bar" show-label data-entry-modal-trigger
                    :href="route('mailclient.accounts.rules.create', [$account, 'kind' => \App\Enums\MailClient\MailRuleKind::QuickAction->value])">{{ __('mailclient_rules.rules.action.add_quick') }}</x-icon-btn>
        <x-icon-btn icon="event_busy" size="sm" placement="menu" show-label :href="route('mailclient.accounts.autoreply.show', $account)">{{ __('mailclient_rules.nav.autoreply') }}</x-icon-btn>
        <x-icon-btn icon="supervisor_account" size="sm" placement="menu" show-label :href="route('mailclient.delegations.index')">{{ __('mailclient_rules.nav.delegations') }}</x-icon-btn>
    </x-slot:actions>

    <div role="note" class="alert alert-info alert-soft">
        <x-icon name="info" />
        <span>{{ __('mailclient_rules.rules.hint') }}</span>
    </div>

    <x-table :caption="__('mailclient_rules.rules.workdiary_title')" :empty-title="__('mailclient_rules.rules.empty.title')" :empty-message="__('mailclient_rules.rules.empty.text')" empty-icon="rule">
        <x-slot:head>
            <tr>
                <x-table.th>{{ __('mailclient_rules.rules.column.name') }}</x-table.th>
                <x-table.th>{{ __('mailclient_rules.rules.column.actions_run') }}</x-table.th>
                <x-table.th>{{ __('mailclient_rules.rules.column.state') }}</x-table.th>
                <x-table.th>{{ __('mailclient_rules.rules.column.runs') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('mailclient_rules.rules.column.actions') }}</span></x-table.th>
            </tr>
        </x-slot:head>
        @foreach ($rules as $rule)
            @php
                /** @var \App\Models\MailClient\MailRule $rule */
                $result = $results[$rule->id] ?? null;
                $isOwn = in_array($rule->id, $editable, true);
                $canManage = in_array($rule->id, $manageable, true);
                $lastAt = $result !== null && $result['last_at'] !== null ? \Illuminate\Support\Carbon::parse($result['last_at'], 'UTC') : null;
            @endphp
            <tr class="hover" data-mail-rule="{{ $rule->sqid }}">
                <td>
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1 font-medium"><x-icon :name="$rule->kind->icon()" class="text-muted" />{{ $rule->name }}</span>
                        <x-status-badge tone="ghost" size="xs" outline>{{ $rule->kind->label() }}</x-status-badge>
                        <x-status-badge tone="info" size="xs" outline :title="__('mailclient_rules.rules.badge.workdiary_hint')" data-mail-rule-runs-at="workdiary">{{ __('mailclient_rules.rules.badge.workdiary') }}</x-status-badge>
                        @unless ($isOwn)
                            <span class="text-muted text-sm">{{ __('mailclient_rules.rules.owner', ['name' => $rule->owner?->name ?? '—']) }}</span>
                        @endunless
                    </span>
                </td>
                <td class="text-sm">
                    {{ collect((array) $rule->actions)->map(static fn ($a) => \App\Enums\MailClient\MailRuleActionType::tryFrom((string) ($a['type'] ?? ''))?->label())->filter()->implode(', ') }}
                </td>
                <td class="whitespace-nowrap">
                    <x-status-badge size="sm" :tone="$rule->is_active ? 'success' : 'ghost'">{{ __('mailclient_rules.rules.state.' . ($rule->is_active ? 'active' : 'inactive')) }}</x-status-badge>
                    @if ($rule->is_final)
                        <x-status-badge size="xs" tone="ghost" outline :title="__('mailclient_rules.rules.badge.final_hint')">{{ __('mailclient_rules.rules.badge.final') }}</x-status-badge>
                    @endif
                </td>
                <td class="text-sm">
                    @if ($result === null)
                        <span class="text-muted">{{ __('mailclient_rules.rules.never_run') }}</span>
                    @else
                        <span class="tabular-nums">{{ __('mailclient_rules.rules.run_summary', ['runs' => $result['runs'], 'failures' => $result['failures']]) }}</span>
                        @if ($lastAt !== null)
                            <span class="text-muted">· {{ $lastAt->orgTz()->fdatetime() }}</span>
                        @endif
                        @if ($result['last_error'] !== null)
                            <span class="block text-error">{{ \App\Http\Controllers\MailClient\MailRuleController::errorText($result['last_error']) }}</span>
                        @endif
                    @endif
                </td>
                <td class="text-right whitespace-nowrap">
                    <div class="flex items-center justify-end gap-1">
                        @if ($isOwn)
                            @if ($rule->kind === \App\Enums\MailClient\MailRuleKind::Rule)
                                <x-icon-btn icon="preview" size="xs" data-entry-modal-trigger :href="route('mailclient.rules.preview', $rule)"
                                            :label="__('mailclient_rules.rules.action.preview', ['name' => $rule->name])" />
                            @endif
                            <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('mailclient.rules.edit', $rule)"
                                        :label="__('mailclient_rules.rules.action.edit', ['name' => $rule->name])" />
                        @endif
                        @if ($canManage && ($isOwn || $rule->is_active))
                            <x-action-form :action="route('mailclient.rules.toggle', $rule)">
                                <input type="hidden" name="active" value="{{ $rule->is_active ? '0' : '1' }}">
                                <x-icon-btn :icon="$rule->is_active ? 'pause_circle' : 'play_circle'" size="xs" type="submit"
                                            :label="__('mailclient_rules.rules.action.' . ($rule->is_active ? 'deactivate' : 'activate'), ['name' => $rule->name])" />
                            </x-action-form>
                        @endif
                        @if ($canManage)
                            <x-action-form :action="route('mailclient.rules.destroy', $rule)" method="DELETE"
                                           :confirm="__('mailclient_rules.rules.confirm.delete', ['name' => $rule->name])" confirm-icon="delete" confirm-tone="error"
                                           :confirm-label="__('mailclient_rules.rules.action.delete_short')">
                                <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :label="__('mailclient_rules.rules.action.delete', ['name' => $rule->name])" />
                            </x-action-form>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-table>

    <x-card as="section" :title="__('mailclient_rules.server.title')" icon="cloud" :aria-label="__('mailclient_rules.server.title')" data-mail-server-rules="{{ $settingsState->value }}">
        <x-slot:actions>
            <x-status-badge size="xs" :tone="$settingsState->tone()" outline>{{ $settingsState->label() }}</x-status-badge>
        </x-slot:actions>
        <div class="flex flex-col gap-3">
            @if ($settingsState === \App\Enums\MailClient\MailMailboxSettingsState::Unsupported)
                <p class="text-sm text-muted">{{ __('mailclient_rules.server.unsupported.' . ($account->isPersonal() ? 'provider' : 'shared')) }}</p>
            @elseif ($settingsState === \App\Enums\MailClient\MailMailboxSettingsState::ConsentRequired)
                <p class="text-sm text-muted">{{ __('mailclient_rules.server.consent_hint') }}</p>
                @if ($consentAction !== null)
                    <div>
                        <x-action-form :action="$consentAction">
                            <x-icon-btn icon="verified_user" tone="primary" size="sm" type="submit" show-label>{{ __('mailclient_rules.server.action.consent') }}</x-icon-btn>
                        </x-action-form>
                    </div>
                @endif
            @elseif ($serverError !== null)
                <p class="text-sm text-error">{{ __('mailclient_rules.server.error', ['error' => $serverError]) }}</p>
            @elseif ($serverRules === [] || $serverRules === null)
                <x-empty-state compact icon="cloud_off" :title="__('mailclient_rules.server.empty')" />
            @else
                <p class="text-sm text-muted">{{ __('mailclient_rules.server.readonly_hint') }}</p>
                <x-table bare :caption="__('mailclient_rules.server.title')">
                    <x-slot:head>
                        <tr>
                            <x-table.th>{{ __('mailclient_rules.rules.column.name') }}</x-table.th>
                            <x-table.th>{{ __('mailclient_rules.rules.column.state') }}</x-table.th>
                        </tr>
                    </x-slot:head>
                    @foreach ($serverRules as $serverRule)
                        <tr data-mail-server-rule>
                            <td>
                                <span class="flex flex-wrap items-center gap-2">
                                    {{ $serverRule->name !== '' ? $serverRule->name : __('mailclient_rules.server.unnamed') }}
                                    <x-status-badge tone="secondary" size="xs" outline data-mail-rule-runs-at="provider">{{ __('mailclient_rules.rules.badge.provider') }}</x-status-badge>
                                </span>
                            </td>
                            <td class="whitespace-nowrap">
                                <x-status-badge size="sm" :tone="$serverRule->hasError ? 'error' : ($serverRule->isEnabled ? 'success' : 'ghost')">{{ __('mailclient_rules.server.state.' . ($serverRule->hasError ? 'error' : ($serverRule->isEnabled ? 'active' : 'inactive'))) }}</x-status-badge>
                            </td>
                        </tr>
                    @endforeach
                </x-table>
            @endif
        </div>
    </x-card>
</x-index-page>
@endsection
