{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _give_back_button.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Zurück in den Stapel“ in den Auftragsaktionen (Feature 212): nur mit Stapel, für die Zuständige oder wer bearbeiten darf. Erwartet: $diary --}}
@php
    /** @var \App\Models\Diary\DiaryEntry $diary */
    $_stack = app(\App\Services\Diary\Distribution\OrderStack::class);
    $_stackOrg = \App\Support\OrganizationContext::current();
    $_canGiveBack = $_stackOrg !== null
        && $_stack->enabled($_stackOrg)
        && $_stack->canGiveBack($diary)
        && ((int) $diary->assigned_user_id === (int) auth()->id() || \Illuminate\Support\Facades\Gate::allows('update', $diary));
@endphp
@if ($_canGiveBack)
    <x-icon-btn icon="move_to_inbox" tone="outline" size="sm" data-entry-modal-trigger
                :href="route('diary.stack.give-back.create', $diary)"
                show-label>{{ __('order_stack.give_back.action') }}</x-icon-btn>
@endif
