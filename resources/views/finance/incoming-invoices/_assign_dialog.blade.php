{{--
  Created on   : Sat Oct 10 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _assign_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialog: Rechnungseingang zuordnen (Feature 163, MVP-1110). --}}
@php
    $isOutgoing = old('direction', $incoming->direction->value) === \App\Enums\Billing\DocumentDirection::Outgoing->value;
    $mode = old('mode', $proposal['mode'] ?? 'existing');
    $current = $incoming->counterparty();
    $currentValue = $current === null ? null : ($current instanceof \App\Models\Supplier\Supplier ? 'supplier:' : 'customer:') . $current->sqid;
    $suggested = collect((array) ($suggestions[$isOutgoing ? 'customers' : 'suppliers'] ?? []))->pluck('id')->all();
    // Ähnliche Stammsätze (MVP-1227) stehen wie Vorschläge vorn.
    $similarIds = collect($similar)->map(static fn (array $hit): int => (int) $hit['party']->id)->all();
    $similarNames = collect($similar)->map(static fn (array $hit): string => (string) $hit['party']->name)->implode(', ');
@endphp
<x-modal
    :title="__('Eingang zuordnen')"
    :eyebrow="$incoming->invoice_number ?? $incoming->seller_name ?? $incoming->sender_email"
    icon="rule"
    :action="route('finance.incoming-invoices.assign', $incoming)"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Zuordnen')"
