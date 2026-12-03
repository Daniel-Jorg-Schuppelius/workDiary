{{--
  Created on   : Wed Jul 08 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Portal-Auftragsdetail (Feature 012, Rang 54/55): read-only — kundensichtbare
  Fotos mit Bestätigen/Beanstanden, Materialliste ohne Preise, unterschriebene
  kundensichtbare Protokolle mit PDF, Fallakte-PDF über signierten 24-h-Link.
--}}
@extends('customer.layout')

@section('content')
    <x-page-toolbar :title="$diary->title" :subtitle="$diary->start_at?->orgTz()->fdate()" :back="route('customer.diary.index')" :back-label="__('Auftragsbuch')" class="mb-4">
        @if ($diary->status)
            <x-slot:badges>
                <x-status-badge size="sm" outline>{{ $diary->status->customerLabel() }}</x-status-badge>
            </x-slot:badges>
        @endif
        <x-slot:actions>
            <x-icon-btn icon="picture_as_pdf" tone="primary" :href="$pdfUrl" show-label>{{ __('Fallakte als PDF') }}</x-icon-btn>
        </x-slot:actions>
    </x-page-toolbar>

    <x-validation-errors first class="mb-3" />

    <div class="space-y-6">
        <x-card as="section" :title="__('Fotos')" icon="photo_library">
            @if ($photos->isEmpty())
                <x-empty-state icon="photo_library" :title="__('Keine freigegebenen Fotos.')" compact />
            @else
                <ul class="divide-y divide-base-300 text-sm">
                    @foreach ($photos as $photo)
                        @php
                            $photoUrl = route('customer.diary.photos.show', [$diary, $photo]);
                        @endphp
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <a href="{{ $photoUrl }}" class="flex min-w-0 items-center gap-3 hover:underline">
                                @if ($photo->isImage())
                                    <img src="{{ $photoUrl }}" alt="{{ $photo->original_name }}" loading="lazy"
                                         class="h-16 w-16 shrink-0 rounded-box border border-base-300 object-cover">
                                @else
                                    <x-icon name="attach_file" class="text-xl text-muted" />
                                @endif
                                <span class="min-w-0 truncate">{{ $photo->original_name }}</span>
                            </a>
                            <span class="flex items-center gap-2">
                                @if ($confirmedByMe->has($photo->id))
                                    <x-status-badge tone="success">{{ __('Bestätigt am :date', ['date' => $confirmedByMe[$photo->id]->confirmed_at->orgTz()->fdate()]) }}</x-status-badge>
                                @else
                                    <form method="POST" action="{{ route('customer.diary.photos.confirm', [$diary, $photo]) }}">
                                        @csrf
                                        <x-button type="submit" tone="primary" size="sm">{{ __('Bestätigen') }}</x-button>
                                    </form>
                                    <details>
                                        <summary class="btn btn-ghost btn-sm">{{ __('Beanstanden') }}</summary>
                                        <form method="POST" action="{{ route('customer.diary.photos.complain', [$diary, $photo]) }}" class="mt-2 flex gap-2">
                                            @csrf
                                            <input aria-label="{{ __('Was stimmt nicht?') }}" type="text" name="note" required minlength="3" maxlength="2000"
                                                   class="input input-sm input-bordered w-64"
                                                   placeholder="{{ __('Was stimmt nicht?') }}">
                                            <x-button type="submit" tone="warning" size="sm">{{ __('Senden') }}</x-button>
                                        </form>
                                    </details>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <x-card as="section" :title="__('Material')" icon="inventory_2">
            @if ($materials->isEmpty())
                <x-empty-state icon="inventory_2" :title="__('Kein Material erfasst.')" compact />
            @else
                <x-table bare>
                    <x-slot:head>
                        <tr>
                            <x-table.th>{{ __('Bezeichnung') }}</x-table.th>
                            <x-table.th>{{ __('Menge') }}</x-table.th>
                        </tr>
                    </x-slot:head>
                    @foreach ($materials as $usage)
                        <tr>
                            <td>{{ $usage->description }}</td>
                            <td class="tabular-nums">{{ rtrim(rtrim((string) $usage->quantity?->getNumericValue(), '0'), '.') }} {{ $usage->unit }}</td>
                        </tr>
                    @endforeach
                </x-table>
            @endif
        </x-card>

        {{-- Abnahme im Portal (MVP-1572): zur Prüfung eingereicht, noch ohne Unterschrift des Kunden. --}}
        @if ($pendingProtocols->isNotEmpty())
            <x-card as="section" :title="__('protocol.portal.pending_title')" icon="draw">
                <p class="mb-2 text-sm opacity-70">{{ __('protocol.portal.pending_hint') }}</p>
                <ul class="divide-y divide-base-300 text-sm">
                    @foreach ($pendingProtocols as $protocol)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span class="min-w-0">{{ $protocol->title }}</span>
                            <span class="flex items-center gap-2">
                                <span class="opacity-70">{{ $protocol->type->label() }} · {{ $protocol->occurred_at?->orgTz()->fdate() }}</span>
                                <x-button :href="route('customer.diary.protocols.accept', [$diary, $protocol])" tone="primary" size="sm" icon="draw">{{ __('protocol.portal.open') }}</x-button>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        @endif

        <x-card as="section" :title="__('Protokolle')" icon="description">
            @if ($protocols->isEmpty())
                <x-empty-state icon="description" :title="__('Keine freigegebenen Protokolle.')" compact />
            @else
                <ul class="divide-y divide-base-300 text-sm">
                    @foreach ($protocols as $protocol)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span class="min-w-0">{{ $protocol->title }}</span>
                            <span class="flex items-center gap-2">
                                <span class="opacity-70">{{ $protocol->status->label() }} · {{ $protocol->occurred_at?->orgTz()->fdate() }}</span>
                                <x-button :href="route('customer.diary.protocols.pdf', [$diary, $protocol])" tone="outline" size="sm" icon="download">{{ __('PDF herunterladen') }}</x-button>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        {{-- Vollaudit 2026-07 (H9): freigegebene Kommunikationsnotizen (Spec §4/§11.4). --}}
        <x-card as="section" :title="__('Kommunikation')" icon="forum">
            @if ($notes->isEmpty())
                <x-empty-state icon="forum" :title="__('Keine freigegebenen Notizen.')" compact />
            @else
                <ul class="divide-y divide-base-300 text-sm">
                    @foreach ($notes as $note)
                        <li class="py-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-medium">{{ $note->subject ?? $note->type->label() }}</span>
                                <span class="opacity-70">{{ optional($note->occurred_at)->fdatetime() }}</span>
                            </div>
                            @if (filled($note->body))
                                <p class="mt-1 whitespace-pre-line text-base-content/80">{{ $note->body }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        {{-- Rückfragen und Kommentare (MVP-512): nur mit queries-Capability;
             die Capability erweitert diesen freigegebenen Bereich, macht aber
             selbst nichts sichtbar. Interne Kommentare erscheinen hier nie. --}}
        @php
            $portalQueryUser = auth('customer')->user();
            $portalQueryCustomer = $portalQueryUser?->customer;
            $canQuery = $portalQueryCustomer !== null
                && app(\App\Services\CustomerPortal\PortalVisibility::class)->allows($portalQueryCustomer, \App\Enums\CustomerPortal\PortalCapability::Queries);
        @endphp
        @if ($canQuery)
            @php
                $diaryQueries = \App\Models\Customer\CustomerQuery::query()
                    ->withoutGlobalScopes()
                    ->where('organization_id', $portalQueryUser->organization_id)
                    ->where('customer_id', $portalQueryUser->customer_id)
                    ->where('subject_type', $diary->getMorphClass())
                    ->where('subject_id', $diary->getKey())
                    ->with('answeredBy:id,name')
                    ->orderByDesc('created_at')
                    ->get();
            @endphp
            <x-card as="section" :title="__('Rückfragen und Kommentare')" icon="contact_support">
                <x-slot:actions>
                    <x-button :href="route('customer.queries.create', ['subject_type' => 'diary', 'subject' => $diary->sqid])" icon="help">{{ __('Rückfrage stellen') }}</x-button>
                </x-slot:actions>
                @if ($diaryQueries->isEmpty())
                    <x-empty-state icon="contact_support" :title="__('Noch keine Rückfragen zu diesem Auftrag.')" compact />
                @else
                    <ul class="divide-y divide-base-300 text-sm">
                        @foreach ($diaryQueries as $query)
                            <li class="py-2">
                                <p class="text-xs font-semibold text-muted">{{ $query->asker_name ?? __('Sie') }} ({{ __('Kunde') }}) · {{ $query->created_at?->fdatetime() }}</p>
                                <p class="whitespace-pre-line">{{ $query->question }}</p>
                                @if ($query->answer !== null)
                                    <div class="mt-2 rounded-box bg-base-200/60 p-2">
                                        <p class="text-xs font-semibold text-muted">{{ $query->answeredBy?->name ?? __('Service-Team') }} ({{ __('Team') }})@if ($query->answered_at) · {{ $query->answered_at->fdatetime() }}@endif</p>
                                        <p class="whitespace-pre-line">{{ $query->answer }}</p>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        @endif
    </div>
@endsection
