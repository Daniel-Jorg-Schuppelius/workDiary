{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _card.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Website-Anfrage am Lead (Feature 219, MVP-2074): eingefrorene Angaben,
  Zielteam, Dublettenhinweis, Annehmen oder Absagen. Erwartet: $lead,
  $canManage, $inquiryDuplicates.
--}}
@php
    /** @var \App\Models\Sales\Lead $lead */
    $inquiry = $lead->inquiry;
    $open = $canManage && $lead->anonymized_at === null && ! $lead->status->isFinal();
@endphp
<x-card as="section" :title="__('web_inquiry.lead.title')" icon="contact_mail" data-web-inquiry>
    <x-detail-grid small-labels>
        <x-detail-grid.row :label="__('web_inquiry.lead.form')">{{ $lead->webInquiryForm?->name ?? '—' }}</x-detail-grid.row>
        <x-detail-grid.row :label="__('web_inquiry.lead.received')">{{ $lead->created_at?->fdatetime() ?? '—' }}</x-detail-grid.row>
        <x-detail-grid.row :label="__('web_inquiry.lead.team')">{{ $lead->team?->name ?? '—' }}</x-detail-grid.row>
    </x-detail-grid>

    @if ($inquiry !== null && ! $inquiry->isEmpty())
        <h3 class="mt-3 text-xs font-semibold uppercase text-muted">{{ __('web_inquiry.lead.answers') }}</h3>
        <x-detail-grid small-labels>
            @foreach ($inquiry->schema as $field)
                @continue(! $field->type->hasValue())
                <x-detail-grid.row :label="$field->label"><x-field-display :field="$field" :values="$inquiry->values" /></x-detail-grid.row>
            @endforeach
        </x-detail-grid>
    @endif

    @if ($inquiryDuplicates->isNotEmpty())
        <div role="note" class="mt-3 text-sm">
            <p class="text-warning">{{ __('web_inquiry.lead.duplicates') }}</p>
            <ul class="mt-1 space-y-1">
                @foreach ($inquiryDuplicates as $other)
                    <li class="flex items-center justify-between gap-2">
                        <a class="link link-hover min-w-0 truncate" href="{{ route('leads.show', $other) }}">{{ $other->displayName() }}</a>
                        <x-status-badge size="xs" :tone="$other->status->tone()">{{ $other->status->label() }}</x-status-badge>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($open)
        <div class="mt-3 flex flex-wrap gap-2">
            <x-action-form :action="route('leads.web-inquiry.accept', $lead)" :confirm="__('web_inquiry.lead.confirm_accept')" confirm-icon="how_to_reg">
                <x-icon-btn icon="how_to_reg" tone="primary" size="sm" type="submit" show-label>{{ __('web_inquiry.lead.accept') }}</x-icon-btn>
            </x-action-form>
            <x-icon-btn icon="cancel_schedule_send" tone="error" size="sm" data-entry-modal-trigger
                        :href="route('leads.web-inquiry.decline-form', $lead)" show-label>{{ __('web_inquiry.lead.decline') }}</x-icon-btn>
        </div>
    @elseif ($lead->status === \App\Enums\Sales\LeadStatus::Discarded && $lead->anonymized_at === null)
        <p class="mt-3 text-xs text-muted">{{ __('web_inquiry.lead.retention_hint') }}</p>
    @endif
</x-card>
