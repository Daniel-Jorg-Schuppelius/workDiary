{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : ai-reply-draft.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  „Entwurf vorschlagen“ an einem Antwortfeld (Feature 216, MVP-2064).
  $url: Route ai.assist.reply-draft.*; $target: Selektor des Antwortfelds
  (Textfeld oder verstecktes Feld eines x-rich-text-editor), gesucht zuerst
  im umgebenden Formular. $usable: in Listen einmal vorab bestimmt, sonst hier.
  Ohne nutzbare KI-Fähigkeit bleibt die Komponente leer. Logik: resources/js/reply-draft.js.
--}}
@props(['url', 'target', 'usable' => null])

@if ($usable ?? app(\App\Services\Ai\Contracts\SuggestionView::class)->capabilityUsable(\App\Services\Ai\Suggestions\ReplyDraftService::CAPABILITY))
    <div {{ $attributes->class(['flex flex-wrap items-center gap-2']) }}
         data-reply-draft
         data-url="{{ $url }}"
         data-target="{{ $target }}"
         data-text-busy="{{ __('ai.reply_draft.busy') }}"
         data-text-failed="{{ __('ai.reply_draft.failed') }}"
         data-text-replace="{{ __('ai.reply_draft.replace_confirm') }}">
        {{-- Phase 206: Wahl unter freigegebenen Anweisungen (MVP-2076), nur bei mehr als einer. --}}
        <x-ai-instruction-select :capability="\App\Enums\Ai\AiInstructionCapability::ReplyDraft" />
        <x-button size="sm" tone="outline" icon="auto_awesome" :title="__('ai.reply_draft.title')" data-reply-draft-trigger>{{ __('ai.reply_draft.action') }}</x-button>
        <span class="badge badge-info badge-sm whitespace-nowrap" title="{{ __('ai.reply_draft.badge_hint') }}" data-reply-draft-badge hidden>{{ __('ai.reply_draft.badge') }}</span>
        <span role="status" aria-live="polite" class="text-xs text-muted" data-reply-draft-status></span>
    </div>
@endif