>
    {{-- Durcharbeiten (MVP-1806): die Schlange reist mit, danach folgt der nächste Eingang. --}}
    @if (\App\Services\Invoicing\EInvoice\IncomingInvoiceQueue::from(request('queue')) !== null)
        <input type="hidden" name="queue" value="{{ request('queue') }}">
    @endif
    @if ($kindHintLabel !== null)
        {{-- Belegart-Hinweis (MVP-1216): „Keine Rechnung“ ist vorbelegt, die Entscheidung bleibt beim Menschen. --}}
        <div class="alert alert-info alert-soft text-sm" role="status">
            <x-icon name="lightbulb" />
            <div>
                <strong>{{ __('Sieht aus wie') }}: {{ $kindHintLabel }}.</strong>
                @if ($reminderTargets->isNotEmpty())
                    {{ __('Bezieht sich auf') }}:
                    @foreach ($reminderTargets as $target)
                        @if ($target->document !== null)
                            <a class="link" href="{{ route('finance.incoming-invoices.show', $target->document) }}">{{ $target->invoice_number }}</a>
                        @else
                            {{ $target->invoice_number }}
                        @endif
                        {{ $loop->last ? '' : ', ' }}
                    @endforeach
                @endif
            </div>
        </div>
    @endif

    {{-- GiroCode (MVP-1663): abweichende IBAN warnt schon hier; Sammel-PDF (MVP-1662): erst aufteilen. --}}
    @include('finance.incoming-invoices._girocode_warning', ['incoming' => $incoming])
    @if (\App\Services\Invoicing\Split\IncomingInvoiceSplitter::isHolding($incoming))
        <div class="alert alert-warning alert-soft text-sm" role="status">
            <x-icon name="call_split" />
            <span>{{ __('incoming_pdf.split.gate') }}</span>
        </div>
    @endif

    <x-form-group :legend="__('Richtung')" icon="swap_horiz" cols="1">
        <x-select-field name="direction" :label="__('Richtung')">
            @foreach ([\App\Enums\Billing\DocumentDirection::Incoming, \App\Enums\Billing\DocumentDirection::Outgoing] as $d)
                <option value="{{ $d->value }}" @selected(old('direction', $incoming->direction->value) === $d->value)>{{ $d->label() }}</option>
            @endforeach
        </x-select-field>
        <p class="text-xs text-muted">{{ __('Eingang: wir sind Käufer, Gegenpartei ist ein Lieferant. Ausgang: wir sind Verkäufer, Gegenpartei ist ein Kunde.') }}</p>
    </x-form-group>

    <x-form-group :legend="__('Zuordnung')" icon="rule" cols="1">
        <div class="fieldset">
            <span class="fieldset-label">{{ __('Weg') }}</span>
            <div class="join flex-wrap">
                <input type="radio" name="mode" value="existing" class="join-item btn btn-sm" aria-label="{{ __('Bestehende Partei') }}" @checked($mode === 'existing')>
                <input type="radio" name="mode" value="collective" class="join-item btn btn-sm" aria-label="{{ __('Sammelkontakt') }}" @checked($mode === 'collective') @disabled(! $collectiveAllowed)>
                <input type="radio" name="mode" value="new" class="join-item btn btn-sm" aria-label="{{ __('Neu aus Belegdaten') }}" @checked($mode === 'new')>
                @if ($lookup['sources'] !== [])
                    <input type="radio" name="mode" value="adopt" class="join-item btn btn-sm" aria-label="{{ __('Aus Buchhaltung übernehmen') }}" @checked($mode === 'adopt') @disabled($lookup['candidates'] === [])>
                @endif
                <input type="radio" name="mode" value="not_invoice" class="join-item btn btn-sm" aria-label="{{ __('Keine Rechnung') }}" @checked($mode === 'not_invoice')>
                <input type="radio" name="mode" value="attach" class="join-item btn btn-sm" aria-label="{{ __('An Rechnung anhängen') }}" @checked($mode === 'attach')>
                @if ($canUnassign)
                    <input type="radio" name="mode" value="unassign" class="join-item btn btn-sm" aria-label="{{ __('Zuordnung aufheben') }}" @checked($mode === 'unassign')>
                @endif
            </div>
            @unless ($collectiveAllowed)
                <p class="mt-1 text-xs text-warning">{{ __('Reverse Charge, innergemeinschaftlicher Fall oder Drittland: Dafür braucht es einen echten Firmenkontakt, keinen Sammelkontakt.') }}</p>
            @endunless
            {{-- MVP-1225: Ein Beleg mit USt-IdNr. gehört an einen Stammsatz, nicht an den Sammelkontakt. --}}
            @if ($collectiveAllowed && $prefill['vat_id'] !== null && $partyName !== null)
                <p class="mt-1 text-xs text-muted">{{ __('Der Beleg nennt „:party“ mit USt-IdNr. :vat. Ein Sammelkontakt ist für Belege ohne Stammsatz gedacht; „Neu aus Belegdaten“ legt die Partei an und erkennt künftige Belege automatisch.', ['party' => $partyName, 'vat' => $prefill['vat_id']]) }}</p>
            @endif
        </div>

        <x-select-field name="party" :label="__('Bestehende Partei')" :hint="__('Vorschläge stehen oben.')">
            <option value="">—</option>
            @foreach ([['suppliers', 'supplier', __('Lieferanten')], ['customers', 'customer', __('Kunden')]] as [$list, $kind, $groupLabel])
                @php($parties = $kind === 'supplier' ? $suppliers : $customers)
                @php($ranked = $parties->sortByDesc(fn ($p) => in_array($p->id, $kind === ($isOutgoing ? 'customer' : 'supplier') ? [...$suggested, ...$similarIds] : [], true))->values())
                <optgroup label="{{ $groupLabel }}">
                    @foreach ($ranked as $party)
                        @php($value = $kind . ':' . $party->sqid)
                        <option value="{{ $value }}" @selected(old('party', $currentValue) === $value)>
                            {{ $party->name }}@if ($party->vat_id) · {{ $party->vat_id }}@endif
                            @if (in_array($party->id, $kind === ($isOutgoing ? 'customer' : 'supplier') ? $suggested : [], true)) ({{ __('Vorschlag') }})@elseif (in_array($party->id, $kind === ($isOutgoing ? 'customer' : 'supplier') ? $similarIds : [], true)) ({{ __('ähnlich') }})@endif
                        </option>
                    @endforeach
                </optgroup>
            @endforeach
        </x-select-field>

        @if ($incoming->sender_email)
            <x-checkbox-field name="remember_sender" :label="__('Absender :email künftig dieser Partei zuordnen', ['email' => $incoming->sender_email])" :checked="(bool) old('remember_sender')" />
        @endif
        {{-- MVP-1208: gilt für jeden Weg, auch „Keine Rechnung“. --}}
        @if ($otherOpen > 0 && $partyName !== null)
            <x-checkbox-field name="apply_to_open" :label="trans_choice('Auch den :count anderen offenen Eingang von „:party“ genauso behandeln|Auch die :count anderen offenen Eingänge von „:party“ genauso behandeln', $otherOpen, ['count' => $otherOpen, 'party' => $partyName])" :checked="(bool) old('apply_to_open')" />
        @endif
    </x-form-group>

    @if ($lookup['sources'] !== [])
        {{-- MVP-1226: Kandidaten aus den angebundenen Buchhaltungsprogrammen; übernommen wird nach Schlüssel, nie nach Formularwerten. --}}
        <x-form-group :legend="__('Im Buchhaltungsprogramm gefunden')" icon="account_balance" cols="1" :description="__('Nur beim Weg „Aus Buchhaltung übernehmen“: Der Stammsatz entsteht aus dem Kontakt des Programms und wird samt Kontaktnummer verknüpft.')">
            @forelse ($lookup['candidates'] as $candidate)
                <label class="label cursor-pointer justify-start gap-2">
                    <input type="radio" name="candidate" value="{{ $candidate->key() }}" class="radio radio-sm" @checked(old('candidate', $loop->first ? $candidate->key() : null) === $candidate->key())>
                    <span class="label-text">{{ $candidate->describe() }} <span class="text-xs text-muted">· {{ $candidate->pluginLabel }}</span></span>
                </label>
            @empty
                <x-empty-state compact icon="search_off" :message="__('Kein passender Kontakt gefunden.')" />
            @endforelse
            <p class="text-xs text-muted">
                @foreach ($lookup['sources'] as $source)
                    {{ $source['label'] }}: {{ match ($source['state']) { 'found' => __('Treffer'), 'failed' => __('Suche nicht möglich'), default => __('nichts gefunden') } }}{{ $loop->last ? '' : ' · ' }}
                @endforeach
            </p>
        </x-form-group>
    @endif

    <x-form-group :legend="__('Neu aus Belegdaten')" icon="person_add" cols="2" :description="$accountingLeads ? __('Nur beim Weg „Neu aus Belegdaten“. Die Buchhaltung führt die Stammdaten: Der neue Stammsatz wird nicht übertragen, die Übergabe wartet, bis der Kontakt dort verknüpft ist.') : __('Nur beim Weg „Neu aus Belegdaten“.')">
        @if ($sameVat !== null)
            <p class="text-xs text-warning md:col-span-2">{{ __('„:name“ trägt dieselbe USt-IdNr.; eine Neuanlage ist gesperrt — bitte „Bestehende Partei“ wählen.', ['name' => $sameVat->name]) }}</p>
        @elseif ($similarNames !== '')
            <p class="text-xs text-warning md:col-span-2">{{ __('Ähnliche Stammsätze: :names — bei Treffer oben „Bestehende Partei“ wählen.', ['names' => $similarNames]) }}</p>
        @endif
        @if (\App\Services\Invoicing\Mail\IncomingInvoiceMailTrust::holds($incoming))
            <p class="text-xs text-error md:col-span-2">{{ __('mail_trust.invoice.new_party_untrusted') }}</p>
        @endif
        <x-input-field name="new_name" :label="__('Name')" :value="old('new_name', $prefill['name'])" span="2" />
        <x-input-field name="new_vat_id" :label="__('USt-IdNr.')" :value="old('new_vat_id', $prefill['vat_id'])" />
        <x-input-field name="new_email" type="email" :label="__('E-Mail')" :value="old('new_email', $prefill['email'])" />
        <x-input-field name="new_street" :label="__('Straße')" :value="old('new_street', $prefill['street'])" span="2" />
        <x-input-field name="new_zip" :label="__('PLZ')" :value="old('new_zip', $prefill['zip'])" />
        <x-input-field name="new_city" :label="__('Ort')" :value="old('new_city', $prefill['city'])" />
        <x-input-field name="new_country" :label="__('Land (ISO)')" :value="old('new_country', $prefill['country'])" />
        <x-input-field name="new_iban" :label="__('IBAN')" :value="old('new_iban', $prefill['iban'])" />
    </x-form-group>

    {{-- An Rechnung anhängen (MVP-1809): Mahnung oder Schreiben wird Anhang der Rechnung, der eigene Eingang entfällt. --}}
    <x-form-group :legend="__('An Rechnung anhängen')" icon="attach_file" cols="1" :description="__('Nur beim Weg „An Rechnung anhängen“: Der Beleg wird Anhang der gewählten Rechnung, dieser Eingang entfällt. Die Rechnung darf schon freigegeben oder übergeben sein.')">
        <x-select-field name="attach_to" :label="__('Rechnung')">
            <option value="">—</option>
            @foreach ([[__('Angemahnt'), $attachReminded], [__('Weitere Eingänge'), $attachTargets]] as [$groupLabel, $targets])
                @if ($targets->isNotEmpty())
                    <optgroup label="{{ $groupLabel }}">
                        @foreach ($targets as $target)
                            <option value="{{ $target->sqid }}" @selected(old('attach_to', $attachReminded->count() === 1 ? $attachReminded->first()->sqid : null) === $target->sqid)>
                                {{ $target->invoice_number ?? '—' }} · {{ $target->counterpartyName() ?? '—' }}@if ($target->issue_date) · {{ $target->issue_date->fdate() }}@endif
                            </option>
                        @endforeach
                    </optgroup>
                @endif
            @endforeach
        </x-select-field>
        {{-- Rechnung noch nicht eingegangen (MVP-1810): der Beleg wartet und hängt sich an, sobald sie da ist. --}}
        <x-input-field name="attach_number" :label="__('Oder: Rechnungsnummer, auf die der Beleg wartet')" :value="old('attach_number', $awaitedNumber)" maxlength="64"
                       :hint="__('Ist die Rechnung noch nicht im Eingang, wartet der Beleg im Reiter „Wartet auf Rechnung“ und hängt sich an, sobald ein Eingang diese Nummer trägt.')" />
    </x-form-group>

    <x-form-group :legend="__('Keine Rechnung')" icon="block" cols="1" :description="__('Nur beim Weg „Keine Rechnung“: Der Eingang wird mit Begründung abgelehnt.')">
        <x-textarea-field name="note" :label="__('Begründung')" :value="old('note', $proposal['note'] ?? '')" />
        @if ($partyName !== null)
            {{-- MVP-1211: legt eine Posteingangsregel an; Verwerfen entfernt Beleg, Dokument und Dateien, es bleibt der Audit-Eintrag. --}}
            <x-select-field name="exclude_action" :label="__('Künftige Eingänge von „:party“', ['party' => $partyName])" :hint="__('Verwerfen entfernt Beleg, Dokument und Dateien; es bleibt der Audit-Eintrag. Beides gilt auch für diesen Eingang.')">
                <option value="">{{ __('wie bisher behandeln') }}</option>
                <option value="reject" @selected(old('exclude_action') === 'reject')>{{ __('automatisch als keine Rechnung ablegen') }}</option>
                <option value="discard" @selected(old('exclude_action') === 'discard')>{{ __('gar nicht aufnehmen (verwerfen)') }}</option>
            </x-select-field>
        @endif
    </x-form-group>

    <x-validation-errors />
</x-modal>
