{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Übernahme in die Fachakte (MVP-2044). Vorschläge belegen nur vor; abgelegt wird beim genauesten Ziel (Auftrag vor
     Projekt vor Kunde). Auftrag und Projekt wählen sich nie von selbst. Variablen: $message, $suggestions, $filings,
     $attachments, $customers, $projects, $orders, $bodyFailure, $canDocuments, $canConfidential. --}}
@php
    /** @var \App\Models\MailClient\MailMessage $message */
    /** @var \App\Services\MailClient\Filing\MailFilingSuggestions $suggestions */
    $sqids = app(\App\Support\SqidEncoder::class);
    $suggestedProject = $suggestions->project();
    $suggestedCustomerId = $suggestions->customerId();
    $selectedCustomer = (string) old('customer_id', $suggestedCustomerId !== null ? $sqids->encode(\App\Models\Customer\Customer::class, $suggestedCustomerId) : '');
    $selectedProject = (string) old('project_id', $suggestedProject?->sqid ?? '');
    $selectedOrder = (string) old('order_id', '');
    $storage = \App\Http\Requests\MailClient\StoreMailFilingRequest::class;
    $suggestedIds = array_map(static fn (array $s): int => (int) $s['customer']->getKey(), $suggestions->customers);
    $chosenAttachments = array_map('strval', (array) old('attachments', []));
@endphp
<x-modal
    :title="__('mailclient_filing.dialog.title')"
    :eyebrow="$message->account?->name"
    icon="drive_file_move"
    tone="primary"
    size="lg"
    :action="route('mailclient.messages.filing.store', $message)"
    method="POST"
    :form-data="['data-entry-form' => '', 'data-mail-filing-form' => '']"
    :submit-label="__('mailclient_filing.dialog.submit')"
