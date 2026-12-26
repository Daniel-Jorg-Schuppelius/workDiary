{{--
  Created on   : Tue Jun 30 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : inbox.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', __('Zuordnungs-Inbox'))
@section('nav-title', __('Zuordnungs-Inbox'))

@php
    use App\Models\Integration\IntegrationInboxItem;

    $caseLabels = [
        IntegrationInboxItem::CASE_UNMATCHED => __('Nicht zugeordnet'),
        IntegrationInboxItem::CASE_CONFLICT  => __('Feld-Konflikt'),
        IntegrationInboxItem::CASE_AMBIGUOUS => __('Mehrdeutig'),
    ];
    $statusLabels = \App\Enums\Integration\IntegrationInboxStatus::options();
@endphp

@section('content')
<x-index-page :subtitle="__('Eingegangene Importe, die nicht automatisch zugeordnet werden konnten. Pro Eintrag entscheiden Sie: einem bestehenden Datensatz zuordnen, neu anlegen oder verwerfen — nichts wird blind angelegt.')">
    <x-slot:actions>
        <x-button tone="outline" :href="route('admin.integration.mappings.index')">{{ __('Zuordnungen verwalten') }}</x-button>
        <form method="GET" action="{{ route('admin.integration.inbox') }}" class="flex flex-nowrap items-center gap-2">
            <select name="status" class="select select-sm select-bordered" data-autosubmit>
                @foreach ($statusLabels as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
                <option value="all" @selected($filters['status'] === 'all')>{{ __('Alle') }}</option>
            </select>
            <select name="case" class="select select-sm select-bordered" data-autosubmit>
                <option value="all" @selected($filters['case'] === 'all')>{{ __('Alle Typen') }}</option>
                @foreach ($caseLabels as $value => $label)
                    <option value="{{ $value }}" @selected($filters['case'] === $value)>{{ $label }}</option>
                @endforeach
                <option value="ownership" @selected($filters['case'] === 'ownership')>{{ __('integration.ownership.badge') }}</option>
                <option value="outbox" @selected($filters['case'] === 'outbox')>{{ __('integration.outbox.badge') }}</option>
            </select>
            {{-- Quelle wird über die Tabs unter dem Kopf gewählt; der aktive
                 Tab bleibt beim Umschalten der übrigen Filter erhalten. --}}
            @if ($filters['plugin'] !== 'all')
                <input type="hidden" name="plugin" value="{{ $filters['plugin'] }}">
            @endif
            <select name="target" class="select select-sm select-bordered" data-autosubmit>
                <option value="all" @selected($filters['target'] === 'all')>{{ __('Alle Entitäten') }}</option>
                @foreach ($targets as $type => $label)
                    <option value="{{ $type }}" @selected($filters['target'] === $type)>{{ $label }}</option>
                @endforeach
            </select>
            {{-- Grenzt die „Zuordnen"-Auswahllisten serverseitig ein (Enter lädt
                 neu) — nötig, sobald ein Ziel-Typ die Options-Obergrenze reißt. --}}
            <input aria-label="{{ __('Zuordnungs-Auswahl suchen …') }}" type="search" name="target_search" maxlength="190"
                   value="{{ $filters['target_search'] }}"
                   placeholder="{{ __('Zuordnungs-Auswahl suchen …') }}"
                   class="input input-sm input-bordered w-44">
        </form>
    </x-slot:actions>

    @php $customerOptions = $assignTargets[\App\Support\MorphMap::alias(\App\Models\Customer\Customer::class)] ?? []; @endphp

    {{-- Quellen-Tabs: eine Ansicht je Plugin (Toggl, FritzBox, …), Zähler =
         offene Einzel-Items der Quelle (Gruppen hängen an eigenen Zählern). --}}
    @if ($plugins !== [])
        {{-- Nur Nicht-Default-Filter wandern in die Tab-Links: status hat
             Default „open" (auch „all" ist dort eine echte Wahl!), case/target
             haben Default „all". --}}
        @php
            $tabParams = array_filter([
                'status' => $filters['status'] !== \App\Enums\Integration\IntegrationInboxStatus::Open->value ? $filters['status'] : null,
                'case' => $filters['case'] !== 'all' ? $filters['case'] : null,
                'target' => $filters['target'] !== 'all' ? $filters['target'] : null,
                'target_search' => $filters['target_search'] !== '' ? $filters['target_search'] : null,
            ], fn(?string $v): bool => $v !== null && $v !== '');
        @endphp
        {{-- shrink-0: die Page-Shell ist eine höhenbegrenzte Flex-Spalte —
             ohne shrink-0 wird die Tab-Leiste vertikal gestaucht (vgl.
             projects/show). --}}
        <div role="tablist" class="tabs tabs-box mb-4 w-full shrink-0 flex-nowrap overflow-x-auto">
            <a role="tab"
               href="{{ route('admin.integration.inbox', $tabParams) }}"
               class="tab whitespace-nowrap {{ $filters['plugin'] === 'all' ? 'tab-active' : '' }}">{{ __('Alle Quellen') }}</a>
            @foreach ($plugins as $p)
                <a role="tab"
                   href="{{ route('admin.integration.inbox', array_merge($tabParams, ['plugin' => $p])) }}"
                   class="tab whitespace-nowrap gap-1.5 {{ $filters['plugin'] === $p ? 'tab-active' : '' }}">
                    {{ $pluginNames[$p] ?? $p }}
                    @if (($pluginOpenCounts[$p] ?? 0) > 0)
                        <x-status-badge tone="warning" size="xs" class="tabular-nums">{{ $pluginOpenCounts[$p] }}</x-status-badge>
                    @endif
                </a>
            @endforeach
        </div>
    @endif

    @if (($assignTargetsTruncated ?? []) !== [])
        <div role="alert" class="alert alert-warning mb-4 text-sm">
            {{ __('Einige Zuordnungslisten sind auf :max Einträge gekürzt — das Suchfeld oben rechts grenzt die Auswahl ein.', ['max' => 1000]) }}
        </div>
    @endif

    <x-validation-errors class="mb-4" />

    @if (! $groups->isEmpty())
        <div class="mb-4 space-y-4">
            <h3 class="text-sm font-semibold text-base-content/70">{{ __('Zeit-Import-Gruppen') }}</h3>
            @foreach ($groups as $g)
                @php $form = $g['form'] ?? 'customer_project'; @endphp
                <x-card>
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <x-status-badge tone="info">{{ $pluginNames[$g['plugin_id']] ?? $g['plugin_id'] }}</x-status-badge>
                        @if ($form === 'asset')
                            <span class="font-semibold">{{ $g['alias'] ?: $g['remote_id'] }}</span>
                            <span class="text-sm text-muted">· {{ $g['provider'] }}</span>
                        @elseif ($form === 'calendar_series')
                            <span class="font-semibold">{{ __('Serie') }}: {{ $g['title'] }}</span>
                        @elseif ($form === 'b2b_order')
                            <span class="font-semibold">{{ __('Bestellung') }} {{ $g['order_id'] }}</span>
                            <span class="text-sm text-muted">· {{ $g['customer_name'] ?? $g['buyer_name'] }}</span>
                            <x-status-badge tone="plain" outline>{{ $g['source'] }}</x-status-badge>
                        @elseif ($form === 'phone_number')
                            <span class="font-semibold">{{ $g['number'] }}</span>
                            @if ($g['name'] ?? null)<span class="text-sm text-muted">· {{ $g['name'] }}</span>@endif
                            @foreach (($g['contact_sources'] ?? []) as $contactSource)
                                <x-status-badge tone="info" title="{{ __('Treffer aus einem externen Kontaktverzeichnis') }}">{{ $contactSource }}</x-status-badge>
                            @endforeach
                            @if ($g['shared'])<x-status-badge tone="plain" outline
                                    title="{{ __('Geteilte Nummer — Zuordnung gilt nur für diesen Anruf') }}">{{ __('geteilt') }}</x-status-badge>@endif
                        @elseif ($form === 'user')
                            <span class="font-semibold">{{ ($g['user_email'] ?? null) ? __('Unbekannter Benutzer: :email', ['email' => $g['user_email']]) : __('Einträge ohne Benutzersignal') }}</span>
                            @if ($g['workspace_name'] ?? null)<x-status-badge tone="plain" outline title="{{ __('Workspace') }}">{{ $g['workspace_name'] }}</x-status-badge>@endif
                        @else
                            <span class="font-semibold">{{ $g['project_name'] ?: __('(ohne Projekt)') }}</span>
                            @if ($g['client_name'] ?? null)<span class="text-sm text-muted">· {{ $g['client_name'] }}</span>@endif
                            @if ($g['workspace_name'] ?? null)<x-status-badge tone="plain" outline title="{{ __('Workspace') }}">{{ $g['workspace_name'] }}</x-status-badge>@endif
                        @endif
                        <span class="ml-auto text-xs text-muted">
                            @if ($form === 'b2b_order')
                                {{ trans_choice(':count Position|:count Positionen', $g['count'], ['count' => $g['count']]) }}@if (($g['unmatched'] ?? 0) > 0) · <span class="text-warning">{{ __(':count ohne Artikel', ['count' => $g['unmatched']]) }}</span>@endif @if ($g['total'] ?? null) · {{ $g['total'] }}@endif
                            @else
                                {{ trans_choice(':count Eintrag|:count Einträge', $g['count'], ['count' => $g['count']]) }} · {{ $g['minutes'] }} {{ __('Min') }}
                            @endif
                        </span>
                    </div>

                    @if ($g['incomplete'] ?? false)
                        <p class="mb-3 text-sm text-warning">{{ __('integration.calendar.series_incomplete') }}</p>
                    @endif

                    {{-- Vorschau der Einträge hinter der Gruppe: was genau wird hier gebucht? --}}
                    @if (! empty($g['entries']))
                        @php $tz = \App\Support\Tz::current(); @endphp
                        <details class="mb-3">
                            <summary class="cursor-pointer text-xs font-medium text-muted">{{ __('Einträge anzeigen') }}</summary>
                            <div class="mt-2">
                                <x-table :bare="true" size="xs">
                                    <x-slot:head>
                                        <tr>
                                            <th>{{ __('Datum') }}</th>
                                            <th>{{ __('Zeit') }}</th>
                                            <th class="text-right">{{ __('Min') }}</th>
                                            <th>{{ __('Beschreibung') }}</th>
                                            <th>{{ __('Benutzer') }}</th>
                                        </tr>
                                    </x-slot:head>
                                        @foreach ($g['entries'] as $e)
                                            @php
                                                $entryStart = $e['started_at'] ? \Carbon\CarbonImmutable::parse($e['started_at'])->setTimezone($tz) : null;
                                                $entryEnd = $e['ended_at'] ? \Carbon\CarbonImmutable::parse($e['ended_at'])->setTimezone($tz) : null;
                                            @endphp
                                            <tr>
                                                <td class="whitespace-nowrap">{{ $entryStart?->format('d.m.Y') ?? '—' }}</td>
                                                <td class="whitespace-nowrap">{{ $entryStart?->format('H:i') }}–{{ $entryEnd?->format('H:i') }}</td>
                                                <td class="text-right">{{ $e['minutes'] }}</td>
                                                <td>{{ $e['description'] ?? '—' }}</td>
                                                <td class="text-xs text-muted">{{ $e['user_email'] ?? '—' }}</td>
                                            </tr>
                                        @endforeach
                                </x-table>
                                @if (($g['entries_more'] ?? 0) > 0)
                                    <p class="mt-1 text-xs text-muted">{{ __('… und :count weitere', ['count' => $g['entries_more']]) }}</p>
                                @endif
                            </div>
                        </details>
                    @endif

                    @php $dismissFormId = 'dismiss-group-' . $loop->index; @endphp
                    @if ($form === 'asset')
                        {{-- Fernwartung: unbekanntes Gerät an ein bestehendes Asset binden --}}
                        <form method="POST" action="{{ route('admin.integration.inbox.group.book') }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <input type="hidden" name="plugin" value="{{ $g['plugin_id'] }}">
                            <input type="hidden" name="group_key" value="{{ $g['group_key'] }}">
                            <select name="asset" required class="select select-sm select-bordered">
                                <option value="">{{ __('… Gerät auswählen') }}</option>
                                @foreach (($assignTargets[\App\Support\MorphMap::alias(\App\Models\Asset\Asset::class)] ?? []) as $sqid => $label)
                                    <option value="{{ $sqid }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            {{-- Aktionen rechtsbündig, Primär-Aktion ganz rechts — wie auf
                                 den übrigen Kacheln (customer_project, Einzel-Items). --}}
                            <div class="ms-auto flex flex-wrap items-center justify-end gap-2">
                                @if (($g['manage'] ?? null) instanceof \App\Support\Ui\UiAction)
                                    <x-button :href="$g['manage']->url" tone="ghost">{{ $g['manage']->label }}</x-button>
                                @endif
                                <x-button type="submit" tone="ghost" form="{{ $dismissFormId }}">{{ __('Gruppe verwerfen') }}</x-button>
                                <x-button type="submit">{{ __('An Gerät binden & buchen') }}</x-button>
                            </div>
                        </form>
                    @elseif ($form === 'phone_number')
                        {{-- FritzBox: unbekannte Rufnummer einem Kunden/Endkunden zuordnen.
                             „Merken" lernt die Nummer dauerhaft; „geteilte Nummer" schaltet auf
                             Einzelzuordnung je Anruf (Dienstleister-Hotline im Kundenauftrag);
                             „ignorieren" filtert die Nummer künftig komplett (privat/Spam). --}}
                        <form method="POST" action="{{ route('admin.integration.inbox.group.book') }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <input type="hidden" name="plugin" value="{{ $g['plugin_id'] }}">
                            <input type="hidden" name="group_key" value="{{ $g['group_key'] }}">
                            <select name="customer" class="select select-sm select-bordered">
                                <option value="">{{ __('… Kunde auswählen') }}</option>
                                @foreach ($customerOptions as $sqid => $label)
                                    <option value="{{ $sqid }}" @selected(($g['suggested_customer_sqid'] ?? null) === $sqid)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <select name="foreign_customer" class="select select-sm select-bordered">
                                <option value="">{{ __('… oder Endkunde (optional)') }}</option>
                                @foreach ($foreignCustomers as $fcGroup)
                                    <optgroup label="{{ $fcGroup['label'] }}">
                                        @foreach ($fcGroup['foreigns'] as $fc)
                                            <option value="{{ $fc['sqid'] }}" @selected(($g['suggested_foreign_sqid'] ?? null) === $fc['sqid'])>{{ $fc['name'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            @if (! $g['shared'])
                                <label class="label cursor-pointer gap-2 py-1">
                                    <input type="hidden" name="remember" value="0">
                                    <input type="checkbox" name="remember" value="1" checked class="checkbox checkbox-sm">
                                    <span class="text-sm">{{ __('Nummer dauerhaft merken') }}</span>
                                </label>
                            @endif
                            {{-- Aktionen rechtsbündig, Primär-Aktion ganz rechts — wie auf
                                 den übrigen Kacheln (customer_project, Einzel-Items). --}}
                            <div class="ms-auto flex flex-wrap items-center justify-end gap-2">
                                @if (! $g['shared'])
                                    <x-button type="submit" tone="ghost" name="action" value="ignore" data-confirm-dialog
                                            data-confirm-message="{{ __('Diese Nummer dauerhaft ignorieren? Künftige Anrufe werden nicht mehr importiert.') }}">{{ __('Nummer ignorieren') }}</x-button>
                                @endif
                                <x-button type="submit" tone="ghost" form="{{ $dismissFormId }}"
                                        title="{{ __('Nur diese Anrufe verwerfen — die Nummer taucht beim nächsten Import wieder auf.') }}">{{ __('Gruppe verwerfen') }}</x-button>
                                @if (! $g['shared'])
                                    <x-button type="submit" tone="outline" name="action" value="shared"
                                            title="{{ __('Künftige Anrufe dieser Nummer landen einzeln zur Zuordnung in der Inbox (z. B. Dienstleister-Hotline im Kundenauftrag).') }}">{{ __('Geteilte Nummer') }}</x-button>
                                @endif
                                <x-button type="submit" name="action" value="assign">{{ __('Zuordnen & buchen') }}</x-button>
                            </div>
                        </form>
                    @elseif ($form === 'user')
                        {{-- Benutzer-Zuordnungsfall (MVP-509): Projekt je Eintrag bekannt,
                             nur der Quell-Benutzer fehlt. Die Wahl wird als E-Mail-Zuordnung
                             gemerkt — Folgeimporte buchen dann automatisch richtig. --}}
                        <form method="POST" action="{{ route('admin.integration.inbox.group.book') }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <input type="hidden" name="plugin" value="{{ $g['plugin_id'] }}">
                            <input type="hidden" name="group_key" value="{{ $g['group_key'] }}">
                            <select name="user" required class="select select-sm select-bordered">
                                <option value="">{{ __('… Benutzer auswählen') }}</option>
                                @foreach ($orgUsers as $sqid => $name)
                                    <option value="{{ $sqid }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            <p class="w-full text-xs text-muted md:w-auto">{{ __('Die Zuordnung wird gemerkt; künftige Importe buchen diese Quell-E-Mail automatisch auf den gewählten Benutzer.') }}</p>
                            <div class="ms-auto flex flex-wrap items-center justify-end gap-2">
                                <x-button type="submit" tone="ghost" form="{{ $dismissFormId }}">{{ __('Gruppe verwerfen') }}</x-button>
                                <x-button type="submit">{{ __('Benutzer zuordnen und buchen') }}</x-button>
                            </div>
                        </form>
                    @elseif ($form === 'calendar_series')
                        {{-- Serie aus dem Kalender-Rückimport (MVP-977): alle offenen Vorkommen als Termine. --}}
                        <form method="POST" action="{{ route('admin.integration.inbox.group.book') }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <input type="hidden" name="plugin" value="{{ $g['plugin_id'] }}">
                            <input type="hidden" name="group_key" value="{{ $g['group_key'] }}">
                            <div class="ms-auto flex flex-wrap items-center justify-end gap-2">
                                <x-button type="submit" form="{{ $dismissFormId }}" tone="ghost" size="sm">{{ __('Gruppe verwerfen') }}</x-button>
                                <x-button type="submit" tone="primary" size="sm">{{ __('Alle als Termine anlegen') }}</x-button>
                            </div>
                        </form>
                    @elseif ($form === 'b2b_order')
                        {{-- openTRANS-Bestellung (Feature 099): Kunde bestätigen/wählen,
                             die Buchung erzeugt den Auftrag (DiaryEntry). --}}
                        <form method="POST" action="{{ route('admin.integration.inbox.group.book') }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <input type="hidden" name="plugin" value="{{ $g['plugin_id'] }}">
                            <input type="hidden" name="group_key" value="{{ $g['group_key'] }}">
                            <select name="customer" class="select select-sm select-bordered" @if (! ($g['customer_sqid'] ?? null)) required @endif>
                                <option value="">{{ ($g['customer_name'] ?? null) ? __('Zugeordnet: :name', ['name' => $g['customer_name']]) : __('… Kunde auswählen') }}</option>
                                @foreach (($assignTargets[\App\Support\MorphMap::alias(\App\Models\Customer\Customer::class)] ?? []) as $sqid => $label)
                                    <option value="{{ $sqid }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            {{-- Aktionen rechtsbündig, Primär-Aktion ganz rechts — wie auf
                                 den übrigen Kacheln (customer_project, Einzel-Items). --}}
                            <div class="ms-auto flex flex-wrap items-center justify-end gap-2">
                                <x-button type="submit" tone="ghost" form="{{ $dismissFormId }}">{{ __('Gruppe verwerfen') }}</x-button>
                                <x-button type="submit">{{ __('Als Auftrag buchen') }}</x-button>
                            </div>
                        </form>
                    @else
                    <form method="POST" action="{{ route('admin.integration.inbox.group.book') }}" class="grid gap-3 {{ $form === 'customer_project' ? 'md:grid-cols-3' : 'md:grid-cols-2' }}"
                          @if ($form === 'customer_project') data-customer-filter @endif>
                        @csrf
                        <input type="hidden" name="plugin" value="{{ $g['plugin_id'] }}">
                        <input type="hidden" name="group_key" value="{{ $g['group_key'] }}">

                        @if ($form === 'customer_project')
                        {{-- Ohne Client (leerer Client-Name) ist der Eintrag typisch ein internes
                             Firmenprojekt → „Intern" als Default. Sonst: bestehender Kunde nur bei
                             Vorschlag vorgewählt, andernfalls „neu" (Feld ist vorbefüllt). --}}
                        @php
                            $noClient = trim((string) ($g['client_name'] ?? '')) === '';
                            $suggestedCustomer = $g['suggested_customer_sqid'] ?? null;
                        @endphp
                        <fieldset class="rounded-box border border-base-300 p-3">
                            <legend class="px-1 text-xs font-semibold">{{ __('Kunde') }}</legend>
                            <label class="label cursor-pointer justify-start gap-2 py-1" data-radio-activate>
                                <input type="radio" name="customer_mode" value="existing" class="radio radio-sm" @checked(!$noClient && $suggestedCustomer !== null)>
                                <select name="customer" class="select select-sm select-bordered w-full">
                                    <option value="">{{ __('… auswählen') }}</option>
                                    @foreach ($customerOptions as $sqid => $label)
                                        <option value="{{ $sqid }}" @selected($suggestedCustomer === $sqid)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="label cursor-pointer justify-start gap-2 py-1" data-radio-activate>
                                <input type="radio" name="customer_mode" value="new" class="radio radio-sm" @checked(!$noClient && $suggestedCustomer === null)>
                                <input type="text" name="new_customer_name" class="input input-sm input-bordered w-full"
                                       placeholder="{{ __('neuer Kunde') }}" value="{{ $g['client_name'] ?? '' }}">
                            </label>
                            <label class="label cursor-pointer justify-start gap-2 py-1">
                                <input type="radio" name="customer_mode" value="internal" class="radio radio-sm" @checked($noClient)>
                                <span class="text-sm">{{ __('Intern (ohne Kunde)') }}</span>
                            </label>
                        </fieldset>

                        {{-- Endkunden-Ebene: der Import-Client ist ein Kunde des Kunden
                             (Fremdkunde) — Projekte hängen dann an der Firma und verweisen
                             auf ihren Endkunden. --}}
                        @php $suggestedForeign = $g['suggested_foreign_sqid'] ?? null; @endphp
                        <fieldset class="rounded-box border border-base-300 p-3">
                            <legend class="px-1 text-xs font-semibold">{{ __('Fremdkunde (Endkunde, optional)') }}</legend>
                            {{-- Wird per JS gefüllt, sobald der gewählte Kunde Endkunden hat. --}}
                            <p class="text-xs text-info" data-foreign-hint hidden
                               data-hint-template="{{ __('Endkunden vorhanden: :count') }}"></p>
                            <label class="label cursor-pointer justify-start gap-2 py-1">
                                <input type="radio" name="foreign_mode" value="none" class="radio radio-sm" @checked($suggestedForeign === null)>
                                <span class="text-sm">{{ __('Kein Fremdkunde') }}</span>
                            </label>
                            <label class="label cursor-pointer justify-start gap-2 py-1" data-radio-activate>
                                <input type="radio" name="foreign_mode" value="existing" class="radio radio-sm" @checked($suggestedForeign !== null)>
                                <select name="foreign_customer" class="select select-sm select-bordered w-full">
                                    <option value="">{{ __('… auswählen') }}</option>
                                    @foreach ($foreignCustomers as $fcGroup)
                                        <optgroup label="{{ $fcGroup['label'] }}" data-customer="{{ $fcGroup['customer_sqid'] }}">
                                            @foreach ($fcGroup['foreigns'] as $fc)
                                                <option value="{{ $fc['sqid'] }}" @selected($suggestedForeign === $fc['sqid'])>{{ $fc['name'] }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                            </label>
                            <label class="label cursor-pointer justify-start gap-2 py-1" data-radio-activate>
                                <input type="radio" name="foreign_mode" value="new" class="radio radio-sm">
                                <input type="text" name="new_foreign_customer_name" class="input input-sm input-bordered w-full"
                                       placeholder="{{ __('neuer Fremdkunde') }}" value="{{ $g['client_name'] ?? '' }}">
                            </label>
                        </fieldset>
                        @endif

                        {{-- Bestehendes Projekt nur bei Vorschlag vorgewählt — sonst „neu"
                             (Feld ist mit dem Import-Projektnamen vorbefüllt). --}}
                        @php $suggestedProject = $g['suggested_project_sqid'] ?? null; @endphp
                        <fieldset class="rounded-box border border-base-300 p-3 @if (($g['form'] ?? '') !== 'customer_project') md:col-span-2 @endif">
                            <legend class="px-1 text-xs font-semibold">{{ __('Projekt') }}</legend>
                            <label class="label cursor-pointer justify-start gap-2 py-1" data-radio-activate>
                                <input type="radio" name="project_mode" value="existing" class="radio radio-sm" @checked($suggestedProject !== null)>
                                <select name="project" class="select select-sm select-bordered w-full">
                                    <option value="">{{ __('… auswählen') }}</option>
                                    {{-- Projekt-Dropdowns immer über die Komponente; data-customer/
                                         data-foreign speisen den Inbox-Kundenfilter (app.js). --}}
                                    <x-project-options :projects="$projects" :selected="(string) ($suggestedProject ?? '')" :data-customer="true" :data-foreign="true" />
                                </select>
                            </label>
                            <label class="label cursor-pointer justify-start gap-2 py-1" data-radio-activate>
                                <input type="radio" name="project_mode" value="new" class="radio radio-sm" @checked($suggestedProject === null)>
                                <input type="text" name="new_project_name" class="input input-sm input-bordered w-full"
                                       placeholder="{{ __('neues Projekt') }}" value="{{ $g['project_name'] }}">
                            </label>
                        </fieldset>

                        <div class="md:col-span-full flex justify-end gap-2">
                            <x-button type="submit" tone="ghost" form="{{ $dismissFormId }}">{{ __('Gruppe verwerfen') }}</x-button>
                            <x-button type="submit">{{ __('Gruppe buchen') }}</x-button>
                        </div>
                    </form>
                    @endif
                    {{-- Unsichtbares Verwerfen-Form; die Buttons in den Aktionszeilen
                         referenzieren es per form-Attribut. --}}
                    <form method="POST" action="{{ route('admin.integration.inbox.group.dismiss') }}" id="{{ $dismissFormId }}" class="hidden"
                          data-confirm-dialog data-confirm-message="{{ __('Diese Gruppe verwerfen?') }}">
                        @csrf
                        <input type="hidden" name="plugin" value="{{ $g['plugin_id'] }}">
                        <input type="hidden" name="group_key" value="{{ $g['group_key'] }}">
                    </form>
                </x-card>
            @endforeach
        </div>
    @endif

    @if ($items->isEmpty())
        @if ($groups->isEmpty())
            <x-empty-state icon="inbox" :title="__('Keine Einträge im gewählten Filter.')" tone="success" framed />
        @endif
    @else
        <div class="space-y-4">
            @foreach ($items as $item)
                @php
                    $diff = $item->diff_fields ?? [];
                    $candidates = $item->candidate_ids ?? [];
                    // Outbox-Fälle ohne Subjekt tragen die Operation als Zieltyp — kein Badge.
                    $targetLabel = $targets[$item->target_type]
                        ?? (\App\Support\MorphMap::classFor($item->target_type) !== null ? \App\Support\EntityType::label($item->target_type) : null);
                @endphp
                <x-card>
                    <div class="mb-2 flex flex-wrap items-center gap-2">
                        @php
                            $caseTone = match ($item->case_type) {
                                IntegrationInboxItem::CASE_CONFLICT => 'warning',
                                IntegrationInboxItem::CASE_AMBIGUOUS => 'info',
                                default => 'ghost',
                            };
                        @endphp
                        @php $ownership = $item->ownershipMarker(); @endphp
                        @if ($ownership !== null)
                            <x-status-badge tone="warning" icon="lock">{{ __('integration.ownership.badge') }}</x-status-badge>
                        @elseif ($item->isOutboxFailure())
                            <x-status-badge tone="error" icon="sync_problem">{{ __('integration.outbox.badge') }}</x-status-badge>
                        @else
                            <x-status-badge :tone="$caseTone">{{ $caseLabels[$item->case_type] ?? $item->case_type }}</x-status-badge>
                        @endif
                        <x-status-badge tone="plain" outline>{{ $pluginNames[$item->plugin_id] ?? $item->plugin_id }}</x-status-badge>
                        @if ($targetLabel !== null)
                            <x-status-badge tone="plain" outline>{{ $targetLabel }}</x-status-badge>
                        @endif
                        @unless ($item->isOpen())
                            <x-status-badge tone="success">{{ $item->status->label() }}</x-status-badge>
                        @endunless
                        <span class="ml-auto text-xs text-muted">{{ $item->created_at?->fdatetime() }}</span>
                    </div>

                    <div class="mb-3">
                        <div class="font-semibold">{{ $item->displayTitleText($pluginNames[$item->plugin_id] ?? null) ?: __('(ohne Titel)') }}</div>
                        @if ($item->display_subtitle)
                            {{-- Gespeicherte Klartexte laufen durch __(): bekannte
                                 Meldungen („extern nicht bestätigt") werden übersetzt,
                                 unbekannte bleiben unverändert. --}}
                            <div class="text-sm text-muted">{{ __($item->display_subtitle) }}</div>
                        @endif
                        {{-- Phase 206: Echtheitsprüfung (Feature 214) — Urteil, gesperrte Anhänge, genannte Bankverbindungen. --}}
                        @if ($item->plugin_id === \App\Services\Mail\MailIntakeService::PLUGIN_ID)
                            <x-mail-trust :item="$item" class="mt-1" />
                            {{-- Phase 206: KI im Mailweg (Feature 216, MVP-2065) — Ton-Ampel der Mail. --}}
                            <x-mail-tone :item="$item" class="mt-1" />
                        @endif
                    </div>

                    {{-- Betroffener Zeiteintrag: ohne Datum/Zeit/Projekt ist ein
                         Konflikt nicht entscheidbar (Nutzerbefund 2026-08-04). --}}
                    @php
                        $timeEntry = $item->referenceable instanceof \App\Models\Time\TimeEntry ? $item->referenceable : null;
                        $timeMorph = (new \App\Models\Time\TimeEntry)->getMorphClass();
                        $snapshotSides = array_filter([
                            __('Lokal') => (array) (($item->remote_snapshot ?? [])['local'] ?? []),
                            __('Remote') => (array) (($item->remote_snapshot ?? [])['remote'] ?? []),
                        ], fn(array $side): bool => $side !== []);
                        $remoteMissing = (bool) (($item->remote_snapshot ?? [])['remote_missing'] ?? false);
                        $itemPlugin = app(\App\Plugins\PluginManager::class)->find((string) $item->plugin_id);
                        $conflictActions = $item->case_type === IntegrationInboxItem::CASE_CONFLICT && $itemPlugin instanceof \App\Plugins\Contracts\InboxConflictActions ? $itemPlugin : null;
                        $tz = \App\Support\Tz::current();
                    @endphp
                    @if ($timeEntry !== null)
                        <div class="mb-3 flex flex-wrap items-baseline gap-x-2 rounded bg-base-200/40 p-2 text-sm">
                            <span class="font-medium tabular-nums">{{ $timeEntry->date?->fdate() }}</span>
                            @if ($timeEntry->started_at)
                                <span class="tabular-nums">{{ $timeEntry->started_at->orgTz()->format('H:i') }}–{{ $timeEntry->ended_at?->orgTz()->format('H:i') ?? '…' }}</span>
                            @endif
                            <span class="tabular-nums">· {{ \App\Support\Formats::duration((int) $timeEntry->minutes, 'clock') }}</span>
                            @if ($timeEntry->project)
                                <span>· {{ $timeEntry->project->name }}@if ($timeEntry->project->customer) <span class="text-muted">({{ $timeEntry->project->customer->name }})</span>@endif</span>
                            @endif
                            @if ($timeEntry->user)
                                <span class="text-muted">· {{ $timeEntry->user->name }}</span>
                            @endif
                            @if (trim((string) $timeEntry->description) !== '')
                                <div class="w-full text-base-content/70">{{ \Illuminate\Support\Str::limit((string) $timeEntry->description, 160) }}</div>
                            @endif
                        </div>
                    @elseif ($item->referenceable_type === $timeMorph && $item->referenceable_id !== null)
                        <div class="mb-3 text-sm text-muted">{{ __('Zeiteintrag #:id existiert nicht mehr', ['id' => $item->referenceable_id]) }}</div>
                    @endif
                    @if ($snapshotSides !== [] || $remoteMissing)
                        <div class="mb-3 space-y-1 text-xs">
                            @if ($remoteMissing)
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <span class="w-14 font-semibold">{{ __('Remote') }}</span>
                                    <span class="text-warning">{{ __('In :system nicht (mehr) vorhanden', ['system' => $itemPlugin?->name() ?? $item->plugin_id]) }}</span>
                                </div>
                            @endif
                            @foreach ($snapshotSides as $sideLabel => $side)
                                @php
                                    $sideStart = isset($side['started_at']) ? \Carbon\CarbonImmutable::parse((string) $side['started_at'])->setTimezone($tz) : null;
                                    $sideEnd = isset($side['ended_at']) ? \Carbon\CarbonImmutable::parse((string) $side['ended_at'])->setTimezone($tz) : null;
                                @endphp
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <span class="w-14 font-semibold">{{ $sideLabel }}</span>
                                    @if ($sideStart)
                                        <span class="tabular-nums">{{ $sideStart->format('d.m.Y H:i') }}–{{ $sideEnd?->format('H:i') ?? '…' }}</span>
                                    @endif
                                    @if (isset($side['minutes']))
                                        <span class="tabular-nums">· {{ (int) $side['minutes'] }} {{ __('Min') }}</span>
                                    @endif
                                    @if (trim((string) ($side['description'] ?? '')) !== '')
                                        <span class="text-base-content/70">· {{ \Illuminate\Support\Str::limit((string) $side['description'], 100) }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- Zur manuellen Prüfung markiert (Feature 166, MVP-1200): erkannte Rechnungen/Belege mit Grund. --}}
                    @php
                        $invoiceCandidates = array_values(array_filter((array) (($item->remote_snapshot ?? [])['invoice_candidates'] ?? []), 'is_array'));
                        $invoiceReview = (string) (($item->remote_snapshot ?? [])['invoice_review'] ?? '');
                    @endphp
                    @if ($invoiceCandidates !== [])
                        <div class="mb-3 flex flex-wrap items-center gap-2 text-xs">
                            <x-status-badge tone="warning" outline size="xs" icon="receipt_long">
                                {{ __('mail.inbox.invoice_review.' . (in_array($invoiceReview, ['multiple', 'sender_unknown', 'no_customer'], true) ? $invoiceReview : 'generic')) }}
                            </x-status-badge>
                            @foreach ($invoiceCandidates as $candidate)
                                <x-status-badge tone="plain" outline size="xs" class="font-mono">
                                    {{ (string) ($candidate['number'] ?? '') }}@if (! empty($candidate['source'])) · {{ $pluginNames[(string) $candidate['source']] ?? ucfirst((string) $candidate['source']) }}@endif
                                </x-status-badge>
                            @endforeach
                        </div>
                    @endif

                    @if ($item->case_type === IntegrationInboxItem::CASE_CONFLICT && $diff !== [])
                        <div class="mb-3 grid grid-cols-2 gap-3 text-xs">
                            <div>
                                <div class="mb-1 font-semibold">{{ __('Lokal') }}</div>
                                <pre class="whitespace-pre-wrap rounded bg-base-200/50 p-2">{{ json_encode(array_intersect_key($item->local_snapshot ?? [], array_flip($diff)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                            </div>
                            <div>
                                <div class="mb-1 font-semibold">{{ __('Remote') }}</div>
                                <pre class="whitespace-pre-wrap rounded bg-base-200/50 p-2">{{ json_encode(array_intersect_key($item->mapped_snapshot ?? [], array_flip($diff)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                            </div>
                        </div>
                    @endif

                    @if ($ownership !== null)
                        @php
                            $ownershipDomain = \App\Enums\Integration\DataDomain::tryFrom($ownership['domain']);
                            $ownershipOwner = match ($ownership['owner']) {
                                \App\Services\Integration\DataOwnershipResolver::NATIVE => __('integration.ownership.matrix.native'),
                                \App\Services\Integration\DataOwnershipResolver::ACCOUNTING => __('integration.ownership.matrix.accounting_any'),
                                default => \App\Models\Integration\IntegrationInboxItem::sourceLabel($ownership['owner']),
                            };
                            $ownershipSource = $pluginNames[$item->plugin_id] ?? $item->plugin_id;
                        @endphp
                        <div class="mb-3 text-sm text-warning">
                            {{ __('integration.ownership.hint', ['domain' => $ownershipDomain?->label() ?? $ownership['domain'], 'owner' => $ownershipOwner, 'source' => $ownershipSource]) }}
                        </div>
                    @endif

                    @if ($item->isOpen())
                        <div class="flex flex-wrap items-center justify-end gap-2">
                            @if ($ownership !== null)
                                <form method="POST" action="{{ route('admin.integration.inbox.accept-ownership', $item) }}"
                                      data-confirm-dialog data-confirm-message="{{ __('integration.ownership.accept_confirm', ['source' => $ownershipSource, 'owner' => $ownershipOwner]) }}">
                                    @csrf
                                    <x-button type="submit">{{ __('integration.ownership.accept') }}</x-button>
                                </form>
                            @elseif ($item->plugin_id === \App\Services\Mail\MailIntakeService::PLUGIN_ID)
                                {{-- E-Mail-Eingang (Feature 056): als Kommunikationsnotiz beim Kunden
                                     buchen. Bewusst kein „Neu anlegen" — eine Mail erzeugt keinen Kunden.
                                     Kunde leer = automatisch erkannter Absender-Kunde. --}}
                                <form method="POST" action="{{ route('admin.mail.inbox.book') }}" class="join">
                                    @csrf
                                    <input type="hidden" name="item" value="{{ $item->sqid }}">
                                    <select name="customer" class="join-item select select-sm select-bordered">
                                        <option value="">{{ __('mail.inbox.book_customer_placeholder') }}</option>
                                        @foreach (($assignTargets[\App\Support\MorphMap::alias(\App\Models\Customer\Customer::class)] ?? []) as $sqid => $label)
                                            <option value="{{ $sqid }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <x-button type="submit" class="join-item">{{ __('mail.inbox.book_action') }}</x-button>
                                </form>
                                {{-- Mail → Service-Ticket (MVP-343): Queue des Eingangspostfachs,
                                     Kunde leer = automatisch erkannter Absender-Kunde. --}}
                                @feature('module.helpdesk')
                                    <form method="POST" action="{{ route('admin.mail.inbox.book-ticket') }}">
                                        @csrf
                                        <input type="hidden" name="item" value="{{ $item->sqid }}">
                                        <x-button type="submit" tone="outline">{{ __('mail.inbox.book_ticket_action') }}</x-button>
                                    </form>
                                @endfeature
                                {{-- Anhang-Übernahme ins DMS (MVP-343): nur wenn beim Intake
                                     Anhänge persistiert wurden; idempotent je Message-ID+Index. --}}
                                @php
                                    // Gesperrte Anhänge (Feature 214) zählen erst nach der Freigabe.
                                    $mailHasStoredAttachments = app(\App\Services\Mail\MailAttachmentStore::class)->storedAttachments($item) !== [];
                                @endphp
                                @if ($mailHasStoredAttachments)
                                    <form method="POST" action="{{ route('admin.mail.inbox.import-dms') }}">
                                        @csrf
                                        <input type="hidden" name="item" value="{{ $item->sqid }}">
                                        <x-button type="submit" tone="outline">{{ __('mail.dms.action') }}</x-button>
                                    </form>
                                @endif
                                {{-- Phase 206: Anhänge verteilen (Feature 215, MVP-2063) — je Anhang ein Ziel; gesperrte stehen im Dialog als gesperrt. --}}
                                @if (app(\App\Services\Mail\MailAttachmentStore::class)->storedAttachments($item, withBlocked: true) !== [])
                                    <x-icon-btn icon="call_split" size="sm" tone="outline" show-label data-entry-modal-trigger
                                                :href="route('admin.mail.inbox.distribute.dialog', ['item' => $item->sqid])">{{ __('mail_filing.distribute.action') }}</x-icon-btn>
                                @endif
                                {{-- Als Eingangsrechnung übernehmen (MVP-1144): auch aus Postfächern ohne Rechnungsschalter. --}}
                                @if ($mailHasStoredAttachments && auth()->user()?->canManageBilling())
                                    @feature('module.finance')
                                        <form method="POST" action="{{ route('admin.mail.inbox.import-invoice') }}">
                                            @csrf
                                            <input type="hidden" name="item" value="{{ $item->sqid }}">
                                            <x-button type="submit" tone="outline">{{ __('mail.inbox.invoice_action') }}</x-button>
                                        </form>
                                    @endfeature
                                @endif
                                {{-- Nachfrage zur Rechnung/zum Beleg und Notiz am Auftrag (Feature 166, MVP-1201):
                                     Nummer vorbelegt aus den beim Eingang erkannten Kandidaten; Auftrag aus den offenen. --}}
                                @if (auth()->user()?->canManageBilling())
                                    @feature('module.vertrieb')
                                        @php
                                            $inquiryCandidates = collect((array) (($item->remote_snapshot ?? [])['invoice_candidates'] ?? []))
                                                ->map(fn ($c) => is_array($c) ? (string) ($c['number'] ?? '') : '')
                                                ->filter()->unique()->values();
                                        @endphp
                                        <form method="POST" action="{{ route('admin.mail.inbox.book-inquiry') }}" class="join">
                                            @csrf
                                            <input type="hidden" name="item" value="{{ $item->sqid }}">
                                            <input type="text" name="invoice_number" list="inquiry-numbers-{{ $item->sqid }}" required maxlength="64"
                                                   value="{{ $inquiryCandidates->first() ?? '' }}"
                                                   class="join-item input input-sm input-bordered w-40"
                                                   placeholder="{{ __('mail.inbox.inquiry_number_placeholder') }}"
                                                   aria-label="{{ __('validation.attributes.invoice_number') }}">
                                            <datalist id="inquiry-numbers-{{ $item->sqid }}">
                                                @foreach ($inquiryCandidates as $candidateNumber)
                                                    <option value="{{ $candidateNumber }}"></option>
                                                @endforeach
                                            </datalist>
                                            <x-button type="submit" tone="outline" class="join-item">{{ __('mail.inbox.inquiry_action') }}</x-button>
                                        </form>
                                        @if (($orderTargets ?? []) !== [])
                                            <form method="POST" action="{{ route('admin.mail.inbox.book-order') }}" class="join">
                                                @csrf
                                                <input type="hidden" name="item" value="{{ $item->sqid }}">
                                                <select name="diary_entry" class="join-item select select-sm select-bordered" required aria-label="{{ __('validation.attributes.diary_entry') }}">
                                                    <option value="">{{ __('mail.inbox.order_placeholder') }}</option>
                                                    @foreach ($orderTargets as $customerName => $orders)
                                                        <optgroup label="{{ $customerName }}">
                                                            @foreach ($orders as $orderSqid => $orderLabel)
                                                                <option value="{{ $orderSqid }}">{{ $orderLabel }}</option>
                                                            @endforeach
                                                        </optgroup>
                                                    @endforeach
                                                </select>
                                                <x-button type="submit" tone="outline" class="join-item">{{ __('mail.inbox.order_action') }}</x-button>
                                            </form>
                                        @endif
                                    @endfeature
                                @endif
                            @elseif ($conflictActions !== null && $conflictActions->replacesDefaultConflictActions($item))
                                {{-- Plugin-eigene Konfliktlösung (MVP-1041), z. B. Datei-Divergenz des Ablage-Spiegels. --}}
                                @foreach ($conflictActions->inboxConflictActions($item) as $action)
                                    <x-ui-action :action="$action" size="sm" show-label />
                                @endforeach
                            @elseif ($item->isRemoteDeletion())
                                {{-- Termin in der Quelle entfernt (MVP-1528): kein Fremdstand zum Übernehmen. --}}
                                @if ($timeEntry !== null)
                                    @can('update', $timeEntry)
                                        <x-icon-btn icon="edit" tone="outline" size="sm" data-entry-modal-trigger show-label
                                                    :label="__('import.ical_subscription.removed_open')"
                                                    :href="$timeEntry->project !== null ? route('projects.time-entries.edit', [$timeEntry->project, $timeEntry]) : route('admin-time-entries.edit', $timeEntry)" />
                                    @endcan
                                    @if (! $timeEntry->exported)
                                        @can('delete', $timeEntry)
                                            <form method="POST" action="{{ route('admin.integration.inbox.delete-record', $item) }}"
                                                  data-confirm-dialog data-confirm-message="{{ __('import.ical_subscription.removed_delete_confirm') }}">
                                                @csrf
                                                <x-button type="submit" tone="outline">{{ __('import.ical_subscription.removed_delete') }}</x-button>
                                            </form>
                                        @endcan
                                    @endif
                                @endif
                                <form method="POST" action="{{ route('admin.integration.inbox.keep-local', $item) }}">
                                    @csrf
                                    <x-button type="submit">{{ __('import.ical_subscription.removed_acknowledge') }}</x-button>
                                </form>
                            @elseif ($item->case_type === IntegrationInboxItem::CASE_CONFLICT)
                                @foreach ($conflictActions?->inboxConflictActions($item) ?? [] as $action)
                                    <x-ui-action :action="$action" size="sm" show-label />
                                @endforeach
                                {{-- Endgültig gescheiterte Übertragung: am Fall erneut senden (MVP-1892). --}}
                                @isset($outboxResendable[$item->id])
                                    <x-ui-action :action="$outboxCases->action($item)" size="sm" show-label />
                                @endisset
                                {{-- Ohne Fremdstand gibt es nichts zu übernehmen oder durchzusetzen (MVP-1907). --}}
                                @if (! $item->isOutboxFailure())
                                    <form method="POST" action="{{ route('admin.integration.inbox.accept-remote', $item) }}">
                                        @csrf
                                        <x-button type="submit">{{ __('Remote übernehmen') }}</x-button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.integration.inbox.keep-local', $item) }}">
                                        @csrf
                                        <x-button type="submit" tone="outline">{{ __('Lokal behalten') }}</x-button>
                                    </form>
                                @endif
                            @else
                                @foreach ($candidates as $cand)
                                    <form method="POST" action="{{ route('admin.integration.inbox.assign', $item) }}">
                                        @csrf
                                        <input type="hidden" name="target" value="{{ $cand['sqid'] ?? '' }}">
                                        <x-button type="submit">{{ __('Zuordnen:') }} {{ $cand['label'] ?? '?' }}</x-button>
                                    </form>
                                @endforeach

                                @if (($assignTargets[$item->target_type] ?? []) !== [])
                                    <form method="POST" action="{{ route('admin.integration.inbox.assign', $item) }}" class="join">
                                        @csrf
                                        <select name="target" required class="join-item select select-sm select-bordered">
                                            <option value="">{{ __('… bestehendem zuordnen') }}</option>
                                            @if (\App\Support\MorphMap::is($item->target_type, \App\Models\Project\Project::class) && $assignProjects !== null)
                                                {{-- Projekt-Dropdowns immer über die Komponente (Kundengruppierung). --}}
                                                <x-project-options :projects="$assignProjects" />
                                            @else
                                                @foreach ($assignTargets[$item->target_type] as $sqid => $label)
                                                    <option value="{{ $sqid }}">{{ $label }}</option>
                                                @endforeach
                                            @endif
                                        </select>
                                        <x-button type="submit" tone="plain" class="join-item">{{ __('Zuordnen') }}</x-button>
                                    </form>
                                @endif

                                <form method="POST" action="{{ route('admin.integration.inbox.create', $item) }}"
                                      data-confirm-dialog data-confirm-message="{{ __('Als neuen Datensatz anlegen?') }}">
                                    @csrf
                                    <x-button type="submit" tone="outline">{{ __('Neu anlegen') }}</x-button>
                                </form>
                            @endif

                            <form method="POST" action="{{ route('admin.integration.inbox.dismiss', $item) }}">
                                @csrf
                                <x-button type="submit" tone="ghost">{{ __('Verwerfen') }}</x-button>
                            </form>
                        </div>
                    @else
                        <div class="text-right text-xs text-muted">
                            {{ $item->resolved_at?->fdatetime() }}
                        </div>
                    @endif
                </x-card>
            @endforeach
        </div>
        <x-pagination :paginator="$items" standing />
    @endif
</x-index-page>
@endsection
