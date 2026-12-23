{{--
  Created on   : Sun Jun 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : contact-persons.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@props([
    'persons' => null,              // Array aus contact_persons (Anrede, Namensteile, name/email/phone/primary)
    'heading' => null,              // optionale Überschrift; null ⇒ "Ansprechpartner"
])

{{--
    <x-contact-persons :persons="$customer->contact_persons" /> — Anzeige der
    strukturierten Ansprechpartner in Detail-/Show-Seiten. Leere Zeilen werden
    herausgefiltert; ohne Einträge wird nichts gerendert.
--}}

@php
    $list = is_array($persons)
        ? array_values(array_filter($persons, fn ($r) => is_array($r) && trim((string) ($r['name'] ?? '')) !== ''))
        : [];
    $heading = $heading ?? __('Ansprechpartner');
    // Bereiche (Feature 217): Bezeichnungen aus dem Katalog der Organisation.
    $areaOrganizationId = \App\Support\OrganizationContext::currentId();
    $areaLabels = $list !== [] && $areaOrganizationId !== null ? app(\App\Services\Contacts\ContactAreas::class)->labels($areaOrganizationId) : [];
@endphp

@if ($list !== [])
    <div class="pt-3">
        <h3 class="mb-1 text-sm font-semibold">{{ $heading }}</h3>
        <ul class="divide-y divide-base-300 text-sm">
            @foreach ($list as $cp)
                <li class="py-2 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="font-medium">{{ \App\Services\Stammdaten\ContactPersons::displayName($cp) }}</span>
                    @if (! empty($cp['primary']))<x-status-badge tone="primary" size="xs">{{ __('Primär') }}</x-status-badge>@endif
                    @if (! empty($cp['email']))<a class="link link-hover" href="mailto:{{ $cp['email'] }}">{{ $cp['email'] }}</a>@endif
                    @if (! empty($cp['phone']))<span class="text-base-content/70">{{ $cp['phone'] }}</span>@endif
                    @foreach (\App\Services\Stammdaten\ContactPersons::areaKeys($cp['areas'] ?? []) as $areaKey)
                        @if (isset($areaLabels[$areaKey]))<x-status-badge tone="neutral" size="xs">{{ $areaLabels[$areaKey] }}</x-status-badge>@endif
                    @endforeach
                    @if (! empty($cp['birth_date']))
                        <span class="text-xs text-muted">{{ __('contact_areas.field.birth_date') }}: {{ \Carbon\CarbonImmutable::parse($cp['birth_date'], 'UTC')->fdate() }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
