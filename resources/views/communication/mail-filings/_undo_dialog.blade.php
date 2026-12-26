{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _undo_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Automatische Ablage zurücknehmen (Feature 215, MVP-2061). Erwartet: $filing, $customers, $candidates, $kept (MVP-2107: seither Ergänztes bleibt). --}}
<x-modal
    :title="__('mail_filing.undo.title')"
    :eyebrow="$filing->subject ?? __('mail.inbox.no_subject')"
    icon="undo"
    tone="warning"
    :action="route('mail-filings.undo', $filing)"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('mail_filing.undo.submit')"
    submit-class="btn-warning">
    <input type="hidden" name="_dialog_url" value="{{ route('mail-filings.undo.dialog', $filing) }}?dialog=1">
    <p class="text-sm">{{ __('mail_filing.undo.intro', [
        'order' => $filing->order?->title ?: '#' . $filing->diary_entry_id,
        'customer' => $filing->customer?->name ?? '—',
        'documents' => count($filing->document_ids ?? []),
        'positions' => count($filing->position_ids ?? []),
    ]) }}</p>
    <p class="text-xs text-muted">{{ __('mail_filing.undo.park_hint') }}</p>
    @if ($kept['note'] !== null || $kept['documents'] !== [])
        {{-- Phase 209 (MVP-2107): von Hand Ergänztes löscht die Rücknahme nicht. --}}
        <div role="note" class="alert alert-info alert-soft text-sm">
            <x-icon name="info" />
            <div>
                <p>{{ __('mail_filing.undo.kept_intro') }}</p>
                <ul class="list-disc ps-5">
                    @if ($kept['note'] !== null)
                        <li>{{ __('mail_filing.undo.kept_note', ['subject' => $kept['note']->subject ?: __('mail.inbox.no_subject')]) }}</li>
                    @endif
                    @foreach ($kept['documents'] as $document)
                        <li>{{ __('mail_filing.undo.kept_document', ['title' => $document->title]) }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif
    @error('undo')<p class="text-sm text-error">{{ $message }}</p>@enderror
    <x-form-group :legend="__('mail_filing.undo.correction')" icon="person_search" tone="primary" cols="1"
                  :description="__('mail_filing.undo.correction_hint')">
        <x-select-field name="customer" :label="__('mail_filing.undo.customer')">
            <option value="">{{ __('mail_filing.undo.no_customer') }}</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->sqid }}" @selected(old('customer') === $customer->sqid)>{{ $customer->name }}{{ in_array((int) $customer->id, $candidates, true) ? ' · ' . __('mail_filing.undo.candidate') : '' }}</option>
            @endforeach
        </x-select-field>
        <x-checkbox-field name="remember_sender" :checked="(bool) old('remember_sender', true)" :label="__('mail_filing.undo.remember_sender')" />
    </x-form-group>
</x-modal>