>
    @if ($filings->isNotEmpty())
        <div role="note" class="alert alert-info alert-soft mb-4" data-mail-filing-existing>
            <x-icon name="folder_shared" />
            <div class="min-w-0">
                <p class="font-semibold">{{ __('mailclient_filing.dialog.existing') }}</p>
                <ul class="mt-1 text-sm">
                    @foreach ($filings as $note)
                        <li>
                            <a href="{{ route('communication-notes.show', $note) }}" data-entry-modal-trigger class="link link-hover">{{ $note->notableKindLabel() }}: {{ $note->notableLabel() }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($bodyFailure !== null)
        <div role="note" class="alert alert-warning alert-soft mb-4" data-mail-filing-body-failure>
            <x-icon name="cloud_off" />
            <span>{{ __('mailclient_filing.dialog.body_failure', ['reason' => $bodyFailure]) }}</span>
        </div>
    @endif

    <x-form-group :legend="__('mailclient_filing.dialog.target_group')" :description="__('mailclient_filing.dialog.target_hint')" icon="folder_open" tone="primary">
        <x-select-field name="customer_id" id="mail-filing-customer" :label="__('mailclient_filing.field.customer')">
            <x-slot:beforeSelect>
                <input type="search" data-select-search="customer_id" autocomplete="off"
                       class="input input-sm input-bordered mb-1 w-full"
                       placeholder="{{ __('mailclient_filing.dialog.customer_search') }}" aria-label="{{ __('mailclient_filing.dialog.customer_search') }}">
            </x-slot:beforeSelect>
            <option value="">—</option>
            @if ($suggestions->customers !== [])
                <optgroup label="{{ __('mailclient_filing.dialog.suggested') }}" data-mail-filing-suggestions>
                    @foreach ($suggestions->customers as $suggestion)
                        <option value="{{ $suggestion['customer']->sqid }}" @selected($selectedCustomer === $suggestion['customer']->sqid)>{{ $suggestion['customer']->name }}@if ($suggestion['reasons'] !== []) ({{ implode(', ', $suggestion['reasons']) }})@endif</option>
                    @endforeach
                </optgroup>
            @endif
            <optgroup label="{{ __('mailclient_filing.dialog.all_customers') }}">
                @foreach ($customers as $customer)
                    @continue(in_array((int) $customer->id, $suggestedIds, true))
                    <option value="{{ $customer->sqid }}" @selected($selectedCustomer === $customer->sqid)>{{ $customer->name }}</option>
                @endforeach
            </optgroup>
        </x-select-field>

        <x-project-select name="project_id" :projects="$projects" :selected="$selectedProject"
                          :label="__('mailclient_filing.field.project')" :data-parent="true" searchable
                          data-depends-on="customer_id" data-depends-autoselect="off" />

        <x-select-field name="order_id" id="mail-filing-order" :label="__('mailclient_filing.field.order')"
                        :hint="__('mailclient_filing.dialog.order_hint')" data-depends-on="customer_id" data-depends-autoselect="off">
            <option value="">—</option>
            @foreach ($orders as $order)
                <option value="{{ $order->sqid }}" data-parent="{{ $order->customer?->sqid ?? '' }}" @selected($selectedOrder === $order->sqid)>{{ filled($order->title) ? $order->title : __('mailclient_filing.order_fallback') }}{{ $order->start_at ? ' · ' . $order->start_at->orgTz()->fdate() : '' }}</option>
            @endforeach
        </x-select-field>
    </x-form-group>

    @if ($attachments->isNotEmpty())
        <x-form-group :legend="__('mailclient_filing.dialog.attachments_group')" :description="__('mailclient_filing.dialog.attachments_hint')" icon="attach_file">
            @if ($errors->has('attachments'))
                <p class="text-error text-sm" data-mail-filing-attachments-error>{{ $errors->first('attachments') }}</p>
            @endif
            @foreach ($attachments as $attachment)
                @php($facts = \App\Services\MailClient\Reading\MailReader::describe($attachment))
                @php($blocked = $facts['too_large'] ? __('mailclient_filing.dialog.attachment_too_large') : ($facts['unchecked'] ? __('mailclient_filing.dialog.attachment_unchecked') : null))
                <x-checkbox-field name="attachments[]" :id="'mail-filing-attachment-' . $attachment->sqid" :value="$attachment->sqid" :toggle="false" :with-hidden="false"
                                  :error="'attachments.' . $loop->index" :hint="$blocked" :checked="$blocked === null && in_array($attachment->sqid, $chosenAttachments, true)"
                                  :disabled="$blocked !== null" data-mail-filing-attachment="{{ $attachment->sqid }}">
                    {{ $attachment->filename }}
                    <span class="text-xs text-muted">· {{ $attachment->size_bytes !== null ? \CommonToolkit\Helper\Data\NumberHelper::formatBytes((int) $attachment->size_bytes, 1) : __('mailclient_reading.attachments.size_unknown') }}</span>
                </x-checkbox-field>
            @endforeach
            @if ($canDocuments)
                <x-select-field name="storage_target" id="mail-filing-storage" :label="__('mailclient_filing.field.storage_target')"
                                :hint="__('mailclient_filing.dialog.storage_hint')">
                    <option value="{{ $storage::STORAGE_NOTE }}" @selected(old('storage_target') !== $storage::STORAGE_DOCUMENTS)>{{ __('mailclient_filing.dialog.storage.note') }}</option>
                    <option value="{{ $storage::STORAGE_DOCUMENTS }}" @selected(old('storage_target') === $storage::STORAGE_DOCUMENTS)>{{ __('mailclient_filing.dialog.storage.documents') }}</option>
                </x-select-field>
            @endif
        </x-form-group>
    @endif

    <div role="note" class="alert alert-info alert-soft mt-4" data-mail-filing-visibility>
        <x-icon name="visibility" />
        <div class="min-w-0 text-sm">
            <p class="font-semibold">{{ __('mailclient_filing.dialog.visibility_title') }}</p>
            <p>{{ __('mailclient_filing.dialog.visibility_body') }}</p>
            <p>{{ __('mailclient_filing.dialog.visibility_scope') }}</p>
        </div>
    </div>

    @if ($canConfidential)
        <x-checkbox-field name="confidential" id="mail-filing-confidential" :label="__('mailclient_filing.field.confidential')"
                          :hint="__('mailclient_filing.dialog.confidential_hint')" :checked="(bool) old('confidential', false)" />
    @endif
</x-modal>
